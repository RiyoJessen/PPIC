<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Database\Database;
use App\Services\BomRecommendationService;
use App\Services\BigQueryService;
use App\Services\FormulaCatalogService;
use App\Services\FormulaFamilyCatalogService;
use App\Services\FormulaRequirementCalculator;
use App\Services\InventoryService;
use App\Services\NotificationService;
use App\Services\ProductionRealization;

class MasterController extends Controller
{
    public static function materialOverview(): array
    {
        return [
            'materials' => self::materials(useBigQueryStock: false)['materials'],
            'products' => self::products(useBigQueryStock: false)['products'],
            'boms' => self::boms()['boms'],
            'sales_forecasts' => Database::select('
                SELECT sf.*, p.code as product_code, p.name as product_name, p.unit as product_unit
                FROM sales_forecasts sf
                JOIN products p ON p.id = sf.product_id
                ORDER BY sf.forecast_year DESC, p.name ASC
            '),
            'sales_histories' => Database::select('
                SELECT sh.*, p.code as product_code, p.name as product_name, p.unit as product_unit
                FROM sales_histories sh
                JOIN products p ON p.id = sh.product_id
                ORDER BY sh.sale_date DESC, sh.id DESC
                LIMIT 100
            '),
        ];
    }

    public static function materials(bool $useBigQueryStock = true): array
    {
        $materials = InventoryService::getMaterialStockSummary();
        $snapshot = [
            'query_available' => false,
            'snapshot_date' => null,
            'materials_by_code' => [],
        ];
        if ($useBigQueryStock) {
            $snapshot = self::rawMaterialStockSnapshot();
            $masterCodes = [];
            foreach ($materials as &$material) {
                $material = self::applyRawMaterialSnapshot($material, $snapshot);
                $code = trim((string) ($material['code'] ?? ''));
                if ($code !== '') {
                    $masterCodes[$code] = true;
                }
            }
            unset($material);

            foreach ($snapshot['materials_by_code'] as $code => $stockRow) {
                if (! isset($masterCodes[$code])) {
                    $materials[] = self::rawMaterialOnlyRow((string) $code, $stockRow, $snapshot['query_available']);
                }
            }
        }

        $vendorRowsCount = array_sum(array_map(
            static fn (array $material): int => !empty($material['master_present'])
                ? max(1, count($material['vendor_options'] ?? []))
                : count($material['vendor_options'] ?? []),
            $materials
        ));

        return [
            'materials' => $materials,
            'vendor_rows_count' => $vendorRowsCount,
            'stock_snapshot_date' => $snapshot['snapshot_date'],
            'stock_query_available' => $useBigQueryStock ? $snapshot['query_available'] : null,
        ] + self::materialFormOptions();
    }

    /** @return array{query_available:bool,snapshot_date:?string,materials_by_code:array<string,array<string,mixed>>} */
    public static function rawMaterialStockSnapshot(?BigQueryService $service = null): array
    {
        try {
            $rows = ($service ?? new BigQueryService)->getRawMaterialStockSnapshot();
        } catch (\Throwable $e) {
            error_log('Raw Material BigQuery stock unavailable: '.$e->getMessage());

            return ['query_available' => false, 'snapshot_date' => null, 'materials_by_code' => []];
        }

        $materialsByCode = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['MATERIAL'] ?? ''));
            $date = trim((string) ($row['AS_OF_DATE'] ?? ''));
            if ($code === '' || $date !== BigQueryService::FINISH_GOOD_STOCK_SNAPSHOT_DATE) {
                continue;
            }

            $uom = trim((string) ($row['UOM'] ?? ''));
            $rawStock = $row['TOTAL_STOCK'] ?? null;
            $stock = is_numeric($rawStock) && is_finite((float) $rawStock) ? (float) $rawStock : null;
            $record = [
                'code' => $code,
                'name' => trim((string) ($row['MAT_DESC'] ?? '')),
                'stock' => $stock,
                'uom' => $uom !== '' ? $uom : null,
                'date' => $date,
            ];

            // A code with multiple names or units cannot be safely represented
            // as one stock figure, even though each grouped row is valid.
            if (isset($materialsByCode[$code])) {
                $materialsByCode[$code]['ambiguous'] = true;
                continue;
            }
            $record['ambiguous'] = false;
            $materialsByCode[$code] = $record;
        }

