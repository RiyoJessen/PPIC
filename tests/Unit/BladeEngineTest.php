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

    public function test_forecast_needs_table_displays_existing_source_for_each_row(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);
        self::assertIsString($template);
        self::assertSame(
            1,
            preg_match('/<table[^>]*id="combinedNeedsTable"[^>]*>.*?<tbody>(.*?)<\/tbody>/s', $template, $matches)
        );
        self::assertStringContainsString('id="combinedSearch"', $template);
        self::assertStringNotContainsString('data-combined-source-filter', $template);
        self::assertStringContainsString('data-combined-filter-toggle="source"', $template);
        self::assertStringContainsString("{ label: 'Semua Data', value: 'all' }", $template);
        self::assertStringContainsString("{ label: 'Forecast', value: 'forecast' }", $template);
        self::assertStringContainsString("{ label: 'Kebutuhan Sales', value: 'sales' }", $template);
        self::assertStringNotContainsString('data-combined-sort-toggle="source"', $template);
        self::assertStringNotContainsString('data-combined-sort="productCode"', $template);
        self::assertStringContainsString('currentSourceFilter === \'all\' || row.dataset.source === currentSourceFilter', $template);
        self::assertStringContainsString('Sumber Data <i class="fas fa-caret-down small text-secondary"', $template);
        foreach (['productName', 'quantity'] as $sortKey) {
            self::assertStringContainsString('data-combined-sort="'.$sortKey.'"', $template);
        }
        self::assertLessThan(
            strpos($template, 'const matches = orderedRows.filter'),
            strpos($template, 'orderedRows.sort')
        );
        self::assertLessThan(
            strpos($template, 'matches.slice(start, start + pageSize)'),
            strpos($template, 'const matches = orderedRows.filter')
        );

        $combined_rows = [
            [
                'source' => 'forecast',
                'id' => 11,
                'display_id' => 'FC-11-2026-01',
                'product_code' => 'P-F',
                'product_name' => 'Forecast Product',
                'quantity' => 1200,
                'period' => '2026-01',
                'status' => 'forecast',
            ],
            [
                'source' => 'sales',
                'id' => 12,
                'display_id' => 'SO-12',
                'product_code' => 'P-S',
                'product_name' => 'Sales Product',
                'customer_name' => 'Customer',
                'quantity' => 500,
                'period' => '2026-02',
                'status' => 'quotation',
            ],
        ];
        $combined_page = 1;
        $combined_per_page = 40;
        $year = 2026;
        $detailReturnTo = '/forecast-sales?section=needs&year=2026';

        ob_start();
        eval('?>'.BladeEngine::compile($matches[1]));
        $renderedBody = ob_get_clean();

        self::assertSame(1, substr_count($renderedBody, '>Forecast</td>'));
        self::assertSame(1, substr_count($renderedBody, '>Kebutuhan Sales</td>'));
    }

    public function test_forecast_detail_keeps_edit_controls_in_header_and_uses_automatic_activity_notes(): void
    {
        $detailPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'detail.blade.php';
        $detailTemplate = file_get_contents($detailPath);
        self::assertIsString($detailTemplate);
        $forecastStart = strpos($detailTemplate, '<?php if ($isForecast): ?>');
        $salesBranchStart = strpos($detailTemplate, '    <?php else: ?>'."\n".'    <?php'."\n".'    $saleMonth =');
        self::assertNotFalse($forecastStart);
        self::assertNotFalse($salesBranchStart);
        $forecastBranch = substr($detailTemplate, $forecastStart, $salesBranchStart - $forecastStart);

        self::assertStringContainsString('Mode pengeditan Forecast', $forecastBranch);
        self::assertStringContainsString('Simpan Perubahan', $forecastBranch);
        self::assertStringContainsString('>Batal</a>', $forecastBranch);
        self::assertStringNotContainsString('forecast-edit-toolbar', $forecastBranch);
        self::assertStringNotContainsString('<textarea name="notes"', $forecastBranch);

        $forecastPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $forecastTemplate = file_get_contents($forecastPath);
        self::assertIsString($forecastTemplate);
        self::assertStringNotContainsString('name="uploader_name"', $forecastTemplate);
    }

    public function test_bom_table_places_production_estimate_after_status(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'master'
            .DIRECTORY_SEPARATOR.'boms.blade.php';
        $template = file_get_contents($viewPath);

        self::assertIsString($template);
        self::assertSame(
            1,
            preg_match('/<table class="table formula-table unified-variant-table.*?<thead>(.*?)<\/thead>/s', $template, $matches)
        );
        self::assertLessThan(
            strpos($matches[1], '<th class="text-end text-nowrap">Estimasi Produksi (Kg)</th>'),
            strpos($matches[1], '<th class="text-center">Status</th>')
        );
        self::assertStringContainsString("production_capacity_kg", $template);
        self::assertStringContainsString(": '—'", $template);
    }

    public function test_finish_good_production_history_renders_planned_dates_and_realization_controls(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'master'
            .DIRECTORY_SEPARATOR.'product_detail.blade.php';
        $template = file_get_contents($viewPath);

        self::assertIsString($template);
        self::assertSame(
            1,
            preg_match('/<h2>Riwayat Produksi<\/h2>.*?<thead>(.*?)<\/thead>/s', $template, $matches)
        );
        self::assertLessThan(
            strpos($matches[1], 'data-sort-key="activity"'),
            strpos($matches[1], 'data-sort-key="version"')
        );
        self::assertSame(5, preg_match_all('/data-sort-key="(?:start|end|quantity|version|activity)"/', $matches[1]));
        self::assertStringContainsString('colspan="6"', $template);
        self::assertStringContainsString('tanggal_awal_rencana', $template);
        self::assertStringContainsString('tanggal_akhir_rencana', $template);
        self::assertStringContainsString('tanggal_akhir_aktual', $template);
        self::assertStringContainsString('data-realize-button', $template);
        self::assertStringContainsString('Realisasi produksi', $template);
        self::assertStringContainsString('scope="col"', $template);
        self::assertStringContainsString('compareVersion', $template);
        self::assertStringContainsString('data-sort-end', $template);
    }

    public function test_finish_good_stock_and_raw_material_tables_have_independent_sort_columns(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'master'
            .DIRECTORY_SEPARATOR.'product_detail.blade.php';
        $template = file_get_contents($viewPath);

        self::assertIsString($template);
        self::assertSame(1, preg_match('/<section class="material-detail-section raw-material-usage-section".*?<\/section>/s', $template, $rawSection));
        self::assertSame(1, preg_match('/<section class="material-detail-section stock-movement-history-section".*?<\/section>/s', $template, $stockSection));
        preg_match_all('/data-sort-key="([^"]+)"/', $rawSection[0], $rawSortKeys);
        preg_match_all('/data-sort-key="([^"]+)"/', $stockSection[0], $stockSortKeys);
        self::assertSame(['name', 'version', 'quantity'], $rawSortKeys[1]);
        self::assertSame(['transaction', 'activity', 'quantity', 'stock'], $stockSortKeys[1]);
        self::assertSame(6, preg_match_all('/data-sort-direction="/', $rawSection[0]));
        self::assertSame(8, preg_match_all('/data-sort-direction="/', $stockSection[0]));
        self::assertStringContainsString('data-sort-transaction', $stockSection[0]);
        self::assertStringContainsString('data-sort-stock', $stockSection[0]);
        self::assertStringContainsString('data-sort-version', $rawSection[0]);
        self::assertStringContainsString('data-sort-quantity', $rawSection[0]);
        self::assertStringContainsString('versionSortValue', $template);
        self::assertStringContainsString('data-sort-activity', $stockSection[0]);
        self::assertStringContainsString('Barang Masuk', $stockSection[0]);
        self::assertStringContainsString('Barang Keluar', $stockSection[0]);
        self::assertStringContainsString('A – Z', $rawSection[0]);
        self::assertStringContainsString('Terkecil – Terbesar', $stockSection[0]);
    }

    public function test_forecast_and_realization_kpis_show_overall_and_monthly_quantities_in_kg(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);

        self::assertIsString($template);
        $kpiStart = strpos($template, '<div class="sales-forecast-kpis border-bottom">');
        $chartStart = strpos($template, '<!-- ============ 2. GRAFIK', $kpiStart);
        self::assertNotFalse($kpiStart);
        self::assertNotFalse($chartStart);
        $kpis = substr($template, $kpiStart, $chartStart - $kpiStart);

        self::assertStringContainsString('Forecast Secara Keseluruhan · ', $kpis);
        self::assertStringContainsString('Realisasi Secara Keseluruhan · ', $kpis);
        self::assertStringContainsString('$forecast_period_total', $kpis);
        self::assertStringContainsString('$realization_period_total', $kpis);
        self::assertStringContainsString('$selectedForecastMonth !==', $kpis);
        self::assertStringContainsString('$monthNames[(int) substr($selectedForecastMonth, 5, 2) - 1]', $kpis);
        self::assertStringNotContainsString('comparison_chart_forecast_total', $kpis);
        self::assertStringNotContainsString('comparison_chart_realization_total', $kpis);
        self::assertStringNotContainsString('Rp', $kpis);
        self::assertStringNotContainsString("' rb'", $template);
        self::assertStringNotContainsString("' jt'", $template);
        self::assertStringContainsString("number_format(\$quantity, 2, ',', '.')", $template);
        self::assertStringContainsString(".' Kg'", $template);
        self::assertSame(2, substr_count($template, "text: 'Kuantitas (Kg)'"));
    }

    public function test_sales_document_detail_renders_grouped_documents_and_blank_realization_metrics(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'detail.blade.php';
        $template = file_get_contents($viewPath);
        self::assertIsString($template);
        $template = str_replace("\r\n", "\n", $template);
        $salesBranchMarker = "    <?php else: ?>\n    <?php\n    \$saleMonth =";
        $salesBranchStart = strpos($template, $salesBranchMarker);
        self::assertNotFalse($salesBranchStart);
        $branchContentStart = $salesBranchStart + strlen('    <?php else: ?>');
        $branchEnd = strrpos($template, "\n    <?php endif; ?>\n</div>");
        self::assertNotFalse($branchEnd);
        $salesBranch = substr($template, $branchContentStart, $branchEnd - $branchContentStart);

        $escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $record = [
            'product_code' => 'PRD-2',
            'product_name' => 'VASLINA 680 M',
            'product_unit' => 'Kg',
            'sale_month' => '2026-12',
        ];
        $sales_document_types = ['quotation', 'sales_order'];
        $sales_documents = [
            [
                'doc_number' => 'SO-202612-0002',
                'doc_type' => 'sales_order',
                'status' => 'confirmed_so',
                'customer_name' => 'PT SM',
                'quantity' => 2800,
                'total_amount' => 40000000,
            ],
            [
                'doc_number' => 'QT-202612-0005',
                'doc_type' => 'quotation',
                'status' => 'quotation',
                'customer_name' => 'PT Nusantara Cipta',
                'quantity' => 4000,
                'total_amount' => 38500000,
            ],
        ];
        $sales_summary_quantity = 6800;
        $sales_summary_total = 78500000;

        ob_start();
        eval('?>'.BladeEngine::compile($salesBranch));
        $rendered = ob_get_clean();

        self::assertStringContainsString('VASLINA 680 M', $rendered);
        self::assertStringContainsString('Desember 2026', $rendered);
        self::assertStringContainsString('6.800 Kg', $rendered);
        self::assertStringContainsString('SO-202612-0002', $rendered);
        self::assertStringContainsString('QT-202612-0005', $rendered);
        self::assertSame(2, substr_count($rendered, 'data-document-kind='));
        self::assertSame(
            3,
            preg_match_all('/<span>(?:Realisasi|Selisih|Persentase error)<\/span>\s*<strong><\/strong>/', $rendered)
        );
        self::assertStringContainsString('<td></td>', $rendered);
    }

    public function test_sales_history_sorting_is_available_only_on_supported_headers(): void
    {
        $viewPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'sales'
            .DIRECTORY_SEPARATOR.'forecast.blade.php';
        $template = file_get_contents($viewPath);
        self::assertIsString($template);
        self::assertSame(
            1,
            preg_match('/<table[^>]*id="bigquerySalesHistoryTable"[^>]*>.*?<thead[^>]*>(.*?)<\/thead>/s', $template, $matches)
        );

        $headers = $matches[1];
        self::assertSame(4, substr_count($headers, 'data-bq-history-sort='));
        foreach ([
            'product' => 'text',
            'customer' => 'text',
            'quantity' => 'number',
            'revenue' => 'number',
        ] as $field => $type) {
            self::assertStringContainsString(
                'data-bq-history-sort="'.$field.'" data-sort-type="'.$type.'"',
                $headers
            );
        }
        self::assertMatchesRegularExpression(
            '/<input\s+type="hidden"\s+id="bigquerySalesHistorySort"\s+name="bq_sort"/',
            $template
        );
        self::assertDoesNotMatchRegularExpression(
            '/<select[^>]*id="bigquerySalesHistorySort"/',
            $template
        );
        foreach (['A – Z', 'Z – A', 'Terkecil – Terbesar', 'Terbesar – Terkecil', 'Reset urutan'] as $label) {
            self::assertStringContainsString($label, $template);
        }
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
