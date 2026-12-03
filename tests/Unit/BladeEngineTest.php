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
            '/labels: (\[[^\r\n]*\]),/' => $bq_history_month_labels,
            '/data: (\[[^\r\n]*\]),/' => [4.5, 0],
        ];
        foreach ($expectedPayloads as $pattern => $expected) {
            self::assertSame(1, preg_match($pattern, $renderedScript, $matches));
            self::assertSame($expected, json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR));
        }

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
}