        return [
            'query_available' => true,
            'snapshot_date' => $rows !== [] ? BigQueryService::FINISH_GOOD_STOCK_SNAPSHOT_DATE : null,
            'materials_by_code' => $materialsByCode,
        ];
    }

    /** Merge the snapshot into a MySQL master row without changing stored master data. */
    private static function applyRawMaterialSnapshot(array $material, array $snapshot): array
    {
        $material['mysql_name'] = (string) ($material['name'] ?? '');
        $material['master_present'] = true;
        $stockRow = $snapshot['materials_by_code'][(string) ($material['code'] ?? '')] ?? null;
        $validStock = $snapshot['query_available']
            && is_array($stockRow)
            && empty($stockRow['ambiguous'])
            && $stockRow['stock'] !== null
            && $stockRow['uom'] !== null;

        $material['stock_as_of_date'] = $validStock ? $stockRow['date'] : null;
        $material['source_uom'] = $validStock ? $stockRow['uom'] : null;
        $material['stock_available'] = $validStock;
        $material['available_stock'] = $validStock ? $stockRow['stock'] : null;
        $material['bigquery_name'] = is_array($stockRow) && empty($stockRow['ambiguous']) && $stockRow['name'] !== '' ? $stockRow['name'] : null;
        if ($material['bigquery_name'] !== null) {
            $material['name'] = $material['bigquery_name'];
        }

        if (! $validStock) {
            $material['stock_status'] = 'Tidak tersedia';
            $material['status_badge'] = 'secondary';
            $material['status_note'] = 'Stok snapshot BigQuery tidak tersedia.';

            return $material;
        }

        // Do not compare quantities with different units. Preserve the existing
        // status thresholds when the BigQuery and MySQL units agree.
        $stockUnit = strtoupper(trim((string) $stockRow['uom']));
        $minimumUnit = strtoupper(trim((string) ($material['unit'] ?? '')));
        if ($stockUnit !== $minimumUnit) {
            $material['stock_status'] = 'Satuan berbeda';
            $material['status_badge'] = 'secondary';
            $material['status_note'] = 'Satuan stok BigQuery berbeda dari satuan minimum stok MySQL.';

            return $material;
        }

        $stock = (float) $stockRow['stock'];
        $minimumStock = (float) ($material['minimum_stock'] ?? 0);
        if ($stock <= 0 || ($minimumStock > 0 && $stock < ($minimumStock * 0.5))) {
            $material['stock_status'] = 'Kritis';
            $material['status_badge'] = 'danger';
            $material['status_note'] = 'Stok kosong atau kurang dari setengah batas minimum stok.';
        } elseif ($minimumStock > 0 && $stock <= $minimumStock) {
            $material['stock_status'] = 'Waspada';
            $material['status_badge'] = 'warning text-dark';
            $material['status_note'] = 'Stok mencapai atau berada di bawah minimum stok.';
        } else {
            $material['stock_status'] = 'Aman';
            $material['status_badge'] = 'success';
            $material['status_note'] = 'Stok masih mencukupi kebutuhan produksi.';
        }

        return $material;
    }

    public static function materialFormOptions(): array
    {
        return [
            'categories' => Database::select('SELECT * FROM categories ORDER BY name ASC'),
            'warehouses' => Database::select('SELECT * FROM warehouses ORDER BY name ASC'),
            'suppliers' => Database::select('SELECT * FROM suppliers ORDER BY name ASC'),
        ];
    }

    public static function materialDetail(int $materialId, string $materialCode = ''): array
    {
        if ($materialId <= 0) {
            $code = trim($materialCode);
            if ($code === '') {
                throw new \InvalidArgumentException('Kode material tidak valid.');
            }
            $snapshot = self::rawMaterialStockSnapshot();
            $stockRow = $snapshot['materials_by_code'][$code] ?? null;
            $material = self::rawMaterialOnlyRow($code, $stockRow, $snapshot['query_available']);

            return [
                'material' => $material,
                'stock_snapshot_date' => $material['stock_as_of_date'],
                'equivalent_materials' => [],
                'arrivals' => [],
                'outgoing_movements' => [],
                'stock_history' => [],
                'products' => [],
            ];
        }

        $material = InventoryService::getMaterialStockSummary($materialId);
        if (empty($material)) {
            throw new \RuntimeException('Bahan baku tidak ditemukan.');
        }
        $snapshot = self::rawMaterialStockSnapshot();
        $material = self::applyRawMaterialSnapshot($material, $snapshot);

        // The Raw Material list expands a material into one row per vendor.
        // Those vendor rows share the same material name and code.
        $equivalentMaterials = Database::select("
            SELECT
                m.id AS material_id,
                m.name,
                m.code,
                'Vendor' AS record_type,
                COALESCE(s.name, 'Vendor tidak terdaftar') AS vendor_name,
                COALESCE(ms.material_specification, '-') AS specification,
                COALESCE(ms.lead_time_days, 0) AS lead_time_days,
                COALESCE(w.name, '-') AS warehouse_name,
                :vendor_stock AS available_stock
            FROM material_suppliers ms
            JOIN materials m ON m.id = ms.material_id
            LEFT JOIN suppliers s ON s.id = ms.supplier_id
            LEFT JOIN warehouses w ON w.id = m.warehouse_id
            WHERE m.id = :vendor_material_id
              AND (
                  SELECT COUNT(*)
                  FROM material_suppliers matching_rows
                  WHERE matching_rows.material_id = m.id
              ) > 1
            ORDER BY record_type ASC, warehouse_name ASC, vendor_name ASC
        ", [
            'vendor_material_id' => $materialId,
            'vendor_stock' => $material['available_stock'],
        ]);

        $arrivals = Database::select("
            SELECT b.*, w.name as warehouse_name,
                   sm.reference_number, sm.notes as movement_notes
            FROM inventory_batches b
            LEFT JOIN warehouses w ON w.id = b.warehouse_id
            LEFT JOIN stock_movements sm
                ON sm.batch_id = b.id
                AND sm.movement_type IN ('in_manual', 'in_purchase')
            WHERE b.material_id = :material_id
            ORDER BY b.received_date DESC, b.id DESC
        ", ['material_id' => $materialId]);

        $outgoingMovements = Database::select("
            SELECT sm.*, w.name AS warehouse_name, b.batch_number, u.name AS user_name
            FROM stock_movements sm
            LEFT JOIN warehouses w ON w.id = sm.warehouse_id
            LEFT JOIN inventory_batches b ON b.id = sm.batch_id
            LEFT JOIN users u ON u.id = sm.user_id
            WHERE sm.material_id = :material_id
              AND sm.movement_type IN ('out_production', 'out_transfer', 'out_adjustment')
            ORDER BY sm.created_at DESC, sm.id DESC
        ", ['material_id' => $materialId]);

        $movementLabels = [
            'out_production' => 'Pemakaian produksi',
            'out_transfer' => 'Transfer keluar',
            'out_adjustment' => 'Penyesuaian stok',
        ];
        $stockHistory = [];
        foreach ($arrivals as $arrival) {
            $stockHistory[] = [
                'date' => $arrival['received_date'] ?? null,
                'type' => 'Barang masuk',
                'reference' => $arrival['reference_number'] ?? '-',
                'batch_number' => $arrival['batch_number'] ?? '-',
                'quantity' => (float) ($arrival['initial_qty'] ?? 0),
                'warehouse_name' => $arrival['warehouse_name'] ?? '-',
                'expired_date' => $arrival['expired_date'] ?? null,
                'notes' => $arrival['movement_notes'] ?: '-',
            ];
        }
        foreach ($outgoingMovements as $movement) {
            $stockHistory[] = [
                'date' => $movement['created_at'] ?? null,
                'type' => $movementLabels[$movement['movement_type']] ?? $movement['movement_type'],
                'reference' => $movement['reference_number'] ?: '-',
                'batch_number' => $movement['batch_number'] ?? '-',
                'quantity' => -(float) ($movement['quantity'] ?? 0),
                'warehouse_name' => $movement['warehouse_name'] ?? '-',
                'expired_date' => null,
                'notes' => trim(($movement['notes'] ?: '-') . (!empty($movement['user_name']) ? ' · Oleh ' . $movement['user_name'] : '')),
            ];
        }
        usort($stockHistory, static fn (array $left, array $right): int =>
            strcmp((string) ($right['date'] ?? ''), (string) ($left['date'] ?? ''))
        );

        $products = Database::select('
            SELECT p.name as product_name, p.code as product_code,
                   b.version, b.batch_size, b.unit as batch_unit,
                   b.is_active, bi.quantity_per_batch, bi.unit as material_unit
            FROM bom_items bi
            JOIN boms b ON b.id = bi.bom_id
            JOIN products p ON p.id = b.product_id
            WHERE bi.material_id = :material_id
            ORDER BY p.name ASC, b.id DESC
        ', ['material_id' => $materialId]);

        return [
            'material' => $material,
            'stock_snapshot_date' => $material['stock_as_of_date'],
            'equivalent_materials' => $equivalentMaterials,
            'arrivals' => $arrivals,
            'outgoing_movements' => $outgoingMovements,
            'stock_history' => $stockHistory,
            'products' => $products,
        ];
    }

    /** Build an in-memory row for a BigQuery material without creating a MySQL master. */
    private static function rawMaterialOnlyRow(string $code, ?array $stockRow, bool $queryAvailable): array
    {
        $validStock = $queryAvailable
            && is_array($stockRow)
            && empty($stockRow['ambiguous'])
            && is_numeric($stockRow['stock'] ?? null)
            && is_finite((float) $stockRow['stock'])
            && !empty($stockRow['uom']);

        return [
            'id' => null,
            'code' => $code,
            'name' => is_array($stockRow) && empty($stockRow['ambiguous']) && !empty($stockRow['name'])
                ? $stockRow['name']
                : 'Nama material tidak tersedia',
            'mysql_name' => null,
            'bigquery_name' => is_array($stockRow) && empty($stockRow['ambiguous']) ? ($stockRow['name'] ?: null) : null,
            'master_present' => false,
            'category_name' => null,
            'storage_condition' => null,
            'unit' => $validStock ? $stockRow['uom'] : null,
            'minimum_stock' => null,
            'minimum_stock_note' => null,
            'lead_time_days' => null,
            'supplier_lead_time' => null,
            'unit_cost' => null,
            'supplier_name' => null,
            'vendor_options' => [],
            'available_stock' => $validStock ? (float) $stockRow['stock'] : null,
            'physical_stock' => null,
            'allocated_stock' => null,
            'stock_available' => $validStock,
            'source_uom' => $validStock ? $stockRow['uom'] : null,
            'stock_as_of_date' => $validStock ? $stockRow['date'] : null,
            'stock_status' => $validStock ? 'Minimum belum diatur' : 'Tidak tersedia',
            'status_badge' => 'secondary',
            'status_note' => $validStock
                ? 'Master MySQL belum terdaftar; status minimum stok belum dapat dihitung.'
                : 'Stok snapshot BigQuery tidak tersedia.',
        ];
    }

    private static function normalizeMaterialNameForComparison(string $name): string
    {
        $normalized = strtoupper(trim($name));
        $normalized = preg_replace('/\s*@\s*\d+(?:[.,]\d+)?\s*(?:KG|G|L|ML)\s*$/', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/[^A-Z0-9]+/', ' ', $normalized) ?? $normalized;

        return trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);
    }

    public static function storeMaterial(array $data, int $userId): int
    {
        $id = Database::insert('materials', [
            'code' => trim($data['code']),
            'name' => trim($data['name']),
            'material_name' => trim($data['material_name'] ?? ''),
            'category_id' => (int) $data['category_id'] ?: null,
            'unit' => trim($data['unit']),
            'min_stock' => (float) ($data['min_stock'] ?? 0),
            'lead_time_days' => (int) ($data['lead_time_days'] ?? 7),
            'unit_cost' => (float) ($data['unit_cost'] ?? 0),
            'preferred_supplier_id' => (int) $data['preferred_supplier_id'] ?: null,
            'warehouse_id' => (int) $data['warehouse_id'] ?: null,
            'storage_condition' => trim($data['storage_condition'] ?? ''),
            'is_active' => 1,
        ]);

        // Jika diinput stok awal, langsung catat ke inventory_batches & stock_movements
        $initialStock = max(0.0, (float) ($data['initial_stock'] ?? 0));
        if ($initialStock > 0) {
            $warehouseId = (int) ($data['warehouse_id'] ?? 0);
            if ($warehouseId <= 0) {
                $firstWh = Database::selectOne('SELECT id FROM warehouses ORDER BY id ASC LIMIT 1');
                $warehouseId = (int) ($firstWh['id'] ?? 1);
            }
            $batchNo = 'LOT-INIT-'.date('ymd').'-'.rand(100, 999);
            $batchId = Database::insert('inventory_batches', [
                'material_id' => $id,
                'warehouse_id' => $warehouseId,
                'batch_number' => $batchNo,
                'coa_number' => 'INIT-'.date('ymd'),
                'expired_date' => date('Y-m-d', strtotime('+365 days')),
                'initial_qty' => $initialStock,
                'current_qty' => $initialStock,
                'allocated_qty' => 0,
                'status' => 'active',
                'received_date' => date('Y-m-d'),
            ]);
            Database::insert('stock_movements', [
                'material_id' => $id,
                'warehouse_id' => $warehouseId,
                'batch_id' => $batchId,
                'movement_type' => 'in_manual',
                'reference_type' => 'INITIAL_STOCK',
                'reference_number' => $batchNo,
                'quantity' => $initialStock,
                'unit' => trim($data['unit']),
                'before_stock' => 0,
                'after_stock' => $initialStock,
                'notes' => 'Stok awal saat pendaftaran master bahan baku',
                'user_id' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        Database::insert('audit_logs', [
            'user_id' => $userId,
            'action' => 'CREATE_MATERIAL',
            'module' => 'Master Data',
            'description' => "Menambahkan master bahan baku: {$data['name']} ({$data['code']}).",
            'ip_address' => '127.0.0.1',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $userName = $_SESSION['user_name'] ?? 'R&D Specialist';
        NotificationService::record(
            'RD',
            'MATERIAL_CREATED',
            "Master Bahan Baku Baru: {$data['name']}",
            "Divisi R&D ({$userName}) mendaftarkan master bahan baku baru: {$data['name']} ({$data['code']}). Estimasi harga Rp ".number_format((float) $data['unit_cost'], 0, ',', '.')."/{$data['unit']}. Siap digunakan sebagai referensi perencanaan material.",
            '/master/materials',
            $userId,
            $userName,
            true,
            'PPIC'
        );

        return $id;
    }

    public static function updateMaterialStock(array $data, int $userId): void
    {
        Database::beginTransaction();
        try {
            $materialId = (int) ($data['material_id'] ?? 0);
            $qty = max(0.0, (float) ($data['quantity'] ?? 0));
            $type = (($data['stock_action'] ?? 'in') === 'out') ? 'out' : 'in';
            $notes = trim((string) ($data['notes'] ?? ($type === 'in' ? 'Penambahan stok bahan baku' : 'Pengurangan / pemakaian stok bahan baku')));

            if ($materialId <= 0 || $qty <= 0) {
                throw new \InvalidArgumentException('Bahan baku dan jumlah stok harus lebih dari 0.');
            }

            $mat = Database::selectOne('SELECT * FROM materials WHERE id = :id', ['id' => $materialId]);
            if (! $mat) {
                throw new \RuntimeException('Bahan baku tidak ditemukan.');
            }

            $warehouseId = (int) ($data['warehouse_id'] ?? $mat['warehouse_id'] ?? 0);
            if ($warehouseId <= 0) {
                $firstWh = Database::selectOne('SELECT id FROM warehouses ORDER BY id ASC LIMIT 1');
                $warehouseId = (int) ($firstWh['id'] ?? 1);
            }

            $summaryBefore = InventoryService::getMaterialStockSummary($materialId);
            $beforeStock = (float) ($summaryBefore['physical_stock'] ?? 0);

            if ($type === 'in') {
                $batchNo = trim((string) ($data['batch_number'] ?? ''));
                if ($batchNo === '') {
                    $batchNo = 'LOT-'.date('ymd').'-'.rand(100, 999);
                }
                $coaNo = trim((string) ($data['coa_number'] ?? '')) ?: ('COA-'.date('ymd').'-'.rand(10, 99));
                $expDate = ! empty($data['expired_date']) ? $data['expired_date'] : date('Y-m-d', strtotime('+365 days'));

                $batchId = Database::insert('inventory_batches', [
                    'material_id' => $materialId,
                    'warehouse_id' => $warehouseId,
                    'batch_number' => $batchNo,
                    'coa_number' => $coaNo,
                    'expired_date' => $expDate,
                    'initial_qty' => $qty,
                    'current_qty' => $qty,
                    'allocated_qty' => 0,
                    'status' => 'active',
                    'received_date' => date('Y-m-d'),
                ]);

                $afterStock = $beforeStock + $qty;
                Database::insert('stock_movements', [
                    'material_id' => $materialId,
                    'warehouse_id' => $warehouseId,
                    'batch_id' => $batchId,
                    'movement_type' => 'in_manual',
                    'reference_type' => 'STOCK_UPDATE_IN',
                    'reference_number' => $batchNo,
                    'quantity' => $qty,
                    'unit' => $mat['unit'],
                    'before_stock' => $beforeStock,
                    'after_stock' => $afterStock,
                    'notes' => $notes,
                    'user_id' => $userId,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                // Kurangi stok secara FEFO dari batch aktif
                $batches = Database::select(
                    "SELECT * FROM inventory_batches WHERE material_id = :mid AND status = 'active' AND current_qty > 0 ORDER BY expired_date ASC, id ASC",
                    ['mid' => $materialId]
                );
                $remainingToDeduct = $qty;
                $lastBatchId = null;
                foreach ($batches as $b) {
                    if ($remainingToDeduct <= 0) {
                        break;
                    }
                    $deduct = min((float) $b['current_qty'], $remainingToDeduct);
                    $newQty = max(0.0, (float) $b['current_qty'] - $deduct);
                    Database::update('inventory_batches', [
                        'current_qty' => $newQty,
                        'status' => ($newQty <= 0) ? 'depleted' : 'active',
                    ], 'id = :id', ['id' => $b['id']]);
                    $remainingToDeduct -= $deduct;
                    $lastBatchId = (int) $b['id'];
                }

                $afterStock = max(0.0, $beforeStock - $qty);
                Database::insert('stock_movements', [
                    'material_id' => $materialId,
                    'warehouse_id' => $warehouseId,
                    'batch_id' => $lastBatchId,
                    'movement_type' => 'out_adjustment',
                    'reference_type' => 'STOCK_UPDATE_OUT',
                    'reference_number' => 'OUT-'.date('ymd').'-'.rand(100, 999),
                    'quantity' => $qty,
                    'unit' => $mat['unit'],
                    'before_stock' => $beforeStock,
                    'after_stock' => $afterStock,
                    'notes' => $notes,
                    'user_id' => $userId,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => $type === 'in' ? 'MATERIAL_STOCK_IN' : 'MATERIAL_STOCK_OUT',
                'module' => 'Master Material',
                'description' => "Update stok {$mat['name']} (".($type === 'in' ? '+' : '-')."{$qty} {$mat['unit']}). Catatan: {$notes}",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function storeProduct(array $data, int $userId): int
    {
        $standardBatchSize = $data['standard_batch_size'] ?? 1000;
        $minimumStock = $data['min_stock'] ?? 0;
        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $unit = trim((string) ($data['unit'] ?? 'Kg'));
        if ($code === '' || $name === '' || $unit === '') {
            throw new \InvalidArgumentException('Kode, nama, dan satuan produk wajib diisi.');
        }
        if (! is_numeric($standardBatchSize) || ! is_finite((float) $standardBatchSize) || (float) $standardBatchSize <= 0) {
            throw new \InvalidArgumentException('Batch standar produk harus berupa angka lebih dari nol.');
        }
        if (! is_numeric($minimumStock) || ! is_finite((float) $minimumStock) || (float) $minimumStock < 0) {
            throw new \InvalidArgumentException('Stok minimum harus berupa angka nol atau lebih.');
        }

        Database::beginTransaction();
        try {
            $id = Database::insert('products', [
                'code' => $code,
                'name' => $name,
                'category' => trim($data['category'] ?? 'Koagulan Cair'),
                'unit' => $unit,
                'standard_batch_size' => (float) $standardBatchSize,
                'min_stock' => (float) $minimumStock,
                'description' => trim($data['description'] ?? ''),
                'is_active' => 1,
            ]);

            Database::insert('product_stock_balances', [
                'product_id' => $id,
                'current_qty' => 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'CREATE_PRODUCT',
                'module' => 'Master Data',
                'description' => "Menambahkan master produk jadi: {$data['name']} ({$data['code']}).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();

            return $id;
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function storeSupplier(array $data, int $userId): int
    {
        $id = Database::insert('suppliers', [
            'code' => trim($data['code']),
            'name' => trim($data['name']),
            'contact_person' => trim($data['contact_person'] ?? ''),
            'phone' => trim($data['phone'] ?? ''),
            'email' => trim($data['email'] ?? ''),
            'address' => trim($data['address'] ?? ''),
            'lead_time_days' => (int) ($data['lead_time_days'] ?? 7),
            'rating' => (float) ($data['rating'] ?? 4.5),
        ]);

        Database::insert('audit_logs', [
            'user_id' => $userId,
            'action' => 'CREATE_SUPPLIER',
            'module' => 'Master Data',
            'description' => "Menambahkan supplier rekanan baru: {$data['name']} ({$data['code']}).",
            'ip_address' => '127.0.0.1',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $userName = $_SESSION['user_name'] ?? 'PPIC Officer';
        NotificationService::record(
            'PPIC',
            'SUPPLIER_CREATED',
            "Supplier Rekanan Baru: {$data['name']}",
            "PPIC ({$userName}) menambahkan supplier sebagai referensi analisis: {$data['name']} ({$data['code']}) dengan Lead Time {$data['lead_time_days']} hari.",
            '/master/suppliers',
            $userId,
            $userName,
            true,
            'PPIC'
        );

        return $id;
    }

    public static function storeBom(array $data, int $userId): int
    {
        Database::beginTransaction();
        try {
            $productId = (int) ($data['product_id'] ?? 0);
            $familyId = strtolower(trim((string) ($data['family_id'] ?? '')));
            $returnFamilyId = strtolower(trim((string) ($data['return_family'] ?? '')));
            if ($familyId !== '' && $returnFamilyId !== '' && $familyId !== $returnFamilyId) {
                throw new \InvalidArgumentException('Kategori formula pada formulir tidak konsisten.');
            }
            if ($familyId === '') {
                $familyId = $returnFamilyId;
            }
            $version = trim($data['version'] ?? 'v1.0');
            $batchSize = (float) ($data['batch_size'] ?? 1000);
            $unit = trim($data['unit'] ?? 'Kg');
            $notes = trim($data['notes'] ?? '');
            $product = Database::selectOne('SELECT id, code, name FROM products WHERE id = :id', ['id' => $productId]);
            if (! $product || $version === '' || ! is_finite($batchSize) || $batchSize <= 0) {
                throw new \InvalidArgumentException('Data produk, versi, atau ukuran batch formula tidak valid.');
            }
            if ($familyId !== '') {
                $family = FormulaFamilyCatalogService::getFamily($familyId);
                if (! $family) {
                    throw new \InvalidArgumentException('Kategori formula tidak ditemukan.');
                }

                $mapping = Database::selectOne(
                    'SELECT family_id FROM product_formula_families WHERE product_id = :product_id',
                    ['product_id' => $productId]
                );
                if ($mapping && strtolower(trim((string) $mapping['family_id'])) !== $familyId) {
                    throw new \InvalidArgumentException('Produk ini sudah ditetapkan ke kategori formula lain.');
                }

                if (! $mapping) {
                    foreach (FormulaFamilyCatalogService::getFamilies() as $otherFamily) {
                        if ($otherFamily['id'] !== $familyId
                            && FormulaFamilyCatalogService::productMatchesFamily(
                                $otherFamily['id'],
                                (string) $product['code'],
                                (string) $product['name']
                            )) {
                            throw new \InvalidArgumentException('Produk ini sudah tercatat pada kategori formula lain.');
                        }
                    }

                    if (! FormulaFamilyCatalogService::productMatchesFamily(
                        $familyId,
                        (string) $product['code'],
                        (string) $product['name']
                    )) {
                        Database::insert('product_formula_families', [
                            'product_id' => $productId,
                            'family_id' => $familyId,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                        Database::insert('audit_logs', [
                            'user_id' => $userId,
                            'action' => 'MAP_PRODUCT_FORMULA_FAMILY',
                            'module' => 'Master Data',
                            'description' => "Otomatis memetakan produk {$product['name']} ({$product['code']}) ke kategori formula {$family['name']} saat membuat BOM.",
                            'ip_address' => '127.0.0.1',
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                }
            }

            $rawItems = $data['items'] ?? [];
            if (! is_array($rawItems) || empty($rawItems)) {
                throw new \InvalidArgumentException('Formula harus memiliki minimal satu bahan baku.');
            }
            $validItems = [];
            foreach ($rawItems as $item) {
                if (! is_array($item)) {
                    throw new \InvalidArgumentException('Format item formula tidak valid.');
                }
                $materialId = (int) ($item['material_id'] ?? 0);
                $quantity = $item['quantity_per_batch'] ?? null;
                $isBlankQuantity = $quantity === null || trim((string) $quantity) === '';
                if ($materialId <= 0 && $isBlankQuantity) {
                    continue;
                }
                if ($materialId <= 0 || ! is_numeric($quantity) || ! is_finite((float) $quantity) || (float) $quantity <= 0) {
                    throw new \InvalidArgumentException('Setiap bahan formula harus memiliki material dan jumlah per batch yang valid.');
                }
                $material = Database::selectOne('SELECT id, unit FROM materials WHERE id = :id', ['id' => $materialId]);
                if (! $material) {
                    throw new \InvalidArgumentException('Formula berisi bahan baku yang tidak terdaftar.');
                }
                $validItems[] = [
                    'material_id' => $materialId,
                    'quantity_per_batch' => (float) $quantity,
                    'unit' => $material['unit'],
                    'notes' => trim((string) ($item['notes'] ?? '')),
                ];
            }
            if (empty($validItems)) {
                throw new \InvalidArgumentException('Formula harus memiliki minimal satu bahan baku dan jumlah per batch yang valid.');
            }

            Database::update('boms', ['is_active' => 0], 'product_id = :product_id', ['product_id' => $productId]);
            $bomAuditNow = date('Y-m-d H:i:s');
            $bomCreatorName = $_SESSION['user_name'] ?? 'R&D Specialist';
            $bomId = Database::insert('boms', [
                'product_id' => $productId,
                'version' => $version,
                'batch_size' => $batchSize,
                'unit' => $unit,
                'is_active' => 1,
                'notes' => $notes,
                'created_by_name' => $bomCreatorName,
                'created_at' => $bomAuditNow,
                'change_note' => $notes,
            ]);

            foreach ($validItems as $item) {
                Database::insert('bom_items', [
                    'bom_id' => $bomId,
                    'material_id' => $item['material_id'],
                    'quantity_per_batch' => $item['quantity_per_batch'],
                    'unit' => $item['unit'],
                    'notes' => $item['notes'],
                ]);
            }

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'CREATE_BOM',
                'module' => 'Master Data',
                'description' => "Membuat formula BOM baru {$version} untuk produk ID #{$productId}.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();

            $userName = $_SESSION['user_name'] ?? 'R&D Specialist';
            $prod = Database::selectOne('SELECT name, code FROM products WHERE id = :id', ['id' => $productId]);
            $prodName = $prod['name'] ?? 'Produk';
            NotificationService::record(
                'RD',
                'BOM_CREATED',
                "Formula BOM Kimia Baru: {$version} ({$prodName})",
                "Divisi R&D ({$userName}) merancang formula BOM {$version} baru untuk produk {$prodName} (Batch Standar: ".number_format($batchSize, 0, ',', '.')." {$unit}). PPIC siap menggunakannya pada MPS.",
                '/master/boms',
                $userId,
                $userName,
                true,
                'PPIC'
            );

            return $bomId;
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function finishGoodStockSnapshot(?BigQueryService $service = null): array
    {
        try {
            $rows = ($service ?? new BigQueryService)->getFinishGoodStockSnapshot();
        } catch (\Throwable $e) {
            error_log('Finish Good BigQuery stock unavailable: '.$e->getMessage());

            return [
                'query_available' => false,
                'snapshot_date' => null,
                'materials_by_code' => [],
            ];
        }

        $materialsByCode = [];
        $snapshotDate = null;
        foreach ($rows as $row) {
            $material = trim((string) ($row['MATERIAL'] ?? ''));
            $rowDate = trim((string) ($row['AS_OF_DATE'] ?? ''));
            if ($material === '' || $rowDate !== BigQueryService::FINISH_GOOD_STOCK_SNAPSHOT_DATE) {
                continue;
            }

            $snapshotDate = $rowDate;
            $sourceUnit = (string) ($row['UOM'] ?? '');
            $unit = strtoupper(trim($sourceUnit));
            $rawStock = $row['TOTAL_STOCK'] ?? null;
            $sourceStock = is_numeric($rawStock) && is_finite((float) $rawStock)
                ? (float) $rawStock
                : null;
            $stockStatus = match (true) {
                $sourceStock === null => 'invalid_stock',
                $unit === 'KG' => 'available',
                $unit === 'L' => 'conversion_unavailable',
                default => 'unsupported_unit',
            };
            $materialRow = [
                'code' => $material,
                'name' => trim((string) ($row['MAT_DESC'] ?? '')),
                'source_stock' => $sourceStock,
                'source_uom' => $sourceUnit !== '' ? $sourceUnit : null,
                'finished_good_stock' => $stockStatus === 'available' ? $sourceStock : null,
                'stock_available' => $stockStatus === 'available',
                'stock_status' => $stockStatus,
                'stock_as_of_date' => $rowDate,
            ];

            if (isset($materialsByCode[$material])) {
                $materialsByCode[$material]['stock_status'] = 'ambiguous';
                $materialsByCode[$material]['stock_available'] = false;
                $materialsByCode[$material]['finished_good_stock'] = null;
                $materialsByCode[$material]['source_stock'] = null;
                $materialsByCode[$material]['source_entries'][] = [
                    'name' => $materialRow['name'],
                    'source_stock' => $sourceStock,
                    'source_uom' => $materialRow['source_uom'],
                ];
                continue;
            }

            $materialRow['source_entries'] = [[
                'name' => $materialRow['name'],
                'source_stock' => $sourceStock,
                'source_uom' => $materialRow['source_uom'],
            ]];
            $materialsByCode[$material] = $materialRow;
        }

        return [
            'query_available' => true,
            'snapshot_date' => $snapshotDate,
            'materials_by_code' => $materialsByCode,
        ];
    }

    public static function products(?BigQueryService $bigQueryService = null, bool $useBigQueryStock = true): array
    {
        $products = Database::select('
            SELECT p.*,
                   (SELECT COUNT(*) FROM boms WHERE product_id = p.id AND is_active = 1) as has_active_bom,
                   (SELECT version FROM boms WHERE product_id = p.id AND is_active = 1 ORDER BY id DESC LIMIT 1) as active_bom_version,
                   (SELECT fc.formula_code
                    FROM boms active_bom
                    LEFT JOIN formula_catalog fc ON fc.id = active_bom.source_formula_id
                    WHERE active_bom.product_id = p.id AND active_bom.is_active = 1
                    ORDER BY active_bom.id DESC LIMIT 1) as source_formula_code,
                   COALESCE(psb.current_qty, 0) as finished_good_stock
            FROM products p
            LEFT JOIN product_stock_balances psb ON psb.product_id = p.id
            ORDER BY p.id ASC
        ');

        $families = FormulaFamilyCatalogService::getFamilies();
        $familyByProductId = [];
        $familyNames = [];
        foreach ($families as $family) {
            $familyNames[$family['id']] = $family['name'];
        }

        $mappings = Database::select('SELECT product_id, family_id FROM product_formula_families');
        foreach ($mappings as $mapping) {
            $familyId = strtolower(trim((string) $mapping['family_id']));
            if (isset($familyNames[$familyId])) {
                $familyByProductId[(int) $mapping['product_id']] = $familyId;
            }
        }

        foreach ($products as $product) {
            $productId = (int) $product['id'];
            if (isset($familyByProductId[$productId])) {
                continue;
            }
            foreach ($families as $family) {
                if (FormulaFamilyCatalogService::productMatchesFamily(
                    $family['id'],
                    (string) $product['code'],
                    (string) $product['name']
                )) {
                    $familyByProductId[$productId] = $family['id'];
                    break;
                }
            }
        }

        foreach ($products as &$product) {
            $familyId = $familyByProductId[(int) $product['id']] ?? '';
            $product['formula_family_name'] = $familyNames[$familyId] ?? '';
        }
        unset($product);

        if ($useBigQueryStock) {
            $snapshot = self::finishGoodStockSnapshot($bigQueryService);
            if (! $snapshot['query_available']) {
                return [
                    'products' => [],
                    'stock_snapshot_date' => null,
                    'stock_source_available' => false,
                ];
            }

            $masterProductsByCode = [];
            foreach ($products as $masterProduct) {
                $key = trim((string) ($masterProduct['code'] ?? ''));
                if ($key !== '') {
                    $masterProductsByCode[$key] = $masterProduct;
                }
            }

            $productsFromSnapshot = [];
            foreach ($snapshot['materials_by_code'] as $material) {
                $masterProduct = $masterProductsByCode[$material['code']] ?? null;
                $supplement = $masterProduct ?? [];
                $familyName = trim((string) ($masterProduct['formula_family_name'] ?? ''));
                if ($familyName === '') {
                    foreach ($families as $family) {
                        if (FormulaFamilyCatalogService::productMatchesFamily(
                            $family['id'],
                            (string) $material['code'],
                            (string) $material['name']
                        )) {
                            $familyName = (string) $family['name'];
                            break;
                        }
                    }
                }
                $resolvedCategory = self::resolveFinishGoodCategory(
                    $masterProduct['category'] ?? null,
                    $familyName,
                    (string) $material['name']
                );
                $productsFromSnapshot[] = array_merge($supplement, [
                    'id' => $masterProduct['id'] ?? null,
                    'code' => $material['code'],
                    'name' => $material['name'],
                    'unit' => $material['source_uom'],
                    'category' => $resolvedCategory,
                    'standard_batch_size' => $masterProduct['standard_batch_size'] ?? null,
                    'min_stock' => $masterProduct['min_stock'] ?? null,
                    'is_active' => $masterProduct['is_active'] ?? null,
                    'master_present' => $masterProduct !== null,
                    'has_active_bom' => (int) ($masterProduct['has_active_bom'] ?? 0),
                    'active_bom_version' => $masterProduct['active_bom_version'] ?? null,
                    'source_formula_code' => $masterProduct['source_formula_code'] ?? null,
                    'formula_family_name' => $familyName !== '' ? $familyName : $resolvedCategory,
                    'source_stock' => $material['source_stock'],
                    'source_uom' => $material['source_uom'],
                    'finished_good_stock' => $material['finished_good_stock'],
                    'stock_available' => $material['stock_available'],
                    'stock_status' => $material['stock_status'],
                    'stock_as_of_date' => $material['stock_as_of_date'],
                    'source_entries' => $material['source_entries'],
                ]);
            }

            return [
                'products' => $productsFromSnapshot,
                'stock_snapshot_date' => $snapshot['snapshot_date'],
                'stock_source_available' => true,
            ];
        }

        return [
            'products' => $products,
        ];
    }

    public static function productDetail(
        int $productId,
        ?BigQueryService $bigQueryService = null,
        ?string $materialCode = null
    ): array
    {
        $snapshot = self::finishGoodStockSnapshot($bigQueryService);
        $materialCode = trim((string) $materialCode);
        if ($materialCode === '') {
            if ($productId <= 0) {
                throw new \InvalidArgumentException('Kode material Finish Good tidak valid.');
            }
            $masterIdentity = Database::selectOne(
                'SELECT code FROM products WHERE id = :id',
                ['id' => $productId]
            );
            if (! $masterIdentity) {
                throw new \RuntimeException('Produk master tidak ditemukan.');
            }
            $materialCode = trim((string) $masterIdentity['code']);
        }

        $masterProduct = Database::selectOne(
            'SELECT * FROM products WHERE TRIM(code) = :code ORDER BY id ASC LIMIT 1',
            ['code' => $materialCode]
        );
        $material = $snapshot['materials_by_code'][$materialCode] ?? null;
        $material ??= [
            'code' => $materialCode,
            'name' => 'Nama material tidak tersedia',
            'source_stock' => null,
            'source_uom' => null,
            'finished_good_stock' => null,
            'stock_available' => false,
            'stock_status' => $snapshot['query_available'] ? 'not_found' : 'bigquery_unavailable',
            'stock_as_of_date' => null,
            'source_entries' => [],
        ];

        $familyName = '';
        if ($masterProduct !== null) {
            $mappedFamily = Database::selectOne(
                'SELECT family_id FROM product_formula_families WHERE product_id = :pid LIMIT 1',
                ['pid' => (int) $masterProduct['id']]
            );
            if ($mappedFamily) {
                $familyRecord = FormulaFamilyCatalogService::getFamily((string) $mappedFamily['family_id']);
                $familyName = (string) ($familyRecord['name'] ?? '');
            }
        }
        if ($familyName === '') {
            foreach (FormulaFamilyCatalogService::getFamilies() as $family) {
                if (FormulaFamilyCatalogService::productMatchesFamily(
                    $family['id'],
                    (string) $material['code'],
                    (string) $material['name']
                )) {
                    $familyName = (string) $family['name'];
                    break;
                }
            }
        }
        $resolvedCategory = self::resolveFinishGoodCategory(
            $masterProduct['category'] ?? null,
            $familyName,
            (string) $material['name']
        );

        $product = array_merge($masterProduct ?? [], [
            'id' => $masterProduct['id'] ?? null,
            'code' => $material['code'],
            'name' => $material['name'],
            'unit' => $material['source_uom'],
            'category' => $resolvedCategory,
            'formula_family_name' => $familyName !== '' ? $familyName : $resolvedCategory,
            'standard_batch_size' => $masterProduct['standard_batch_size'] ?? null,
            'min_stock' => $masterProduct['min_stock'] ?? null,
            'is_active' => $masterProduct['is_active'] ?? null,
            'data_source' => $masterProduct['data_source'] ?? 'ACTUAL',
            'master_present' => $masterProduct !== null,
            'source_stock' => $material['source_stock'],
            'source_uom' => $material['source_uom'],
            'finished_good_stock' => $material['finished_good_stock'],
            'stock_available' => $material['stock_available'],
            'stock_status' => $material['stock_status'],
            'stock_as_of_date' => $material['stock_as_of_date'],
            'source_entries' => $material['source_entries'],
        ]);
        $productId = (int) ($product['id'] ?? 0);

        $formulaRows = $productId > 0 ? Database::select('
            SELECT b.id as bom_id, b.version, b.batch_size, b.unit as batch_unit,
                   b.is_active, b.notes as bom_notes,
                   fc.formula_code as source_formula_code,
                   fc.product_name as source_formula_product_name,
                   bi.id as item_id, bi.quantity_per_batch, bi.unit as item_unit,
                   bi.notes as item_notes, m.id as material_id, m.code as material_code,
                   m.name as material_name, m.unit as material_unit
            FROM boms b
            LEFT JOIN formula_catalog fc ON fc.id = b.source_formula_id
            LEFT JOIN bom_items bi ON bi.bom_id = b.id
            LEFT JOIN materials m ON m.id = bi.material_id
            WHERE b.product_id = :product_id
            ORDER BY b.is_active DESC, b.id DESC, bi.id ASC
        ', ['product_id' => $productId]) : [];

        $rmSnapshot = $formulaRows !== []
            ? self::rawMaterialStockSnapshot($bigQueryService)
            : ['query_available' => false, 'snapshot_date' => null, 'materials_by_code' => []];
        $rmStockByCode = $rmSnapshot['materials_by_code'] ?? [];

        $formulasById = [];
        $rawMaterialsById = [];
        foreach ($formulaRows as $row) {
            $bomId = (int) $row['bom_id'];
            if (! isset($formulasById[$bomId])) {
                $formulasById[$bomId] = [
                    'id' => $bomId,
                    'version' => $row['version'],
                    'batch_size' => $row['batch_size'],
                    'batch_unit' => $row['batch_unit'],
                    'is_active' => $row['is_active'],
                    'notes' => $row['bom_notes'],
                    'source_formula_code' => $row['source_formula_code'],
                    'source_formula_product_name' => $row['source_formula_product_name'],
                    'items' => [],
                ];
            }
            if ($row['item_id'] !== null) {
                $matCode = trim((string) ($row['material_code'] ?? ''));
                $rmStockRow = $matCode !== '' ? ($rmStockByCode[$matCode] ?? null) : null;
                $rmStockAvailable = $rmStockRow !== null && is_numeric($rmStockRow['stock'] ?? null);
                $rmAvailableQty = $rmStockAvailable ? max(0.0, (float) $rmStockRow['stock']) : 0.0;
                $item = [
                    'material_id' => (int) $row['material_id'],
                    'quantity_per_batch' => $row['quantity_per_batch'],
                    'unit' => $row['item_unit'],
                    'notes' => $row['item_notes'],
                    'material_code' => $row['material_code'],
                    'material_name' => $row['material_name'],
                    'material_unit' => $row['material_unit'],
                    'available_stock' => $rmAvailableQty,
                    'stock_available' => $rmStockAvailable,
                    'stock_uom' => (string) ($rmStockRow['uom'] ?? ($row['material_unit'] ?: 'Kg')),
                ];
                $formulasById[$bomId]['items'][] = $item;

                $materialId = $item['material_id'];
                if (! isset($rawMaterialsById[$materialId])) {
                    $rawMaterialsById[$materialId] = [
                        'id' => $materialId,
                        'code' => $item['material_code'],
                        'name' => $item['material_name'],
                        'unit' => $item['material_unit'],
                        'available_stock' => $rmAvailableQty,
                        'stock_available' => $rmStockAvailable,
                        'formula_versions' => [],
                    ];
                }
                $rawMaterialsById[$materialId]['formula_versions'][] = [
                    'version' => $row['version'],
                    'quantity_per_batch' => $item['quantity_per_batch'],
                    'unit' => $item['unit'],
                ];
            }
        }

        $productionHistory = $productId > 0 ? Database::select('
            SELECT ph.*, b.version as formula_version
            FROM product_production_histories ph
            LEFT JOIN boms b ON b.id = ph.bom_id
            WHERE ph.product_id = :product_id
            ORDER BY ph.tanggal_awal_rencana DESC, ph.id DESC
        ', ['product_id' => $productId]) : [];

        $stockMovements = $productId > 0 ? Database::select('
            SELECT *
            FROM product_stock_movements
            WHERE product_id = :product_id
            ORDER BY movement_at DESC, id DESC
        ', ['product_id' => $productId]) : [];

        return [
            'product' => $product,
            'category_options' => self::getFinishGoodCategoryOptions($resolvedCategory),
            'formulas' => array_values($formulasById),
            'raw_materials' => array_values($rawMaterialsById),
            'rm_stock_snapshot_date' => $rmSnapshot['snapshot_date'] ?? null,
            'rm_stock_query_available' => ! empty($rmSnapshot['query_available']),
            'bom_mapping_status' => $productId > 0 && $formulasById === []
                ? FormulaCatalogService::getProductBomMappingStatus($productId)
                : null,
            'production_history' => $productionHistory,
            'stock_movements' => $stockMovements,
            'last_produced_at' => $productionHistory[0]['produced_at'] ?? null,
        ];
    }

    public static function resolveFinishGoodCategory(?string $explicitCategory, string $formulaFamilyName, string $productName): string
    {
        $explicit = trim((string) $explicitCategory);
        $genericValues = ['', '-', 'belum diklasifikasikan', 'produk jadi', 'uncategorized', 'umum'];
        if ($explicit !== '' && ! \in_array(strtolower($explicit), $genericValues, true)) {
            return $explicit;
        }

        $family = trim($formulaFamilyName);
        if ($family !== '') {
            return $family;
        }

        $upper = strtoupper(trim($productName));
        if (str_contains($upper, 'VASLINA') || str_contains($upper, 'VASELIN')) {
            return 'Vaslina';
        }
        if (str_contains($upper, 'WHIMOL')) {
            return 'Whimol';
        }
        if (str_contains($upper, 'DEKAWAX') || str_contains($upper, 'PARAWAX') || str_contains($upper, 'WAX')) {
            return 'Wax & Parawax';
        }
        if (preg_match('/\bATS\b/', $upper) === 1 || str_starts_with($upper, 'ATS ')) {
            return 'ATS';
        }
        if (str_contains($upper, 'ASILEN') || str_contains($upper, 'ASITHYLEN')) {
            return 'Asilen & Asithylen';
        }
        if (str_starts_with($upper, 'SUN') || str_contains($upper, 'SUNFOAM') || str_contains($upper, 'SUNPROMO')) {
            return 'Sun Series';
        }
        if (str_contains($upper, 'DEKABOND') || str_contains($upper, 'DEKATOGEN')) {
            return 'Dekabond & Dekatogen';
        }

        return 'Lainnya';
    }

    /** @return list<string> */
    public static function getFinishGoodCategoryOptions(string $currentCategory = ''): array
    {
        $options = [
            'Vaslina',
            'Whimol',
            'Wax & Parawax',
            'ATS',
            'Asilen & Asithylen',
            'Sun Series',
            'Dekabond & Dekatogen',
            'Lainnya',
        ];
        $rows = Database::select("SELECT DISTINCT TRIM(category) AS cat FROM products WHERE category IS NOT NULL AND TRIM(category) <> ''");
        foreach ($rows as $row) {
            $cat = trim((string) ($row['cat'] ?? ''));
            if ($cat !== '' && ! \in_array(strtolower($cat), ['belum diklasifikasikan', 'produk jadi', 'data simulasi', '-'], true)) {
                $options[] = $cat;
            }
        }
        if ($currentCategory !== '' && ! \in_array($currentCategory, $options, true)) {
            $options[] = $currentCategory;
        }

        $unique = [];
        foreach ($options as $opt) {
            $key = strtolower($opt);
            if (! isset($unique[$key])) {
                $unique[$key] = $opt;
            }
        }

        return array_values($unique);
    }

    public static function activateProductBom(int $productId, int $bomId, int $userId): array
    {
        if ($productId <= 0 || $bomId <= 0) {
            throw new \InvalidArgumentException('Produk dan versi formula BOM tidak valid.');
        }

        $bom = Database::selectOne(
            'SELECT b.id, b.version, b.is_active, p.code AS product_code, p.name AS product_name
             FROM boms b
             JOIN products p ON p.id = b.product_id
             WHERE b.id = :bom_id AND b.product_id = :product_id
             LIMIT 1',
            ['bom_id' => $bomId, 'product_id' => $productId]
        );
        if (! $bom) {
            throw new \InvalidArgumentException('Versi formula BOM tidak ditemukan untuk produk ini.');
        }

        Database::beginTransaction();
        try {
            Database::update('boms', ['is_active' => 0], 'product_id = :product_id', ['product_id' => $productId]);
            Database::update('boms', [
                'is_active' => 1,
                'updated_by_name' => $_SESSION['user_name'] ?? 'PPIC Officer',
                'updated_at' => date('Y-m-d H:i:s'),
                'change_note' => 'Diaktifkan untuk rencana produksi dari Detail Finish Good.',
            ], 'id = :id', ['id' => $bomId]);

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'ACTIVATE_PRODUCT_BOM',
                'module' => 'Finish Good',
                'description' => "Mengaktifkan formula BOM {$bom['version']} untuk produksi {$bom['product_name']} ({$bom['product_code']}).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        return [
            'product_id' => $productId,
            'product_code' => (string) $bom['product_code'],
            'product_name' => (string) $bom['product_name'],
            'version' => (string) $bom['version'],
        ];
    }

    public static function updateProductCategory(
        int $productId,
        string $materialCode,
        string $productName,
        string $category,
        int $userId
    ): array {
        $category = trim($category);
        if ($category === '' || \strlen($category) > 100) {
            throw new \InvalidArgumentException('Kategori produk wajib diisi (maksimal 100 karakter).');
        }

        $materialCode = trim($materialCode);
        $productName = trim($productName);

        Database::beginTransaction();
        try {
            $product = null;
            if ($productId > 0) {
                $product = Database::selectOne('SELECT id, code, name FROM products WHERE id = :id LIMIT 1', ['id' => $productId]);
            }
            if (! $product && $materialCode !== '') {
                $product = Database::selectOne('SELECT id, code, name FROM products WHERE TRIM(code) = :code LIMIT 1', ['code' => $materialCode]);
            }

            if (! $product) {
                if ($materialCode === '') {
                    throw new \InvalidArgumentException('Produk Finish Good tidak valid.');
                }
                $productId = Database::insert('products', [
                    'code' => $materialCode,
                    'name' => $productName !== '' ? $productName : $materialCode,
                    'category' => $category,
                    'unit' => 'Kg',
                    'standard_batch_size' => 1000,
                    'is_active' => 1,
                    'data_source' => 'ACTUAL',
                    'min_stock' => 0,
                ]);
                $resolvedCode = $materialCode;
                $resolvedName = $productName !== '' ? $productName : $materialCode;
            } else {
                $productId = (int) $product['id'];
                $resolvedCode = (string) $product['code'];
                $resolvedName = (string) $product['name'];
                Database::update('products', ['category' => $category], 'id = :id', ['id' => $productId]);
            }

            $matchedFamilyId = null;
            foreach (FormulaFamilyCatalogService::getFamilies() as $family) {
                if (strcasecmp((string) $family['name'], $category) === 0 || strcasecmp((string) $family['id'], $category) === 0) {
                    $matchedFamilyId = (string) $family['id'];
                    break;
                }
            }

            if ($matchedFamilyId !== null) {
                $existingMap = Database::selectOne(
                    'SELECT product_id FROM product_formula_families WHERE product_id = :pid LIMIT 1',
                    ['pid' => $productId]
                );
                if ($existingMap) {
                    Database::update('product_formula_families', [
                        'family_id' => $matchedFamilyId,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ], 'product_id = :pid', ['pid' => $productId]);
                } else {
                    Database::insert('product_formula_families', [
                        'product_id' => $productId,
                        'family_id' => $matchedFamilyId,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            } else {
                Database::execute('DELETE FROM product_formula_families WHERE product_id = :pid', ['pid' => $productId]);
            }

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'UPDATE_PRODUCT_CATEGORY',
                'module' => 'Finish Good',
                'description' => "Memetakan kategori {$resolvedName} ({$resolvedCode}) menjadi {$category}.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        return [
            'product_id' => $productId,
            'product_code' => $resolvedCode,
            'category' => $category,
        ];
    }

    /** @return array{status:int, body:array<string,mixed>} */
    public static function realizeProduction(int $productId, int $historyId, mixed $realizationDate, int $userId): array
    {
        $history = Database::selectOne(
            'SELECT ph.*, p.code AS product_code FROM product_production_histories ph JOIN products p ON p.id = ph.product_id WHERE ph.id = :id AND ph.product_id = :product_id',
            ['id' => $historyId, 'product_id' => $productId]
        );
        if (! $history) {
            return ['status' => 404, 'body' => ['error' => 'Riwayat produksi tidak ditemukan.']];
        }
        if ($history['status'] === 'terealisasi') {
            return ['status' => 409, 'body' => ['error' => 'Produksi ini sudah direalisasi.']];
        }

        $validationError = ProductionRealization::validateDate($realizationDate, (string) $history['tanggal_awal_rencana']);
        if ($validationError !== null) {
            return ['status' => 422, 'body' => ['error' => $validationError]];
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        Database::beginTransaction();
        try {
            $updated = Database::update('product_production_histories', [
                'tanggal_akhir_aktual' => $realizationDate,
                'status' => 'terealisasi',
                'direalisasi_oleh' => $userId,
                'direalisasi_pada' => $now->format('Y-m-d H:i:s'),
            ], "id = :id AND product_id = :product_id AND status = 'rencana'", [
                'id' => $historyId,
                'product_id' => $productId,
            ]);
            if ($updated === 0) {
                Database::rollBack();
                return ['status' => 409, 'body' => ['error' => 'Produksi ini sudah direalisasi.']];
            }

            $row = Database::selectOne(
                'SELECT ph.*, b.version AS formula_version, p.code AS product_code FROM product_production_histories ph LEFT JOIN boms b ON b.id = ph.bom_id JOIN products p ON p.id = ph.product_id WHERE ph.id = :id',
                ['id' => $historyId]
            );
            Database::commit();

            return ['status' => 200, 'body' => ['production' => $row]];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function linkFormulaToProduct(array $data, int $userId): int
    {
        $productId = (int) ($data['product_id'] ?? 0);
        $formulaId = (int) ($data['formula_id'] ?? 0);
        $materialIds = $data['material_ids'] ?? null;
        if ($productId <= 0 || $formulaId <= 0 || ! \is_array($materialIds)) {
            throw new \InvalidArgumentException('Produk, formula, dan pemetaan bahan harus dipilih.');
        }

        $formula = FormulaCatalogService::getFormulaDetail($formulaId);
        if (! $formula) {
            throw new \InvalidArgumentException('Varian formula katalog tidak ditemukan.');
        }
        $product = Database::selectOne(
            'SELECT id, code, name, unit, standard_batch_size FROM products WHERE id = :id',
            ['id' => $productId]
        );
        if (! $product) {
            throw new \InvalidArgumentException('Produk jadi yang dipilih tidak ditemukan.');
        }

        $batchSize = (float) $product['standard_batch_size'];
        if (! is_finite($batchSize) || $batchSize <= 0) {
            throw new \InvalidArgumentException('Ukuran batch standar produk harus lebih dari nol.');
        }
        if (\strlen((string) $formula['formula_code']) > 20) {
            throw new \InvalidArgumentException('Kode formula terlalu panjang untuk menjadi versi BOM.');
        }
        $existingLinkedBom = Database::selectOne(
            'SELECT id FROM boms WHERE product_id = :product_id AND source_formula_id = :formula_id LIMIT 1',
            ['product_id' => $productId, 'formula_id' => $formulaId]
        );
        $activeBom = Database::selectOne(
            'SELECT id, version FROM boms WHERE product_id = :product_id AND is_active = 1 ORDER BY id DESC LIMIT 1',
            ['product_id' => $productId]
        );
        if ($existingLinkedBom && $activeBom
            && (int) $existingLinkedBom['id'] === (int) $activeBom['id']) {
            return $productId;
        }
        if ($activeBom && (string) ($data['replace_active_bom'] ?? '') !== '1') {
            throw new \InvalidArgumentException(
                'Produk ini sudah memiliki BOM aktif '.$activeBom['version']
                .'. Konfirmasikan penggantian BOM aktif sebelum menghubungkan formula baru.'
            );
        }
        if ($existingLinkedBom) {
            Database::beginTransaction();
            try {
                Database::update('boms', ['is_active' => 0], 'product_id = :product_id', ['product_id' => $productId]);
                Database::update('boms', ['is_active' => 1], 'id = :id', ['id' => $existingLinkedBom['id']]);
                Database::update('boms', [
                    'updated_by_name' => $_SESSION['user_name'] ?? 'R&D Specialist',
                    'updated_at' => date('Y-m-d H:i:s'),
                    'change_note' => 'Formula katalog diaktifkan kembali.',
                ], 'id = :id', ['id' => $existingLinkedBom['id']]);
                Database::insert('audit_logs', [
                    'user_id' => $userId,
                    'action' => 'ACTIVATE_CATALOG_FORMULA',
                    'module' => 'Finish Good',
                    'description' => "Mengaktifkan kembali formula {$formula['formula_code']} untuk produk jadi {$product['name']} ({$product['code']}).",
                    'ip_address' => '127.0.0.1',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                Database::commit();

                return $productId;
            } catch (\Throwable $e) {
                Database::rollBack();
                throw $e;
            }
        }

        $validItems = [];
        foreach ($formula['items'] as $formulaItem) {
            $formulaItemId = (int) $formulaItem['id'];
            $materialId = (int) ($materialIds[$formulaItemId] ?? 0);
            $material = $materialId > 0
                ? Database::selectOne('SELECT id, code, unit FROM materials WHERE id = :id AND is_active = 1', ['id' => $materialId])
                : null;
            if (! $material) {
                throw new \InvalidArgumentException('Pilih material terdaftar untuk bahan '.$formulaItem['material_code'].'.');
            }
            if (strcasecmp(trim((string) $material['unit']), trim((string) $product['unit'])) !== 0) {
                throw new \InvalidArgumentException(
                    'Satuan material '.$material['code'].' ('.$material['unit']
                    .') harus sama dengan satuan produk ('.$product['unit'].') untuk kalkulasi persentase.'
                );
            }

            $quantity = $batchSize * (float) $formulaItem['fraction'];
            if (! is_finite($quantity) || $quantity <= 0) {
                throw new \InvalidArgumentException('Hasil perhitungan bahan '.$formulaItem['material_code'].' tidak valid.');
            }
            $validItems[] = [
                'source_formula_item_id' => $formulaItemId,
                'material_id' => $materialId,
                'quantity_per_batch' => $quantity,
                'unit' => $material['unit'],
                'notes' => 'Sumber: '.$formulaItem['material_code'],
            ];
        }
        if (\count($validItems) !== \count($formula['items'])) {
            throw new \InvalidArgumentException('Seluruh bahan formula harus dipetakan ke material.');
        }

        Database::beginTransaction();
        try {
            Database::update('boms', ['is_active' => 0], 'product_id = :product_id', ['product_id' => $productId]);
            $bomAuditNow = date('Y-m-d H:i:s');
            $bomCreatorName = $_SESSION['user_name'] ?? 'R&D Specialist';
            $bomId = Database::insert('boms', [
                'product_id' => $productId,
                'version' => $formula['formula_code'],
                'batch_size' => $batchSize,
                'unit' => $product['unit'],
                'is_active' => 1,
                'source_formula_id' => $formulaId,
                'notes' => 'Terhubung dari katalog formula Vaslina; komposisi asli tidak dinormalisasi.',
                'created_by_name' => $bomCreatorName,
                'created_at' => $bomAuditNow,
                'change_note' => 'Terhubung dari katalog formula Vaslina.',
            ]);

            foreach ($validItems as $item) {
                Database::insert('bom_items', [
                    'bom_id' => $bomId,
                    'material_id' => $item['material_id'],
                    'quantity_per_batch' => $item['quantity_per_batch'],
                    'unit' => $item['unit'],
                    'notes' => $item['notes'],
                    'source_formula_item_id' => $item['source_formula_item_id'],
                ]);
            }

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'LINK_CATALOG_FORMULA',
                'module' => 'Finish Good',
                'description' => "Menghubungkan formula {$formula['formula_code']} ke produk jadi {$product['name']} ({$product['code']}).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();

            return $productId;
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function boms(int $selectedProductId = 0, string $familyId = ''): array
    {
        $stockByMaterialId = [];
        foreach (InventoryService::getMaterialStockSummary() as $material) {
            $stockByMaterialId[(int) $material['id']] = $material;
        }

        $boms = Database::select('
            SELECT b.*, p.name as product_name, p.code as product_code
            FROM boms b
            JOIN products p ON p.id = b.product_id
            ORDER BY p.name ASC, b.product_id ASC, b.id DESC
        ');

        foreach ($boms as &$b) {
            $b['items'] = Database::select('
                SELECT bi.*, m.name as material_name, m.code as material_code,
                       m.unit as material_unit, fci.fraction as source_fraction
                FROM bom_items bi
                JOIN materials m ON m.id = bi.material_id
                LEFT JOIN formula_catalog_items fci ON fci.id = bi.source_formula_item_id
                WHERE bi.bom_id = :bom_id
            ', ['bom_id' => $b['id']]);
        }

        $products = Database::select('SELECT * FROM products ORDER BY name ASC');
        $allProducts = $products;
        $materials = Database::select('SELECT * FROM materials ORDER BY name ASC');
        $formulaCatalog = FormulaCatalogService::getCatalog();

        $productByCode = [];
        $productsByName = [];
        foreach ($products as $product) {
            $productByCode[strtolower(trim((string) $product['code']))] = $product;
            $productsByName[strtolower(trim((string) $product['name']))][] = $product;
        }

        $groups = [];
        $ensureGroup = static function (string $key, string $name, string $code, ?array $product = null) use (&$groups): void {
            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'product_id' => $product ? (int) $product['id'] : 0,
                    'product_name' => $product['name'] ?? $name,
                    'product_code' => $product['code'] ?? $code,
                    'variants' => [],
                ];
            }
        };

        foreach ($formulaCatalog as $formula) {
            $assignments = $formula['products'] ?? [];
            if ($assignments === []) {
                $matches = $productsByName[strtolower(trim((string) $formula['product_name']))] ?? [];
                $targetProduct = count($matches) === 1 ? $matches[0] : null;
                $key = $targetProduct
                    ? 'product:'.(int) $targetProduct['id']
                    : 'catalog:'.strtolower(trim((string) $formula['product_name']));
                $ensureGroup(
                    $key,
                    (string) $formula['product_name'],
                    '',
                    $targetProduct
                );
                $targets = [['group_key' => $key, 'product' => $targetProduct, 'assignment' => null]];
            } else {
                $targets = [];
                foreach ($assignments as $assignment) {
                    $nomat = trim((string) ($assignment['nomat'] ?? ''));
                    $targetProduct = $nomat !== '' ? ($productByCode[strtolower($nomat)] ?? null) : null;
                    if (! $targetProduct) {
                        $nameMatches = $productsByName[strtolower(trim((string) $assignment['product_name']))] ?? [];
                        $targetProduct = count($nameMatches) === 1 ? $nameMatches[0] : null;
                    }
                    $key = $targetProduct
                        ? 'product:'.(int) $targetProduct['id']
                        : ($nomat !== '' ? 'nomat:'.strtolower($nomat) : 'catalog:'.strtolower(trim((string) $assignment['product_name'])));
                    $ensureGroup(
                        $key,
                        (string) $assignment['product_name'],
                        $nomat,
                        $targetProduct
                    );
                    $targets[$key] = ['group_key' => $key, 'product' => $targetProduct, 'assignment' => $assignment];
                }
                $targets = array_values($targets);
            }

            foreach ($targets as $target) {
                $groupKey = $target['group_key'];
                $targetProduct = $target['product'];
                $matchedBom = null;
                if ($targetProduct) {
                    foreach ($boms as $candidateBom) {
                        if ((int) $candidateBom['product_id'] === (int) $targetProduct['id']
                            && (int) ($candidateBom['source_formula_id'] ?? 0) === (int) $formula['id']) {
                            $matchedBom = $candidateBom;
                            break;
                        }
                    }
                }
                $variantKey = 'catalog:'.(int) $formula['id'];
                if (! isset($groups[$groupKey]['variants'][$variantKey])) {
                    $totalQuantity = array_sum(array_map(
                        static fn (array $item): float => (float) $item['fraction'],
                        $formula['items']
                    ));
                    $groups[$groupKey]['variants'][$variantKey] = [
                        'key' => $variantKey,
                        'formula_id' => (int) $formula['id'],
                        'catalog_product_name' => (string) $formula['product_name'],
                        'catalog_products' => $formula['products'],
                        'bom_id' => $matchedBom ? (int) $matchedBom['id'] : 0,
                        'version' => (string) $formula['formula_code'],
                        'status' => $matchedBom
                            ? ((int) $matchedBom['is_active'] === 1 ? 'active' : 'draft')
                            : 'unmapped',
                        'source_status_label' => $matchedBom
                            ? null
                            : ($targetProduct
                                ? 'Produk cocok; bahan atau komposisi perlu dipetakan'
                                : 'Belum cocok dengan produk SAP (NOMAT/nama)'),
                        'batch_size' => $matchedBom['batch_size'] ?? null,
                        'unit' => $matchedBom['unit'] ?? ($targetProduct['unit'] ?? ''),
                        'total_fraction' => $totalQuantity,
                        'items' => $matchedBom['items'] ?? array_map(static function (array $item): array {
                            return [
                                'material_name' => $item['material_code'],
                                'material_code' => $item['material_code'],
                                'quantity_per_batch' => null,
                                'unit' => '',
                                'fraction' => (float) $item['fraction'],
                                'notes' => 'Komposisi katalog',
                            ];
                        }, $formula['items']),
                        'search_text' => (string) $formula['product_name'].' '.(string) $formula['formula_code'],
                    ];
                    foreach ($formula['items'] as $item) {
                        $groups[$groupKey]['variants'][$variantKey]['search_text'] .= ' '.$item['material_code'];
                    }
                    foreach ($assignments as $assignment) {
                        $groups[$groupKey]['variants'][$variantKey]['search_text'] .= ' '
                            .($assignment['product_name'] ?? '').' '
                            .($assignment['customer_name'] ?? '').' '
                            .($assignment['nomat'] ?? '');
                    }
                }
            }
        }

        foreach ($boms as $bom) {
            $groupKey = 'product:'.(int) $bom['product_id'];
            $ensureGroup($groupKey, (string) $bom['product_name'], (string) $bom['product_code'], [
                'id' => (int) $bom['product_id'],
                'name' => $bom['product_name'],
                'code' => $bom['product_code'],
            ]);
            $variantKey = 'bom:'.(int) $bom['id'];
            $catalogVariantKey = 'catalog:'.(int) ($bom['source_formula_id'] ?? 0);
            if (! empty($bom['source_formula_id']) && isset($groups[$groupKey]['variants'][$catalogVariantKey])) {
                $variant = &$groups[$groupKey]['variants'][$catalogVariantKey];
                $variant['bom_id'] = (int) $bom['id'];
                $variant['version'] = (string) $bom['version'];
                $variant['status'] = (int) $bom['is_active'] === 1 ? 'active' : 'draft';
                $variant['batch_size'] = $bom['batch_size'];
                $variant['unit'] = $bom['unit'];
                $variant['items'] = $bom['items'];
                unset($variant);

                continue;
            }
            $totalQuantity = array_sum(array_map(
                static fn (array $item): float => (float) $item['quantity_per_batch'],
                $bom['items']
            ));
            $groups[$groupKey]['variants'][$variantKey] = [
                'key' => $variantKey,
                'formula_id' => 0,
                'catalog_product_name' => '',
                'catalog_products' => [],
                'bom_id' => (int) $bom['id'],
                'version' => (string) $bom['version'],
                'status' => (int) $bom['is_active'] === 1 ? 'active' : 'draft',
                'batch_size' => $bom['batch_size'],
                'unit' => $bom['unit'],
                'total_fraction' => null,
                'total_quantity' => $totalQuantity,
                'items' => $bom['items'],
                'search_text' => $bom['product_name'].' '.$bom['product_code'].' '.$bom['version'],
            ];
            foreach ($bom['items'] as $item) {
                $groups[$groupKey]['variants'][$variantKey]['search_text'] .= ' '
                    .$item['material_name'].' '.$item['material_code'];
            }
        }

        foreach ($groups as &$group) {
            $group['variants'] = array_values($group['variants']);
            usort($group['variants'], static function (array $left, array $right): int {
                $statusRank = ['active' => 0, 'draft' => 1, 'unmapped' => 2, 'catalog' => 2];

                return [$statusRank[$left['status']] ?? 4, $left['version']]
                    <=> [$statusRank[$right['status']] ?? 4, $right['version']];
            });
            $group['search_text'] = strtolower($group['product_name'].' '.$group['product_code'].' '.implode(' ', array_map(
                static fn (array $variant): string => $variant['search_text'],
                $group['variants']
            )));
            $group['search_name'] = strtolower($group['product_name'].' '.$group['product_code']);
            $group['variant_count'] = count($group['variants']);
            $group['active_variant'] = null;
            foreach ($group['variants'] as $variant) {
                if ($variant['status'] === 'active') {
                    $group['active_variant'] = $variant;
                    break;
                }
            }
        }
        unset($group);
        usort($groups, static fn (array $left, array $right): int => strcasecmp($left['product_name'], $right['product_name']));

        $family = null;
        $familyIsCatalogOnly = false;
        $familyCanManage = $familyId === '';
        if ($familyId !== '') {
            $family = FormulaFamilyCatalogService::getFamily($familyId);
            if (! $family) {
                throw new \InvalidArgumentException('Kategori formula tidak ditemukan.');
            }

            $familyFormulaCodes = [];
            foreach ($family['groups'] as $familyGroup) {
                foreach ($familyGroup['variants'] as $variant) {
                    if ($variant['formula_code'] !== null) {
                        $familyFormulaCodes[strtolower(trim((string) $variant['formula_code']))] = true;
                    }
                }
            }

            $familyFormulaIds = [];
            foreach ($formulaCatalog as $formula) {
                if (isset($familyFormulaCodes[strtolower(trim((string) $formula['formula_code']))])) {
                    $familyFormulaIds[(int) $formula['id']] = true;
                }
            }

            $familyProductIds = [];
            $familyMappingByProductId = [];
            foreach (Database::select('SELECT product_id, family_id FROM product_formula_families') as $mapping) {
                $familyMappingByProductId[(int) $mapping['product_id']] = strtolower(trim((string) $mapping['family_id']));
                if ($familyMappingByProductId[(int) $mapping['product_id']] === $family['id']) {
                    $familyProductIds[(int) $mapping['product_id']] = true;
                }
            }

            foreach ($products as $product) {
                $targetProductId = (int) $product['id'];
                if (! FormulaFamilyCatalogService::productMatchesFamily(
                    $family['id'],
                    (string) $product['code'],
                    (string) $product['name']
                )) {
                    continue;
                }

                $explicitFamilyId = $familyMappingByProductId[$targetProductId] ?? null;
                if ($explicitFamilyId === null || $explicitFamilyId === $family['id']) {
                    $familyProductIds[$targetProductId] = true;
                }
            }

            $familyProductOptions = [];
            foreach ($allProducts as $product) {
                $productId = (int) $product['id'];
                $explicitFamilyId = $familyMappingByProductId[$productId] ?? null;
                if ($explicitFamilyId !== null && $explicitFamilyId !== $family['id']) {
                    continue;
                }

                $belongsToAnotherFamily = false;
                if ($explicitFamilyId === null) {
                    foreach (FormulaFamilyCatalogService::getFamilies() as $otherFamily) {
                        if ($otherFamily['id'] !== $family['id']
                            && FormulaFamilyCatalogService::productMatchesFamily(
                                $otherFamily['id'],
                                (string) $product['code'],
                                (string) $product['name']
                            )) {
                            $belongsToAnotherFamily = true;
                            break;
                        }
                    }
                }
                if (! $belongsToAnotherFamily) {
                    $familyProductOptions[] = $product;
                }
            }

            $familyIsCatalogOnly = $familyProductIds === [];
            $familyCanManage = false;
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => isset($familyProductIds[(int) $product['id']])
            ));

            $operationalGroups = array_values(array_filter(
                $groups,
                static fn (array $group): bool => (int) $group['product_id'] > 0
                    && isset($familyProductIds[(int) $group['product_id']])
            ));
            $operationalProductIds = [];
            foreach ($operationalGroups as $group) {
                $operationalProductIds[(int) $group['product_id']] = true;
            }
            foreach ($products as $product) {
                $productId = (int) $product['id'];
                if (isset($operationalProductIds[$productId])) {
                    continue;
                }
                $operationalGroups[] = [
                    'key' => 'product:'.$productId,
                    'product_id' => $productId,
                    'product_name' => $product['name'],
                    'product_code' => $product['code'],
                    'variants' => [],
                    'search_text' => strtolower($product['name'].' '.$product['code']),
                    'search_name' => strtolower($product['name']),
                    'variant_count' => 0,
                    'active_variant' => null,
                ];
            }

            if ($familyFormulaIds === []) {
                $catalogGroups = FormulaFamilyCatalogService::getBomGroups($family['id']) ?? [];
                $groups = array_merge($catalogGroups, $operationalGroups);
                $formulaCatalog = [];
            } else {
                $groups = array_values(array_filter($groups, static function (array $group) use ($familyFormulaIds, $familyProductIds): bool {
                    if ((int) $group['product_id'] > 0 && isset($familyProductIds[(int) $group['product_id']])) {
                        return true;
                    }
                    foreach ($group['variants'] as $variant) {
                        if (isset($familyFormulaIds[(int) $variant['formula_id']])) {
                            return true;
                        }
                    }

                    return false;
                }));
                $groupedProductIds = [];
                foreach ($groups as $group) {
                    if ((int) $group['product_id'] > 0) {
                        $groupedProductIds[(int) $group['product_id']] = true;
                    }
                }
                $groups = array_merge($groups, array_values(array_filter(
                    $operationalGroups,
                    static fn (array $group): bool => ! isset($groupedProductIds[(int) $group['product_id']])
                )));
            }

            $groups = array_values(array_filter($groups, static fn (array $group): bool => $group['variants'] !== [] || (int) $group['product_id'] > 0));
            usort($groups, static fn (array $left, array $right): int => strcasecmp($left['product_name'], $right['product_name']));
            $familyCanManage = $familyProductOptions !== [];
            $familyProductIds = array_fill_keys(array_map(
                static fn (array $product): int => (int) $product['id'],
                $products
            ), true);
            $boms = array_values(array_filter(
                $boms,
                static fn (array $bom): bool => isset($familyProductIds[(int) $bom['product_id']])
            ));
            if ($familyProductOptions === []) {
                $materials = [];
            }
        } else {
            $familyProductOptions = [];
        }

        foreach ($groups as &$group) {
            foreach ($group['variants'] as &$variant) {
                $variant['production_capacity_kg'] = null;
                if (($variant['status'] ?? null) !== 'active' || (int) ($variant['bom_id'] ?? 0) <= 0
                    || ! is_array($variant['items'] ?? null)) {
                    continue;
                }

                $estimateItems = [];
                foreach ($variant['items'] as $item) {
                    if (! is_array($item)) {
                        $estimateItems[] = $item;
                        continue;
                    }
                    $stock = $stockByMaterialId[(int) ($item['material_id'] ?? 0)] ?? null;
                    $estimateItems[] = array_merge($item, [
                        'available_stock' => $stock['available_stock'] ?? null,
                    ]);
                }
                $variant['production_capacity_kg'] = FormulaRequirementCalculator::estimateMaximumOutputKg(
                    (float) ($variant['batch_size'] ?? 0),
                    (string) ($variant['unit'] ?? ''),
                    $estimateItems
                );
            }
            unset($variant);
        }
        unset($group);

        return [
            'boms' => $boms,
            'products' => $products,
            'family_product_options' => $familyProductOptions,
            'materials' => $materials,
            'formula_catalog' => $formulaCatalog,
            'formula_groups' => $groups,
            'selected_product_id' => $selectedProductId,
            'selected_family' => $family ? ['id' => $family['id'], 'name' => $family['name']] : null,
            'family_is_catalog_only' => $familyIsCatalogOnly,
            'family_can_manage' => $familyCanManage,
        ];
    }

    public static function formulaCatalogDetail(int $formulaId, int $selectedProductId = 0): array
    {
        if ($formulaId <= 0) {
            throw new \InvalidArgumentException('Varian formula tidak valid.');
        }

        $formula = FormulaCatalogService::getFormulaDetail($formulaId);
        if (! $formula) {
            throw new \RuntimeException('Varian formula tidak ditemukan.');
        }

        $products = Database::select('
            SELECT p.*,
                   (SELECT version FROM boms WHERE product_id = p.id AND is_active = 1 ORDER BY id DESC LIMIT 1) as active_bom_version
            FROM products p
            WHERE p.is_active = 1
            ORDER BY p.name ASC
        ');

        return [
            'formula' => $formula,
            'products' => $products,
            'materials' => Database::select('SELECT id, code, name, unit FROM materials WHERE is_active = 1 ORDER BY name ASC'),
            'selected_product_id' => $selectedProductId,
        ];
    }

    public static function formulaFamilies(): array
    {
        return ['families' => FormulaFamilyCatalogService::getFamilies()];
    }

    public static function formulaFamilyVariant(string $variantId, bool $returnToBoms = false): array
    {
        $variant = FormulaFamilyCatalogService::getVariant($variantId);
        if (! $variant) {
            throw new \InvalidArgumentException('Varian formula tidak ditemukan.');
        }

        $bomInfo = null;
        $formulaCode = trim((string) ($variant['formula_code'] ?? ''));
        if ($formulaCode !== '') {
            $formula = Database::selectOne(
                'SELECT id FROM formula_catalog WHERE formula_code = :formula_code LIMIT 1',
                ['formula_code' => $formulaCode]
            );
            if ($formula) {
                $bomInfo = Database::selectOne(
                    'SELECT b.* FROM boms b
                     WHERE b.source_formula_id = :formula_id
                     ORDER BY b.updated_at DESC, b.created_at DESC, b.id DESC
                     LIMIT 1',
                    ['formula_id' => (int) $formula['id']]
                );
            }
        }

        return [
            'variant' => $variant,
            'return_to_boms' => $returnToBoms,
            'bom_info' => $bomInfo,
        ];
    }

    public static function formulaVariantDetail(int $bomId = 0, int $formulaId = 0): array
    {
        $bom = null;
        $formula = null;
        $product = null;
        $items = [];

        if ($bomId > 0) {
            $bom = Database::selectOne(<<<'SQL'
                SELECT b.*, p.code as product_code, p.name as product_name, p.unit as product_unit
                FROM boms b
                JOIN products p ON p.id = b.product_id
                WHERE b.id = :id
            SQL, ['id' => $bomId]);
            if (! $bom) {
                throw new \RuntimeException('BOM tidak ditemukan.');
            }
            $product = [
                'id' => (int) $bom['product_id'],
                'code' => (string) $bom['product_code'],
                'name' => (string) $bom['product_name'],
                'unit' => (string) $bom['product_unit'],
            ];
            $formulaId = (int) ($bom['source_formula_id'] ?? $formulaId);
            $items = Database::select(<<<'SQL'
                SELECT bi.*, m.code as material_code, m.name as material_name,
                       m.unit as material_unit, fci.fraction as source_fraction
                FROM bom_items bi
                JOIN materials m ON m.id = bi.material_id
                LEFT JOIN formula_catalog_items fci ON fci.id = bi.source_formula_item_id
                WHERE bi.bom_id = :bom_id
                ORDER BY bi.id ASC
            SQL, ['bom_id' => $bomId]);
        }

        if ($formulaId > 0) {
            $formula = FormulaCatalogService::getFormulaDetail($formulaId);
            if (! $formula) {
                throw new \RuntimeException('Formula katalog tidak ditemukan.');
            }
        }

        if ($bomId === 0 && $formula) {
            $items = array_map(static fn (array $item): array => [
                'material_code' => $item['material_code'],
                'material_name' => $item['material_code'],
                'quantity_per_batch' => null,
                'unit' => '',
                'material_unit' => '',
                'source_fraction' => (float) $item['fraction'],
                'notes' => 'Komposisi sumber workbook',
            ], $formula['items']);
        }

        $productRelations = [];
        if ($formula) {
            $productRelations = Database::select(<<<'SQL'
                SELECT fp.*, p.id as master_product_id, p.code as master_product_code,
                       p.name as master_product_name,
                       (SELECT b.version FROM boms b WHERE b.product_id = p.id AND b.is_active = 1 ORDER BY b.id DESC LIMIT 1) as active_bom_version
                FROM formula_products fp
                LEFT JOIN products p ON p.code = fp.nomat
                WHERE fp.formula_id = :formula_id
                ORDER BY fp.product_name ASC, fp.customer_name ASC
            SQL, ['formula_id' => $formulaId]);
        } elseif ($product) {
            $activeProductBom = Database::selectOne(
                'SELECT version FROM boms WHERE product_id = :product_id AND is_active = 1 ORDER BY id DESC LIMIT 1',
                ['product_id' => $product['id']]
            );
            $productRelations[] = [
                'nomat' => $product['code'],
                'product_name' => $product['name'],
                'customer_name' => '',
                'master_product_id' => $product['id'],
                'master_product_code' => $product['code'],
                'master_product_name' => $product['name'],
                'active_bom_version' => $activeProductBom['version'] ?? null,
            ];
        }

        if (! $formula && ! $bom) {
            throw new \InvalidArgumentException('Pilih BOM atau formula yang valid.');
        }

        $totalSourceFraction = 0.0;
        $totalBatchQuantity = 0.0;
        foreach ($items as $item) {
            if ($item['source_fraction'] !== null) {
                $totalSourceFraction += (float) $item['source_fraction'];
            }
            if ($item['quantity_per_batch'] !== null) {
                $totalBatchQuantity += (float) $item['quantity_per_batch'];
            }
        }

        return [
            'bom' => $bom,
            'formula' => $formula,
            'product' => $product,
            'items' => $items,
            'product_relations' => $productRelations,
            'total_source_fraction' => $formula ? (float) $formula['total_fraction'] : $totalSourceFraction,
            'total_batch_quantity' => $totalBatchQuantity,
        ];
    }

    public static function suppliers(): array
    {
        $suppliers = Database::select('
            SELECT s.*, 
                   (SELECT COUNT(DISTINCT material_id) FROM material_suppliers WHERE supplier_id = s.id) as material_count
            FROM suppliers s
            ORDER BY s.id ASC
        ');

        return ['suppliers' => $suppliers];
    }

    public static function deleteMaterial(int $id, int $userId): void
    {
        $mat = Database::selectOne('SELECT name, code FROM materials WHERE id = :id', ['id' => $id]);
        if (! $mat) {
            throw new \RuntimeException('Bahan baku tidak ditemukan.');
        }

        $bomUsage = Database::selectOne('SELECT COUNT(*) as count FROM bom_items WHERE material_id = :id', ['id' => $id]);
        if (($bomUsage['count'] ?? 0) > 0) {
            throw new \RuntimeException("Tidak dapat menghapus bahan baku '{$mat['name']}' karena terdaftar dalam formula BOM aktif.");
        }

        Database::beginTransaction();
        try {
            Database::statement('DELETE FROM inventory_batches WHERE material_id = :id', ['id' => $id]);
            Database::statement('DELETE FROM stock_movements WHERE material_id = :id', ['id' => $id]);
            Database::statement('DELETE FROM materials WHERE id = :id', ['id' => $id]);

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'DELETE_MATERIAL',
                'module' => 'R&D / Master',
                'description' => "Menghapus master bahan baku: {$mat['name']} ({$mat['code']}).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function deleteProduct(int $id, int $userId): void
    {
        $p = Database::selectOne('SELECT name, code FROM products WHERE id = :id', ['id' => $id]);
        if (! $p) {
            throw new \RuntimeException('Produk jadi tidak ditemukan.');
        }

        Database::beginTransaction();
        try {
            $boms = Database::select('SELECT id FROM boms WHERE product_id = :id', ['id' => $id]);
            foreach ($boms as $b) {
                Database::statement('DELETE FROM bom_items WHERE bom_id = :bom_id', ['bom_id' => $b['id']]);
            }
            Database::statement('DELETE FROM boms WHERE product_id = :id', ['id' => $id]);
            Database::statement('DELETE FROM products WHERE id = :id', ['id' => $id]);

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'DELETE_PRODUCT',
                'module' => 'R&D / Master',
                'description' => "Menghapus master produk jadi: {$p['name']} ({$p['code']}).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function deleteBom(int $id, int $userId): void
    {
        $b = Database::selectOne('SELECT b.version, p.name as product_name FROM boms b JOIN products p ON p.id = b.product_id WHERE b.id = :id', ['id' => $id]);
        if (! $b) {
            throw new \RuntimeException('Formula BOM tidak ditemukan.');
        }

        Database::beginTransaction();
        try {
            Database::statement('DELETE FROM bom_items WHERE bom_id = :id', ['id' => $id]);
            Database::statement('DELETE FROM boms WHERE id = :id', ['id' => $id]);

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'DELETE_BOM',
                'module' => 'R&D / Master',
                'description' => "Menghapus formula BOM {$b['version']} untuk produk {$b['product_name']}.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function deleteSupplier(int $id, int $userId): void
    {
        $s = Database::selectOne('SELECT name, code FROM suppliers WHERE id = :id', ['id' => $id]);
        if (! $s) {
            throw new \RuntimeException('Supplier tidak ditemukan.');
        }

        Database::beginTransaction();
        try {
            Database::statement('UPDATE materials SET preferred_supplier_id = NULL WHERE preferred_supplier_id = :id', ['id' => $id]);
            Database::statement('DELETE FROM suppliers WHERE id = :id', ['id' => $id]);

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'DELETE_SUPPLIER',
                'module' => 'PPIC / Master',
                'description' => "Menghapus supplier rekanan: {$s['name']} ({$s['code']}).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function aiFormulationAdvisor(?int $productId = null): array
    {
        $products = Database::select('SELECT id, code, name, category, standard_batch_size, unit FROM products ORDER BY id ASC');
        if (empty($products)) {
            return [
                'products' => [],
                'selected_product_id' => 0,
                'product' => ['id' => 0, 'name' => 'Belum Ada Produk Jadi', 'code' => '-', 'standard_batch_size' => 0, 'unit' => 'Kg'],
                'bom' => null,
                'has_active_bom' => false,
                'standard_items' => [],
                'standard_total_cost' => 0.0,
                'depleted_items' => [],
                'has_shortage' => false,
                'ai_analysis' => [
                    'narrative' => 'Belum ada master produk jadi terdaftar. Silakan tambahkan Produk Jadi (Finish Good) terlebih dahulu.',
                    'source' => 'Rekomendasi formula tersimpan',
                    'options' => [],
                ],
            ];
        }

        if (! $productId || $productId <= 0) {
            $productId = (int) $products[0]['id'];
        }

        $recommendationData = BomRecommendationService::recommendForProduct($productId);

        return array_merge([
            'products' => $products,
            'selected_product_id' => $productId,
        ], $recommendationData);
    }

    public static function applyAiFormulation(array $data, int $userId): int
    {
        Database::beginTransaction();
        try {
            $productId = (int) ($data['product_id'] ?? 0);
            $sourceBomId = (int) ($data['source_bom_id'] ?? 0);
            $product = Database::selectOne('SELECT id, name, code FROM products WHERE id = :id', ['id' => $productId]);
            $sourceBom = Database::selectOne(
                'SELECT * FROM boms WHERE id = :id AND product_id = :product_id',
                ['id' => $sourceBomId, 'product_id' => $productId]
            );
            if (! $product || ! $sourceBom) {
                throw new \InvalidArgumentException('Formula alternatif tersimpan tidak valid untuk produk ini.');
            }

            $sourceItems = Database::select('SELECT * FROM bom_items WHERE bom_id = :bom_id', ['bom_id' => $sourceBomId]);
            if (empty($sourceItems)) {
                throw new \RuntimeException('Formula alternatif tidak memiliki komposisi bahan baku.');
            }

            Database::update('boms', ['is_active' => 0], 'product_id = :product_id', ['product_id' => $productId]);
            Database::update('boms', ['is_active' => 1], 'id = :id', ['id' => $sourceBomId]);
            Database::update('boms', [
                'updated_by_name' => $_SESSION['user_name'] ?? 'R&D Specialist',
                'updated_at' => date('Y-m-d H:i:s'),
                'change_note' => 'Formula alternatif tersimpan diaktifkan kembali.',
            ], 'id = :id', ['id' => $sourceBomId]);

            $prodName = $product['name'];
            $version = (string) $sourceBom['version'];

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'ACTIVATE_SAVED_BOM',
                'module' => 'R&D / BOM',
                'description' => "R&D mengaktifkan kembali salinan formula BOM tersimpan {$version} untuk {$prodName}.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();

            $userName = $_SESSION['user_name'] ?? 'R&D Specialist';
            NotificationService::record(
                'RD',
                'BOM_AI_APPROVED',
                "Formula BOM Diaktifkan: {$version}",
                "Tim R&D ({$userName}) mengaktifkan formula BOM tersimpan {$version} untuk {$prodName}. Pastikan validasi R&D/QC telah dilakukan sebelum produksi.",
                '/master/boms',
                $userId,
                $userName,
                true,
                'PPIC'
            );

            return $sourceBomId;
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }
}
