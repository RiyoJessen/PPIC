<?php

namespace Tests\Unit;

use App\Http\Controllers\SalesForecastController;
use App\Services\BigQueryService;
use PHPUnit\Framework\TestCase;

class SalesForecastEvaluationTest extends TestCase
{
    public function test_overforecast_uses_forecast_as_error_denominator(): void
    {
        $metrics = SalesForecastController::calculateEvaluationMetrics(1000, 800);

        self::assertSame(200.0, $metrics['difference']);
        self::assertSame(20.0, $metrics['error_percentage']);
        self::assertSame('Overforecast', $metrics['evaluation']);
    }

    public function test_underforecast_uses_realization_as_error_denominator(): void
    {
        $metrics = SalesForecastController::calculateEvaluationMetrics(1000, 1200);

        self::assertSame(-200.0, $metrics['difference']);
        self::assertSame(16.67, $metrics['error_percentage']);
        self::assertSame('Underforecast', $metrics['evaluation']);
    }

    public function test_zero_forecast_and_realization_is_balanced(): void
    {
        $metrics = SalesForecastController::calculateEvaluationMetrics(0, 0);

        self::assertSame(0.0, $metrics['error_percentage']);
        self::assertSame('Sesuai', $metrics['evaluation']);
    }

    public function test_forecast_realization_rows_sum_kg_by_month_and_exclude_other_periods(): void
    {
        $monthData = SalesForecastController::mapForecastRealizationRows([
            ['sales_month' => '2026-09', 'quantity_kg' => '1250.5'],
            ['sales_month' => '2026-09', 'quantity_kg' => '250.25'],
            ['sales_month' => '2026-04', 'quantity_kg' => '50'],
            ['sales_month' => '2025-09', 'quantity_kg' => '9000'],
        ]);

        self::assertSame(1500.75, $monthData['2026-09']);
        self::assertSame(50.0, $monthData['2026-04']);
        self::assertSame(0.0, $monthData['2026-05']);
        self::assertSame(0.0, $monthData['2026-08']);
        self::assertSame(0.0, $monthData['2026-12']);
        self::assertCount(12, $monthData);
    }

    public function test_unavailable_bigquery_realization_is_not_evaluated_as_zero(): void
    {
        $evaluation = SalesForecastController::buildForecastEvaluation(
            1000,
            null,
            'Kg',
            'Data realisasi BigQuery tidak tersedia.'
        );

        self::assertNull($evaluation['realization_quantity']);
        self::assertNull($evaluation['difference']);
        self::assertNull($evaluation['error_percentage']);
        self::assertSame('Tidak tersedia', $evaluation['evaluation']);
        self::assertSame('Data realisasi BigQuery tidak tersedia.', $evaluation['insight']);
    }

    public function test_successful_query_without_transactions_is_evaluated_as_zero(): void
    {
        $monthData = SalesForecastController::mapForecastRealizationRows([]);
        $evaluation = SalesForecastController::buildForecastEvaluation(1000, $monthData['2026-09'], 'Kg', '');

        self::assertSame(0.0, $evaluation['realization_quantity']);
        self::assertSame(1000.0, $evaluation['difference']);
        self::assertSame(100.0, $evaluation['error_percentage']);
    }

    public function test_comparison_chart_uses_unique_forecast_product_codes_and_all_calendar_months(): void
    {
        $bigQueryService = $this->createMock(BigQueryService::class);
        $bigQueryService->expects(self::once())
            ->method('getSalesHistoryByProductsAndMonth')
            ->with(['1', '2'], '2026-01-01', '2027-01-01')
            ->willReturn([
                ['product_number' => '1', 'sales_month' => '2026-05', 'quantity_kg' => '10.5'],
                ['product_number' => '1', 'sales_month' => '2026-09', 'quantity_kg' => '7'],
                ['product_number' => '1', 'sales_month' => '2025-09', 'quantity_kg' => '999'],
                ['product_number' => '2', 'sales_month' => '2026-05', 'quantity_kg' => '2.5'],
            ]);

        $chart = SalesForecastController::buildForecastComparisonChart([
            ['id' => 1, 'forecast_year' => 2026, 'product_id' => 1, 'product_code' => '0001', 'm5' => 100, 'm6' => 200, 'm9' => 300],
            ['id' => 2, 'forecast_year' => 2026, 'product_id' => 2, 'product_code' => '2', 'm5' => 50, 'm9' => 75],
            ['forecast_year' => 2025, 'product_id' => 3, 'product_code' => '3', 'm5' => 999],
        ], null, $bigQueryService);

        self::assertSame([
            'Januari 2026', 'Februari 2026', 'Maret 2026', 'April 2026', 'Mei 2026', 'Juni 2026',
            'Juli 2026', 'Agustus 2026', 'September 2026', 'Oktober 2026', 'November 2026', 'Desember 2026',
        ], $chart['labels']);
        self::assertSame([0.0, 0.0, 0.0, 0.0, 150.0, 200.0, 0.0, 0.0, 375.0, 0.0, 0.0, 0.0], $chart['forecast']);
        self::assertSame([0.0, 0.0, 0.0, 0.0, 13.0, 0.0, 0.0, 0.0, 7.0, 0.0, 0.0, 0.0], $chart['realization']);
        self::assertSame(725.0, $chart['forecast_total']);
        self::assertSame(20.0, $chart['realization_total']);
        self::assertCount(count($chart['labels']), $chart['forecast']);
        self::assertCount(count($chart['labels']), $chart['realization']);
        self::assertTrue($chart['realization_available']);
    }

