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
        self::assertCount(count($result['bq_history_month_labels']), $result['bq_history_month_totals']);
        self::assertSame([
            'total_sales_tons' => 6.5,
            'transaction_count' => 3,
        ], $result['history_summary']);
        self::assertSame('September 2025 - November 2025', $result['bq_history_period_label']);
    }

    public function test_page_rows_reach_view_unchanged_with_requested_filter_and_offset(): void
    {
        $diagnosticId = '0123456789abcdef';
        $filters = [
            'start_date' => '2026-05-01',
            'end_date' => '2026-09-30',
            'search' => 'resin',
        ];
        $rows = [];
        for ($index = 0; $index < 50; $index++) {
            $rows[] = [
                'PRODUCT_NUMBER' => 'P-'.$index,
                'PRODUCT_NAME' => 'Product '.$index,
                'DATA_DATE' => '2026-09-01',
                'CUSTOMER' => 'C-'.$index,
                'CUSTOMER_NAME' => 'Customer '.$index,
                'QTY_DELIVERED' => '1',
                'UN_INVOICE_QTY' => 'KG',
                'QTY_DELIVERED_KG' => '1',
                'NET_REVENUE' => '1',
                'total_count' => '120',
            ];
        }

        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesHistoryDateRange', 'getSalesHistoryStatistics', 'getSalesHistoryPage'])
            ->getMock();
        $service->method('getSalesHistoryDateRange')->willReturn([
            'start_date' => '2025-09-01',
            'end_date' => '2026-09-30',
        ]);
        $service->method('getSalesHistoryStatistics')->willReturn([
            ['period' => '__TOTAL__', 'total_sales_tons' => '1', 'transaction_count' => '1'],
        ]);
        $service->expects(self::once())
            ->method('getSalesHistoryPage')
            ->with($filters, 50, 50, $diagnosticId, 'revenue-desc')
            ->willReturn($rows);

        $result = SalesHistoryController::index(
            'resin',
            '2026-05-01',
            '2026-09-30',
            2,
            $service,
            $diagnosticId,
            'revenue-desc'
        );

        self::assertSame($diagnosticId, $result['bq_history_diagnostic_id']);
        self::assertSame('revenue-desc', $result['bq_history_sort']);
        self::assertSame(50, count($result['bq_history_rows']));
        self::assertSame(120, $result['bq_history_total']);
        self::assertSame(2, $result['bq_history_page']);
        self::assertSame('P-0', $result['bq_history_rows'][0]['PRODUCT_NUMBER']);
        self::assertArrayNotHasKey('total_count', $result['bq_history_rows'][0]);
        self::assertSame(
            ['Mei 2026', 'Juni 2026', 'Juli 2026', 'Agustus 2026', 'September 2026'],
            $result['bq_history_month_labels']
        );
        self::assertSame([0.0, 0.0, 0.0, 0.0, 0.0], $result['bq_history_month_totals']);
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

    public function test_statistics_failure_discards_all_history_payloads(): void
    {
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesHistoryDateRange', 'getSalesHistoryStatistics', 'getSalesHistoryPage'])
            ->getMock();
        $service->method('getSalesHistoryDateRange')->willReturn([
            'start_date' => '2025-09-01',
            'end_date' => '2026-09-30',
        ]);
        $service->method('getSalesHistoryStatistics')->willThrowException(new \RuntimeException('temporary connection failure'));
        $service->expects(self::never())->method('getSalesHistoryPage');

        $result = SalesHistoryController::index(null, null, null, null, $service, '0123456789abcdef');

        self::assertFalse($result['bq_history_available']);
        self::assertSame([], $result['bq_history_rows']);
        self::assertSame([], $result['bq_history_month_labels']);
        self::assertSame([], $result['bq_history_month_totals']);
        self::assertNull($result['history_summary']);
        self::assertStringContainsString('tidak berhasil dimuat', $result['bq_history_error']);
    }

    public function test_page_failure_discards_statistics_to_keep_table_and_chart_consistent(): void
    {
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesHistoryDateRange', 'getSalesHistoryStatistics', 'getSalesHistoryPage'])
            ->getMock();
        $service->method('getSalesHistoryDateRange')->willReturn([
            'start_date' => '2025-09-01',
            'end_date' => '2026-09-30',
        ]);
        $service->method('getSalesHistoryStatistics')->willReturn([
            ['period' => '2026-09', 'total_sales_tons' => '4.5', 'transaction_count' => '1'],
            ['period' => '__TOTAL__', 'total_sales_tons' => '4.5', 'transaction_count' => '1'],
        ]);
        $service->method('getSalesHistoryPage')->willThrowException(new \RuntimeException('temporary connection failure'));

        $result = SalesHistoryController::index(null, null, null, null, $service, 'fedcba9876543210');

        self::assertFalse($result['bq_history_available']);
        self::assertSame([], $result['bq_history_rows']);
        self::assertSame([], $result['bq_history_month_labels']);
        self::assertSame([], $result['bq_history_month_totals']);
        self::assertNull($result['history_summary']);
        self::assertNotEmpty($result['bq_history_error']);
    }
}
