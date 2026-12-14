<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Database\Database;
use App\Http\Controllers\MasterController;
use App\Services\ProductionRealization;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class ProductionRealizationTest extends TestCase
{
    private PDO $pdo;

    private mixed $previousPdo;

    protected function setUp(): void
    {
        $property = new ReflectionProperty(Database::class, 'pdo');
        $this->previousPdo = $property->getValue(null);
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $property->setValue(null, $this->pdo);
        $this->pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
        $this->pdo->exec('CREATE TABLE boms (id INTEGER PRIMARY KEY, version TEXT)');
        $this->pdo->exec('CREATE TABLE product_production_histories (
            id INTEGER PRIMARY KEY, product_id INTEGER, bom_id INTEGER, tanggal_awal_rencana TEXT,
            tanggal_akhir_rencana TEXT, tanggal_akhir_aktual TEXT, status TEXT, no_produksi TEXT,
            jumlah_dihasilkan_kg REAL, versi_formula TEXT, direalisasi_oleh INTEGER, direalisasi_pada TEXT
        )');
        Database::insert('products', ['id' => 1, 'code' => 'FG-1', 'name' => 'Finish Good']);
        Database::insert('boms', ['id' => 1, 'version' => '2.1']);
        $start = (new \DateTimeImmutable(ProductionRealization::today()))->modify('-10 days')->format('Y-m-d');
        Database::insert('product_production_histories', [
            'id' => 1,
            'product_id' => 1,
            'bom_id' => 1,
            'tanggal_awal_rencana' => $start,
            'tanggal_akhir_rencana' => '2026-12-31',
            'status' => 'rencana',
            'no_produksi' => 'PRD-1',
            'jumlah_dihasilkan_kg' => 2500,
            'versi_formula' => '2.1',
        ]);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $this->previousPdo);
    }

    public function test_successful_realization_keeps_planned_dates_and_records_audit_fields(): void
    {
        $planned = Database::selectOne('SELECT tanggal_awal_rencana, tanggal_akhir_rencana FROM product_production_histories WHERE id = 1');
        $result = MasterController::realizeProduction(1, 1, ProductionRealization::today(), 2);
        $row = Database::selectOne('SELECT * FROM product_production_histories WHERE id = 1');

        self::assertSame(200, $result['status']);
        self::assertSame('terealisasi', $row['status']);
        self::assertSame(ProductionRealization::today(), $row['tanggal_akhir_aktual']);
        self::assertSame($planned['tanggal_awal_rencana'], $row['tanggal_awal_rencana']);
        self::assertSame($planned['tanggal_akhir_rencana'], $row['tanggal_akhir_rencana']);
        self::assertSame(2, (int) $row['direalisasi_oleh']);
        self::assertNotEmpty($row['direalisasi_pada']);
    }

    public function test_duplicate_realization_is_rejected_with_conflict(): void
    {
        MasterController::realizeProduction(1, 1, ProductionRealization::today(), 2);
        $second = MasterController::realizeProduction(1, 1, ProductionRealization::today(), 2);

        self::assertSame(409, $second['status']);
        self::assertSame('Produksi ini sudah direalisasi.', $second['body']['error']);
    }

    public function test_realization_date_before_planned_start_is_rejected(): void
    {
        $start = Database::selectOne('SELECT tanggal_awal_rencana FROM product_production_histories WHERE id = 1')['tanggal_awal_rencana'];
        $before = (new \DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d');

        self::assertNotNull(ProductionRealization::validateDate($before, $start));
        self::assertSame(422, MasterController::realizeProduction(1, 1, $before, 2)['status']);
    }

    public function test_realization_date_in_the_future_is_rejected(): void
    {
        $future = (new \DateTimeImmutable(ProductionRealization::today()))->modify('+1 day')->format('Y-m-d');

        self::assertStringContainsString('masa depan', ProductionRealization::validateDate($future, '2026-01-01'));
    }

    public function test_schedule_difference_handles_month_and_year_boundaries(): void
    {
        self::assertSame(['label' => 'Terlambat 2 hari', 'tone' => 'danger', 'days' => 2], ProductionRealization::scheduleDifference('2026-12-31', '2027-01-02'));
        self::assertSame(['label' => 'Tepat waktu', 'tone' => 'success', 'days' => 0], ProductionRealization::scheduleDifference('2026-12-31', '2026-12-31'));
        self::assertSame(['label' => 'Lebih cepat 2 hari', 'tone' => 'success', 'days' => 2], ProductionRealization::scheduleDifference('2027-01-01', '2026-12-30'));
    }

    public function test_indonesian_date_and_quantity_display_format(): void
    {
        self::assertSame('08 Des 2026', ProductionRealization::formatIndonesianDate('2026-12-08'));
        self::assertSame('2.500', ProductionRealization::formatIndonesianQuantity(2500));
    }
}