    public function test_comparison_chart_does_not_report_failed_bigquery_as_zero_realization(): void
    {
        $bigQueryService = $this->createMock(BigQueryService::class);
        $bigQueryService->expects(self::once())
            ->method('getSalesHistoryByProductsAndMonth')
            ->with(['1'], '2026-01-01', '2027-01-01')
            ->willThrowException(new \RuntimeException('BigQuery unavailable'));

        $chart = SalesForecastController::buildForecastComparisonChart([
            ['forecast_year' => 2026, 'product_id' => 1, 'product_code' => '1', 'm5' => 100],
        ], null, $bigQueryService);

        self::assertFalse($chart['realization_available']);
        self::assertSame([], $chart['realization']);
        self::assertSame([0.0, 0.0, 0.0, 0.0, 100.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0], $chart['forecast']);
        self::assertSame(100.0, $chart['forecast_total']);
        self::assertNull($chart['realization_total']);
        self::assertNotSame('', $chart['realization_status_message']);
    }

    public function test_comparison_totals_follow_selected_month_or_all_periods(): void
    {
        $chart = [
            'year' => 2026,
            'forecast' => [10.0, 20.0, 0.0],
            'realization' => [5.0, 7.0, 0.0],
            'forecast_total' => 30.0,
            'realization_total' => 12.0,
            'realization_available' => true,
        ];

        self::assertSame(
            ['forecast' => 20.0, 'realization' => 7.0],
            SalesForecastController::selectForecastComparisonTotals($chart, '2026-02')
        );
        self::assertSame(
            ['forecast' => 30.0, 'realization' => 12.0],
            SalesForecastController::selectForecastComparisonTotals($chart, null)
        );
        self::assertSame(
            ['forecast' => 30.0, 'realization' => 12.0],
            SalesForecastController::selectForecastComparisonTotals($chart, '2025-02')
        );

        $chart['realization_available'] = false;
        $chart['realization_total'] = null;
        self::assertSame(
            ['forecast' => 20.0, 'realization' => null],
            SalesForecastController::selectForecastComparisonTotals($chart, '2026-02')
        );
        self::assertSame(
            ['forecast' => 30.0, 'realization' => null],
            SalesForecastController::selectForecastComparisonTotals($chart, null)
        );
    }

    public function test_latest_forecast_record_is_counted_once_per_product_and_year(): void
    {
        $bigQueryService = $this->createMock(BigQueryService::class);
        $bigQueryService->expects(self::once())
            ->method('getSalesHistoryByProductsAndMonth')
            ->with(['1'], '2026-01-01', '2027-01-01')
            ->willReturn([]);

        $chart = SalesForecastController::buildForecastComparisonChart([
            ['id' => 2, 'forecast_year' => 2026, 'product_id' => 1, 'product_code' => '1', 'm5' => 30],
            ['id' => 1, 'forecast_year' => 2026, 'product_id' => 1, 'product_code' => '1', 'm5' => 90],
        ], null, $bigQueryService);

        self::assertSame(30.0, $chart['forecast_total']);
        self::assertSame(30.0, $chart['forecast'][4]);
    }

    public function test_period_cards_aggregate_all_products_even_when_chart_is_product_filtered(): void
    {
        $bigQueryService = $this->createMock(BigQueryService::class);
        $bigQueryService->expects(self::once())
            ->method('getSalesHistoryByProductsAndMonth')
            ->with(['1', '2'], '2026-01-01', '2027-01-01')
            ->willReturn([
                ['product_number' => '1', 'sales_month' => '2026-05', 'quantity_kg' => '4'],
                ['product_number' => '2', 'sales_month' => '2026-05', 'quantity_kg' => '6'],
            ]);

        $chart = SalesForecastController::buildForecastComparisonChart([
            ['id' => 1, 'forecast_year' => 2026, 'product_id' => 1, 'product_code' => '1', 'm5' => 10],
            ['id' => 2, 'forecast_year' => 2026, 'product_id' => 2, 'product_code' => '2', 'm5' => 20],
        ], 1, $bigQueryService);

        self::assertSame(10.0, $chart['forecast'][4]);
        self::assertSame(4.0, $chart['realization'][4]);
        self::assertSame(30.0, $chart['forecast_all'][4]);
        self::assertSame(10.0, $chart['realization_all'][4]);
        self::assertSame(30.0, $chart['forecast_total']);
        self::assertSame(10.0, $chart['realization_total']);
        self::assertSame(
            ['forecast' => 30.0, 'realization' => 10.0],
            SalesForecastController::selectForecastComparisonTotals($chart, '2026-05')
        );
    }

    public function test_realization_total_includes_master_products_without_forecast_rows(): void
    {
        $bigQueryService = $this->createMock(BigQueryService::class);
        $bigQueryService->expects(self::once())
            ->method('getSalesHistoryByProductsAndMonth')
            ->with(['1', '2'], '2026-01-01', '2027-01-01')
            ->willReturn([
                ['product_number' => '1', 'sales_month' => '2026-05', 'quantity_kg' => '4'],
                ['product_number' => '2', 'sales_month' => '2026-05', 'quantity_kg' => '6'],
            ]);

        $chart = SalesForecastController::buildForecastComparisonChart([
            ['id' => 1, 'forecast_year' => 2026, 'product_id' => 1, 'product_code' => '1', 'm5' => 10],
        ], null, $bigQueryService, 2026, [
            ['id' => 1, 'code' => '1'],
            ['id' => 2, 'code' => '2'],
        ]);

        self::assertSame(10.0, $chart['forecast_total']);
        self::assertSame(10.0, $chart['realization_all'][4]);
        self::assertSame(10.0, $chart['realization_total']);
    }
}
