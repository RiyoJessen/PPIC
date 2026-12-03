<?php

namespace Tests\Unit;

use App\Http\Controllers\SalesHistoryController;
use App\Services\BigQueryService;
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

    public function test_monthly_trend_uses_bigquery_totals_and_fills_missing_months(): void
    {
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesHistoryDateRange', 'getSalesHistoryStatistics', 'getSalesHistoryPage'])
            ->getMock();
        $service->method('getSalesHistoryDateRange')->willReturn([
            'start_date' => '2025-09-01',
            'end_date' => '2025-11-30',
        ]);
        $service->method('getSalesHistoryStatistics')->willReturn([
            ['period' => '2025-09', 'total_sales_tons' => '2.5', 'transaction_count' => '1'],
            ['period' => '2025-11', 'total_sales_tons' => '4.0', 'transaction_count' => '2'],
            ['period' => '__TOTAL__', 'total_sales_tons' => '6.5', 'transaction_count' => '3'],
        ]);
        $service->method('getSalesHistoryPage')->willReturn([]);

        $result = SalesHistoryController::index(null, null, null, null, $service);

        self::assertSame(['September 2025', 'Oktober 2025', 'November 2025'], $result['bq_history_month_labels']);
        self::assertSame([2.5, 0.0, 4.0], $result['bq_history_month_totals']);
        self::assertSame([
            'total_sales_tons' => 6.5,
            'transaction_count' => 3,
        ], $result['history_summary']);
        self::assertSame('September 2025 - November 2025', $result['bq_history_period_label']);
    }

    public function test_bigquery_failure_does_not_return_zero_shaped_summary(): void
    {
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesHistoryDateRange'])
            ->getMock();
        $service->method('getSalesHistoryDateRange')->willThrowException(new \RuntimeException('connection failed'));

        $result = SalesHistoryController::index(null, null, null, null, $service);

        self::assertFalse($result['bq_history_available']);
        self::assertNull($result['history_summary']);
        self::assertNotEmpty($result['bq_history_error']);
    }
}
