<?php

namespace Tests\Unit;

use App\Http\Controllers\SalesForecastController;
use PHPUnit\Framework\TestCase;

class SalesForecastNavigationTest extends TestCase
{
    public function test_detail_back_url_preserves_forecast_list_context(): void
    {
        $backUrl = SalesForecastController::resolveDetailBackUrl(
            '/forecast-sales?section=needs&year=2026&period_start=2026-05&period_end=2026-05&source=forecast&search=ABC+1&page=2',
            'forecast',
            '2026-05'
        );

        self::assertSame(
            '/forecast-sales?section=needs&year=2026&source=forecast&period_start=2026-05&period_end=2026-05&search=ABC+1&page=2',
            $backUrl
        );
    }

    public function test_direct_detail_falls_back_to_its_month(): void
    {
        $backUrl = SalesForecastController::resolveDetailBackUrl(null, 'forecast', '2026-07');

        self::assertSame(
            '/forecast-sales?section=needs&year=2026&period_start=2026-07&period_end=2026-07&source=forecast',
            $backUrl
        );
    }

    public function test_external_return_url_is_rejected_and_uses_month_fallback(): void
    {
        $backUrl = SalesForecastController::resolveDetailBackUrl(
            '//example.com/forecast-sales?section=needs&year=2025',
            'forecast',
            '2026-08'
        );

        self::assertSame(
            '/forecast-sales?section=needs&year=2026&period_start=2026-08&period_end=2026-08&source=forecast',
            $backUrl
        );
    }
}
