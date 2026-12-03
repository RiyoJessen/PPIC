<?php

declare(strict_types=1);

namespace App\Database;

use App\Services\FormulaFamilyCatalogService;
use RuntimeException;
use Throwable;

class FormulaWorkbookDemoSeeder
{
    private const MATERIAL_CODE_PREFIX = 'SIM-RM-FORMULA-%';
    private const PRODUCT_CODE_PREFIX = 'SIM-FORMULA-%';

    public static function seed(): array
    {
        $existingProducts = Database::select(
            'SELECT code, data_source FROM products WHERE code LIKE :prefix',
            ['prefix' => self::PRODUCT_CODE_PREFIX]
        );
        if ($existingProducts !== []) {
            foreach ($existingProducts as $product) {
                if (($product['data_source'] ?? '') !== 'SIMULATED') {
                    throw new RuntimeException(
                        'Kode produk SIM-FORMULA-* sudah digunakan oleh data non-simulasi.'
                    );
                }
            }


            return self::getExistingSummary();
        }

        $families = FormulaFamilyCatalogService::getFamilies();
        if ($families === []) {
            throw new RuntimeException('Katalog formula kategori tidak berisi data.');
        }

        Database::beginTransaction();
        try {
            $formulaIdsByCode = [];
            foreach (Database::select('SELECT id, formula_code FROM formula_catalog') as $formula) {
                $formulaIdsByCode[strtolower(trim((string) $formula['formula_code']))] = (int) $formula['id'];
            }

            $formulaItemsByKey = [];
            foreach (Database::select('SELECT id, formula_id, material_code FROM formula_catalog_items') as $item) {
                $key = (int) $item['formula_id'].'|'.self::normalizeKey((string) $item['material_code']);
                $formulaItemsByKey[$key] = (int) $item['id'];
            }

            $materialIdsByName = [];
            $materialCount = 0;
            $productCount = 0;
            $bomCount = 0;
            $bomItemCount = 0;

            foreach ($families as $family) {
                $familyCode = strtoupper((string) preg_replace('/[^a-z0-9]+/i', '', $family['id']));
                foreach ($family['groups'] as $groupIndex => $group) {
                    $productCode = \sprintf('SIM-FORMULA-%s-%03d', $familyCode, $groupIndex + 1);
                    $productName = 'SIMULASI - '.$family['name'].' - '.$group['name'];
                    $productId = Database::insert('products', [
                        'code' => $productCode,
                        'name' => $productName,
                        'category' => 'Data Simulasi',
                        'unit' => 'Kg',
                        'standard_batch_size' => 1000,
                        'description' => 'DATA SIMULASI: Dibuat dari katalog formula workbook. Bukan data SAP dan tidak untuk produksi aktual.',
                        'is_active' => 1,
                        'data_source' => 'SIMULATED',
                        'min_stock' => 0,
                    ]);
                    $productCount++;

                    Database::insert('product_formula_families', [
                        'product_id' => $productId,
                        'family_id' => $family['id'],
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                    Database::insert('product_stock_balances', [
                        'product_id' => $productId,
                        'current_qty' => 0,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);

                    $activeVariantIndex = self::selectActiveVariantIndex($group['variants']);
                    foreach ($group['variants'] as $variantIndex => $variant) {
                        $formulaCode = strtolower(trim((string) ($variant['formula_code'] ?? '')));
                        $sourceFormulaId = $formulaIdsByCode[$formulaCode] ?? null;
                        $totalFraction = (float) ($variant['total_fraction'] ?? 0);
                        $isActive = $variantIndex === $activeVariantIndex;
                        $bomNotes = \sprintf(
                            'DATA SIMULASI: %s | grup %s | varian %s | sumber %s, sheet %s, baris %s | total komposisi %.4f. Tidak disetujui untuk produksi aktual.',
                            $family['name'],
                            $group['name'],
                            $variant['label'],
                            $variant['source_file'] ?: $family['source_file'],
                            $variant['source_sheet'] ?: '-',
                            $variant['source_row'] ?? '-',
                            $totalFraction
                        );

                        $bomId = Database::insert('boms', [
                            'product_id' => $productId,
                            'version' => \sprintf('SIM-%03d', $variantIndex + 1),
                            'batch_size' => 1000,
                            'unit' => 'Kg',
                            'yield_pct' => 100,
                            'scrap_pct' => 0,
                            'is_active' => $isActive ? 1 : 0,
                            'source_formula_id' => $sourceFormulaId,
                            'evaluation_status' => 'needs_review',
                            'formula_source' => 'workbook_demo',
                            'rd_evaluation_notes' => 'DATA SIMULASI: versi BOM untuk demonstrasi; verifikasi sebelum penggunaan operasional.',
                            'notes' => $bomNotes,
                        ]);
                        $bomCount++;

                        foreach ($variant['items'] as $formulaItem) {
                            $sourceMaterialName = trim((string) ($formulaItem['name'] ?? ''));
                            $fraction = (float) ($formulaItem['fraction'] ?? 0);
                            $quantity = round($fraction * 1000, 2);
                            if ($sourceMaterialName === '' || $fraction <= 0 || $quantity <= 0) {
                                continue;
                            }

                            $materialKey = self::normalizeKey($sourceMaterialName);
                            if (! isset($materialIdsByName[$materialKey])) {
                                $materialCount++;
                                $materialIdsByName[$materialKey] = Database::insert('materials', [
                                    'code' => \sprintf('SIM-RM-FORMULA-%04d', $materialCount),
                                    'name' => 'SIMULASI - '.$sourceMaterialName,
                                    'unit' => 'Kg',
                                    'min_stock' => 0,
                                    'lead_time_days' => 0,
                                    'moq' => 0,
                                    'order_multiple' => 1,
                                    'unit_cost' => 0,
                                    'is_active' => 1,
                                    'storage_condition' => 'DATA SIMULASI: dari katalog formula; tidak memiliki stok aktual.',
                                ]);
                            }

                            $sourceItemKey = $sourceFormulaId !== null
                                ? $sourceFormulaId.'|'.$materialKey
                                : '';
                            Database::insert('bom_items', [
                                'bom_id' => $bomId,
                                'material_id' => $materialIdsByName[$materialKey],
                                'quantity_per_batch' => $quantity,
                                'unit' => 'Kg',
                                'notes' => 'DATA SIMULASI: nama bahan sumber '.$sourceMaterialName,
                                'source_formula_item_id' => $formulaItemsByKey[$sourceItemKey] ?? null,
                            ]);
                            $bomItemCount++;
                        }
                    }
                }
            }

            Database::commit();

            return [
                'created' => true,
                'products' => $productCount,
                'materials' => $materialCount,
                'boms' => $bomCount,
                'bom_items' => $bomItemCount,
            ];
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function seedMaterialHistory(): array
    {
        $materials = Database::select(
            'SELECT id, code, name, material_name, unit
             FROM materials
             WHERE code LIKE :prefix
             ORDER BY id ASC',
            ['prefix' => self::MATERIAL_CODE_PREFIX]
        );
        if ($materials === []) {
            throw new RuntimeException('Bahan simulasi belum tersedia. Buat data formula demo terlebih dahulu.');
        }

        $usages = Database::select(
            'SELECT m.id AS material_id, m.code AS material_code, m.name AS material_name,
                    p.code AS product_code, p.name AS product_name,
                    b.version, b.batch_size, bi.quantity_per_batch
             FROM materials m
             JOIN bom_items bi ON bi.material_id = m.id
             JOIN boms b ON b.id = bi.bom_id
             JOIN products p ON p.id = b.product_id
             WHERE m.code LIKE :material_prefix
               AND p.code LIKE :product_prefix
             ORDER BY m.id ASC, b.is_active DESC, b.id ASC, bi.id ASC',
            [
                'material_prefix' => self::MATERIAL_CODE_PREFIX,
                'product_prefix' => self::PRODUCT_CODE_PREFIX,
            ]
        );
        $usagesByMaterial = [];
        foreach ($usages as $usage) {
            $usagesByMaterial[(int) $usage['material_id']][] = $usage;
        }
        foreach ($materials as $material) {
            if (empty($usagesByMaterial[(int) $material['id']])) {
                throw new RuntimeException('Bahan simulasi tidak terhubung ke BOM: '.$material['code']);
            }
        }

        Database::beginTransaction();
        try {
            $existingSummary = self::getMaterialHistorySummary();
            if ($existingSummary['arrival_batches'] > 0 || $existingSummary['outgoing_transactions'] > 0) {
                if ($existingSummary['arrival_batches'] === \count($materials) * 2
                    && $existingSummary['outgoing_transactions'] === \count($materials) * 2
                    && $existingSummary['vendor_rows'] === \count($materials) * 2) {
                    Database::commit();

                    return $existingSummary + ['created' => false];
                }

                throw new RuntimeException('Riwayat bahan simulasi sudah terisi sebagian; seeder tidak akan menimpa data.');
            }

            $existingBatchCount = (int) (Database::selectOne(
                'SELECT COUNT(*) AS row_count
                 FROM inventory_batches b
                 JOIN materials m ON m.id = b.material_id
                 WHERE m.code LIKE :prefix',
                ['prefix' => self::MATERIAL_CODE_PREFIX]
            )['row_count'] ?? 0);
            $existingVendorCount = (int) (Database::selectOne(
                'SELECT COUNT(*) AS row_count
                 FROM material_suppliers ms
                 JOIN materials m ON m.id = ms.material_id
                 WHERE m.code LIKE :prefix',
                ['prefix' => self::MATERIAL_CODE_PREFIX]
            )['row_count'] ?? 0);
            if ($existingBatchCount > 0 || $existingVendorCount > 0) {
                throw new RuntimeException('Bahan simulasi sudah memiliki batch atau vendor; seeder tidak akan menimpa data.');
            }

            $supplierIds = self::ensureDemoSuppliers();
            $warehouse = Database::selectOne('SELECT id FROM warehouses ORDER BY id ASC LIMIT 1');
            if (! $warehouse) {
                throw new RuntimeException('Gudang belum tersedia untuk membuat batch simulasi.');
            }
            $warehouseId = (int) $warehouse['id'];
            $materialIndex = 0;

            foreach ($materials as $material) {
                $materialIndex++;
                $materialId = (int) $material['id'];
                $usageRows = $usagesByMaterial[$materialId];
                $firstUsage = $usageRows[0];
                $secondUsage = $usageRows[1] ?? $firstUsage;
                $firstIssueQty = self::simulatedUsageQuantity($firstUsage);
                $secondIssueQty = self::simulatedUsageQuantity($secondUsage);
                $minimumStock = 30.0;
                $endingStock = 50.0;
                $firstSupplierId = $supplierIds[($materialIndex - 1) % \count($supplierIds)];
                $secondSupplierId = $supplierIds[$materialIndex % \count($supplierIds)];
                $leadTime = 7 + (($materialIndex - 1) % 3) * 7;

                Database::update('materials', [
                    'preferred_supplier_id' => $firstSupplierId,
                    'warehouse_id' => $warehouseId,
                    'lead_time_days' => $leadTime,
                    'min_stock' => $minimumStock,
                ], 'id = :id', ['id' => $materialId]);

                $sourceMaterialName = trim((string) ($material['material_name'] ?? ''));
                if ($sourceMaterialName === '') {
                    $sourceMaterialName = preg_replace('/^SIMULASI\\s*-\\s*/i', '', (string) $material['name']);
                }
                foreach ([$firstSupplierId, $secondSupplierId] as $supplierId) {
                    $supplier = Database::selectOne('SELECT name FROM suppliers WHERE id = :id', ['id' => $supplierId]);
                    $supplierLeadTime = (int) (Database::selectOne(
                        'SELECT lead_time_days FROM suppliers WHERE id = :id',
                        ['id' => $supplierId]
                    )['lead_time_days'] ?? $leadTime);
                    Database::insert('material_suppliers', [
                        'material_id' => $materialId,
                        'supplier_id' => $supplierId,
                        'material_specification' => 'DATA SIMULASI: '.$sourceMaterialName.' dari '.$supplier['name'],
                        'lead_time_days' => $supplierLeadTime,
                    ]);
                }
                $firstSupplier = Database::selectOne(
                    'SELECT name FROM suppliers WHERE id = :id',
                    ['id' => $firstSupplierId]
                );

                $firstBatchNumber = \sprintf('SIM-LOT-FORMULA-%04d-01', $materialIndex);
                $secondBatchNumber = \sprintf('SIM-LOT-FORMULA-%04d-02', $materialIndex);
                $firstReceiptQty = $firstIssueQty;
                $secondReceiptQty = $secondIssueQty + $endingStock;
                $firstBatchId = Database::insert('inventory_batches', [
                    'material_id' => $materialId,
                    'warehouse_id' => $warehouseId,
                    'batch_number' => $firstBatchNumber,
                    'coa_number' => \sprintf('SIM-COA-FORMULA-%04d-01', $materialIndex),
                    'expired_date' => '2027-06-30',
                    'initial_qty' => $firstReceiptQty,
                    'current_qty' => 0,
                    'allocated_qty' => 0,
                    'status' => 'depleted',
                    'received_date' => '2026-11-03',
                ]);
                $secondBatchId = Database::insert('inventory_batches', [
                    'material_id' => $materialId,
                    'warehouse_id' => $warehouseId,
                    'batch_number' => $secondBatchNumber,
                    'coa_number' => \sprintf('SIM-COA-FORMULA-%04d-02', $materialIndex),
                    'expired_date' => '2027-09-30',
                    'initial_qty' => $secondReceiptQty,
                    'current_qty' => $endingStock,
                    'allocated_qty' => 0,
                    'status' => 'active',
                    'received_date' => '2026-11-19',
                ]);

                self::insertSimulatedMovement(
                    $materialId,
                    $warehouseId,
                    $firstBatchId,
                    'in_purchase',
                    'SIMULATION_PURCHASE',
                    \sprintf('SIM-REC-FORMULA-%04d-01', $materialIndex),
                    $firstReceiptQty,
                    0,
                    $firstReceiptQty,
                    '2026-11-03 09:00:00',
                    'DATA SIMULASI: penerimaan batch demo dari '.$firstSupplier['name'].'.'
                );
                self::insertSimulatedMovement(
                    $materialId,
                    $warehouseId,
                    $firstBatchId,
                    'out_production',
                    'SIMULATION_PRODUCTION',
                    \sprintf('SIM-ISS-FORMULA-%04d-01', $materialIndex),
                    $firstIssueQty,
                    $firstIssueQty,
                    0,
                    '2026-11-12 10:30:00',
                    self::productionNote($firstUsage)
                );
                self::insertSimulatedMovement(
                    $materialId,
                    $warehouseId,
                    $secondBatchId,
                    'in_purchase',
                    'SIMULATION_PURCHASE',
                    \sprintf('SIM-REC-FORMULA-%04d-02', $materialIndex),
                    $secondReceiptQty,
                    0,
                    $secondReceiptQty,
                    '2026-11-19 14:00:00',
                    'DATA SIMULASI: penerimaan batch demo dari vendor simulasi.'
                );
                self::insertSimulatedMovement(
                    $materialId,
                    $warehouseId,
                    $secondBatchId,
                    'out_production',
                    'SIMULATION_PRODUCTION',
                    \sprintf('SIM-ISS-FORMULA-%04d-02', $materialIndex),
                    $secondIssueQty,
                    $secondReceiptQty,
                    $endingStock,
                    '2026-11-26 15:15:00',
                    self::productionNote($secondUsage)
                );
            }

            Database::commit();

            return self::getMaterialHistorySummary() + ['created' => true];
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function seedProductHistory(): array
    {
        $products = Database::select(
            "SELECT id, code, name, unit FROM products
             WHERE code LIKE :prefix AND data_source = 'SIMULATED'
             ORDER BY id ASC",
            ['prefix' => self::PRODUCT_CODE_PREFIX]
        );
        if ($products === []) {
            throw new RuntimeException('Finish Good simulasi belum tersedia. Buat data formula demo terlebih dahulu.');
        }

        $existingSummary = self::getProductHistorySummary();
        if ($existingSummary['production_records'] > 0 || $existingSummary['stock_transactions'] > 0) {
            if ($existingSummary['production_records'] === \count($products) * 2
                && $existingSummary['stock_transactions'] === \count($products) * 4
                && $existingSummary['products_with_balances'] === \count($products)) {
                return $existingSummary + ['created' => false];
            }

            throw new RuntimeException('Riwayat Finish Good simulasi sudah terisi sebagian; seeder tidak akan menimpa data.');
        }

        $boms = Database::select(
            'SELECT b.id, b.product_id, b.version, b.is_active
             FROM boms b
             JOIN products p ON p.id = b.product_id
             WHERE p.code LIKE :prefix
             ORDER BY b.product_id ASC, b.is_active DESC, b.id DESC',
            ['prefix' => self::PRODUCT_CODE_PREFIX]
        );
        $bomByProduct = [];
        foreach ($boms as $bom) {
            $productId = (int) $bom['product_id'];
            if (! isset($bomByProduct[$productId])) {
                $bomByProduct[$productId] = $bom;
            }
        }
        foreach ($products as $product) {
            if (! isset($bomByProduct[(int) $product['id']])) {
                throw new RuntimeException('Finish Good simulasi belum memiliki versi BOM: '.$product['code']);
            }
        }

        Database::beginTransaction();
        try {
            foreach ($products as $index => $product) {
                $productId = (int) $product['id'];
                $bom = $bomByProduct[$productId];
                $productionNumbers = [
                    \sprintf('SIM-PROD-FG-%03d-01', $index + 1),
                    \sprintf('SIM-PROD-FG-%03d-02', $index + 1),
                ];
                $productionDates = ['2026-11-25 08:00:00', '2026-11-28 14:30:00'];
                $productionQuantities = [500.0, 500.0];
                $isBomActive = (int) $bom['is_active'] === 1;
                $productionNote = $isBomActive
                    ? 'DATA SIMULASI: contoh produksi untuk demonstrasi halaman Finish Good; bukan catatan produksi aktual.'
                    : 'DATA SIMULASI: contoh visual saja; formula belum aktif dan tidak menandakan produksi aktual.';
                $productionHistoryIds = [];

                foreach ($productionNumbers as $productionIndex => $productionNumber) {
                    $productionHistoryIds[] = Database::insert('product_production_histories', [
                        'product_id' => $productId,
                        'bom_id' => (int) $bom['id'],
                        'production_number' => $productionNumber,
                        'produced_at' => $productionDates[$productionIndex],
                        'quantity' => $productionQuantities[$productionIndex],
                        'unit' => $product['unit'],
                        'notes' => $productionNote,
                        'data_source' => 'SIMULATED',
                    ]);
                }

                $stockMovements = [
                    [
                        'production_history_id' => $productionHistoryIds[0],
                        'movement_type' => 'in_production',
                        'reference_number' => $productionNumbers[0],
                        'quantity' => 500.0,
                        'before_stock' => 0.0,
                        'after_stock' => 500.0,
                        'movement_at' => '2026-11-25 08:30:00',
                        'notes' => 'DATA SIMULASI: hasil produksi demo; bukan transaksi aktual.',
                    ],
                    [
                        'production_history_id' => null,
                        'movement_type' => 'out_sales',
                        'reference_number' => \sprintf('SIM-DEL-FG-%03d-01', $index + 1),
                        'quantity' => 100.0,
                        'before_stock' => 500.0,
                        'after_stock' => 400.0,
                        'movement_at' => '2026-11-26 13:15:00',
                        'notes' => 'DATA SIMULASI: contoh pengiriman; bukan transaksi aktual.',
                    ],
                    [
                        'production_history_id' => $productionHistoryIds[1],
                        'movement_type' => 'in_production',
                        'reference_number' => $productionNumbers[1],
                        'quantity' => 500.0,
                        'before_stock' => 400.0,
                        'after_stock' => 900.0,
                        'movement_at' => '2026-11-28 15:00:00',
                        'notes' => 'DATA SIMULASI: hasil produksi demo; bukan transaksi aktual.',
                    ],
                    [
                        'production_history_id' => null,
                        'movement_type' => 'out_sales',
                        'reference_number' => \sprintf('SIM-DEL-FG-%03d-02', $index + 1),
                        'quantity' => 150.0,
                        'before_stock' => 900.0,
                        'after_stock' => 750.0,
                        'movement_at' => '2026-11-29 09:00:00',
                        'notes' => 'DATA SIMULASI: contoh pengiriman; bukan transaksi aktual.',
                    ],
                ];

                foreach ($stockMovements as $movement) {
                    Database::insert('product_stock_movements', [
                        'product_id' => $productId,
                        'production_history_id' => $movement['production_history_id'],
                        'movement_type' => $movement['movement_type'],
                        'reference_number' => $movement['reference_number'],
                        'quantity' => $movement['quantity'],
                        'unit' => $product['unit'],
                        'before_stock' => $movement['before_stock'],
                        'after_stock' => $movement['after_stock'],
                        'notes' => $movement['notes'],
                        'data_source' => 'SIMULATED',
                        'movement_at' => $movement['movement_at'],
                    ]);
                }

                Database::update('product_stock_balances', [
                    'current_qty' => 750,
                    'updated_at' => '2026-11-29 09:00:00',
                ], 'product_id = :product_id', ['product_id' => $productId]);
            }

            Database::commit();

            return self::getProductHistorySummary() + ['created' => true];
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    private static function selectActiveVariantIndex(array $variants): ?int
    {
        $preferredStatuses = ['existing', 'catalog', 'alternative'];
        foreach ($preferredStatuses as $preferredStatus) {
            foreach ($variants as $index => $variant) {
                if (($variant['status'] ?? '') !== $preferredStatus) {
                    continue;
                }

                $hasItems = false;
                foreach ($variant['items'] as $item) {
                    if (trim((string) ($item['name'] ?? '')) !== '' && (float) ($item['fraction'] ?? 0) > 0) {
                        $hasItems = true;
                        break;
                    }
                }

                if ($hasItems && abs((float) ($variant['total_fraction'] ?? 0) - 1.0) <= 0.005) {
                    return $index;
                }
            }
        }

        return null;
    }

    private static function getExistingSummary(): array
    {
        $counts = Database::selectOne("
            SELECT
                (SELECT COUNT(*) FROM products WHERE code LIKE 'SIM-FORMULA-%' AND data_source = 'SIMULATED') AS products,
                (SELECT COUNT(*) FROM materials WHERE code LIKE 'SIM-RM-FORMULA-%') AS materials,
                (SELECT COUNT(*) FROM boms b JOIN products p ON p.id = b.product_id
                 WHERE p.code LIKE 'SIM-FORMULA-%' AND p.data_source = 'SIMULATED') AS boms,
                (SELECT COUNT(*) FROM bom_items bi JOIN boms b ON b.id = bi.bom_id
                 JOIN products p ON p.id = b.product_id
                 WHERE p.code LIKE 'SIM-FORMULA-%' AND p.data_source = 'SIMULATED') AS bom_items
        ");

        return [
            'created' => false,
            'products' => (int) ($counts['products'] ?? 0),
            'materials' => (int) ($counts['materials'] ?? 0),
            'boms' => (int) ($counts['boms'] ?? 0),
            'bom_items' => (int) ($counts['bom_items'] ?? 0),
        ];
    }

    private static function ensureDemoSuppliers(): array
    {
        $supplierIds = [];
        foreach ([
            ['SIM-VENDOR-FORMULA-001', 'SIMULASI - Vendor Bahan Kimia A', 7],
            ['SIM-VENDOR-FORMULA-002', 'SIMULASI - Vendor Bahan Kimia B', 14],
            ['SIM-VENDOR-FORMULA-003', 'SIMULASI - Vendor Bahan Kimia C', 21],
        ] as [$code, $name, $leadTime]) {
            $existing = Database::selectOne(
                'SELECT id, name FROM suppliers WHERE code = :code',
                ['code' => $code]
            );
            if ($existing) {
                if (($existing['name'] ?? '') !== $name) {
                    throw new RuntimeException('Kode vendor simulasi sudah digunakan: '.$code);
                }
                $supplierIds[] = (int) $existing['id'];
                continue;
            }

            $supplierIds[] = Database::insert('suppliers', [
                'code' => $code,
                'name' => $name,
                'contact_person' => 'Kontak data simulasi',
                'phone' => '0000000000',
                'email' => strtolower($code).'@example.invalid',
                'address' => 'Alamat vendor simulasi, bukan alamat aktual.',
                'lead_time_days' => $leadTime,
                'rating' => 4.5,
            ]);
        }

        return $supplierIds;
    }

    private static function simulatedUsageQuantity(array $usage): float
    {
        $batchSize = max(1.0, (float) ($usage['batch_size'] ?? 1000));
        $demoProductionQuantity = 200.0;
        $quantity = round((float) $usage['quantity_per_batch'] * ($demoProductionQuantity / $batchSize), 2);

        return max(0.01, $quantity);
    }

    private static function productionNote(array $usage): string
    {
        return \sprintf(
            'DATA SIMULASI: pemakaian untuk contoh batch 200 produk %s (%s), BOM %s; bukan transaksi produksi aktual.',
            $usage['product_name'],
            $usage['product_code'],
            $usage['version']
        );
    }

    private static function insertSimulatedMovement(
        int $materialId,
        int $warehouseId,
        int $batchId,
        string $movementType,
        string $referenceType,
        string $referenceNumber,
        float $quantity,
        float $beforeStock,
        float $afterStock,
        string $createdAt,
        string $notes
    ): void {
        Database::insert('stock_movements', [
            'material_id' => $materialId,
            'warehouse_id' => $warehouseId,
            'batch_id' => $batchId,
            'movement_type' => $movementType,
            'reference_type' => $referenceType,
            'reference_number' => $referenceNumber,
            'quantity' => $quantity,
            'unit' => 'Kg',
            'before_stock' => $beforeStock,
            'after_stock' => $afterStock,
            'notes' => $notes,
            'user_id' => null,
            'created_at' => $createdAt,
        ]);
    }

    private static function getMaterialHistorySummary(): array
    {
        $counts = Database::selectOne("
            SELECT
                (SELECT COUNT(*) FROM materials WHERE code LIKE 'SIM-RM-FORMULA-%') AS materials,
                (SELECT COUNT(*) FROM material_suppliers ms JOIN materials m ON m.id = ms.material_id
                 WHERE m.code LIKE 'SIM-RM-FORMULA-%') AS vendor_rows,
                (SELECT COUNT(*) FROM inventory_batches b JOIN materials m ON m.id = b.material_id
                 WHERE m.code LIKE 'SIM-RM-FORMULA-%') AS arrival_batches,
                (SELECT COUNT(*) FROM stock_movements sm JOIN materials m ON m.id = sm.material_id
                 WHERE m.code LIKE 'SIM-RM-FORMULA-%' AND sm.movement_type IN ('out_production','out_transfer','out_adjustment')
                   AND sm.reference_type = 'SIMULATION_PRODUCTION') AS outgoing_transactions,
                (SELECT COALESCE(SUM(b.current_qty), 0) FROM inventory_batches b JOIN materials m ON m.id = b.material_id
                 WHERE m.code LIKE 'SIM-RM-FORMULA-%' AND b.status = 'active') AS available_stock
        ");

        return [
            'materials' => (int) ($counts['materials'] ?? 0),
            'vendor_rows' => (int) ($counts['vendor_rows'] ?? 0),
            'arrival_batches' => (int) ($counts['arrival_batches'] ?? 0),
            'outgoing_transactions' => (int) ($counts['outgoing_transactions'] ?? 0),
            'available_stock' => (float) ($counts['available_stock'] ?? 0),
        ];
    }

    private static function getProductHistorySummary(): array
    {
        $counts = Database::selectOne("
            SELECT
                (SELECT COUNT(*) FROM products
                 WHERE code LIKE 'SIM-FORMULA-%' AND data_source = 'SIMULATED') AS products,
                (SELECT COUNT(*) FROM product_production_histories ph
                 JOIN products p ON p.id = ph.product_id
                 WHERE p.code LIKE 'SIM-FORMULA-%' AND p.data_source = 'SIMULATED'
                   AND ph.data_source = 'SIMULATED') AS production_records,
                (SELECT COUNT(*) FROM product_stock_movements sm
                 JOIN products p ON p.id = sm.product_id
                 WHERE p.code LIKE 'SIM-FORMULA-%' AND p.data_source = 'SIMULATED'
                   AND sm.data_source = 'SIMULATED') AS stock_transactions,
                (SELECT COUNT(*) FROM product_stock_balances psb
                 JOIN products p ON p.id = psb.product_id
                 WHERE p.code LIKE 'SIM-FORMULA-%' AND p.data_source = 'SIMULATED'
                   AND psb.current_qty > 0) AS products_with_balances,
                (SELECT COALESCE(SUM(psb.current_qty), 0) FROM product_stock_balances psb
                 JOIN products p ON p.id = psb.product_id
                 WHERE p.code LIKE 'SIM-FORMULA-%' AND p.data_source = 'SIMULATED') AS total_stock
        ");

        return [
            'products' => (int) ($counts['products'] ?? 0),
            'production_records' => (int) ($counts['production_records'] ?? 0),
            'stock_transactions' => (int) ($counts['stock_transactions'] ?? 0),
            'products_with_balances' => (int) ($counts['products_with_balances'] ?? 0),
            'total_stock' => (float) ($counts['total_stock'] ?? 0),
        ];
    }

    private static function normalizeKey(string $value): string
    {
        return strtolower(trim($value));
    }
}
