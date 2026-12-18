<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\AppConfig;

class Migration
{
    public static function run(): void
    {
        $driver = AppConfig::getDbDriver();

        if ($driver === 'sqlite') {
            self::runSqlite();
        } else {
            self::runMysql();
        }
    }

    private static function runSqlite(): void
    {
        $schema = <<<'SQL'
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT UNIQUE NOT NULL,
            role TEXT NOT NULL DEFAULT 'PPIC',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            description TEXT
        );

        CREATE TABLE IF NOT EXISTS warehouses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            type TEXT NOT NULL,
            location TEXT,
            capacity_note TEXT
        );

        CREATE TABLE IF NOT EXISTS suppliers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            contact_person TEXT,
            phone TEXT,
            email TEXT,
            address TEXT,
            lead_time_days INTEGER DEFAULT 7,
            rating REAL DEFAULT 4.5
        );

        CREATE TABLE IF NOT EXISTS materials (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            material_name TEXT,
            minimum_stock_note TEXT,
            category_id INTEGER,
            unit TEXT NOT NULL,
            min_stock REAL DEFAULT 0,
            lead_time_days INTEGER DEFAULT 7,
            moq REAL DEFAULT 0,
            order_multiple REAL DEFAULT 1,
            unit_cost REAL DEFAULT 0,
            preferred_supplier_id INTEGER,
            warehouse_id INTEGER,
            storage_condition TEXT,
            is_active INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(id),
            FOREIGN KEY (preferred_supplier_id) REFERENCES suppliers(id),
            FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
        );

        CREATE TABLE IF NOT EXISTS material_suppliers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            material_id INTEGER NOT NULL,
            supplier_id INTEGER,
            material_specification TEXT,
            lead_time_days INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
            FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            category TEXT,
            unit TEXT NOT NULL,
            standard_batch_size REAL DEFAULT 1000,
            min_stock REAL NOT NULL DEFAULT 0,
            description TEXT,
            is_active INTEGER DEFAULT 1
        );

        CREATE TABLE IF NOT EXISTS product_stock_balances (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL UNIQUE,
            current_qty REAL NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS product_formula_families (
            product_id INTEGER PRIMARY KEY,
            family_id TEXT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS boms (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            version TEXT DEFAULT 'v1.0',
            batch_size REAL NOT NULL DEFAULT 1000,
            unit TEXT NOT NULL,
            yield_pct REAL DEFAULT 100,
            scrap_pct REAL DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            source_formula_id INTEGER,
            notes TEXT,
            created_by_name TEXT,
            updated_by_name TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            change_note TEXT,
            FOREIGN KEY (product_id) REFERENCES products(id)
        );

        CREATE TABLE IF NOT EXISTS formula_catalog_bom_sync_states (
            product_id INTEGER PRIMARY KEY,
            latest_formula_id INTEGER NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS bom_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bom_id INTEGER NOT NULL,
            material_id INTEGER NOT NULL,
            quantity_per_batch REAL NOT NULL,
            unit TEXT NOT NULL,
            notes TEXT,
            source_formula_item_id INTEGER,
            FOREIGN KEY (bom_id) REFERENCES boms(id) ON DELETE CASCADE,
            FOREIGN KEY (material_id) REFERENCES materials(id)
        );

        CREATE TABLE IF NOT EXISTS formula_catalog (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            formula_code TEXT NOT NULL UNIQUE,
            product_name TEXT NOT NULL,
            source TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS formula_catalog_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            formula_id INTEGER NOT NULL,
            material_code TEXT NOT NULL,
            fraction REAL NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (formula_id) REFERENCES formula_catalog(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS formula_products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            formula_id INTEGER NOT NULL,
            customer_name TEXT NOT NULL DEFAULT '',
            product_name TEXT NOT NULL,
            nomat TEXT NOT NULL DEFAULT '',
            FOREIGN KEY (formula_id) REFERENCES formula_catalog(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS inventory_batches (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            material_id INTEGER NOT NULL,
            warehouse_id INTEGER NOT NULL,
            batch_number TEXT NOT NULL,
            coa_number TEXT,
            expired_date DATE,
            initial_qty REAL NOT NULL,
            current_qty REAL NOT NULL,
            allocated_qty REAL DEFAULT 0,
            status TEXT DEFAULT 'active',
            received_date DATE,
            FOREIGN KEY (material_id) REFERENCES materials(id),
            FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
        );

        CREATE TABLE IF NOT EXISTS stock_movements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            material_id INTEGER NOT NULL,
            warehouse_id INTEGER NOT NULL,
            batch_id INTEGER,
            movement_type TEXT NOT NULL,
            reference_type TEXT,
            reference_number TEXT,
            quantity REAL NOT NULL,
            unit TEXT NOT NULL,
            before_stock REAL DEFAULT 0,
            after_stock REAL DEFAULT 0,
            notes TEXT,
            user_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (material_id) REFERENCES materials(id),
            FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
            FOREIGN KEY (batch_id) REFERENCES inventory_batches(id)
        );

        CREATE TABLE IF NOT EXISTS ai_forecast_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            material_id INTEGER NOT NULL,
            analysis_date DATE NOT NULL,
            current_stock REAL DEFAULT 0,
            safety_stock REAL DEFAULT 0,
            projected_demand_30d REAL DEFAULT 0,
            recommended_qty REAL DEFAULT 0,
            risk_level TEXT DEFAULT 'Aman',
            trend_direction TEXT DEFAULT 'stabil',
            ai_narrative TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (material_id) REFERENCES materials(id)
        );

        CREATE TABLE IF NOT EXISTS email_notification_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            recipients TEXT NOT NULL,
            subject TEXT NOT NULL,
            critical_items_count INTEGER NOT NULL DEFAULT 0,
            summary_html TEXT,
            status TEXT NOT NULL DEFAULT 'sent',
            error_message TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            action TEXT NOT NULL,
            module TEXT NOT NULL,
            description TEXT,
            ip_address TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS division_notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            division_source TEXT NOT NULL,
            type TEXT NOT NULL,
            title TEXT NOT NULL,
            message TEXT NOT NULL,
            link TEXT DEFAULT '/',
            user_id INTEGER,
            user_name TEXT,
            target_division TEXT DEFAULT 'ALL',
            is_read INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS material_price_histories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            material_id INTEGER NOT NULL,
            price_month TEXT NOT NULL,
            recorded_date DATE NOT NULL,
            market_price REAL NOT NULL DEFAULT 0,
            source TEXT DEFAULT 'Indeks Pasar Kimia',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (material_id) REFERENCES materials(id)
        );

        CREATE TABLE IF NOT EXISTS sales_histories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            doc_number TEXT UNIQUE NOT NULL,
            doc_type TEXT NOT NULL DEFAULT 'history',
            customer_name TEXT NOT NULL,
            product_id INTEGER NOT NULL,
            sale_month TEXT NOT NULL,
            sale_date DATE NOT NULL,
            quantity REAL NOT NULL DEFAULT 0,
            unit_price REAL NOT NULL DEFAULT 0,
            total_amount REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'fulfilled',
            notes TEXT,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS sales_forecasts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            forecast_year INTEGER NOT NULL,
            method TEXT NOT NULL DEFAULT 'manual',
            m1 REAL DEFAULT 0,
            m2 REAL DEFAULT 0,
            m3 REAL DEFAULT 0,
            m4 REAL DEFAULT 0,
            m5 REAL DEFAULT 0,
            m6 REAL DEFAULT 0,
            m7 REAL DEFAULT 0,
            m8 REAL DEFAULT 0,
            m9 REAL DEFAULT 0,
            m10 REAL DEFAULT 0,
            m11 REAL DEFAULT 0,
            m12 REAL DEFAULT 0,
            total_12m_qty REAL DEFAULT 0,
            notes TEXT,
            uploader_name TEXT,
            updated_by_name TEXT,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );
SQL;

        Database::getConnection()->exec($schema);
        self::ensureProductDataSourceColumn();
        self::ensureProductMinimumStockColumn();
        self::ensureFinishGoodActivityTables();
        self::ensureFinishGoodProductionDateColumns();
        self::ensureFinishGoodRealizationColumns();
        self::ensureMaterialSpecificationColumn();
        self::ensureSalesForecastMethodColumn();
        self::ensureSalesForecastUploaderNameColumn();
        self::ensureSalesForecastUpdatedByNameColumn();
        self::ensureSalesForecastStatusColumns();
        self::ensureProductOverridesTable();
        self::ensureFormulaSourceColumns();
        self::ensureBomInformationColumns();
        self::ensureMaterialSuppliersTable();
        self::removeLegacyMaterialThresholdColumns();
        self::removeLegacyPurchasingSchema();
    }

    private static function runMysql(): void
    {
        // Similar schema adapted for MySQL with engine InnoDB
        $schema = <<<'SQL'
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) UNIQUE NOT NULL,
            role VARCHAR(50) NOT NULL DEFAULT 'PPIC',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) UNIQUE NOT NULL,
            name VARCHAR(150) NOT NULL,
            description TEXT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS warehouses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) UNIQUE NOT NULL,
            name VARCHAR(150) NOT NULL,
            type VARCHAR(50) NOT NULL,
            location VARCHAR(200),
            capacity_note VARCHAR(200)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS suppliers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) UNIQUE NOT NULL,
            name VARCHAR(150) NOT NULL,
            contact_person VARCHAR(100),
            phone VARCHAR(50),
            email VARCHAR(100),
            address TEXT,
            lead_time_days INT DEFAULT 7,
            rating DECIMAL(3,2) DEFAULT 4.5
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS materials (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) UNIQUE NOT NULL,
            name VARCHAR(200) NOT NULL,
            material_name VARCHAR(300),
            minimum_stock_note VARCHAR(50),
            category_id INT,
            unit VARCHAR(30) NOT NULL,
            min_stock DECIMAL(12,2) DEFAULT 0,
            lead_time_days INT DEFAULT 7,
            moq DECIMAL(12,2) DEFAULT 0,
            order_multiple DECIMAL(12,2) DEFAULT 1,
            unit_cost DECIMAL(14,2) DEFAULT 0,
            preferred_supplier_id INT,
            warehouse_id INT,
            storage_condition VARCHAR(150),
            is_active TINYINT DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
            FOREIGN KEY (preferred_supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
            FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS material_suppliers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            material_id INT NOT NULL,
            supplier_id INT NULL,
            material_specification VARCHAR(300),
            lead_time_days INT NOT NULL DEFAULT 0,
            INDEX idx_material_suppliers_material (material_id),
            INDEX idx_material_suppliers_supplier (supplier_id),
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
            FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) UNIQUE NOT NULL,
            name VARCHAR(200) NOT NULL,
            category VARCHAR(100),
            unit VARCHAR(30) NOT NULL,
            standard_batch_size DECIMAL(12,2) DEFAULT 1000,
            min_stock DECIMAL(12,2) NOT NULL DEFAULT 0,
            description TEXT,
            is_active TINYINT DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS product_stock_balances (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL UNIQUE,
            current_qty DECIMAL(14,2) NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS product_formula_families (
            product_id INT PRIMARY KEY,
            family_id VARCHAR(100) NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_product_formula_families_family (family_id),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS boms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            version VARCHAR(20) DEFAULT 'v1.0',
            batch_size DECIMAL(12,2) NOT NULL DEFAULT 1000,
            unit VARCHAR(30) NOT NULL,
            yield_pct DECIMAL(5,2) DEFAULT 100,
            scrap_pct DECIMAL(5,2) DEFAULT 0,
            is_active TINYINT DEFAULT 1,
            source_formula_id INT NULL,
            notes TEXT,
            created_by_name VARCHAR(120) NULL,
            updated_by_name VARCHAR(120) NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            change_note TEXT,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS formula_catalog_bom_sync_states (
            product_id INT PRIMARY KEY,
            latest_formula_id INT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS bom_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bom_id INT NOT NULL,
            material_id INT NOT NULL,
            quantity_per_batch DECIMAL(12,2) NOT NULL,
            unit VARCHAR(30) NOT NULL,
            notes VARCHAR(200),
            source_formula_item_id INT NULL,
            FOREIGN KEY (bom_id) REFERENCES boms(id) ON DELETE CASCADE,
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS formula_catalog (
            id INT AUTO_INCREMENT PRIMARY KEY,
            formula_code VARCHAR(100) NOT NULL UNIQUE,
            product_name VARCHAR(200) NOT NULL,
            source VARCHAR(150) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS formula_catalog_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            formula_id INT NOT NULL,
            material_code VARCHAR(100) NOT NULL,
            fraction DECIMAL(14,10) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            FOREIGN KEY (formula_id) REFERENCES formula_catalog(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS formula_products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            formula_id INT NOT NULL,
            customer_name VARCHAR(180) NOT NULL DEFAULT '',
            product_name VARCHAR(255) NOT NULL,
            nomat VARCHAR(50) NOT NULL DEFAULT '',
            FOREIGN KEY (formula_id) REFERENCES formula_catalog(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS inventory_batches (
            id INT AUTO_INCREMENT PRIMARY KEY,
            material_id INT NOT NULL,
            warehouse_id INT NOT NULL,
            batch_number VARCHAR(100) NOT NULL,
            coa_number VARCHAR(100),
            expired_date DATE,
            initial_qty DECIMAL(12,2) NOT NULL,
            current_qty DECIMAL(12,2) NOT NULL,
            allocated_qty DECIMAL(12,2) DEFAULT 0,
            status VARCHAR(30) DEFAULT 'active',
            received_date DATE,
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
            FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS stock_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            material_id INT NOT NULL,
            warehouse_id INT NOT NULL,
            batch_id INT NULL,
            movement_type VARCHAR(50) NOT NULL,
            reference_type VARCHAR(50),
            reference_number VARCHAR(100),
            quantity DECIMAL(12,2) NOT NULL,
            unit VARCHAR(30) NOT NULL,
            before_stock DECIMAL(12,2) DEFAULT 0,
            after_stock DECIMAL(12,2) DEFAULT 0,
            notes TEXT,
            user_id INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
            FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS ai_forecast_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            material_id INT NOT NULL,
            analysis_date DATE NOT NULL,
            current_stock DECIMAL(12,2) DEFAULT 0,
            safety_stock DECIMAL(12,2) DEFAULT 0,
            projected_demand_30d DECIMAL(12,2) DEFAULT 0,
            recommended_qty DECIMAL(12,2) DEFAULT 0,
            risk_level VARCHAR(30) DEFAULT 'Aman',
            trend_direction VARCHAR(30) DEFAULT 'stabil',
            ai_narrative TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS email_notification_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recipients VARCHAR(255) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            critical_items_count INT NOT NULL DEFAULT 0,
            summary_html LONGTEXT,
            status VARCHAR(50) NOT NULL DEFAULT 'sent',
            error_message TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS audit_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            action VARCHAR(100) NOT NULL,
            module VARCHAR(100) NOT NULL,
            description TEXT,
            ip_address VARCHAR(50),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS division_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            division_source VARCHAR(50) NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            link VARCHAR(255) DEFAULT '/',
            user_id INT NULL,
            user_name VARCHAR(150) NULL,
            target_division VARCHAR(50) DEFAULT 'ALL',
            is_read TINYINT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS material_price_histories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            material_id INT NOT NULL,
            price_month VARCHAR(7) NOT NULL,
            recorded_date DATE NOT NULL,
            market_price DECIMAL(14,2) NOT NULL DEFAULT 0,
            source VARCHAR(100) DEFAULT 'Indeks Pasar Kimia',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mat_month (material_id, price_month),
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS sales_histories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            doc_number VARCHAR(80) UNIQUE NOT NULL,
            doc_type VARCHAR(30) NOT NULL DEFAULT 'history',
            customer_name VARCHAR(180) NOT NULL,
            product_id INT NOT NULL,
            sale_month VARCHAR(7) NOT NULL,
            sale_date DATE NOT NULL,
            quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
            unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
            total_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL DEFAULT 'fulfilled',
            notes TEXT,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sales_prod_month (product_id, sale_month),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS sales_forecasts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            forecast_year INT NOT NULL,
            method VARCHAR(30) NOT NULL DEFAULT 'manual',
            m1 DECIMAL(12,2) DEFAULT 0,
            m2 DECIMAL(12,2) DEFAULT 0,
            m3 DECIMAL(12,2) DEFAULT 0,
            m4 DECIMAL(12,2) DEFAULT 0,
            m5 DECIMAL(12,2) DEFAULT 0,
            m6 DECIMAL(12,2) DEFAULT 0,
            m7 DECIMAL(12,2) DEFAULT 0,
            m8 DECIMAL(12,2) DEFAULT 0,
            m9 DECIMAL(12,2) DEFAULT 0,
            m10 DECIMAL(12,2) DEFAULT 0,
            m11 DECIMAL(12,2) DEFAULT 0,
            m12 DECIMAL(12,2) DEFAULT 0,
            total_12m_qty DECIMAL(14,2) DEFAULT 0,
            notes TEXT,
            uploader_name VARCHAR(120) NULL,
            updated_by_name VARCHAR(120) NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_fc_prod_year (product_id, forecast_year),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

        $statements = array_filter(array_map('trim', explode(';', $schema)));
        foreach ($statements as $stmt) {
            if ($stmt !== '') {
                Database::getConnection()->exec($stmt);
            }
        }
        self::ensureProductDataSourceColumn();
        self::ensureProductMinimumStockColumn();
        self::ensureFinishGoodActivityTables();
        self::ensureFinishGoodProductionDateColumns();
        self::ensureFinishGoodRealizationColumns();
        self::ensureMaterialSpecificationColumn();
        self::ensureSalesForecastMethodColumn();
        self::ensureSalesForecastUploaderNameColumn();
        self::ensureSalesForecastUpdatedByNameColumn();
        self::ensureSalesForecastStatusColumns();
        self::ensureProductOverridesTable();
        self::ensureFormulaSourceColumns();
        self::ensureBomInformationColumns();
        self::ensureMaterialSuppliersTable();
        self::removeLegacyMaterialThresholdColumns();
        self::removeLegacyPurchasingSchema();
    }

    private static function ensureMaterialSpecificationColumn(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            foreach ([
                'material_name' => 'VARCHAR(300) NULL',
                'minimum_stock_note' => 'VARCHAR(50) NULL',
            ] as $name => $definition) {
                $column = Database::selectOne("
                    SELECT COUNT(*) AS column_count
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'materials'
                      AND COLUMN_NAME = :column_name
                ", ['column_name' => $name]);
                if ((int) ($column['column_count'] ?? 0) === 0) {
                    Database::statement("ALTER TABLE materials ADD COLUMN {$name} {$definition}");
                }
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(materials)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (! isset($existing['material_name'])) {
            Database::statement('ALTER TABLE materials ADD COLUMN material_name TEXT');
        }
        if (! isset($existing['minimum_stock_note'])) {
            Database::statement('ALTER TABLE materials ADD COLUMN minimum_stock_note TEXT');
        }
    }

    private static function ensureProductDataSourceColumn(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            $column = Database::selectOne("
                SELECT COUNT(*) AS column_count
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'products'
                  AND COLUMN_NAME = 'data_source'
            ");
            if ((int) ($column['column_count'] ?? 0) === 0) {
                Database::statement("ALTER TABLE products ADD COLUMN data_source VARCHAR(20) NOT NULL DEFAULT 'ACTUAL'");
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(products)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (! isset($existing['data_source'])) {
            Database::statement("ALTER TABLE products ADD COLUMN data_source TEXT NOT NULL DEFAULT 'ACTUAL'");
        }
    }

    private static function ensureProductMinimumStockColumn(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            $column = Database::selectOne(<<<'SQL'
                SELECT COUNT(*) AS column_count
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'products'
                  AND COLUMN_NAME = 'min_stock'
            SQL);
            if ((int) ($column['column_count'] ?? 0) === 0) {
                Database::statement('ALTER TABLE products ADD COLUMN min_stock DECIMAL(12,2) NOT NULL DEFAULT 0');
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(products)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (! isset($existing['min_stock'])) {
            Database::statement('ALTER TABLE products ADD COLUMN min_stock REAL NOT NULL DEFAULT 0');
        }
    }

    private static function ensureFinishGoodActivityTables(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            Database::statement("
                CREATE TABLE IF NOT EXISTS product_production_histories (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    product_id INT NOT NULL,
                    bom_id INT NULL,
                    production_number VARCHAR(80),
                    produced_at DATETIME NOT NULL,
                    production_started_at DATETIME NULL,
                    production_finished_at DATETIME NULL,
                    quantity DECIMAL(14,2) NOT NULL,
                    unit VARCHAR(30) NOT NULL,
                    notes TEXT,
                    data_source VARCHAR(20) NOT NULL DEFAULT 'ACTUAL',
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_product_production_product_date (product_id, produced_at),
                    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
                    FOREIGN KEY (bom_id) REFERENCES boms(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            Database::statement("
                CREATE TABLE IF NOT EXISTS product_stock_movements (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    product_id INT NOT NULL,
                    production_history_id INT NULL,
                    movement_type VARCHAR(40) NOT NULL,
                    reference_number VARCHAR(80),
                    quantity DECIMAL(14,2) NOT NULL,
                    unit VARCHAR(30) NOT NULL,
                    before_stock DECIMAL(14,2) NOT NULL DEFAULT 0,
                    after_stock DECIMAL(14,2) NOT NULL DEFAULT 0,
                    notes TEXT,
                    data_source VARCHAR(20) NOT NULL DEFAULT 'ACTUAL',
                    movement_at DATETIME NOT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_product_stock_movement_product_date (product_id, movement_at),
                    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
                    FOREIGN KEY (production_history_id) REFERENCES product_production_histories(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            return;
        }

        Database::statement("
            CREATE TABLE IF NOT EXISTS product_production_histories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                bom_id INTEGER,
                production_number TEXT,
                produced_at DATETIME NOT NULL,
                production_started_at DATETIME,
                production_finished_at DATETIME,
                quantity REAL NOT NULL,
                unit TEXT NOT NULL,
                notes TEXT,
                data_source TEXT NOT NULL DEFAULT 'ACTUAL',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
                FOREIGN KEY (bom_id) REFERENCES boms(id) ON DELETE SET NULL
            )
        ");
        Database::statement('
            CREATE INDEX IF NOT EXISTS idx_product_production_product_date
            ON product_production_histories (product_id, produced_at)
        ');
        Database::statement("
            CREATE TABLE IF NOT EXISTS product_stock_movements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                production_history_id INTEGER,
                movement_type TEXT NOT NULL,
                reference_number TEXT,
                quantity REAL NOT NULL,
                unit TEXT NOT NULL,
                before_stock REAL NOT NULL DEFAULT 0,
                after_stock REAL NOT NULL DEFAULT 0,
                notes TEXT,
                data_source TEXT NOT NULL DEFAULT 'ACTUAL',
                movement_at DATETIME NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
                FOREIGN KEY (production_history_id) REFERENCES product_production_histories(id) ON DELETE SET NULL
            )
        ");
        Database::statement('
            CREATE INDEX IF NOT EXISTS idx_product_stock_movement_product_date
            ON product_stock_movements (product_id, movement_at)
        ');
    }

    private static function ensureFinishGoodProductionDateColumns(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            foreach ([
                'production_started_at' => 'DATETIME NULL',
                'production_finished_at' => 'DATETIME NULL',
            ] as $name => $definition) {
                $column = Database::selectOne("
                    SELECT COUNT(*) AS column_count
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'product_production_histories'
                      AND COLUMN_NAME = :column_name
                ", ['column_name' => $name]);
                if ((int) ($column['column_count'] ?? 0) === 0) {
                    Database::statement("ALTER TABLE product_production_histories ADD COLUMN {$name} {$definition}");
                }
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(product_production_histories)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        foreach (['production_started_at', 'production_finished_at'] as $name) {
            if (! isset($existing[$name])) {
                Database::statement("ALTER TABLE product_production_histories ADD COLUMN {$name} DATETIME");
            }
        }
    }

    /** Add the planning and realization fields without discarding legacy activity data. */
    private static function ensureFinishGoodRealizationColumns(): void
    {
        $mysql = AppConfig::getDbDriver() === 'mysql';
        if ($mysql) {
            $columns = Database::select("SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_production_histories'");
        } else {
            $columns = Database::select('PRAGMA table_info(product_production_histories)');
        }
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        $definitions = $mysql ? [
            'tanggal_awal_rencana' => 'DATE NULL',
            'tanggal_akhir_rencana' => 'DATE NULL',
            'tanggal_akhir_aktual' => 'DATE NULL',
            'status' => "VARCHAR(20) NOT NULL DEFAULT 'rencana'",
            'no_produksi' => 'VARCHAR(80) NULL',
            'jumlah_dihasilkan_kg' => 'DECIMAL(14,2) NULL',
            'versi_formula' => 'VARCHAR(40) NULL',
            'direalisasi_oleh' => 'BIGINT NULL',
            'direalisasi_pada' => 'TIMESTAMP NULL',
        ] : [
            'tanggal_awal_rencana' => 'DATE',
            'tanggal_akhir_rencana' => 'DATE',
            'tanggal_akhir_aktual' => 'DATE',
            'status' => "TEXT NOT NULL DEFAULT 'rencana'",
            'no_produksi' => 'TEXT',
            'jumlah_dihasilkan_kg' => 'REAL',
            'versi_formula' => 'TEXT',
            'direalisasi_oleh' => 'INTEGER',
            'direalisasi_pada' => 'DATETIME',
        ];
        $hadStatusColumn = isset($existing['status']);
        $needsLegacyBackfill = ! $hadStatusColumn || array_diff(array_keys($definitions), array_keys($existing)) !== [];
        foreach ($definitions as $name => $definition) {
            if (! isset($existing[$name])) {
                Database::statement("ALTER TABLE product_production_histories ADD COLUMN {$name} {$definition}");
            }
        }

        if ($needsLegacyBackfill) {
            $rows = Database::select('SELECT ph.*, b.version AS legacy_formula_version FROM product_production_histories ph LEFT JOIN boms b ON b.id = ph.bom_id ORDER BY ph.id ASC');
            $usedNumbers = [];
            foreach ($rows as $row) {
            $start = self::dateOnly($row['production_started_at'] ?? null)
                ?? self::dateOnly($row['produced_at'] ?? null)
                ?? date('Y-m-d');
            $actualEnd = self::dateOnly($row['production_finished_at'] ?? null);
            $plannedEnd = self::dateOnly($row['production_finished_at'] ?? null)
                ?? self::dateOnly($row['produced_at'] ?? null)
                ?? $start;
            if ($plannedEnd < $start) {
                $plannedEnd = $start;
            }
            $number = trim((string) ($row['no_produksi'] ?? ''));
            if ($number === '') {
                $number = trim((string) ($row['production_number'] ?? ''));
            }
            if ($number === '' || isset($usedNumbers[$number])) {
                $number = 'PRD-LEGACY-'.$row['id'];
                $suffix = 2;
                while (isset($usedNumbers[$number])) {
                    $number = 'PRD-LEGACY-'.$row['id'].'-'.$suffix++;
                }
            }
            $usedNumbers[$number] = true;
            $requiresBackfill = empty($row['tanggal_awal_rencana'])
                || empty($row['tanggal_akhir_rencana'])
                || empty($row['no_produksi'])
                || $row['jumlah_dihasilkan_kg'] === null
                || empty($row['versi_formula'])
                || ! $hadStatusColumn;
            if (! $requiresBackfill && $row['no_produksi'] === $number) {
                continue;
            }
            $status = $hadStatusColumn
                ? (($row['status'] ?? '') === 'terealisasi' ? 'terealisasi' : 'rencana')
                : ($actualEnd !== null ? 'terealisasi' : 'rencana');
            $updates = [
                'tanggal_awal_rencana' => $row['tanggal_awal_rencana'] ?: $start,
                'tanggal_akhir_rencana' => $row['tanggal_akhir_rencana'] ?: $plannedEnd,
                'tanggal_akhir_aktual' => $row['tanggal_akhir_aktual'] ?: $actualEnd,
                'status' => $hadStatusColumn
                    ? (($row['status'] ?? '') === 'terealisasi' ? 'terealisasi' : 'rencana')
                    : $status,
                'no_produksi' => $number,
                'jumlah_dihasilkan_kg' => $row['jumlah_dihasilkan_kg'] ?? $row['quantity'],
                'versi_formula' => $row['versi_formula'] ?: ($row['legacy_formula_version'] ?: 'Tidak tercatat'),
            ];
                Database::update('product_production_histories', $updates, 'id = :id', ['id' => $row['id']]);
            }
        }

        if ($mysql) {
            $nullable = Database::selectOne("SELECT COUNT(*) AS nullable_count FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_production_histories' AND COLUMN_NAME IN ('tanggal_awal_rencana', 'tanggal_akhir_rencana', 'no_produksi', 'jumlah_dihasilkan_kg', 'versi_formula') AND IS_NULLABLE = 'YES'");
            if ((int) ($nullable['nullable_count'] ?? 0) > 0) {
                Database::statement('ALTER TABLE product_production_histories MODIFY tanggal_awal_rencana DATE NOT NULL, MODIFY tanggal_akhir_rencana DATE NOT NULL, MODIFY no_produksi VARCHAR(80) NOT NULL, MODIFY jumlah_dihasilkan_kg DECIMAL(14,2) NOT NULL, MODIFY versi_formula VARCHAR(40) NOT NULL');
            }
            $constraint = Database::selectOne("SELECT COUNT(*) AS constraint_count FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_production_histories' AND CONSTRAINT_NAME = 'chk_production_plan_dates'");
            if ((int) ($constraint['constraint_count'] ?? 0) === 0) {
                Database::statement('ALTER TABLE product_production_histories ADD CONSTRAINT chk_production_plan_dates CHECK (tanggal_akhir_rencana >= tanggal_awal_rencana)');
            }
            $index = Database::selectOne("SELECT COUNT(*) AS index_count FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_production_histories' AND INDEX_NAME = 'uq_product_production_no_produksi'");
            if ((int) ($index['index_count'] ?? 0) === 0) {
                Database::statement('CREATE UNIQUE INDEX uq_product_production_no_produksi ON product_production_histories (no_produksi)');
            }
        } else {
            Database::statement("CREATE TRIGGER IF NOT EXISTS trg_production_plan_insert BEFORE INSERT ON product_production_histories WHEN NEW.tanggal_awal_rencana IS NULL OR NEW.tanggal_akhir_rencana IS NULL OR NEW.tanggal_akhir_rencana < NEW.tanggal_awal_rencana OR NEW.no_produksi IS NULL OR NEW.no_produksi = '' OR NEW.jumlah_dihasilkan_kg IS NULL OR NEW.versi_formula IS NULL OR NEW.status NOT IN ('rencana', 'terealisasi') BEGIN SELECT RAISE(ABORT, 'Data rencana produksi tidak valid'); END");
            Database::statement("CREATE TRIGGER IF NOT EXISTS trg_production_plan_update BEFORE UPDATE ON product_production_histories WHEN NEW.tanggal_awal_rencana IS NULL OR NEW.tanggal_akhir_rencana IS NULL OR NEW.tanggal_akhir_rencana < NEW.tanggal_awal_rencana OR NEW.no_produksi IS NULL OR NEW.no_produksi = '' OR NEW.jumlah_dihasilkan_kg IS NULL OR NEW.versi_formula IS NULL OR NEW.status NOT IN ('rencana', 'terealisasi') BEGIN SELECT RAISE(ABORT, 'Data rencana produksi tidak valid'); END");
            Database::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_product_production_no_produksi ON product_production_histories (no_produksi)');
        }
    }

    private static function dateOnly(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('Asia/Jakarta')))
                ->setTimezone(new \DateTimeZone('Asia/Jakarta'))
                ->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function ensureSalesForecastMethodColumn(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            $column = Database::selectOne("
                SELECT COUNT(*) AS column_count
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'sales_forecasts'
                  AND COLUMN_NAME = 'method'
            ");
            if ((int) ($column['column_count'] ?? 0) === 0) {
                Database::statement("ALTER TABLE sales_forecasts ADD COLUMN method VARCHAR(30) NOT NULL DEFAULT 'manual'");
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(sales_forecasts)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (! isset($existing['method'])) {
            Database::statement("ALTER TABLE sales_forecasts ADD COLUMN method TEXT NOT NULL DEFAULT 'manual'");
        }
    }

    private static function ensureSalesForecastUploaderNameColumn(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            $column = Database::selectOne("\n                SELECT COUNT(*) AS column_count\n                FROM information_schema.COLUMNS\n                WHERE TABLE_SCHEMA = DATABASE()\n                  AND TABLE_NAME = 'sales_forecasts'\n                  AND COLUMN_NAME = 'uploader_name'\n            ");
            if ((int) ($column['column_count'] ?? 0) === 0) {
                Database::statement('ALTER TABLE sales_forecasts ADD COLUMN uploader_name VARCHAR(120) NULL');
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(sales_forecasts)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (! isset($existing['uploader_name'])) {
            Database::statement('ALTER TABLE sales_forecasts ADD COLUMN uploader_name TEXT');
        }
    }

    private static function ensureSalesForecastUpdatedByNameColumn(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            $column = Database::selectOne("SELECT COUNT(*) AS column_count FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_forecasts' AND COLUMN_NAME = 'updated_by_name'");
            if ((int) ($column['column_count'] ?? 0) === 0) {
                Database::statement('ALTER TABLE sales_forecasts ADD COLUMN updated_by_name VARCHAR(120) NULL');
            }

            return;
        }
        $columns = Database::select('PRAGMA table_info(sales_forecasts)');
        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (! isset($existing['updated_by_name'])) {
            Database::statement('ALTER TABLE sales_forecasts ADD COLUMN updated_by_name TEXT');
        }
    }

    private static function ensureBomInformationColumns(): void
    {
        $columns = [
            'created_by_name' => 'VARCHAR(120) NULL',
            'updated_by_name' => 'VARCHAR(120) NULL',
            'created_at' => 'DATETIME NULL',
            'updated_at' => 'DATETIME NULL',
            'change_note' => 'TEXT NULL',
        ];

        if (AppConfig::getDbDriver() === 'mysql') {
            foreach ($columns as $name => $definition) {
                $column = Database::selectOne("
                    SELECT COUNT(*) AS column_count
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'boms'
                      AND COLUMN_NAME = :column_name
                ", ['column_name' => $name]);
                if ((int) ($column['column_count'] ?? 0) === 0) {
                    Database::statement("ALTER TABLE boms ADD COLUMN {$name} {$definition}");
                }
            }

            return;
        }

        $existingColumns = array_fill_keys(
            array_column(Database::select('PRAGMA table_info(boms)'), 'name'),
            true
        );
        foreach ([
            'created_by_name' => 'TEXT',
            'updated_by_name' => 'TEXT',
            'created_at' => 'DATETIME',
            'updated_at' => 'DATETIME',
            'change_note' => 'TEXT',
        ] as $name => $definition) {
            if (! isset($existingColumns[$name])) {
                Database::statement("ALTER TABLE boms ADD COLUMN {$name} {$definition}");
            }
        }
    }

    private static function ensureFormulaSourceColumns(): void
    {
        $columnsByTable = [
            'boms' => ['source_formula_id' => 'INT NULL'],
            'bom_items' => ['source_formula_item_id' => 'INT NULL'],
        ];

        if (AppConfig::getDbDriver() === 'mysql') {
            foreach ($columnsByTable as $table => $columns) {
                foreach ($columns as $name => $definition) {
                    $existing = Database::selectOne('
                        SELECT COUNT(*) AS column_count
                        FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE()
                          AND TABLE_NAME = :table_name
                          AND COLUMN_NAME = :column_name
                    ', ['table_name' => $table, 'column_name' => $name]);
                    if ((int) ($existing['column_count'] ?? 0) === 0) {
                        Database::statement("ALTER TABLE {$table} ADD COLUMN {$name} {$definition}");
                    }
                }
            }

            return;
        }

        foreach ($columnsByTable as $table => $columns) {
            $existingColumns = array_fill_keys(
                array_column(Database::select("PRAGMA table_info({$table})"), 'name'),
                true
            );
            foreach ($columns as $name => $definition) {
                if (! isset($existingColumns[$name])) {
                    Database::statement("ALTER TABLE {$table} ADD COLUMN {$name} INTEGER");
                }
            }
        }
    }

    private static function ensureMaterialSuppliersTable(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            Database::statement('
                CREATE TABLE IF NOT EXISTS material_suppliers (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    material_id INT NOT NULL,
                    supplier_id INT NULL,
                    material_specification VARCHAR(300),
                    lead_time_days INT NOT NULL DEFAULT 0,
                    INDEX idx_material_suppliers_material (material_id),
                    INDEX idx_material_suppliers_supplier (supplier_id),
                    FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
                    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');

            return;
        }

        Database::statement('
            CREATE TABLE IF NOT EXISTS material_suppliers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                material_id INTEGER NOT NULL,
                supplier_id INTEGER,
                material_specification TEXT,
                lead_time_days INTEGER NOT NULL DEFAULT 0,
                FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
                FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
            )
        ');
    }

    private static function ensureProductOverridesTable(): void
    {
        if (AppConfig::getDbDriver() === 'mysql') {
            Database::statement('
                CREATE TABLE IF NOT EXISTS product_overrides (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    kode_produk VARCHAR(64) NOT NULL,
                    status_manual VARCHAR(32) NOT NULL,
                    baseline_kg DECIMAL(18,2) NULL,
                    kode_produk_pengganti VARCHAR(64) NULL,
                    alasan TEXT NOT NULL,
                    berlaku_mulai CHAR(7) NOT NULL,
                    berlaku_sampai CHAR(7) NULL,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    diubah_oleh VARCHAR(100) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_product_overrides_lookup (kode_produk, is_active, berlaku_mulai)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ');

            return;
        }

        Database::statement('
            CREATE TABLE IF NOT EXISTS product_overrides (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_produk TEXT NOT NULL,
                status_manual TEXT NOT NULL,
                baseline_kg REAL NULL,
                kode_produk_pengganti TEXT NULL,
                alasan TEXT NOT NULL,
                berlaku_mulai TEXT NOT NULL,
                berlaku_sampai TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                diubah_oleh TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ');
        Database::statement('
            CREATE INDEX IF NOT EXISTS idx_product_overrides_lookup
            ON product_overrides (kode_produk, is_active, berlaku_mulai)
        ');
    }

    private static function ensureSalesForecastStatusColumns(): void
    {
        $wanted = [
            'forecast_status' => AppConfig::getDbDriver() === 'mysql' ? 'VARCHAR(32) NULL AFTER method' : 'TEXT NULL',
            'confidence' => AppConfig::getDbDriver() === 'mysql' ? 'VARCHAR(20) NULL AFTER forecast_status' : 'TEXT NULL',
            'warning' => AppConfig::getDbDriver() === 'mysql' ? 'TEXT NULL AFTER confidence' : 'TEXT NULL',
        ];

        $existing = [];
        if (AppConfig::getDbDriver() === 'mysql') {
            $cols = Database::select("
                SELECT COLUMN_NAME AS name
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'sales_forecasts'
                  AND COLUMN_NAME IN ('forecast_status', 'confidence', 'warning')
            ");
            foreach ($cols as $c) {
                $existing[(string) ($c['name'] ?? '')] = true;
            }
        } else {
            foreach (Database::select('PRAGMA table_info(sales_forecasts)') as $c) {
                $existing[(string) ($c['name'] ?? '')] = true;
            }
        }

        foreach ($wanted as $col => $definition) {
            if (! isset($existing[$col])) {
                Database::statement("ALTER TABLE sales_forecasts ADD COLUMN {$col} {$definition}");
            }
        }
    }

    private static function removeLegacyMaterialThresholdColumns(): void
    {
        $columns = [];
        if (AppConfig::getDbDriver() === 'mysql') {
            $columns = Database::select("
                SELECT COLUMN_NAME AS name
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'materials'
                  AND COLUMN_NAME IN ('safety_stock', 'reorder_point')
            ");
        } else {
            $columns = Database::select('PRAGMA table_info(materials)');
            $columns = array_values(array_filter(
                $columns,
                static fn (array $column): bool => in_array($column['name'] ?? '', ['safety_stock', 'reorder_point'], true)
            ));
        }

        $existing = array_fill_keys(array_column($columns, 'name'), true);
        if (isset($existing['reorder_point'])) {
            Database::statement('
                UPDATE materials
                SET min_stock = reorder_point
                WHERE COALESCE(min_stock, 0) = 0
                  AND COALESCE(reorder_point, 0) > 0
            ');
        }

        foreach (['safety_stock', 'reorder_point'] as $column) {
            if (isset($existing[$column])) {
                Database::statement("ALTER TABLE materials DROP COLUMN {$column}");
            }
        }
    }

    private static function removeLegacyPurchasingSchema(): void
    {
        $legacyTables = [
            'purchase_order_items',
            'purchase_orders',
            'purchase_requisition_items',
            'purchase_requisitions',
        ];
        if (AppConfig::getDbDriver() === 'mysql') {
            $existingTables = Database::select("
                SELECT TABLE_NAME AS name
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME IN ('purchase_order_items', 'purchase_orders', 'purchase_requisition_items', 'purchase_requisitions')
            ");
        } else {
            $existingTables = Database::select("
                SELECT name
                FROM sqlite_master
                WHERE type = 'table'
                  AND name IN ('purchase_order_items', 'purchase_orders', 'purchase_requisition_items', 'purchase_requisitions')
            ");
        }
        $existingNames = array_fill_keys(array_column($existingTables, 'name'), true);
        foreach ($legacyTables as $table) {
            if (isset($existingNames[$table])) {
                Database::statement("DROP TABLE IF EXISTS {$table}");
            }
        }

        Database::statement("
            DELETE FROM audit_logs
            WHERE LOWER(module) = 'purchasing'
               OR UPPER(action) IN ('CREATE_PR_AI', 'APPROVE_PR', 'ISSUE_PO', 'CREATE_PR_MANUAL', 'DELETE_PR')
        ");
        Database::statement("
            DELETE FROM division_notifications
            WHERE LOWER(division_source) = 'purchasing'
               OR LOWER(target_division) = 'purchasing'
               OR UPPER(type) IN ('PR_MANUAL', 'PR_APPROVED', 'PO_GENERATED', 'PO_RECEIVED')
               OR LOWER(link) LIKE '%/purchasing%'
        ");
        Database::statement("
            DELETE FROM stock_movements
            WHERE UPPER(COALESCE(reference_type, '')) = 'PO'
               OR UPPER(COALESCE(movement_type, '')) = 'IN_PURCHASE'
               OR UPPER(COALESCE(reference_number, '')) LIKE 'PO-%'
        ");

        if (AppConfig::getDbDriver() === 'mysql') {
            $column = Database::selectOne("
                SELECT COUNT(*) as column_count
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'ai_forecast_logs'
                  AND COLUMN_NAME = 'is_applied_to_pr'
            ");
            if ((int) ($column['column_count'] ?? 0) > 0) {
                Database::statement('ALTER TABLE ai_forecast_logs DROP COLUMN is_applied_to_pr');
            }

            return;
        }

        $columns = Database::select('PRAGMA table_info(ai_forecast_logs)');
        foreach ($columns as $column) {
            if ($column['name'] === 'is_applied_to_pr') {
                Database::statement('ALTER TABLE ai_forecast_logs DROP COLUMN is_applied_to_pr');
                break;
            }
        }
    }
}
