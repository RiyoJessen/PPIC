<?php

namespace Tests\Unit;

use App\Http\Controllers\SalesHistoryController;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SalesHistoryControllerTest extends TestCase
{
    public function test_invalid_period_date_is_rejected_before_loading_bigquery(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SalesHistoryController::index(null, '2026-02-30', '2026-09-30');
    }

    public function test_start_date_after_end_date_is_rejected_before_loading_bigquery(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SalesHistoryController::index(null, '2026-09-30', '2025-09-01');
    }
}
