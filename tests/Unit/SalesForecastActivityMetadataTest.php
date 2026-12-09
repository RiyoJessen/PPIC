<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Database\Database;
use App\Http\Controllers\SalesForecastController;
use App\Services\SalesForecastWorkbookImportService;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use ZipArchive;

class SalesForecastActivityMetadataTest extends TestCase
{
    private PDO $pdo;

    private mixed $previousPdo;

    private mixed $previousSession;

    protected function setUp(): void
    {
        parent::setUp();

        $property = new ReflectionProperty(Database::class, 'pdo');
        $this->previousPdo = $property->getValue(null);
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $property->setValue(null, $this->pdo);

        $this->pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
        $this->pdo->exec('CREATE TABLE product_stock_balances (product_id INTEGER, current_qty REAL, updated_at TEXT)');
        $this->pdo->exec(
            'CREATE TABLE sales_forecasts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER, forecast_year INTEGER,
                m1 REAL DEFAULT 0, m2 REAL DEFAULT 0, m3 REAL DEFAULT 0, m4 REAL DEFAULT 0,
                m5 REAL DEFAULT 0, m6 REAL DEFAULT 0, m7 REAL DEFAULT 0, m8 REAL DEFAULT 0,
                m9 REAL DEFAULT 0, m10 REAL DEFAULT 0, m11 REAL DEFAULT 0, m12 REAL DEFAULT 0,
                total_12m_qty REAL DEFAULT 0, method TEXT, notes TEXT, uploader_name TEXT,
                updated_by_name TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, action TEXT, module TEXT,
                description TEXT, ip_address TEXT, created_at TEXT
            )'
        );
        Database::insert('products', ['id' => 1, 'code' => '11002', 'name' => 'OIL']);

        $this->previousSession = $_SESSION ?? null;
        $_SESSION = ['user_name' => 'Forecast Editor'];
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $this->previousPdo);
        if ($this->previousSession === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->previousSession;
        }

        parent::tearDown();
    }

    public function test_detail_edit_automatically_records_editor_and_preserves_import_origin(): void
    {
        $months = array_fill_keys(array_map(static fn (int $month): string => 'm'.$month, range(1, 12)), 0);
        $id = Database::insert('sales_forecasts', array_merge($months, [
            'product_id' => 1,
            'forecast_year' => 2026,
            'm3' => 10,
            'm4' => 88,
            'total_12m_qty' => 98,
            'method' => 'excel_import',
            'notes' => 'Diimpor dari Excel: September',
            'uploader_name' => 'First Excel Uploader',
            'updated_by_name' => 'First Excel Uploader',
        ]));
        $otherId = Database::insert('sales_forecasts', array_merge($months, [
            'product_id' => 1,
            'forecast_year' => 2027,
            'm3' => 700,
            'total_12m_qty' => 700,
            'method' => 'manual',
            'notes' => 'Unrelated record',
            'uploader_name' => '',
            'updated_by_name' => '',
        ]));

        $updatedId = SalesForecastController::updateForecastDetail([
            'id' => (string) $id,
            'old_period' => '2026-03',
            'product_id' => '1',
            'period' => '2026-03',
            'forecast_quantity' => '42',
            'notes' => 'Must not be used',
        ], 9);

        self::assertSame($id, $updatedId);
        $updated = Database::selectOne('SELECT * FROM sales_forecasts WHERE id = :id', ['id' => $id]);
        self::assertSame(42.0, (float) $updated['m3']);
        self::assertSame(88.0, (float) $updated['m4']);
        self::assertSame(130.0, (float) $updated['total_12m_qty']);
        self::assertSame('Diperbarui melalui sistem', $updated['notes']);
        self::assertSame('Forecast Editor', $updated['updated_by_name']);
        self::assertSame('First Excel Uploader', $updated['uploader_name']);
        self::assertSame('excel_import', $updated['method']);
        self::assertNotSame('', $updated['updated_at']);

        $untouched = Database::selectOne('SELECT * FROM sales_forecasts WHERE id = :id', ['id' => $otherId]);
        self::assertSame(700.0, (float) $untouched['m3']);
        self::assertSame('Unrelated record', $untouched['notes']);
    }

    public function test_excel_reimport_updates_latest_activity_without_replacing_first_uploader(): void
    {
        $septemberWorkbook = $this->createWorkbook('September', '1900');
        $mayWorkbook = $this->createWorkbook('Mei', '2340');

        try {
            SalesForecastWorkbookImportService::import($septemberWorkbook, 2026, 1, 'First Excel Uploader');
            SalesForecastWorkbookImportService::import($mayWorkbook, 2026, 2, 'Second Excel Uploader');
        } finally {
            unlink($septemberWorkbook);
            unlink($mayWorkbook);
        }

        $forecast = Database::selectOne(
            'SELECT * FROM sales_forecasts WHERE product_id = :product_id AND forecast_year = :year',
            ['product_id' => 1, 'year' => 2026]
        );
        self::assertSame('excel_import', $forecast['method']);
        self::assertSame('First Excel Uploader', $forecast['uploader_name']);
        self::assertSame('Second Excel Uploader', $forecast['updated_by_name']);
        self::assertSame('Diimpor dari Excel: Mei', $forecast['notes']);
        self::assertSame(2340.0, (float) $forecast['m5']);
        self::assertSame(1900.0, (float) $forecast['m9']);
        self::assertSame(1, (int) $forecast['created_by']);
        self::assertNotSame('', $forecast['updated_at']);
    }

    private function createWorkbook(string $month, string $quantity): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'forecast-activity-'.bin2hex(random_bytes(6)).'.xlsx';
        $zip = new ZipArchive;
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$month.'" sheetId="1" r:id="rId1"/></sheets></workbook>'
        );
        $zip->addFromString(
            'xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
            .'Target="worksheets/sheet1.xml"/></Relationships>'
        );
        $zip->addFromString(
            'xl/worksheets/sheet1.xml',
            '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1">'.$this->inlineCell('A1', 'Nomor Material').$this->inlineCell('B1', 'Nama Material').$this->inlineCell('C1', 'Forecast').'</row>'
            .'<row r="2">'.$this->inlineCell('A2', '11002').$this->inlineCell('B2', 'OIL').'<c r="C2"><v>'.$quantity.'</v></c></row>'
            .'</sheetData></worksheet>'
        );
        $zip->close();

        return $path;
    }

    private function inlineCell(string $reference, string $value): string
    {
        return '<c r="'.$reference.'" t="inlineStr"><is><t>'
            .htmlspecialchars($value, ENT_XML1, 'UTF-8')
            .'</t></is></c>';
    }
}
