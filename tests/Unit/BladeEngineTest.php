<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\BladeEngine;
use PHPUnit\Framework\TestCase;

class BladeEngineTest extends TestCase
{
    public function test_json_directive_outputs_valid_script_safe_json(): void
    {
        $chartData = ['September 2025', '</script><tag>'];
        $compiled = BladeEngine::compile('const chartData = @json($chartData);');

        ob_start();
        eval('?>'.$compiled);
        $output = ob_get_clean();
        $json = substr($output, strlen('const chartData = '), -1);

        self::assertSame($chartData, json_decode($json, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('@json(', $output);
        self::assertStringNotContainsString('<', $json);
    }

    public function test_forecast_chart_json_directives_are_compiled(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);

        self::assertIsString($template);
        $compiled = BladeEngine::compile($template);
        self::assertStringNotContainsString('@json(', $compiled);
        self::assertStringContainsString("const comparisonChart = document.getElementById('forecastActualBarChart');", $template);
    }

    public function test_forecast_chart_script_renders_all_chart_payloads_as_json(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);
        self::assertIsString($template);

        $scriptStart = strpos($template, "document.addEventListener('DOMContentLoaded'");
        self::assertNotFalse($scriptStart);
        $scriptEnd = strpos($template, '</script>', $scriptStart);
        self::assertNotFalse($scriptEnd);
        $script = substr($template, $scriptStart, $scriptEnd - $scriptStart);

        $comparison_chart_labels = ['<label>'];
        $comparison_chart_forecast = [10.5];
        $comparison_chart_realization = [9.25];
        $bq_history_month_labels = ['September 2025', '</script>'];
        $bq_history_month_totals = [4.5, 0.0];
        $activeSection = 'history';

        ob_start();
        eval('?>'.BladeEngine::compile($script));
        $renderedScript = ob_get_clean();

        self::assertStringNotContainsString('@json(', $renderedScript);
        self::assertStringNotContainsString('<?', $renderedScript);
        self::assertStringNotContainsString('<', $renderedScript);

        $expectedPayloads = [
            '/const chartLabels = ([^;]+);/' => $comparison_chart_labels,
            '/const forecastValues = ([^;]+);/' => $comparison_chart_forecast,
            '/const realizationValues = ([^;]+);/' => $comparison_chart_realization,
            '/const historyLabels = ([^;]+);/' => $bq_history_month_labels,
            '/const historyValues = ([^;]+);/' => [4.5, 0],
        ];
        foreach ($expectedPayloads as $pattern => $expected) {
            self::assertSame(1, preg_match($pattern, $renderedScript, $matches));
            self::assertSame($expected, json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR));
        }
        self::assertStringContainsString('labels: historyLabels', $renderedScript);
        self::assertStringContainsString('data: historyValues', $renderedScript);
        self::assertStringContainsString('stage=payload_received', $renderedScript);
        self::assertStringContainsString('stage=initialized', $renderedScript);

        $activeSection = 'needs';
        unset($bq_history_month_labels, $bq_history_month_totals);
        ob_start();
        eval('?>'.BladeEngine::compile($script));
        $needsScript = ob_get_clean();

        self::assertStringNotContainsString('<', $needsScript);
        self::assertStringNotContainsString('Undefined variable', $needsScript);
        self::assertSame(1, preg_match('/const chartLabels = (\[[^;]*\]);/', $needsScript, $matches));
        self::assertSame($comparison_chart_labels, json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_sales_history_table_renders_all_controller_rows_without_empty_state(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);
        self::assertIsString($template);
        self::assertSame(
            1,
            preg_match('/<table[^>]*id="bigquerySalesHistoryTable"[^>]*>.*?<tbody>(.*?)<\/tbody>/s', $template, $matches)
        );

        $bq_history_rows = [];
        for ($index = 0; $index < 50; $index++) {
            $bq_history_rows[] = [
                'PRODUCT_NUMBER' => 'P-'.$index,
                'PRODUCT_NAME' => 'Product '.$index,
                'DATA_DATE' => '2026-09-01',
                'CUSTOMER' => 'C-'.$index,
                'CUSTOMER_NAME' => 'Customer '.$index,
                'QTY_DELIVERED' => '1',
                'UN_INVOICE_QTY' => 'KG',
                'QTY_DELIVERED_KG' => '1',
                'NET_REVENUE' => '1',
            ];
        }
        $bq_history_error = null;
        $bq_history_diagnostic_id = '0123456789abcdef';
        $bqFirstRow = 1;

        ob_start();
        eval('?>'.BladeEngine::compile($matches[1]));
        $renderedBody = ob_get_clean();

        self::assertSame(50, substr_count($renderedBody, 'data-bq-history-row="1"'));
        self::assertStringNotContainsString('Tidak ada data penjualan BigQuery', $renderedBody);

        $bq_history_rows = [];
        $bq_history_error = 'Data Riwayat Penjualan tidak berhasil dimuat dari BigQuery.';
        ob_start();
        eval('?>'.BladeEngine::compile($matches[1]));
        $errorBody = ob_get_clean();

        self::assertStringContainsString($bq_history_error, $errorBody);
        self::assertStringNotContainsString('Tidak ada data penjualan BigQuery yang sesuai', $errorBody);
    }

    public function test_sales_history_date_filters_keep_daily_inputs_and_request_names(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);

        self::assertIsString($template);
        self::assertStringContainsString('id="bigquerySalesStartDate"', $template);
        self::assertStringContainsString('name="bq_start_date"', $template);
        self::assertStringContainsString('id="bigquerySalesEndDate"', $template);
        self::assertStringContainsString('name="bq_end_date"', $template);
        self::assertSame(2, preg_match_all('/type="date"/', $template));
        self::assertSame(2, preg_match_all('/^\s*data-native-date\s*$/m', $template));
        self::assertSame(2, preg_match_all('/<button\b[^>]*\bdata-calendar-clear\b[^>]*>.*?<\/button>/s', $template));
        self::assertStringContainsString('sales-history-date-control', $template);
    }

}
