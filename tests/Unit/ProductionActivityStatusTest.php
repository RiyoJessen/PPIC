<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ProductionActivityStatus;
use PHPUnit\Framework\TestCase;

class ProductionActivityStatusTest extends TestCase
{
    public function test_identifies_in_progress_only_when_start_exists_and_final_result_is_missing(): void
    {
        self::assertSame('in_progress', ProductionActivityStatus::fromRecord([
            'production_started_at' => '2026-12-10 08:00:00',
            'production_finished_at' => null,
            'quantity' => null,
        ]));
    }

    public function test_identifies_completed_only_when_start_finish_and_final_quantity_exist(): void
    {
        self::assertSame('completed', ProductionActivityStatus::fromRecord([
            'production_started_at' => '2026-12-10 08:00:00',
            'production_finished_at' => '2026-12-10 12:00:00',
            'quantity' => 250,
        ]));
    }

    public function test_does_not_infer_status_from_finish_date_or_produced_at_alone(): void
    {
        self::assertNull(ProductionActivityStatus::fromRecord([
            'production_finished_at' => '2026-12-10 12:00:00',
            'quantity' => 250,
        ]));
        self::assertNull(ProductionActivityStatus::fromRecord([
            'produced_at' => '2026-12-10 08:00:00',
            'quantity' => 250,
        ]));
    }

    public function test_returns_unknown_for_invalid_or_incomplete_production_data(): void
    {
        self::assertNull(ProductionActivityStatus::fromRecord([
            'production_started_at' => 'not-a-date',
            'production_finished_at' => null,
            'quantity' => null,
        ]));
        self::assertNull(ProductionActivityStatus::fromRecord([
            'production_started_at' => '2026-12-10 08:00:00',
            'production_finished_at' => '2026-12-10 12:00:00',
            'quantity' => 'unknown',
        ]));
        self::assertNull(ProductionActivityStatus::fromRecord([
            'production_started_at' => '2026-12-10 08:00:00',
            'production_finished_at' => null,
            'quantity' => 0,
        ]));
    }
}
