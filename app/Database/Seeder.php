<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\AppConfig;

class Seeder
{
    public static function run(): void
    {
        self::ensureBaseSystemReferences();
        self::seedFinishGoodDemoData();
    }

    public static function seedFinishGoodDemoData(): void
    {
        $existingProduct = Database::selectOne(
            'SELECT id, data_source FROM products WHERE code = :code',
            ['code' => 'SIM-FG-001']
        );
        if ($existingProduct) {
            if (($existingProduct['data_source'] ?? '') !== 'SIMULATED') {
                throw new \RuntimeException('Kode produk demo SIM-FG-001 sudah digunakan oleh data non-simulasi.');
            }

            return;
        }

        Database::beginTransaction();
        try {
            $materialIds = [];
            foreach ([
                ['SIM-RM-PAC', 'Simulasi - Larutan Polialuminium Klorida', '260'],
                ['SIM-RM-WATER', 'Simulasi - Air Demineralisasi', '240'],
                ['SIM-RM-NAOH', 'Simulasi - Larutan Natrium Hidroksida', '10'],
            ] as [$code, $name, $minimumStock]) {
                $materialIds[$code] = Database::insert('materials', [
                    'code' => $code,
                    'name' => $name,
                    'unit' => 'Kg',
                    'min_stock' => (float) $minimumStock,
                    'is_active' => 1,
                    'storage_condition' => 'Data simulasi untuk demonstrasi halaman Finish Good',
                ]);
            }

            $productId = Database::insert('products', [
                'code' => 'SIM-FG-001',
                'name' => 'Simulasi - Koagulan Cair DKJ-01',
                'category' => 'Data Simulasi',
                'unit' => 'Kg',
                'standard_batch_size' => 500,
                'description' => 'DATA SIMULASI: produk demonstrasi terpisah dari data aktual perusahaan.',
                'is_active' => 1,
                'data_source' => 'SIMULATED',
            ]);

            $bomIds = [];
            foreach ([
                ['v1.0', 0, 'SIM-FG-001 v1.0', [
                    ['SIM-RM-PAC', 250],
                    ['SIM-RM-WATER', 240],
                    ['SIM-RM-NAOH', 10],
                ]],
                ['v2.0', 1, 'SIM-FG-001 v2.0', [
                    ['SIM-RM-PAC', 260],
                    ['SIM-RM-WATER', 230],
                    ['SIM-RM-NAOH', 10],
                ]],
            ] as [$version, $isActive, $notes, $items]) {
                $bomId = Database::insert('boms', [
                    'product_id' => $productId,
                    'version' => $version,
                    'batch_size' => 500,
                    'unit' => 'Kg',
                    'is_active' => $isActive,
                    'notes' => "DATA SIMULASI: komposisi contoh {$version}.",
                ]);
                $bomIds[$version] = $bomId;

                foreach ($items as [$materialCode, $quantity]) {
                    Database::insert('bom_items', [
                        'bom_id' => $bomId,
                        'material_id' => $materialIds[$materialCode],
                        'quantity_per_batch' => $quantity,
                        'unit' => 'Kg',
                        'notes' => null,
                    ]);
                }
            }

            $productionIds = [];
            foreach ([
                ['SIM-PROD-001', $bomIds['v1.0'], '2026-11-25 08:00:00', 500],
                ['SIM-PROD-002', $bomIds['v2.0'], '2026-11-28 14:30:00', 500],
            ] as [$productionNumber, $bomId, $producedAt, $quantity]) {
                $productionIds[$productionNumber] = Database::insert('product_production_histories', [
                    'product_id' => $productId,
                    'bom_id' => $bomId,
                    'production_number' => $productionNumber,
                    'produced_at' => $producedAt,
                    'quantity' => $quantity,
                    'unit' => 'Kg',
                    'notes' => 'DATA SIMULASI: produksi satu batch sesuai versi BOM yang tercatat.',
                    'data_source' => 'SIMULATED',
                ]);
            }

            foreach ([
                ['in_production', 'SIM-PROD-001', $productionIds['SIM-PROD-001'], 500, 0, 500, '2026-11-25 08:30:00', 'Hasil produksi simulasi batch pertama.'],
                ['out_sales', 'SIM-DEL-001', null, 100, 500, 400, '2026-11-26 13:15:00', 'Pengiriman simulasi kepada pelanggan.'],
                ['in_production', 'SIM-PROD-002', $productionIds['SIM-PROD-002'], 500, 400, 900, '2026-11-28 15:00:00', 'Hasil produksi simulasi batch kedua.'],
                ['out_sales', 'SIM-DEL-002', null, 50, 900, 850, '2026-11-29 09:00:00', 'Pengiriman simulasi kepada pelanggan.'],
            ] as [$movementType, $referenceNumber, $productionId, $quantity, $beforeStock, $afterStock, $movementAt, $notes]) {
                Database::insert('product_stock_movements', [
                    'product_id' => $productId,
                    'production_history_id' => $productionId,
                    'movement_type' => $movementType,
                    'reference_number' => $referenceNumber,
                    'quantity' => $quantity,
                    'unit' => 'Kg',
                    'before_stock' => $beforeStock,
                    'after_stock' => $afterStock,
                    'notes' => "DATA SIMULASI: {$notes}",
                    'data_source' => 'SIMULATED',
                    'movement_at' => $movementAt,
                ]);
            }

            Database::insert('product_stock_balances', [
                'product_id' => $productId,
                'current_qty' => 850,
                'updated_at' => '2026-11-29 09:00:00',
            ]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Memastikan referensi struktural dasar (akun role, kategori umum & lokasi penyimpanan default)
     * tersedia agar foreign key database berjalan normal saat input data aktual.
     */
    public static function ensureBaseSystemReferences(): void
    {
        $userCount = (int) (Database::selectOne('SELECT COUNT(*) as c FROM users')['c'] ?? 0);
        if ($userCount === 0) {
            $users = [
                ['id' => 1, 'name' => 'Administrator', 'email' => 'admin@duniakimia.co.id', 'role' => 'Administrator'],
                ['id' => 2, 'name' => 'PPIC Officer', 'email' => 'ppic@duniakimia.co.id', 'role' => 'PPIC'],
                ['id' => 3, 'name' => 'Warehouse Officer', 'email' => 'warehouse@duniakimia.co.id', 'role' => 'Warehouse'],
                ['id' => 5, 'name' => 'Manager Operasional', 'email' => 'manager@duniakimia.co.id', 'role' => 'Manager/Approver'],
                ['id' => 6, 'name' => 'Management', 'email' => 'management@duniakimia.co.id', 'role' => 'Management'],
                ['id' => 7, 'name' => 'R&D Specialist', 'email' => 'rd@duniakimia.co.id', 'role' => 'RD'],
            ];
            foreach ($users as $u) {
                try {
                    Database::insert('users', $u);
                } catch (\Throwable) {
                }
            }
        }

        $catCount = (int) (Database::selectOne('SELECT COUNT(*) as c FROM categories')['c'] ?? 0);
        if ($catCount === 0) {
            Database::insert('categories', [
                'code' => 'UMUM',
                'name' => 'Bahan Baku Kimia',
                'description' => 'Kategori standar bahan baku',
            ]);
        }

        $whCount = (int) (Database::selectOne('SELECT COUNT(*) as c FROM warehouses')['c'] ?? 0);
        if ($whCount === 0) {
            Database::insert('warehouses', [
                'code' => 'GUD-01',
                'name' => 'Gudang Utama',
                'type' => 'raw_dry',
                'location' => 'Area Gudang Utama',
                'capacity_note' => 'Gudang Penyimpanan Material & Finish Good',
            ]);
        }
    }

    /**
     * Hapus seluruh data transaksi dan master hingga bersih (Clean Slate).
     */
    public static function wipeAllBusinessData(): void
    {
        $tables = [
            'audit_logs',
            'ai_forecast_logs',
            'material_price_histories',
            'email_notification_logs',
            'division_notifications',
            'sales_forecasts',
            'sales_histories',
            'product_stock_movements',
            'product_production_histories',
            'product_stock_balances',
            'stock_movements',
            'inventory_batches',
            'bom_items',
            'boms',
            'products',
            'materials',
            'suppliers',
            'warehouses',
            'categories',
        ];

        $isMysql = AppConfig::getDbDriver() === 'mysql';
        if ($isMysql) {
            Database::statement('SET FOREIGN_KEY_CHECKS = 0;');
        } else {
            Database::statement('PRAGMA foreign_keys = OFF;');
        }

        foreach ($tables as $table) {
            try {
                Database::statement("DELETE FROM {$table};");
                if ($isMysql) {
                    Database::statement("ALTER TABLE {$table} AUTO_INCREMENT = 1;");
                } else {
                    Database::statement("DELETE FROM sqlite_sequence WHERE name='{$table}';");
                }
            } catch (\Throwable) {
                try {
                    Database::statement("TRUNCATE TABLE {$table};");
                } catch (\Throwable) {
                }
            }
        }

        if ($isMysql) {
            Database::statement('SET FOREIGN_KEY_CHECKS = 1;');
        } else {
            Database::statement('PRAGMA foreign_keys = ON;');
        }

        self::ensureBaseSystemReferences();
    }
}
