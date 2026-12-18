@php
$activeSection = $_GET['section'] ?? 'needs';
if (!in_array($activeSection, ['needs', 'availability', 'history'], true)) {
$activeSection = 'needs';
}
$pageTitle = 'Pusat Kebutuhan & Forecast PPIC';
$monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober',
'November', 'Desember'];
$selectedForecastMonth = isset($period_start, $period_end)
&& $period_start === $period_end
&& preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period_start)
? $period_start
: '';
$formatSummaryQuantity = static function (float $quantity): string {
$formatted = number_format($quantity, 2, ',', '.');

return (substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted).' Kg';
};
$renderSummaryQuantityHtml = static function (float $quantity, string $prefix = ''): string {
$formatted = number_format($quantity, 2, ',', '.');
$num = substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;

return htmlspecialchars($prefix.$num, ENT_QUOTES, 'UTF-8').' <span class="sales-forecast-kpi-unit">Kg</span>';
};
$requestedChartTab = $_GET['chart_tab'] ?? '';
$initialChartTab = in_array($requestedChartTab, ['comparison', 'sales'], true)
? $requestedChartTab
: (($source_filter ?? 'all') === 'sales' ? 'sales' : 'comparison');
$explicitSourceParam = isset($_GET['source']) && is_string($_GET['source']) && in_array($_GET['source'], ['sales',
'forecast'], true)
? $_GET['source']
: null;
$effectiveSourceFilter = $explicitSourceParam !== null
? $explicitSourceParam
: ($initialChartTab === 'sales' ? 'sales' : 'forecast');
$initialVisibleRowCount = $effectiveSourceFilter === 'all'
? (int) ($combined_total ?? 0)
: count(array_filter(
$combined_rows ?? [],
static fn (array $r): bool => ($r['source'] ?? '') === $effectiveSourceFilter
));
$detailReturnQuery = ['section' => $activeSection, 'year' => (int) $year];
foreach (['product_id', 'source', 'period_start', 'period_end', 'search', 'page', 'per_page'] as $returnKey) {
if (isset($_GET[$returnKey]) && is_string($_GET[$returnKey])) {
$detailReturnQuery[$returnKey] = $_GET[$returnKey];
}
}
if ($initialChartTab === 'sales') {
$detailReturnQuery['chart_tab'] = 'sales';
}
$detailReturnTo = '/forecast-sales?'.http_build_query($detailReturnQuery);
$rowActionExtraParams = [];
if ($initialChartTab === 'sales') {
$rowActionExtraParams['chart_tab'] = 'sales';
}
if ($selectedForecastMonth !== '') {
$rowActionExtraParams['period'] = $selectedForecastMonth;
}
if (in_array($effectiveSourceFilter, ['sales', 'forecast'], true)) {
$rowActionExtraParams['source'] = $effectiveSourceFilter;
}
$rowActionExtraQuery = $rowActionExtraParams !== [] ? '&'.http_build_query($rowActionExtraParams) : '';
@endphp
@include('layouts.header')

<div class="sales-forecast-page-sticky sales-forecast-dashboard-top">
    <div class="card border-0 shadow-sm mb-3 sales-forecast-dashboard-header">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <div>
                    <h3 class="fw-bold mb-1 text-dark"><i class="fas fa-chart-line text-primary me-2"></i>Pusat
                        Kebutuhan &amp; Forecast PPIC</h3>
                </div>
                <?php if ($activeSection === 'needs'): ?>
                <div class="sales-forecast-header-actions">
                    <button type="button" class="btn sales-forecast-generate-btn" data-bs-toggle="modal" data-bs-target="#modalGenerateForecast">
                        Generate forecast <?= (int)$year ?>
                    </button>
                    <div class="dropdown">
                        <button type="button" class="btn sales-forecast-aksi-btn dropdown-toggle" id="salesForecastAksiToggle"
                            data-bs-toggle="dropdown" aria-expanded="false">
                            Aksi
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end sales-forecast-aksi-menu" aria-labelledby="salesForecastAksiToggle">
                            <li>
                                <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalAddSales">
                                    Input kebutuhan sales
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalImportForecast">
                                    Upload forecast Excel
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalBulkForecast">
                                    Edit forecast
                                </button>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#modalDeleteSalesForecast">
                                    Hapus data
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
                <?php elseif ($activeSection === 'history'): ?>
                <div class="sales-forecast-header-actions sales-history-sync-wrap">
                    <?php if (!empty($_SESSION['bq_last_synced_at'])): ?>
                    <span class="sales-history-sync-meta" title="Waktu sinkronisasi BigQuery terakhir">
                        <i class="fas fa-circle-check text-success me-1" aria-hidden="true"></i>
                        Sinkron: <?= htmlspecialchars((string) $_SESSION['bq_last_synced_at'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <?php endif; ?>
                    <form action="/forecast-sales/sync-bigquery" method="POST" class="d-inline" id="syncBigQueryHistoryForm">
                        <input type="hidden" name="year" value="<?= (int)$year ?>">
                        <input type="hidden" name="bq_start_month" id="syncBigQueryStartMonth" value="<?= htmlspecialchars((string) ($bq_history_start_month ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="bq_end_month" id="syncBigQueryEndMonth" value="<?= htmlspecialchars((string) ($bq_history_end_month ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn sales-history-sync-btn" id="syncBigQueryHistoryBtn">
                            <i class="fas fa-arrows-rotate me-1" aria-hidden="true"></i>
                            <span>Sinkronisasi BigQuery</span>
                        </button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <nav class="sales-forecast-tabs" aria-label="Navigasi Sales & Forecast">
                <a href="/forecast-sales?section=needs&year=<?= (int)$year ?>" class="btn sales-forecast-tab <?= $activeSection === 'needs' ? 'is-active' : '' ?>"
                    <?= $activeSection === 'needs' ? 'aria-current="page"' : '' ?>>
                    Kebutuhan &amp; Forecast
                </a>
                <a href="/forecast-sales?section=availability&year=<?= (int)$year ?>"
                    class="btn sales-forecast-tab <?= $activeSection === 'availability' ? 'is-active' : '' ?>" <?= $activeSection === 'availability' ? 'aria-current="page"' : '' ?>>
                    Ketersediaan Finish Good
                </a>
                <a href="/forecast-sales?section=history&year=<?= (int)$year ?>"
                    class="btn sales-forecast-tab <?= $activeSection === 'history' ? 'is-active' : '' ?>" <?= $activeSection === 'history' ? 'aria-current="page"' : '' ?>>
                    Riwayat Penjualan
                </a>
            </nav>
        </div>
    </div>

</div>

<?php if ($activeSection === 'availability'): ?>
@include('sales.partials.fg_availability')
@include('layouts.footer')
<?php return; ?>
<?php endif; ?>

<?php if ($activeSection === 'history'): ?>
@include('sales.partials.sales_history')
@include('layouts.footer')
<?php return; ?>
<?php endif; ?>

<?php if ($activeSection === 'needs'): ?>
<div class="modal fade" id="modalBulkForecast" tabindex="-1" aria-labelledby="modalBulkForecastLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered bulk-edit-modal-dialog">
        <div class="modal-content bulk-edit-modal-content">
            <form action="/forecast-sales/update-bulk" method="POST" id="bulkForecastForm">
                <input type="hidden" name="forecast_year" value="<?= (int) $year ?>">
                <input type="hidden" name="redirect_chart_tab" data-sync-chart-tab value="<?= htmlspecialchars($initialChartTab, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" id="bulkForecastMode" name="mode" value="replace">

                <div class="modal-header bulk-edit-modal-header">
                    <div class="d-flex align-items-center gap-3">
                        <span class="bulk-edit-header-icon" aria-hidden="true">
                            <i class="fas fa-pen"></i>
                        </span>
                        <div>
                            <h5 class="modal-title fw-bold mb-0" id="modalBulkForecastLabel">Edit forecast</h5>
                            <div class="bulk-edit-header-sub">Tahun <?= (int) $year ?> &middot; perubahan lewat unggahan file</div>
                        </div>
                    </div>
                </div>

                <div class="modal-body bulk-edit-modal-body">
                    <div class="mb-2">
                        <label for="bulkForecastFile" class="bulk-edit-section-label">File perubahan (CSV atau .xlsx)</label>
                        <div class="bulk-edit-dropzone" id="bulkForecastDropzone" role="button" tabindex="0"
                            aria-label="Tarik file CSV atau Excel ke sini atau klik untuk memilih file">
                            <input type="file" id="bulkForecastFile" class="visually-hidden"
                                accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                            <div class="bulk-edit-dropzone-icon" aria-hidden="true">
                                <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 15V4" />
                                    <path d="m7 9 5-5 5 5" />
                                    <path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3" />
                                </svg>
                            </div>
                            <div class="bulk-edit-dropzone-title" id="bulkForecastDropTitle">Tarik file ke sini</div>
                            <div class="bulk-edit-dropzone-sub" id="bulkForecastDropSub">
                                atau <span class="bulk-edit-pick-link">pilih file</span> &middot; .csv / .xlsx
                            </div>
                        </div>
                        <div id="bulkForecastUploadFeedback" class="small mt-2" aria-live="polite" hidden></div>
                    </div>

                    <div class="mb-3">
                        <button type="button" class="bulk-edit-template-toggle" id="bulkForecastTemplateToggle"
                            aria-expanded="false" aria-controls="bulkForecastTemplateBox">
                            Lihat format template <i class="fas fa-caret-down ms-1" aria-hidden="true"></i>
                        </button>
                        <div class="bulk-edit-template-box mt-2" id="bulkForecastTemplateBox" hidden>
                            <p class="small text-muted mb-2">
                                <strong>CSV:</strong> Kode Produk, Nama Produk (opsional), Januari sampai Desember. Kode harus terdaftar; bulan kosong tidak mengubah Forecast. <strong>XLSX</strong> mendukung format kolom yang sama atau sheet per bulan.
                            </p>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3"
                                id="bulkForecastDownloadTemplate">
                                <i class="fas fa-download me-1"></i> Unduh Template CSV
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="bulk-edit-section-label">Terapkan nilai file sebagai</div>
                        <div class="bulk-edit-mode-grid" role="radiogroup" aria-label="Mode penerapan nilai file">
                            <button type="button" class="bulk-edit-mode-card is-active" data-bulk-mode="replace"
                                role="radio" aria-checked="true">
                                <span class="bulk-edit-mode-icon"><i class="fas fa-arrow-right-arrow-left"></i></span>
                                <span class="bulk-edit-mode-title">Ganti</span>
                                <span class="bulk-edit-mode-desc">dengan nilai dari file</span>
                            </button>
                            <button type="button" class="bulk-edit-mode-card" data-bulk-mode="add"
                                role="radio" aria-checked="false">
                                <span class="bulk-edit-mode-icon"><i class="fas fa-plus"></i></span>
                                <span class="bulk-edit-mode-title">Tambahkan</span>
                                <span class="bulk-edit-mode-desc">ke nilai saat ini</span>
                            </button>
                            <button type="button" class="bulk-edit-mode-card" data-bulk-mode="subtract"
                                role="radio" aria-checked="false">
                                <span class="bulk-edit-mode-icon"><i class="fas fa-minus"></i></span>
                                <span class="bulk-edit-mode-title">Kurangi</span>
                                <span class="bulk-edit-mode-desc">dari nilai saat ini</span>
                            </button>
                        </div>
                        <div class="bulk-edit-example-bar mt-2" id="bulkForecastExample">
                            Contoh: forecast saat ini <strong>600.000</strong>, nilai file <strong>100.000</strong> &rarr; hasil <strong>100.000</strong>
                        </div>
                    </div>

                    <div class="bulk-edit-info-banner" id="bulkForecastPreview" aria-live="polite">
                        <i class="fas fa-circle-info" aria-hidden="true"></i>
                        <span id="bulkForecastPreviewText">Unggah file untuk melihat pratinjau perubahan.</span>
                    </div>

                    <div class="table-responsive bulk-edit-preview-wrap mt-3" id="bulkForecastPreviewWrap" hidden>
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode Produk</th>
                                    <th>Nama Produk</th>
                                    <th>Bulan</th>
                                    <th class="text-end">Nilai Saat Ini</th>
                                    <th class="text-end">Nilai File</th>
                                    <th class="text-end">Hasil</th>
                                </tr>
                            </thead>
                            <tbody id="bulkForecastPreviewRows"></tbody>
                        </table>
                    </div>
                    <div id="bulkForecastChanges"></div>
                </div>

                <div class="modal-footer bulk-edit-modal-footer">
                    <button type="button" class="btn bulk-edit-cancel-btn" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn bulk-edit-submit-btn" id="bulkForecastSubmit" disabled>
                        Simpan perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($activeSection === 'needs'): ?>

<div class="card border-0 shadow-sm mb-4 sales-forecast-dashboard-main" data-kpi-mode="<?= $initialChartTab === 'sales' ? 'sales' : 'comparison' ?>">
    <div class="card-header bg-white py-3">
        <?php
            $allMonthQuery = ['section' => 'needs', 'year' => (int) $year];
            if ($initialChartTab === 'sales') $allMonthQuery['chart_tab'] = 'sales';
            if ($selected_product_id !== null) $allMonthQuery['product_id'] = (int) $selected_product_id;
            if ($search !== '') $allMonthQuery['search'] = $search;
            $allMonthsHref = '/forecast-sales?'.http_build_query($allMonthQuery);
        ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <nav class="d-flex flex-nowrap gap-2 overflow-auto pb-1 sales-forecast-months"
                aria-label="Pilih bulan forecast" data-month-nav data-all-months-url="<?= htmlspecialchars($allMonthsHref, ENT_QUOTES, 'UTF-8') ?>"
                data-selected-month="<?= htmlspecialchars($selectedForecastMonth, ENT_QUOTES, 'UTF-8') ?>">
                <a href="<?= htmlspecialchars($allMonthsHref, ENT_QUOTES, 'UTF-8') ?>" data-month-pill=""
                    class="btn btn-sm rounded-pill px-3 flex-shrink-0 <?= $selectedForecastMonth === '' ? 'btn-primary' : 'btn-light text-muted' ?>">Semua</a>
                <?php foreach (range(1, 12) as $monthNumber): ?>
                <?php
                        $monthValue = sprintf('%04d-%02d', (int) $year, $monthNumber);
                        $monthIndex = $monthNumber - 1;
                        $monthLabel = $monthLabels[$monthIndex] ?? '';
                        $monthQuery = [
                            'section' => 'needs',
                            'year' => (int)$year,
                            'period_start' => $monthValue,
                            'period_end' => $monthValue,
                        ];
                        if ($initialChartTab === 'sales') {
                            $monthQuery['chart_tab'] = 'sales';
                        }
                        if ($selected_product_id !== null) {
                            $monthQuery['product_id'] = (int) $selected_product_id;
                        }
                        if ($search !== '') {
                            $monthQuery['search'] = $search;
                        }
                    ?>
                <a href="/forecast-sales?<?= htmlspecialchars(http_build_query($monthQuery), ENT_QUOTES, 'UTF-8') ?>" data-month-pill="<?= htmlspecialchars($monthValue, ENT_QUOTES, 'UTF-8') ?>"
                    class="btn btn-sm rounded-pill px-3 flex-shrink-0 <?= $selectedForecastMonth === $monthValue ? 'btn-primary' : 'btn-light text-muted' ?>">
                    <?= htmlspecialchars($monthLabel) ?>
                </a>
                <?php endforeach; ?>
            </nav>
            <?php
                $currentCalendarYear = (int) date('Y');
                $activeYearInt = (int) $year;
                $prevYear = max(2000, $activeYearInt - 1);
                $nextYear = min(2100, $activeYearInt + 1);
                $yearChoices = [$prevYear, $activeYearInt, $nextYear];
                $selectedMonthNumber = preg_match('/^\d{4}-(\d{2})$/', (string) $selectedForecastMonth, $selectedMonthMatch) ? $selectedMonthMatch[1] : '';
                $buildYearHref = static function (int $targetYear) use ($initialChartTab, $effectiveSourceFilter, $selected_product_id, $search, $selectedMonthNumber): string {
                    $q = ['section' => 'needs', 'year' => $targetYear];
                    // Bulan yang sedang dipilih tetap dipilih saat pindah tahun (tidak kembali ke "Semua")
                    if ($selectedMonthNumber !== '') {
                        $q['period_start'] = sprintf('%04d-%s', $targetYear, $selectedMonthNumber);
                        $q['period_end'] = $q['period_start'];
                    }
                    if ($initialChartTab === 'sales') {
                        $q['chart_tab'] = 'sales';
                    }
                    if (in_array($effectiveSourceFilter, ['sales', 'forecast'], true)) {
                        $q['source'] = $effectiveSourceFilter;
                    }
                    if ($selected_product_id !== null) {
                        $q['product_id'] = (int) $selected_product_id;
                    }
                    if ($search !== '') {
                        $q['search'] = $search;
                    }
                    return '/forecast-sales?'.http_build_query($q);
                };
            ?>
            <div class="sales-forecast-year-picker flex-shrink-0" role="navigation" aria-label="Pilih tahun">
                <input type="hidden" id="forecastYear" value="<?= $activeYearInt ?>">
                <a href="<?= htmlspecialchars($buildYearHref($prevYear), ENT_QUOTES, 'UTF-8') ?>" class="sales-forecast-year-arrow<?= $activeYearInt <= 2000 ? ' is-disabled' : '' ?>" data-year-nav-link
                    aria-label="Tahun sebelumnya (<?= $prevYear ?>)" title="Tahun <?= $prevYear ?>">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <div class="sales-forecast-year-track">
                    <?php foreach ($yearChoices as $choiceYear): ?>
                    <?php $isChoiceActive = $choiceYear === $activeYearInt; ?>
                    <a href="<?= htmlspecialchars($buildYearHref($choiceYear), ENT_QUOTES, 'UTF-8') ?>" class="sales-forecast-year-pill<?= $isChoiceActive ? ' is-active' : '' ?>" data-year-nav-link
                        <?= $isChoiceActive ? 'aria-current="page"' : '' ?>>
                        <?= $choiceYear ?>
                    </a>
                    <?php endforeach; ?>
                </div>
                <a href="<?= htmlspecialchars($buildYearHref($nextYear), ENT_QUOTES, 'UTF-8') ?>" class="sales-forecast-year-arrow<?= $activeYearInt >= 2100 ? ' is-disabled' : '' ?>" data-year-nav-link
                    aria-label="Tahun berikutnya (<?= $nextYear ?>)" title="Tahun <?= $nextYear ?>">
                    <i class="fas fa-chevron-right"></i>
                </a>
                <?php if ($activeYearInt !== $currentCalendarYear): ?>
                <a href="<?= htmlspecialchars($buildYearHref($currentCalendarYear), ENT_QUOTES, 'UTF-8') ?>" class="sales-forecast-year-today" data-year-nav-link
                    title="Kembali ke tahun <?= $currentCalendarYear ?>">
                    <i class="fas fa-rotate-left"></i> Tahun ini
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
        $hasSalesChartData = !empty($sales_chart_values);
        $salesChartActiveMonthCount = $hasSalesChartData
            ? count(array_filter($sales_chart_values, static fn ($qty): bool => (float) $qty > 0))
            : 0;
        $salesChartPeriodTotal = $hasSalesChartData ? array_sum(array_map('floatval', $sales_chart_values)) : 0.0;
    ?>
    <div class="sales-forecast-kpis border-bottom">
        <div class="sales-forecast-kpi">
            <div class="small text-muted">Jumlah Data</div>
            <div class="fs-4 fw-bold text-dark" id="kpiCombinedTotal"><?= number_format((int)$initialVisibleRowCount, 0, ',', '.') ?></div>
        </div>
        <?php
            $differencePeriodTotal = ($realization_period_total ?? null) === null
                ? null
                : round((float) ($forecast_period_total ?? 0) - (float) $realization_period_total, 2);
            $differenceStatusLabel = $differencePeriodTotal === null
                ? 'Data realisasi tidak tersedia'
                : ($differencePeriodTotal > 0 ? 'Overforecast' : ($differencePeriodTotal < 0 ? 'Underforecast' : 'Sesuai'));
            $differencePrefix = $differencePeriodTotal === null
                ? ''
                : ($differencePeriodTotal > 0 ? '+' : ($differencePeriodTotal < 0 ? '-' : ''));
        ?>
        <div class="sales-forecast-kpi" data-kpi-group="comparison" <?= $initialChartTab === 'sales' ? 'hidden' : '' ?>>
            <div class="small text-muted" id="kpiDifferenceLabel">
                <?= $selectedForecastMonth !== ''
                    ? 'Selisih '.htmlspecialchars($monthNames[(int) substr($selectedForecastMonth, 5, 2) - 1]).' '.htmlspecialchars(substr($selectedForecastMonth, 0, 4))
                    : 'Selisih Secara Keseluruhan · '.(int) $year ?>
            </div>
            <div class="fs-4 fw-bold text-dark" id="kpiDifferenceValue"><?= $differencePeriodTotal === null ? '—' : $renderSummaryQuantityHtml(abs($differencePeriodTotal), $differencePrefix) ?></div>
            <div class="small text-muted" id="kpiDifferenceStatus"><?= htmlspecialchars($differenceStatusLabel) ?></div>
        </div>
        <div class="sales-forecast-kpi" data-kpi-group="comparison" <?= $initialChartTab === 'sales' ? 'hidden' : '' ?>>
            <div class="small text-muted" id="kpiForecastLabel">
                <?= $selectedForecastMonth !== ''
                    ? 'Forecast '.htmlspecialchars($monthNames[(int) substr($selectedForecastMonth, 5, 2) - 1]).' '.htmlspecialchars(substr($selectedForecastMonth, 0, 4))
                    : 'Forecast Secara Keseluruhan · '.(int) $year ?>
            </div>
            <div class="fs-4 fw-bold text-dark" id="kpiForecastValue"><?= $renderSummaryQuantityHtml((float) ($forecast_period_total ?? 0)) ?></div>
        </div>
        <div class="sales-forecast-kpi" data-kpi-group="comparison" data-kpi-realization <?= $initialChartTab === 'sales' ? 'hidden' : '' ?>>
            <div class="small text-muted" id="kpiRealizationLabel">
                <?= $selectedForecastMonth !== ''
                    ? 'Realisasi '.htmlspecialchars($monthNames[(int) substr($selectedForecastMonth, 5, 2) - 1]).' '.htmlspecialchars(substr($selectedForecastMonth, 0, 4))
                    : 'Realisasi Secara Keseluruhan · '.(int) $year ?>
            </div>
            <div class="fs-4 fw-bold text-dark" id="kpiRealizationValue">
                <?= ($realization_period_total ?? null) === null
                    ? '—'
                    : $renderSummaryQuantityHtml((float) $realization_period_total) ?>
            </div>
        </div>
        <div class="sales-forecast-kpi" data-kpi-group="sales" <?= $initialChartTab === 'sales' ? '' : 'hidden' ?>>
            <div class="small text-muted" id="kpiSalesTotalLabel">
                <?= $selectedForecastMonth !== ''
                    ? 'Total Kebutuhan Sales '.htmlspecialchars($monthNames[(int) substr($selectedForecastMonth, 5, 2) - 1]).' '.htmlspecialchars(substr($selectedForecastMonth, 0, 4))
                    : 'Total Kebutuhan Sales Secara Keseluruhan · '.(int) $year ?>
            </div>
            <div class="fs-4 fw-bold text-dark" id="kpiSalesTotalValue"><?= $renderSummaryQuantityHtml($salesChartPeriodTotal) ?></div>
        </div>
    </div>

    <!-- ============ 2. GRAFIK (di atas pencarian) ============ -->
    <div class="sales-forecast-chart-section border-bottom" data-chart-switcher data-initial-chart-tab="<?= $initialChartTab ?>">
        <div class="sales-forecast-chart-toolbar">
            <div class="sales-forecast-chart-switcher" role="tablist" aria-label="Pilih tampilan grafik">
                <button type="button" role="tab" class="sales-forecast-chart-tab<?= $initialChartTab === 'comparison' ? ' is-active' : '' ?>"
                    data-chart-panel-tab="comparison" aria-selected="<?= $initialChartTab === 'comparison' ? 'true' : 'false' ?>"
                    aria-controls="chartPanelComparison">
                    <i class="fas fa-chart-column me-1"></i> Forecast vs Realisasi
                </button>
                <button type="button" role="tab" class="sales-forecast-chart-tab<?= $initialChartTab === 'sales' ? ' is-active' : '' ?>"
                    data-chart-panel-tab="sales" aria-selected="<?= $initialChartTab === 'sales' ? 'true' : 'false' ?>" aria-controls="chartPanelSalesNeeds">
                    <i class="fas fa-bag-shopping me-1"></i> Kebutuhan Sales
                    <span class="sales-forecast-chart-tab-badge" data-chart-sales-badge <?= $salesChartActiveMonthCount > 0 ? '' : 'hidden' ?>><?= $salesChartActiveMonthCount ?>
                        bln</span>
                </button>
            </div>
        </div>

        <div id="chartPanelComparison" role="tabpanel" data-chart-panel="comparison" <?= $initialChartTab === 'comparison' ? '' : 'hidden' ?>>
            <?php if (empty($comparison_chart_realization_available) && !empty($comparison_chart_realization_status_message)): ?>
            <div class="alert alert-warning py-2 small" role="status">
                <?= htmlspecialchars((string) $comparison_chart_realization_status_message, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php endif; ?>
            <div class="row g-3 sales-forecast-charts">
                <div class="col-12 col-xl-6">
                    <div class="sales-forecast-chart h-100">
                        <div class="sales-forecast-chart-title"><span>Forecast vs Realisasi per Periode</span><span
                                class="sales-forecast-chart-legend"><i class="forecast"></i>Forecast <i
                                    class="realization"></i>Realisasi</span></div>
                        <div class="sales-forecast-chart-canvas"><canvas id="forecastActualBarChart"></canvas></div>
                    </div>
                </div>
                <div class="col-12 col-xl-6">
                    <div class="sales-forecast-chart h-100">
                        <div class="sales-forecast-chart-title"><span>Tren Forecast &amp; Realisasi</span><span
                                class="sales-forecast-chart-legend"><i class="forecast"></i>Forecast <i
                                    class="realization"></i>Realisasi</span></div>
                        <div class="sales-forecast-chart-canvas"><canvas id="forecastActualLineChart"></canvas></div>
                    </div>
                </div>
            </div>
        </div>

        <div id="chartPanelSalesNeeds" role="tabpanel" data-chart-panel="sales" <?= $initialChartTab === 'sales' ? '' : 'hidden' ?>>
            <div class="sales-forecast-chart-empty" data-sales-chart-empty <?= $hasSalesChartData ? 'hidden' : '' ?>>
                <i class="fas fa-chart-simple"></i>
                <p class="mb-1 fw-semibold text-dark">Belum ada data Kebutuhan Sales pada periode ini.</p>
                <p class="mb-0 small text-muted">Tambahkan data melalui tombol <strong>Input Kebutuhan Sales</strong> di
                    atas untuk melihat grafik per periode dan trennya.</p>
            </div>
            <div class="row g-3 sales-forecast-charts" data-sales-chart-grid <?= $hasSalesChartData ? '' : 'hidden' ?>>
                <div class="col-12 col-xl-6">
                    <div class="sales-forecast-chart h-100">
                        <div class="sales-forecast-chart-title"><span>Kebutuhan Sales per Periode</span><span
                                class="sales-forecast-chart-legend"><i class="sales-needs"></i>Kebutuhan Sales</span>
                        </div>
                        <div class="sales-forecast-chart-canvas"><canvas id="salesNeedsBarChart"></canvas></div>
                    </div>
                </div>
                <div class="col-12 col-xl-6">
                    <div class="sales-forecast-chart h-100">
                        <div class="sales-forecast-chart-title"><span>Tren Kebutuhan Sales</span><span
                                class="sales-forecast-chart-legend"><i class="sales-needs"></i>Kebutuhan Sales</span>
                        </div>
                        <div class="sales-forecast-chart-canvas"><canvas id="salesNeedsLineChart"></canvas></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script type="application/json" id="fullYearMonthStateData"><?= json_encode($full_year_month_state ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

    <!-- ============ 3. DAFTAR FORECAST (pencarian + tabel) ============ -->
    <div class="sales-forecast-list-card">
    <div class="px-3 py-3 border-bottom sales-forecast-list-sticky">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
            <?php $initialListPrefix = $initialChartTab === 'sales' ? 'Daftar Kebutuhan Sales' : 'Daftar Forecast'; ?>
            <span class="fw-semibold" id="combinedListHeading"><?= $initialListPrefix ?><?= $selectedForecastMonth !== '' ? ' ' . htmlspecialchars($monthNames[(int)substr($selectedForecastMonth, 5, 2) - 1] . ' ' . substr($selectedForecastMonth, 0, 4)) : '' ?></span>
            <span class="small text-muted" id="combinedDataCount"><?= number_format((int)$initialVisibleRowCount, 0, ',', '.') ?> data</span>
        </div>
        <div class="row g-2">
            <div class="col-12">
                <label for="combinedSearch" class="visually-hidden">Cari nomor atau nama material</label>
                <input type="search" id="combinedSearch" name="search" class="form-control form-control-sm rounded-pill"
                    value="<?= htmlspecialchars($search) ?>" placeholder="Cari nomor atau nama material...">
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const searchInput = document.getElementById('combinedSearch');
            const table = document.getElementById('combinedNeedsTable');
            const pageSizeSelect = document.getElementById('combinedPageSize');
            const pagination = document.getElementById('combinedPagination');
            if (!searchInput || !table || !pageSizeSelect || !pagination) return;
            let rows = Array.from(table.querySelectorAll('[data-combined-row]'));
            let originalIndexes = new Map(rows.map((row, index) => [row, index]));
            const noResults = document.getElementById('combinedNoResults');
            const pageStatus = document.getElementById('combinedPageStatus');
            const pageNumber = document.getElementById('combinedPageNumber');
            const dataCount = document.getElementById('combinedDataCount');
            const kpiCombinedTotal = document.getElementById('kpiCombinedTotal');
            const kpiSourceLabel = document.getElementById('kpiSourceLabel');
            const previousPage = document.getElementById('combinedPreviousPage');
            const nextPage = document.getElementById('combinedNextPage');
            let currentPage = 1;
            let currentSort = null;
            let currentMonthFilter = table.dataset.initialMonth || '';
            let currentSourceFilter = ['all', 'forecast', 'sales'].includes(table.dataset.initialSourceFilter) ?
                table.dataset.initialSourceFilter :
                'all';
            let activeHeaderMenu = null;

            function closeHeaderMenu() {
                if (!activeHeaderMenu) return;
                activeHeaderMenu.trigger.setAttribute('aria-expanded', 'false');
                activeHeaderMenu.menu.remove();
                activeHeaderMenu = null;
            }

            function openHeaderMenu(trigger, populateMenu) {
                if (activeHeaderMenu && activeHeaderMenu.trigger === trigger) {
                    closeHeaderMenu();
                    return;
                }
                closeHeaderMenu();

                const menu = document.createElement('div');
                menu.className = 'dropdown-menu show shadow';
                menu.setAttribute('role', 'menu');
                menu.style.position = 'fixed';
                menu.style.zIndex = '1090';
                menu.style.display = 'block';
                menu.style.minWidth = '170px';
                populateMenu(menu);

                document.body.appendChild(menu);
                const triggerRect = trigger.getBoundingClientRect();
                const menuRect = menu.getBoundingClientRect();
                const left = Math.max(8, Math.min(triggerRect.left, window.innerWidth - menuRect.width - 8));
                const top = Math.min(triggerRect.bottom + 4, window.innerHeight - menuRect.height - 8);
                menu.style.left = `${left}px`;
                menu.style.top = `${Math.max(8, top)}px`;
                trigger.setAttribute('aria-expanded', 'true');
                activeHeaderMenu = {
                    trigger,
                    menu
                };
            }

            function createMenuItem(label, isActive, onClick, indicateActive = false) {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = `dropdown-item small${indicateActive && isActive ? ' active' : ''}`;
                item.setAttribute('role', 'menuitem');
                if (indicateActive) item.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                item.textContent = label;
                item.addEventListener('click', onClick);
                return item;
            }

            function openSortMenu(trigger, sortKey, sortType) {
                const options = sortType === 'number' ? [{
                        label: 'Terkecil',
                        direction: 'asc'
                    },
                    {
                        label: 'Terbesar',
                        direction: 'desc'
                    },
                ] : [{
                        label: 'A – Z',
                        direction: 'asc'
                    },
                    {
                        label: 'Z – A',
                        direction: 'desc'
                    },
                ];
                openHeaderMenu(trigger, menu => {
                    options.forEach(option => {
                        menu.appendChild(createMenuItem(
                            option.label,
                            currentSort && currentSort.key === sortKey && currentSort
                            .direction === option.direction,
                            () => {
                                currentSort = {
                                    key: sortKey,
                                    type: sortType,
                                    direction: option.direction
                                };
                                closeHeaderMenu();
                                trigger.focus();
                                currentPage = 1;
                                updateCombinedList();
                            }
                        ));
                    });

                    const divider = document.createElement('div');
                    divider.className = 'dropdown-divider';
                    menu.appendChild(divider);
                    menu.appendChild(createMenuItem('Reset urutan', !currentSort, () => {
                        currentSort = null;
                        closeHeaderMenu();
                        trigger.focus();
                        currentPage = 1;
                        updateCombinedList();
                    }));
                });
            }

            function openSourceFilterMenu(trigger) {
                const options = [{
                        label: 'Forecast',
                        value: 'forecast'
                    },
                    {
                        label: 'Kebutuhan Sales',
                        value: 'sales'
                    },
                ];
                openHeaderMenu(trigger, menu => {
                    options.forEach(option => {
                        menu.appendChild(createMenuItem(option.label, currentSourceFilter ===
                            option.value, () => {
                                currentSourceFilter = option.value;
                                closeHeaderMenu();
                                trigger.focus();
                                currentPage = 1;
                                updateCombinedList();
                                document.dispatchEvent(new CustomEvent(
                                    'salesForecastSourceFilterChanged', {
                                        detail: {
                                            source: currentSourceFilter
                                        }
                                    }));
                            }, true));
                    });
                });
            }

            document.addEventListener('pointerdown', event => {
                if (activeHeaderMenu && !activeHeaderMenu.menu.contains(event.target) && !
                    activeHeaderMenu.trigger.contains(event.target)) {
                    closeHeaderMenu();
                }
            });
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' && activeHeaderMenu) {
                    const trigger = activeHeaderMenu.trigger;
                    closeHeaderMenu();
                    trigger.focus();
                }
            });
            window.addEventListener('scroll', closeHeaderMenu, true);
            window.addEventListener('resize', closeHeaderMenu);

            function changeCombinedPage(pageDelta) {
                const paginationTopBeforeUpdate = pagination.getBoundingClientRect().top;
                currentPage += pageDelta;
                updateCombinedList();
                window.requestAnimationFrame(() => {
                    const paginationTopAfterUpdate = pagination.getBoundingClientRect().top;
                    const scrollAdjustment = paginationTopAfterUpdate - paginationTopBeforeUpdate;
                    window.scrollTo({
                        top: Math.max(0, window.scrollY + scrollAdjustment),
                        behavior: 'instant'
                    });
                });
            }

            function updateCombinedList() {
                const query = searchInput.value.trim().toLowerCase();
                const orderedRows = rows.slice();
                if (currentSort) {
                    const direction = currentSort.direction === 'asc' ? 1 : -1;
                    orderedRows.sort((left, right) => {
                        const leftValue = left.dataset[currentSort.key] || '';
                        const rightValue = right.dataset[currentSort.key] || '';
                        const comparison = currentSort.type === 'number' ?
                            Number(leftValue) - Number(rightValue) :
                            leftValue.localeCompare(rightValue, 'id', {
                                sensitivity: 'base'
                            });
                        return comparison === 0 ?
                            originalIndexes.get(left) - originalIndexes.get(right) :
                            comparison * direction;
                    });
                }
                const matches = orderedRows.filter(row => {
                    const matchesMonth = currentMonthFilter === '' || row.dataset.period ===
                        currentMonthFilter;
                    const matchesSource = currentSourceFilter === 'all' || row.dataset.source ===
                        currentSourceFilter;
                    const matchesSearch = `${row.dataset.search || ''} ${row.textContent}`.toLowerCase()
                        .includes(query);
                    return matchesMonth && matchesSource && matchesSearch;
                });
                const pageSize = Number(pageSizeSelect.value);
                const pageCount = Math.max(1, Math.ceil(matches.length / pageSize));
                currentPage = Math.min(currentPage, pageCount);
                const start = (currentPage - 1) * pageSize;
                const visibleRows = new Set(matches.slice(start, start + pageSize));
                orderedRows.forEach(row => {
                    row.hidden = !visibleRows.has(row);
                    table.tBodies[0].insertBefore(row, noResults);
                });
                table.querySelectorAll('[data-combined-sort]').forEach(trigger => {
                    const header = trigger.closest('th');
                    const isActive = currentSort && currentSort.key === trigger.dataset.combinedSort;
                    if (header) header.setAttribute('aria-sort', isActive ? (currentSort.direction ===
                        'asc' ? 'ascending' : 'descending') : 'none');
                });
                const sourceFilterTrigger = table.querySelector('[data-combined-filter-toggle="source"]');
                if (sourceFilterTrigger) {
                    const activeFilterLabel = currentSourceFilter === 'forecast' ?
                        'Forecast' :
                        currentSourceFilter === 'sales' ?
                        'Kebutuhan Sales' :
                        'Semua Data';
                    sourceFilterTrigger.setAttribute('aria-label', `Filter Sumber Data: ${activeFilterLabel}`);
                    sourceFilterTrigger.title = `Filter Sumber Data: ${activeFilterLabel}`;
                }
                if (kpiSourceLabel) {
                    kpiSourceLabel.textContent = currentSourceFilter === 'forecast' ?
                        'Forecast' :
                        currentSourceFilter === 'sales' ?
                        'Kebutuhan Sales' :
                        'Forecast & Kebutuhan Sales';
                }
                matches.forEach((row, index) => {
                    row.querySelector('[data-combined-row-number]').textContent = String(index + 1);
                });
                if (noResults) noResults.hidden = matches.length > 0;
                dataCount.textContent = `${matches.length.toLocaleString('id-ID')} data`;
                if (kpiCombinedTotal) {
                    const periodRowsCount = orderedRows.filter(row => {
                        const matchesMonth = currentMonthFilter === '' || row.dataset.period ===
                            currentMonthFilter;
                        const matchesSource = currentSourceFilter === 'all' || row.dataset.source ===
                            currentSourceFilter;
                        return matchesMonth && matchesSource;
                    }).length;
                    kpiCombinedTotal.textContent = periodRowsCount.toLocaleString('id-ID');
                }
                pageStatus.textContent = matches.length ?
                    `Menampilkan ${(start + 1).toLocaleString('id-ID')}–${Math.min(start + pageSize, matches.length).toLocaleString('id-ID')} dari ${matches.length.toLocaleString('id-ID')} data` :
                    'Tidak ada data yang ditampilkan';
                pageNumber.textContent = `${currentPage} / ${pageCount}`;
                previousPage.disabled = currentPage <= 1 || matches.length === 0;
                nextPage.disabled = currentPage >= pageCount || matches.length === 0;
                pagination.hidden = matches.length === 0;
            }

            function syncDetailReturnLinks(returnToUrl, chartTab) {
                rows.forEach(row => {
                    const detailLink = row.querySelector('.detail-action-button');
                    if (detailLink && returnToUrl) {
                        try {
                            const parsed = new URL(detailLink.getAttribute('href'), window.location
                                .origin);
                            parsed.searchParams.set('return_to', returnToUrl);
                            detailLink.setAttribute('href', `${parsed.pathname}${parsed.search}`);
                        } catch (_) {
                            // Keep original href if malformed
                        }
                    }
                    row.querySelectorAll('[data-row-action-link]').forEach(actionLink => {
                        try {
                            const parsed = new URL(actionLink.getAttribute('href'), window
                                .location.origin);
                            if (chartTab === 'sales') {
                                parsed.searchParams.set('chart_tab', 'sales');
                            } else {
                                parsed.searchParams.delete('chart_tab');
                            }
                            if (currentMonthFilter) {
                                parsed.searchParams.set('period', currentMonthFilter);
                            } else {
                                parsed.searchParams.delete('period');
                            }
                            if (currentSourceFilter === 'sales' || currentSourceFilter ===
                                'forecast') {
                                parsed.searchParams.set('source', currentSourceFilter);
                            } else {
                                parsed.searchParams.delete('source');
                            }
                            actionLink.setAttribute('href',
                                `${parsed.pathname}${parsed.search}`);
                        } catch (_) {
                            // Keep original href if malformed
                        }
                    });
                });
            }

            window.__salesForecastTable = {
                setMonth(monthValue, returnToUrl, chartTab) {
                    currentMonthFilter = monthValue || '';
                    currentPage = 1;
                    updateCombinedList();
                    syncDetailReturnLinks(returnToUrl, chartTab);
                },
                replaceRows(newRowElements, monthValue, returnToUrl, chartTab) {
                    rows.forEach(row => row.remove());
                    rows = newRowElements.map(node => document.importNode(node, true));
                    originalIndexes = new Map(rows.map((row, index) => [row, index]));
                    rows.forEach(row => table.tBodies[0].insertBefore(row, noResults));
                    currentMonthFilter = monthValue || '';
                    currentPage = 1;
                    updateCombinedList();
                    syncDetailReturnLinks(returnToUrl, chartTab);
                },
                setSourceFilter(nextSource) {
                    if (!['all', 'forecast', 'sales'].includes(nextSource)) return;
                    currentSourceFilter = nextSource;
                    currentPage = 1;
                    updateCombinedList();
                },
                syncLinks(returnToUrl, chartTab) {
                    syncDetailReturnLinks(returnToUrl, chartTab);
                },
                getSourceFilter() {
                    return currentSourceFilter;
                },
            };

            searchInput.addEventListener('input', () => {
                currentPage = 1;
                updateCombinedList();
            });
            pageSizeSelect.addEventListener('change', () => {
                currentPage = 1;
                updateCombinedList();
            });
            previousPage.addEventListener('click', () => changeCombinedPage(-1));
            nextPage.addEventListener('click', () => changeCombinedPage(1));
            table.querySelectorAll('[data-combined-sort]').forEach(trigger => {
                trigger.addEventListener('click', () => {
                    openSortMenu(trigger, trigger.dataset.combinedSort, trigger.dataset
                        .sortType);
                });
            });
            const sourceFilterTrigger = table.querySelector('[data-combined-filter-toggle="source"]');
            if (sourceFilterTrigger) {
                sourceFilterTrigger.addEventListener('click', () => {
                    openSourceFilterMenu(sourceFilterTrigger);
                });
            }

            // Instant per-row delete without browser confirm popup and without page reload/scroll jump
            table.addEventListener('click', (event) => {
                const deleteBtn = event.target.closest('a[data-ajax-delete]');
                if (!deleteBtn || deleteBtn.dataset.deleting === 'true') return;
                event.preventDefault();

                const deleteType = deleteBtn.dataset.ajaxDelete || '';
                const recordId = deleteBtn.dataset.recordId || '';
                const href = deleteBtn.getAttribute('href') || '';
                if (!href || !recordId) return;

                deleteBtn.dataset.deleting = 'true';
                deleteBtn.style.opacity = '0.45';
                deleteBtn.style.pointerEvents = 'none';

                window.fetch(href, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                    })
                    .then((response) => {
                        if (!response.ok) throw new Error('Delete failed');
                        return response.json();
                    })
                    .then((payload) => {
                        if (!payload || payload.success !== true) throw new Error(
                            'Delete rejected');
                        const removedItems = [];
                        const keptRows = [];
                        rows.forEach((row) => {
                            const isTarget = row.dataset.source === deleteType && row
                                .dataset.recordId === recordId;
                            if (isTarget) {
                                removedItems.push({
                                    period: row.dataset.period || '',
                                    quantity: Number(row.dataset.quantity || 0),
                                });
                                row.remove();
                            } else {
                                keptRows.push(row);
                            }
                        });
                        rows = keptRows;
                        originalIndexes = new Map(rows.map((row, index) => [row, index]));
                        updateCombinedList();
                        document.dispatchEvent(new CustomEvent('salesForecastRowDeleted', {
                            detail: {
                                type: deleteType,
                                id: recordId,
                                removedItems
                            }
                        }));
                    })
                    .catch(() => {
                        deleteBtn.dataset.deleting = 'false';
                        deleteBtn.style.opacity = '';
                        deleteBtn.style.pointerEvents = '';
                    });
            });

            const savedInitState = window.__ppicSavedState;
            if (savedInitState) {
                const savedSize = savedInitState.controls?.find(c => c.key === '#combinedPageSize');
                if (savedSize && savedSize.value) pageSizeSelect.value = savedSize.value;
                const savedSearch = savedInitState.controls?.find(c => c.key === '#combinedSearch');
                if (savedSearch && typeof savedSearch.value === 'string' && !searchInput.value) {
                    searchInput.value = savedSearch.value;
                }
                const savedPg = savedInitState.pages?.find(p => p.id === 'combinedPageNumber');
                if (savedPg && Number(savedPg.page) > 1) currentPage = Number(savedPg.page);
            }

            updateCombinedList();
            if (typeof window.__ppicPendingScrollY === 'number' && window.__ppicPendingScrollY > 0) {
                window.scrollTo({ top: window.__ppicPendingScrollY, left: 0, behavior: 'instant' });
            }
        });

    </script>

    <div class="table-responsive sales-forecast-table-responsive">
        <table class="table table-hover align-middle mb-0 small" id="combinedNeedsTable"
            data-initial-source-filter="<?= htmlspecialchars($effectiveSourceFilter, ENT_QUOTES, 'UTF-8') ?>" data-initial-month="<?= htmlspecialchars($selectedForecastMonth, ENT_QUOTES, 'UTF-8') ?>">
            <thead class="table-light">
                <tr>
                    <th class="text-center">No.</th>
                    <th>Nomor Produk</th>
                    <th aria-sort="none"><button type="button"
                            class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-combined-sort="productName" data-sort-type="text" aria-haspopup="true"
                            aria-expanded="false">Nama Produk <i class="fas fa-caret-down small text-secondary"
                                aria-hidden="true"></i></button></th>
                    <th><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-combined-filter-toggle="source" aria-haspopup="true" aria-expanded="false"
                            aria-label="Filter Sumber Data: Semua Data">Sumber Data <i
                                class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th class="text-end" aria-sort="none"><button type="button"
                            class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-combined-sort="quantity" data-sort-type="number" aria-haspopup="true"
                            aria-expanded="false">Kuantitas (Kg) <i class="fas fa-caret-down small text-secondary"
                                aria-hidden="true"></i></button></th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($combined_rows as $rowIndex => $row): ?>
                <tr data-combined-row data-record-id="<?= (int) ($row['id'] ?? 0) ?>" data-period="<?= htmlspecialchars((string) ($row['period'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-source="<?= htmlspecialchars($row['source'], ENT_QUOTES, 'UTF-8') ?>" data-product-name="<?= htmlspecialchars((string) $row['product_name'], ENT_QUOTES, 'UTF-8') ?>" data-quantity="<?= htmlspecialchars((string) $row['quantity'], ENT_QUOTES, 'UTF-8') ?>"
                    data-search="<?= htmlspecialchars(implode(' ', [(string) $row['display_id'], (string) $row['product_code'], (string) $row['product_name'], (string) ($row['customer_name'] ?? ''), (string) ($row['method'] ?? ''), (string) ($row['notes'] ?? '')]), ENT_QUOTES, 'UTF-8') ?>">
                    <td class="text-center text-muted"><span data-combined-row-number><?= $rowIndex + 1 ?></span></td>
                    <td class="font-monospace"><?= htmlspecialchars($row['product_code']) ?></td>
                    <td>
                        <div class="fw-semibold text-dark"><?= htmlspecialchars($row['product_name']) ?></div>
                        <?php if ($row['source'] === 'sales'): ?>
                        <div class="small text-muted"><?= htmlspecialchars($row['customer_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap">
                        <?php if ($row['source'] === 'forecast'): ?>
                        Forecast
                        <?php elseif ($row['source'] === 'sales'): ?>
                        <?php
                        $salesDocTypeLabel = match ($row['doc_type'] ?? '') {
                            'sales_order' => 'Sales Order',
                            'quotation' => 'Quotation',
                            default => 'Penjualan Aktual',
                        };
                        ?>
                        <div>Kebutuhan Sales</div>
                        <div class="small text-muted"><?= htmlspecialchars($salesDocTypeLabel, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end font-monospace fw-bold text-nowrap">
                        <?= number_format((float)$row['quantity'], 0, ',', '.') ?>
                    </td>
                    <td class="text-center">
                        <div class="d-flex justify-content-center align-items-center gap-1">
                            <a href="/forecast-sales/detail?source=<?= urlencode($row['source']) ?>&id=<?= (int)$row['id'] ?>&period=<?= urlencode($row['period']) ?>&amp;return_to=<?= rawurlencode($detailReturnTo) ?>"
                                class="detail-action-button">Detail <i class="fas fa-arrow-right"
                                    aria-hidden="true"></i></a>
                            <?php if ($row['source'] === 'sales'): ?>
                            <div class="btn-group btn-group-sm">
                                <?php if ($row['status'] === 'quotation'): ?>
                                <a href="/forecast-sales/status?id=<?= (int)$row['id'] ?>&status=confirmed_so&year=<?= (int)$year ?>&section=needs<?= htmlspecialchars($rowActionExtraQuery ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                    data-row-action-link class="btn btn-outline-primary"
                                    title="Konfirmasi menjadi SO">SO</a>
                                <?php elseif ($row['status'] === 'confirmed_so'): ?>
                                <a href="/forecast-sales/status?id=<?= (int)$row['id'] ?>&status=fulfilled&year=<?= (int)$year ?>&section=needs<?= htmlspecialchars($rowActionExtraQuery ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                    data-row-action-link class="btn btn-outline-success"
                                    title="Tandai selesai">Selesai</a>
                                <?php endif; ?>
                                <a href="/forecast-sales/delete-sales?id=<?= (int)$row['id'] ?>&year=<?= (int)$year ?>&section=needs<?= htmlspecialchars($rowActionExtraQuery ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                    data-row-action-link data-ajax-delete="sales" data-record-id="<?= (int)$row['id'] ?>"
                                    class="btn btn-outline-danger" title="Hapus"><i class="fas fa-trash-alt"></i></a>
                            </div>
                            <?php else: ?>
                            <a href="/forecast-sales/delete-forecast?id=<?= (int)$row['id'] ?>&year=<?= (int)substr($row['period'], 0, 4) ?>&section=needs<?= htmlspecialchars($rowActionExtraQuery ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                data-row-action-link data-ajax-delete="forecast" data-record-id="<?= (int)$row['id'] ?>"
                                class="btn btn-outline-danger btn-sm" title="Hapus forecast"><i
                                    class="fas fa-trash-alt"></i></a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="combinedNoResults" hidden>
                    <td colspan="6" class="text-center text-muted py-4">Tidak ada data yang sesuai dengan pencarian atau
                        sumber data.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const pageHeader = document.querySelector('.sales-forecast-page-sticky');
            const listHeader = document.querySelector('.sales-forecast-list-sticky');
            if (!pageHeader || !listHeader) return;
            const updateSalesForecastTableOffset = () => {
                const listTop = 92 + pageHeader.offsetHeight;
                document.documentElement.style.setProperty('--sales-forecast-list-header-top',
                    `${listTop}px`);
                document.documentElement.style.setProperty('--sales-forecast-table-header-top',
                    `${listTop + listHeader.offsetHeight}px`);
            };
            updateSalesForecastTableOffset();
            window.addEventListener('resize', updateSalesForecastTableOffset);
        });

    </script>

    <div class="finish-product-pagination px-3" id="combinedPagination" <?= $combined_total === 0 ? 'hidden' : '' ?>>
        <div class="finish-product-page-size">
            <label for="combinedPageSize">Tampilkan</label>
            <select id="combinedPageSize" aria-label="Jumlah data per halaman">
                <?php foreach ([10, 25, 50] as $pageSizeOption): ?>
                <option value="<?= $pageSizeOption ?>" <?= (int) $combined_per_page === $pageSizeOption ? 'selected' : '' ?>><?= $pageSizeOption ?></option>
                <?php endforeach; ?>
            </select>
            <span>data</span>
        </div>
        <span class="finish-product-page-status" id="combinedPageStatus" aria-live="polite"></span>
        <div class="finish-product-page-controls">
            <button type="button" id="combinedPreviousPage" aria-label="Halaman sebelumnya"><i
                    class="fas fa-chevron-left"></i></button>
            <span id="combinedPageNumber"></span>
            <button type="button" id="combinedNextPage" aria-label="Halaman berikutnya"><i
                    class="fas fa-chevron-right"></i></button>
        </div>
    </div>
    </div><!-- penutup kartu daftar forecast -->

</div><!-- penutup wrapper utama -->

<?php endif; ?>

<!-- Ringkasan & Daftar Riwayat Penjualan BigQuery (Unified Card) -->
<?php if ($activeSection === 'history'): ?>
<div class="card border-0 shadow-sm mb-4 sales-history-unified-card">
    <div class="sales-history-kpi-grid">
        <div class="sales-history-kpi-card is-blue">
            <div class="sales-history-kpi-label" id="bqKpiTotalLabel">Total penjualan aktual &middot; <?= htmlspecialchars($bq_history_period_label, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="sales-history-kpi-value" id="bqKpiTotalValue">
                <?php if ($bq_history_statistics_available && $bq_history_has_data): ?>
                    <strong><?= number_format((float)$history_summary['total_sales_tons'], 2, ',', '.') ?></strong>
                    <span>Ton</span>
                <?php else: ?>
                    <span class="text-muted">Tidak tersedia</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="sales-history-kpi-card is-amber">
            <div class="sales-history-kpi-label" id="bqKpiTxLabel">Jumlah transaksi &middot; <?= htmlspecialchars($bq_history_period_label, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="sales-history-kpi-value" id="bqKpiTxValue">
                <?php if ($bq_history_statistics_available && $bq_history_has_data): ?>
                    <strong><?= number_format((int)$history_summary['transaction_count'], 0, ',', '.') ?></strong>
                    <span>transaksi</span>
                <?php else: ?>
                    <span class="text-muted">Tidak tersedia</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($bq_history_error !== null): ?>
    <div class="alert alert-warning small mb-0" role="status"><?= htmlspecialchars($bq_history_error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php elseif (!$bq_history_has_data): ?>
    <div class="alert alert-info small mb-0" role="status">Belum ada data penjualan aktual di BigQuery.</div>
    <?php elseif (!$bq_history_statistics_available): ?>
    <div class="alert alert-warning small mb-0" role="status">Ringkasan penjualan BigQuery tidak tersedia saat ini.</div>
    <?php endif; ?>

    <section class="sales-history-panel">
        <div class="sales-history-panel-head">
            <h6 class="sales-history-panel-title mb-0">Tren penjualan bulanan</h6>
            <span class="sales-history-unit-pill">Satuan: Ton</span>
        </div>
        <div class="sales-history-chart-box">
            <?php
            $historyChartLabelCount = is_array($bq_history_month_labels ?? null) ? count($bq_history_month_labels) : -1;
            $historyChartValueCount = is_array($bq_history_month_totals ?? null) ? count($bq_history_month_totals) : -1;
            $historyChartState = $bq_history_error !== null
                ? 'error'
                : ($bq_history_statistics_available && $bq_history_has_data ? 'ready' : 'empty');
            error_log(sprintf(
                'Sales history view request_id=%s stage=chart_payload_to_blade state=%s labels=%d dataset_values=%d statistics_available=%s has_data=%s',
                $bq_history_diagnostic_id ?? 'untracked',
                $historyChartState,
                $historyChartLabelCount,
                $historyChartValueCount,
                ! empty($bq_history_statistics_available) ? 'yes' : 'no',
                ! empty($bq_history_has_data) ? 'yes' : 'no'
            ));
            ?>
            <div id="monthlySalesHistoryChartRegion" class="h-100 position-relative"
                data-request-id="<?= htmlspecialchars((string) ($bq_history_diagnostic_id ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-statistics-available="<?= ! empty($bq_history_statistics_available) ? 'true' : 'false' ?>"
                data-has-data="<?= ! empty($bq_history_has_data) ? 'true' : 'false' ?>">
                <?php if ($bq_history_error !== null): ?>
                <div class="h-100 d-flex align-items-center justify-content-center text-warning small text-center px-3"
                    role="status"><?= htmlspecialchars($bq_history_error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php elseif ($bq_history_statistics_available && $bq_history_has_data): ?>
                <div id="monthlySalesHistoryChartStatus" class="alert alert-warning small mb-2" role="status"
                    aria-live="polite" hidden></div>
                <canvas id="monthlySalesHistoryChart" data-request-id="<?= htmlspecialchars((string) ($bq_history_diagnostic_id ?? ''), ENT_QUOTES, 'UTF-8') ?>"></canvas>
                <?php else: ?>
                <div class="h-100 d-flex align-items-center justify-content-center text-muted small">Grafik tidak tersedia.</div>
                <?php endif; ?>
            </div>
        </div>
        <div class="sales-history-chart-caption" id="monthlySalesHistoryCaption" hidden></div>
    </section>

    <section class="sales-history-panel sales-history-table-panel" id="bigquerySalesHistory">
        <div class="sales-history-table-panel-head">
            <h6 class="sales-history-panel-title mb-1">Riwayat penjualan</h6>
        </div>
        <div class="sales-history-filter-panel">
            <form method="GET" action="/forecast-sales" class="sales-history-filter-grid sales-history-filter-form"
                id="salesHistoryFilterForm">
                <input type="hidden" name="section" value="history">
                <input type="hidden" name="year" value="<?= (int)$year ?>">
                <div class="sales-history-filter-field is-search">
                    <label for="bigquerySalesSearch" class="form-label sales-history-filter-label">Cari</label>
                    <input type="search" id="bigquerySalesSearch" name="bq_search"
                        class="form-control form-control-sm sales-history-filter-control sales-history-search-control"
                        value="<?= htmlspecialchars($bq_history_search, ENT_QUOTES, 'UTF-8') ?>" maxlength="100" placeholder="Nomor material atau nama produk">
                </div>
                <div class="sales-history-filter-field">
                    <label id="bigquerySalesStartDateLabel" for="bigquerySalesStartDate"
                        class="form-label sales-history-filter-label">Periode mulai</label>
                    <div class="sales-history-date-picker" data-sales-date-picker data-date-role="start"
                        data-range-min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>" data-range-max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="sales-history-date-input">
                            <i class="fa-regular fa-calendar sales-history-date-icon" aria-hidden="true"></i>
                            <input type="date" id="bigquerySalesStartDate" name="bq_start_date"
                                class="form-control form-control-sm sales-history-filter-control sales-history-date-control sales-history-native-date"
                                data-native-date
                                data-default-value="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>"
                                min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($bq_history_start_date, ENT_QUOTES, 'UTF-8') ?>"
                                required>
                        </div>
                        <button type="button" class="sales-history-date-trigger" data-date-trigger aria-haspopup="dialog"
                            aria-expanded="false" aria-controls="bigquerySalesStartCalendar"
                            aria-labelledby="bigquerySalesStartDateLabel" hidden>
                            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                            <span data-date-display>Pilih tanggal</span>
                            <i class="fas fa-chevron-down sales-history-date-chevron" aria-hidden="true"></i>
                        </button>
                        <div id="bigquerySalesStartCalendar" class="sales-history-calendar" data-date-calendar role="dialog"
                            aria-label="Pilih tanggal mulai" hidden>
                            <div class="sales-history-calendar-header">
                                <button type="button" class="sales-history-calendar-nav" data-calendar-prev
                                    aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left"
                                        aria-hidden="true"></i></button>
                                <div class="sales-history-calendar-selects">
                                    <select class="sales-history-calendar-select is-month" data-calendar-month
                                        aria-label="Pilih bulan"></select>
                                    <select class="sales-history-calendar-select is-year" data-calendar-year
                                        aria-label="Pilih tahun"></select>
                                </div>
                                <button type="button" class="sales-history-calendar-nav" data-calendar-next
                                    aria-label="Bulan berikutnya"><i class="fas fa-chevron-right"
                                        aria-hidden="true"></i></button>
                            </div>
                            <div class="sales-history-calendar-weekdays" aria-hidden="true">
                                <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
                            </div>
                            <div class="sales-history-calendar-days" data-calendar-days role="grid"></div>
                            <div class="sales-history-calendar-footer">
                                <span class="sales-history-calendar-range" data-calendar-range></span>
                                <div class="sales-history-calendar-actions">
                                    <button type="button" data-calendar-clear>Hapus</button>
                                    <button type="button" data-calendar-today>Hari ini</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="sales-history-filter-field">
                    <label id="bigquerySalesEndDateLabel" for="bigquerySalesEndDate"
                        class="form-label sales-history-filter-label">Periode sampai</label>
                    <div class="sales-history-date-picker sales-history-date-picker--end" data-sales-date-picker
                        data-date-role="end" data-range-min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>" data-range-max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="sales-history-date-input">
                            <i class="fa-regular fa-calendar sales-history-date-icon" aria-hidden="true"></i>
                            <input type="date" id="bigquerySalesEndDate" name="bq_end_date"
                                class="form-control form-control-sm sales-history-filter-control sales-history-date-control sales-history-native-date"
                                data-native-date
                                data-default-value="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>"
                                min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($bq_history_end_date, ENT_QUOTES, 'UTF-8') ?>"
                                required>
                        </div>
                        <button type="button" class="sales-history-date-trigger" data-date-trigger aria-haspopup="dialog"
                            aria-expanded="false" aria-controls="bigquerySalesEndCalendar"
                            aria-labelledby="bigquerySalesEndDateLabel" hidden>
                            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                            <span data-date-display>Pilih tanggal</span>
                            <i class="fas fa-chevron-down sales-history-date-chevron" aria-hidden="true"></i>
                        </button>
                        <div id="bigquerySalesEndCalendar" class="sales-history-calendar" data-date-calendar role="dialog"
                            aria-label="Pilih tanggal sampai" hidden>
                            <div class="sales-history-calendar-header">
                                <button type="button" class="sales-history-calendar-nav" data-calendar-prev
                                    aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left"
                                        aria-hidden="true"></i></button>
                                <div class="sales-history-calendar-selects">
                                    <select class="sales-history-calendar-select is-month" data-calendar-month
                                        aria-label="Pilih bulan"></select>
                                    <select class="sales-history-calendar-select is-year" data-calendar-year
                                        aria-label="Pilih tahun"></select>
                                </div>
                                <button type="button" class="sales-history-calendar-nav" data-calendar-next
                                    aria-label="Bulan berikutnya"><i class="fas fa-chevron-right"
                                        aria-hidden="true"></i></button>
                            </div>
                            <div class="sales-history-calendar-weekdays" aria-hidden="true">
                                <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
                            </div>
                            <div class="sales-history-calendar-days" data-calendar-days role="grid"></div>
                            <div class="sales-history-calendar-footer">
                                <span class="sales-history-calendar-range" data-calendar-range></span>
                                <div class="sales-history-calendar-actions">
                                    <button type="button" data-calendar-clear>Hapus</button>
                                    <button type="button" data-calendar-today>Hari ini</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="sales-history-filter-actions">
                    <button type="button" id="bigquerySalesResetBtn" class="sales-history-reset-btn" title="Reset filter">
                        <i class="fas fa-rotate-left"></i> Reset
                    </button>
                </div>
                <input type="hidden" id="bigquerySalesHistorySort" name="bq_sort" value="<?= htmlspecialchars($bq_history_sort, ENT_QUOTES, 'UTF-8') ?>">
            </form>
        </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const pageHeader = document.querySelector('.sales-forecast-page-sticky');
            const filterPanel = document.querySelector('.sales-history-filter-panel');
            const updateHistoryStickyOffsets = () => {
                if (!pageHeader || !filterPanel) return;
                const filterTop = 92 + pageHeader.offsetHeight;
                document.documentElement.style.setProperty('--sales-history-filter-top', `${filterTop}px`);
                document.documentElement.style.setProperty('--sales-history-table-top',
                    `${filterTop + filterPanel.offsetHeight}px`);
            };
            updateHistoryStickyOffsets();
            window.addEventListener('resize', updateHistoryStickyOffsets);

            const form = document.getElementById('salesHistoryFilterForm');
            const body = document.getElementById('bigquerySalesHistoryTableBody');
            const previous = document.getElementById('bigquerySalesHistoryPrevious');
            const next = document.getElementById('bigquerySalesHistoryNext');
            const status = document.getElementById('bigquerySalesHistoryPageStatus');
            const pageNumber = document.getElementById('bigquerySalesHistoryPageNumber');
            const pagination = document.getElementById('bigquerySalesHistoryPagination');
            const pageSizeSelect = document.getElementById('bigquerySalesHistoryPageSize');
            const searchInput = document.getElementById('bigquerySalesSearch');
            const startDateInput = document.getElementById('bigquerySalesStartDate');
            const endDateInput = document.getElementById('bigquerySalesEndDate');
            const sortInput = document.getElementById('bigquerySalesHistorySort');
            if (!form || !body || !previous || !next || !status || !pageNumber || !pagination || !
                pageSizeSelect || !searchInput || !startDateInput || !endDateInput || !sortInput) return;
            const sortTriggers = Array.from(document.querySelectorAll(
                '#bigquerySalesHistoryTable [data-bq-history-sort]'));

            let currentPage = <?= (int) $bq_history_page ?>;
            let lastPage = <?= (int) $bq_history_last_page ?>;
            let total = <?= (int) $bq_history_total ?>;
            let perPage = <?= (int) $bq_history_per_page ?>;
            let searchTimer;
            let activeRequest;
            let activeHistorySortMenu = null;

            const closeHistorySortMenu = () => {
                if (!activeHistorySortMenu) return;
                activeHistorySortMenu.trigger.setAttribute('aria-expanded', 'false');
                activeHistorySortMenu.menu.remove();
                activeHistorySortMenu = null;
            };
            const openHistorySortMenu = trigger => {
                if (activeHistorySortMenu && activeHistorySortMenu.trigger === trigger) {
                    closeHistorySortMenu();
                    return;
                }
                closeHistorySortMenu();

                const sortField = trigger.dataset.bqHistorySort;
                const sortType = trigger.dataset.sortType;
                const options = sortType === 'number' ? [{
                        label: 'Terkecil',
                        value: `${sortField}-asc`
                    },
                    {
                        label: 'Terbesar',
                        value: `${sortField}-desc`
                    },
                ] : [{
                        label: 'A – Z',
                        value: `${sortField}-asc`
                    },
                    {
                        label: 'Z – A',
                        value: `${sortField}-desc`
                    },
                ];
                const menu = document.createElement('div');
                menu.className = 'dropdown-menu show shadow';
                menu.setAttribute('role', 'menu');
                menu.style.position = 'fixed';
                menu.style.zIndex = '1090';
                menu.style.display = 'block';
                menu.style.minWidth = '170px';

                options.forEach(option => {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'dropdown-item small';
                    item.setAttribute('role', 'menuitem');
                    item.textContent = option.label;
                    item.addEventListener('click', () => {
                        sortInput.value = option.value;
                        updateHistorySortIndicators();
                        closeHistorySortMenu();
                        trigger.focus();
                        loadHistory(1);
                    });
                    menu.appendChild(item);
                });

                const divider = document.createElement('div');
                divider.className = 'dropdown-divider';
                menu.appendChild(divider);
                const reset = document.createElement('button');
                reset.type = 'button';
                reset.className = 'dropdown-item small';
                reset.setAttribute('role', 'menuitem');
                reset.textContent = 'Reset urutan';
                reset.addEventListener('click', () => {
                    sortInput.value = 'default';
                    updateHistorySortIndicators();
                    closeHistorySortMenu();
                    trigger.focus();
                    loadHistory(1);
                });
                menu.appendChild(reset);
                document.body.appendChild(menu);

                const triggerRect = trigger.getBoundingClientRect();
                const menuRect = menu.getBoundingClientRect();
                const left = Math.max(8, Math.min(triggerRect.left, window.innerWidth - menuRect.width -
                    8));
                const top = Math.min(triggerRect.bottom + 4, window.innerHeight - menuRect.height - 8);
                menu.style.left = `${left}px`;
                menu.style.top = `${Math.max(8, top)}px`;
                trigger.setAttribute('aria-expanded', 'true');
                activeHistorySortMenu = {
                    trigger,
                    menu
                };
            };
            const updateHistorySortIndicators = () => {
                sortTriggers.forEach(trigger => {
                    const header = trigger.closest('th');
                    const prefix = `${trigger.dataset.bqHistorySort}-`;
                    const isActive = sortInput.value.startsWith(prefix);
                    const direction = isActive ? sortInput.value.slice(prefix.length) : '';
                    if (header) {
                        header.setAttribute(
                            'aria-sort',
                            direction === 'asc' ? 'ascending' : direction === 'desc' ?
                            'descending' : 'none'
                        );
                    }
                });
            };
            document.addEventListener('pointerdown', event => {
                if (activeHistorySortMenu &&
                    !activeHistorySortMenu.menu.contains(event.target) &&
                    !activeHistorySortMenu.trigger.contains(event.target)) {
                    closeHistorySortMenu();
                }
            });
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' && activeHistorySortMenu) {
                    const trigger = activeHistorySortMenu.trigger;
                    closeHistorySortMenu();
                    trigger.focus();
                }
            });
            window.addEventListener('scroll', closeHistorySortMenu, true);
            window.addEventListener('resize', closeHistorySortMenu);
            sortTriggers.forEach(trigger => {
                trigger.addEventListener('click', () => openHistorySortMenu(trigger));
            });
            updateHistorySortIndicators();

            const showMessage = message => {
                body.replaceChildren();
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 8;
                cell.className = 'text-center text-muted py-4';
                cell.textContent = message;
                row.appendChild(cell);
                body.appendChild(row);
            };
            const renderRows = rows => {
                body.replaceChildren();
                if (!rows.length) {
                    showMessage('Tidak ada data penjualan BigQuery yang sesuai dengan filter.');
                    return;
                }
                const columns = ['PRODUCT_NUMBER', 'PRODUCT_NAME', 'DATA_DATE', 'CUSTOMER', 'CUSTOMER_NAME',
                    'QTY_DELIVERED_KG', 'NET_REVENUE'
                ];
                rows.forEach((item, index) => {
                    const row = document.createElement('tr');
                    row.dataset.bqHistoryRow = '1';
                    const dateText = String(item.DATA_DATE || '');
                    const dateParts = dateText.split('-');
                    const period = dateParts.length >= 3
                        ? `${dateParts[2].slice(0, 2)}/${dateParts[1]}/${dateParts[0]}`
                        : (dateParts.length === 2 ? `${dateParts[1]}/${dateParts[0]}` : dateText);
                    const values = [String((currentPage - 1) * perPage + index + 1), String(item[
                        columns[0]] ?? ''), String(item[columns[1]] ?? ''), period, String(
                        item[columns[3]] ?? ''), String(item[columns[4]] ?? ''), String(
                        item[columns[5]] ?? ''), String(item[columns[6]] ?? '')];
                    values.forEach((value, cellIndex) => {
                        const cell = document.createElement('td');
                        cell.textContent = value;
                        if (cellIndex === 0) cell.className = 'text-center text-muted';
                        if (cellIndex === 1 || cellIndex === 4) cell.className =
                            'font-monospace text-nowrap';
                        if (cellIndex === 3) cell.className = 'text-nowrap';
                        if (cellIndex === 6 || cellIndex === 7) cell.className =
                            'text-end font-monospace text-nowrap';
                        row.appendChild(cell);
                    });
                    body.appendChild(row);
                });
            };
            const updatePagination = () => {
                const first = total ? (currentPage - 1) * perPage + 1 : 0;
                const last = Math.min(currentPage * perPage, total);
                status.textContent =
                    `Menampilkan ${first.toLocaleString('id-ID')}–${last.toLocaleString('id-ID')} dari ${total.toLocaleString('id-ID')} baris`;
                pageNumber.textContent = `${currentPage} / ${lastPage}`;
                previous.disabled = currentPage <= 1;
                next.disabled = currentPage >= lastPage;
                pagination.hidden = total === 0;
            };
            const kpiTotalLabelEl = document.getElementById('bqKpiTotalLabel');
            const kpiTotalValueEl = document.getElementById('bqKpiTotalValue');
            const kpiTxLabelEl = document.getElementById('bqKpiTxLabel');
            const kpiTxValueEl = document.getElementById('bqKpiTxValue');

            const updateHistoryKpiAndChart = (result) => {
                if (!result || !result.stats_included) return;
                const periodLabel = String(result.period_label || '');
                if (kpiTotalLabelEl && periodLabel) {
                    kpiTotalLabelEl.textContent = `Total penjualan aktual · ${periodLabel}`;
                }
                if (kpiTxLabelEl && periodLabel) {
                    kpiTxLabelEl.textContent = `Jumlah transaksi · ${periodLabel}`;
                }
                const statsOk = Boolean(result.statistics_available && result.has_data && result.summary);
                if (kpiTotalValueEl) {
                    kpiTotalValueEl.textContent = '';
                    if (statsOk) {
                        const strong = document.createElement('strong');
                        strong.textContent = Number(result.summary.total_sales_tons || 0).toLocaleString('id-ID', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                        const unit = document.createElement('span');
                        unit.textContent = 'Ton';
                        kpiTotalValueEl.append(strong, document.createTextNode(' '), unit);
                    } else {
                        const muted = document.createElement('span');
                        muted.className = 'text-muted';
                        muted.textContent = 'Tidak tersedia';
                        kpiTotalValueEl.appendChild(muted);
                    }
                }
                if (kpiTxValueEl) {
                    kpiTxValueEl.textContent = '';
                    if (statsOk) {
                        const strong = document.createElement('strong');
                        strong.textContent = Math.round(Number(result.summary.transaction_count || 0)).toLocaleString('id-ID');
                        const unit = document.createElement('span');
                        unit.textContent = 'transaksi';
                        kpiTxValueEl.append(strong, document.createTextNode(' '), unit);
                    } else {
                        const muted = document.createElement('span');
                        muted.className = 'text-muted';
                        muted.textContent = 'Tidak tersedia';
                        kpiTxValueEl.appendChild(muted);
                    }
                }
                if (typeof window.__updateSalesHistoryChart === 'function') {
                    window.__updateSalesHistoryChart(
                        Array.isArray(result.month_labels) ? result.month_labels : [],
                        Array.isArray(result.month_totals) ? result.month_totals : [],
                        Boolean(result.statistics_available),
                        Boolean(result.has_data)
                    );
                }
            };

            const loadHistory = async (page, includeStats = false) => {
                activeRequest?.abort();
                activeRequest = new AbortController();
                const params = new URLSearchParams({
                    section: 'history',
                    ajax: 'history-data',
                    year: '<?= (int) $year ?>',
                    bq_search: searchInput.value,
                    bq_start_date: startDateInput.value,
                    bq_end_date: endDateInput.value,
                    bq_sort: sortInput.value,
                    bq_per_page: String(perPage),
                    bq_page: String(page),
                });
                if (includeStats) {
                    params.set('include_stats', '1');
                }
                body.setAttribute('aria-busy', 'true');
                try {
                    const response = await fetch(`/forecast-sales?${params.toString()}`, {
                        headers: {
                            'Accept': 'application/json'
                        },
                        cache: 'no-store',
                        signal: activeRequest.signal
                    });
                    if (!response.ok) throw new Error('Data riwayat penjualan tidak dapat dimuat.');
                    const result = await response.json();
                    currentPage = Number(result.page) || 1;
                    lastPage = Number(result.last_page) || 1;
                    total = Number(result.total) || 0;
                    perPage = Number(result.per_page) || perPage;
                    pageSizeSelect.value = String(perPage);
                    if (result.error) {
                        showMessage(result.error);
                    } else {
                        renderRows(Array.isArray(result.rows) ? result.rows : []);
                        updateHistoryKpiAndChart(result);
                    }
                    updatePagination();
                    if (includeStats) {
                        try {
                            const nextUrl = new URL(window.location.href);
                            nextUrl.searchParams.set('section', 'history');
                            if (startDateInput.value) nextUrl.searchParams.set('bq_start_date', startDateInput.value);
                            else nextUrl.searchParams.delete('bq_start_date');
                            if (endDateInput.value) nextUrl.searchParams.set('bq_end_date', endDateInput.value);
                            else nextUrl.searchParams.delete('bq_end_date');
                            window.history.replaceState(null, '', `${nextUrl.pathname}${nextUrl.search}`);
                        } catch (_) {
                            // Ignore URL sync errors
                        }
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') showMessage(error.message ||
                        'Terjadi kendala saat memuat data.');
                } finally {
                    body.removeAttribute('aria-busy');
                }
            };

            let suppressDateAutoLoad = false;
            form.addEventListener('submit', event => {
                event.preventDefault();
                loadHistory(1, true);
            });
            searchInput.addEventListener('input', () => {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(() => loadHistory(1, false), 450);
            });
            startDateInput.addEventListener('change', () => {
                if (!suppressDateAutoLoad) loadHistory(1, true);
            });
            endDateInput.addEventListener('change', () => {
                if (!suppressDateAutoLoad) loadHistory(1, true);
            });
            const resetBtn = document.getElementById('bigquerySalesResetBtn');
            if (resetBtn) {
                resetBtn.addEventListener('click', () => {
                    suppressDateAutoLoad = true;
                    searchInput.value = '';
                    sortInput.value = '';
                    startDateInput.value = startDateInput.dataset.defaultValue || startDateInput.min || '';
                    endDateInput.value = endDateInput.dataset.defaultValue || endDateInput.max || '';
                    startDateInput.dispatchEvent(new Event('change', { bubbles: true }));
                    endDateInput.dispatchEvent(new Event('change', { bubbles: true }));
                    suppressDateAutoLoad = false;
                    loadHistory(1, true);
                });
            }
            const syncForm = document.getElementById('syncBigQueryHistoryForm');
            const syncBtn = document.getElementById('syncBigQueryHistoryBtn');
            if (syncForm && syncBtn) {
                syncForm.addEventListener('submit', () => {
                    syncBtn.disabled = true;
                    syncBtn.classList.add('is-syncing');
                    const labelEl = syncBtn.querySelector('span');
                    if (labelEl) labelEl.textContent = 'Menyinkronkan...';
                });
            }
            pageSizeSelect.addEventListener('change', () => {
                perPage = Number(pageSizeSelect.value) || 50;
                loadHistory(1);
            });
            previous.addEventListener('click', () => {
                if (currentPage > 1) loadHistory(currentPage - 1);
            });
            next.addEventListener('click', () => {
                if (currentPage < lastPage) loadHistory(currentPage + 1);
            });
        });

    </script>
    <?php
    $bqFirstRow = $bq_history_total > 0
        ? (($bq_history_page - 1) * $bq_history_per_page) + 1
        : 0;
    ?>
    <div class="table-responsive sales-history-sticky-table-wrap">
        <table class="table table-hover align-middle mb-0 small sales-history-table" id="bigquerySalesHistoryTable">
            <thead class="table-light">
                <tr>
                    <th class="text-center text-nowrap">Nomor</th>
                    <th class="text-nowrap">Nomor Material</th>
                    <th aria-sort="none"><button type="button"
                            class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-bq-history-sort="product" data-sort-type="text" aria-haspopup="true"
                            aria-expanded="false">Nama Produk <i class="fas fa-caret-down small text-secondary"
                                aria-hidden="true"></i></button></th>
                    <th class="text-nowrap">Tanggal Penjualan</th>
                    <th class="text-nowrap">Kode Pelanggan</th>
                    <th aria-sort="none"><button type="button"
                            class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-bq-history-sort="customer" data-sort-type="text" aria-haspopup="true"
                            aria-expanded="false">Nama Pelanggan <i class="fas fa-caret-down small text-secondary"
                                aria-hidden="true"></i></button></th>
                    <th class="text-end text-nowrap" aria-sort="none"><button type="button"
                            class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-bq-history-sort="quantity" data-sort-type="number" aria-haspopup="true"
                            aria-expanded="false">Kuantitas (KG) <i class="fas fa-caret-down small text-secondary"
                                aria-hidden="true"></i></button></th>
                    <th class="text-end text-nowrap" aria-sort="none"><button type="button"
                            class="btn btn-link p-0 text-decoration-none text-dark fw-semibold"
                            data-bq-history-sort="revenue" data-sort-type="number" aria-haspopup="true"
                            aria-expanded="false">Pendapatan Bersih (Rp) <i
                                class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                </tr>
            </thead>
            <tbody id="bigquerySalesHistoryTableBody">
                <?php
                $bqRenderedRowCount = is_array($bq_history_rows) ? count($bq_history_rows) : -1;
                error_log(sprintf(
                    'Sales history view request_id=%s stage=table_body rows=%d state=%s fields=%s',
                    $bq_history_diagnostic_id ?? 'untracked',
                    $bqRenderedRowCount,
                    $bq_history_error !== null ? 'error' : (empty($bq_history_rows) ? 'empty' : 'data'),
                    implode(',', array_keys($bq_history_rows[0] ?? []))
                ));
                ?>
                <?php if ($bq_history_error !== null): ?>
                <tr>
                    <td colspan="8" class="text-center text-warning py-4" role="status"><?= htmlspecialchars($bq_history_error, ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
                <?php elseif (empty($bq_history_rows)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">Tidak ada data penjualan BigQuery yang sesuai
                        dengan filter.</td>
                </tr>
                <?php else: ?>
                <?php foreach ($bq_history_rows as $bqRowIndex => $bqRow): ?>
                <?php
                        $bqPeriodTimestamp = strtotime((string) ($bqRow['DATA_DATE'] ?? ''));
                        $bqPeriodLabel = $bqPeriodTimestamp === false
                            ? (string) ($bqRow['DATA_DATE'] ?? '')
                            : date('d/m/Y', $bqPeriodTimestamp);
                        ?>
                <tr data-bq-history-row="1">
                    <td class="text-center text-muted"><?= $bqFirstRow + $bqRowIndex ?></td>
                    <td class="font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['PRODUCT_NUMBER'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) ($bqRow['PRODUCT_NAME'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="text-nowrap"><?= htmlspecialchars($bqPeriodLabel, ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['CUSTOMER'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) ($bqRow['CUSTOMER_NAME'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['QTY_DELIVERED_KG'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['NET_REVENUE'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="finish-product-pagination sales-history-pagination px-3" id="bigquerySalesHistoryPagination"
        <?= $bq_history_total === 0 ? 'hidden' : '' ?>>
        <div class="finish-product-page-size">
            <label for="bigquerySalesHistoryPageSize">Tampilkan</label>
            <select id="bigquerySalesHistoryPageSize" aria-label="Jumlah baris riwayat per halaman">
                <?php foreach ([50, 100, 150, 500, 1000] as $historyPageSize): ?>
                <option value="<?= $historyPageSize ?>" <?= (int) $bq_history_per_page === $historyPageSize ? 'selected' : '' ?>><?= $historyPageSize ?></option>
                <?php endforeach; ?>
            </select>
            <span>data</span>
        </div>
        <span class="finish-product-page-status" id="bigquerySalesHistoryPageStatus" aria-live="polite">
            <?php $bqVisibleStart = $bq_history_total > 0 ? (($bq_history_page - 1) * $bq_history_per_page) + 1 : 0; ?>
            Menampilkan <?= number_format($bqVisibleStart, 0, ',', '.') ?>–<?= number_format(min($bq_history_page * $bq_history_per_page, $bq_history_total), 0, ',', '.') ?> dari <?= number_format((int) $bq_history_total, 0, ',', '.') ?> baris
        </span>
        <div class="finish-product-page-controls">
            <button type="button" id="bigquerySalesHistoryPrevious" aria-label="Halaman sebelumnya" <?= $bq_history_page <= 1 ? 'disabled' : '' ?>><i
                    class="fas fa-chevron-left"></i></button>
            <span id="bigquerySalesHistoryPageNumber"><?= (int) $bq_history_page ?> / <?= (int) $bq_history_last_page ?></span>
            <button type="button" id="bigquerySalesHistoryNext" aria-label="Halaman berikutnya" <?= $bq_history_page >= $bq_history_last_page ? 'disabled' : '' ?>><i
                    class="fas fa-chevron-right"></i></button>
        </div>
    </div>
    </section>
</div>
<?php endif; ?>

<script>
    (() => {
        const form = document.getElementById('bulkForecastForm');
        if (!form) return;
        const mode = document.getElementById('bulkForecastMode');
        const fileInput = document.getElementById('bulkForecastFile');
        const dropzone = document.getElementById('bulkForecastDropzone');
        const dropTitle = document.getElementById('bulkForecastDropTitle');
        const dropSub = document.getElementById('bulkForecastDropSub');
        const templateToggle = document.getElementById('bulkForecastTemplateToggle');
        const templateBox = document.getElementById('bulkForecastTemplateBox');
        const templateButton = document.getElementById('bulkForecastDownloadTemplate');
        const modeCards = Array.from(form.querySelectorAll('[data-bulk-mode]'));
        const exampleBar = document.getElementById('bulkForecastExample');
        const feedback = document.getElementById('bulkForecastUploadFeedback');
        const preview = document.getElementById('bulkForecastPreview');
        const previewText = document.getElementById('bulkForecastPreviewText');
        const previewWrap = document.getElementById('bulkForecastPreviewWrap');
        const previewRows = document.getElementById('bulkForecastPreviewRows');
        const hiddenChanges = document.getElementById('bulkForecastChanges');
        const submitButton = document.getElementById('bulkForecastSubmit');
        const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September',
            'Oktober', 'November', 'Desember'
        ];
        const modeMeta = {
            replace: {
                label: 'Ganti dengan nilai dari file',
                example: 'Contoh: forecast saat ini <strong>600.000</strong>, nilai file <strong>100.000</strong> &rarr; hasil <strong>100.000</strong>'
            },
            add: {
                label: 'Tambahkan ke nilai saat ini',
                example: 'Contoh: forecast saat ini <strong>600.000</strong>, nilai file <strong>100.000</strong> &rarr; hasil <strong>700.000</strong>'
            },
            subtract: {
                label: 'Kurangi dari nilai saat ini',
                example: 'Contoh: forecast saat ini <strong>600.000</strong>, nilai file <strong>100.000</strong> &rarr; hasil <strong>500.000</strong>'
            }
        };
        const templateProducts = <?= json_encode(array_map(static fn (array $item): array => ['code' => $item['code'], 'name' => $item['name']], $bulk_forecast_rows ?? []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        let uploadedChanges = [];
        let isUploading = false;
        const numberFormat = value => new Intl.NumberFormat('id-ID', {
            maximumFractionDigits: 2
        }).format(value);

        function renderPreview() {
            previewRows.innerHTML = '';
            hiddenChanges.innerHTML = '';
            let invalid = false;
            const products = new Set();
            uploadedChanges.forEach(change => {
                const current = Number(change.current || 0);
                const entered = Number(change.value);
                let result = entered;
                if (mode.value === 'add') result = current + entered;
                if (mode.value === 'subtract') result = current - entered;
                if (!Number.isFinite(entered) || entered < 0 || result < 0 || result > 999999999) invalid =
                    true;
                products.add(change.product_id);
                const row = document.createElement('tr');
                [change.code, change.name, monthNames[Number(change.month.slice(1)) - 1] || change.month,
                    numberFormat(current), numberFormat(entered), numberFormat(result)
                ].forEach((value, index) => {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    if (index >= 3) cell.className = 'text-end';
                    row.appendChild(cell);
                });
                if (result < 0 || result > 999999999) row.classList.add('table-danger');
                previewRows.appendChild(row);
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = `changes[${change.product_id}][${change.month}]`;
                hidden.value = String(entered);
                hiddenChanges.appendChild(hidden);
            });
            previewWrap.hidden = uploadedChanges.length === 0;
            submitButton.disabled = uploadedChanges.length === 0 || invalid;
            preview.classList.toggle('is-invalid', invalid);
            if (previewText) {
                previewText.textContent = invalid ?
                    'Hasil perubahan tidak valid. Periksa nilai; pengurangan tidak boleh menghasilkan angka negatif.' :
                    uploadedChanges.length === 0 ?
                    'Unggah file untuk melihat pratinjau perubahan.' :
                    `${uploadedChanges.length} nilai bulan dari ${products.size} produk akan diperbarui. Pastikan nilai saat ini, nilai file, dan hasil sudah sesuai.`;
            }
        }

        function selectMode(nextMode) {
            if (!modeMeta[nextMode]) return;
            mode.value = nextMode;
            modeCards.forEach(card => {
                const isActive = card.dataset.bulkMode === nextMode;
                card.classList.toggle('is-active', isActive);
                card.setAttribute('aria-checked', isActive ? 'true' : 'false');
            });
            if (exampleBar) {
                exampleBar.innerHTML = modeMeta[nextMode].example;
            }
            renderPreview();
        }

        modeCards.forEach(card => {
            card.addEventListener('click', () => selectMode(card.dataset.bulkMode));
        });

        if (templateToggle && templateBox) {
            templateToggle.addEventListener('click', () => {
                const willOpen = templateBox.hidden;
                templateBox.hidden = !willOpen;
                templateToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                templateToggle.classList.toggle('is-open', willOpen);
            });
        }

        async function uploadSelectedFile(file) {
            if (!file || isUploading) return;
            const data = new FormData();
            data.append('forecast_bulk_file', file);
            data.append('forecast_year', form.querySelector('[name="forecast_year"]').value);
            isUploading = true;
            if (dropzone) dropzone.classList.add('is-loading');
            if (dropTitle) dropTitle.textContent = file.name;
            if (dropSub) dropSub.innerHTML = 'Membaca file &amp; mencocokkan kode produk...';
            if (feedback) {
                feedback.hidden = true;
                feedback.textContent = '';
            }
            try {
                const response = await fetch('/forecast-sales/preview-bulk-upload', {
                    method: 'POST',
                    body: data,
                    cache: 'no-store'
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'File tidak dapat diproses.');
                uploadedChanges = result.changes;
                renderPreview();
                if (dropSub) {
                    dropSub.innerHTML = `<span class="text-success fw-semibold">${result.cells} nilai bulan dari ${result.products} produk dimuat</span> &middot; <span class="bulk-edit-pick-link">Ganti file</span>`;
                }
            } catch (error) {
                uploadedChanges = [];
                renderPreview();
                if (dropTitle) dropTitle.textContent = 'Tarik file ke sini';
                if (dropSub) dropSub.innerHTML = 'atau <span class="bulk-edit-pick-link">pilih file</span> &middot; .csv / .xlsx';
                if (feedback) {
                    feedback.hidden = false;
                    feedback.textContent = error.message;
                    feedback.className = 'small mt-2 text-danger';
                }
            } finally {
                isUploading = false;
                if (dropzone) dropzone.classList.remove('is-loading');
            }
        }

        if (dropzone) {
            dropzone.addEventListener('click', () => fileInput.click());
            dropzone.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    fileInput.click();
                }
            });
            ['dragenter', 'dragover'].forEach(evtName => {
                dropzone.addEventListener(evtName, event => {
                    event.preventDefault();
                    dropzone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'dragend', 'drop'].forEach(evtName => {
                dropzone.addEventListener(evtName, event => {
                    event.preventDefault();
                    dropzone.classList.remove('is-dragover');
                });
            });
            dropzone.addEventListener('drop', event => {
                const droppedFile = event.dataTransfer?.files?.[0];
                if (droppedFile) uploadSelectedFile(droppedFile);
            });
        }

        fileInput.addEventListener('change', () => {
            const chosenFile = fileInput.files?.[0];
            if (chosenFile) uploadSelectedFile(chosenFile);
        });

        templateButton.addEventListener('click', () => {
            const header = ['Kode Produk', 'Nama Produk', ...monthNames];
            const quote = value => `"${String(value).replaceAll('"', '""')}"`;
            const lines = [header, ...templateProducts.map(product => [product.code, product.name, ...Array(
                12).fill('')])];
            const csv = '\uFEFF' + lines.map(line => line.map(quote).join(',')).join('\r\n');
            const url = URL.createObjectURL(new Blob([csv], {
                type: 'text/csv;charset=utf-8'
            }));
            const link = document.createElement('a');
            link.href = url;
            link.download = 'template-edit-forecast-massal.csv';
            link.click();
            URL.revokeObjectURL(url);
        });
        form.addEventListener('submit', event => {
            if (submitButton.disabled || uploadedChanges.length === 0) {
                event.preventDefault();
                return;
            }
            const activeModeLabel = modeMeta[mode.value]?.label || mode.value;
            if (!window.confirm(
                    `Simpan ${uploadedChanges.length} perubahan forecast dengan mode ${activeModeLabel}?`
                )) event.preventDefault();
        });
    })();

</script>

<div class="modal fade" id="modalImportForecast" tabindex="-1" aria-labelledby="modalImportForecastLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered raw-modal-dialog is-sm">
        <div class="modal-content raw-modal-content">
            <form action="/forecast-sales/import-xlsx" method="POST" enctype="multipart/form-data" id="importForecastForm" class="raw-modal-form">
                <input type="hidden" name="redirect_chart_tab" data-sync-chart-tab value="<?= htmlspecialchars($initialChartTab, ENT_QUOTES, 'UTF-8') ?>">
                <div class="raw-modal-header">
                    <div class="raw-modal-icon is-green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5M9.5 12.5l5 5M14.5 12.5l-5 5"/></svg>
                    </div>
                    <div>
                        <h2 class="raw-modal-title" id="modalImportForecastLabel">Upload Forecast Excel</h2>
                        <p class="raw-modal-subtitle">Unggah file forecast per bulan dalam satu tahun.</p>
                    </div>
                </div>
                <div class="raw-modal-body">
                    <div class="raw-modal-field">
                        <label for="forecastImportYear">Tahun Forecast</label>
                        <div class="raw-modal-in">
                            <input type="number" id="forecastImportYear" name="forecast_year" class="raw-modal-input"
                                min="2000" max="2100" value="<?= (int)$year ?>" required>
                        </div>
                    </div>

                    <div class="raw-modal-field mb-0">
                        <label for="forecastImportFile">File Excel (.xlsx)</label>
                        <input type="file" id="forecastImportFile" name="forecast_file"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required hidden>
                        <div class="sf-xlsx-dz" id="forecastImportDropzone" tabindex="0" role="button" aria-label="Pilih file Excel forecast (.xlsx)">
                            <div class="raw-modal-dz-up" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                            </div>
                            <b>Tarik file ke sini atau <u>pilih file</u></b>
                            <small>Format .xlsx</small>
                        </div>
                        <div class="raw-modal-fc" id="forecastImportFileCard" hidden>
                            <div class="raw-modal-fc-ext">XLSX</div>
                            <div class="raw-modal-fc-meta">
                                <div class="raw-modal-fc-name" id="forecastImportFileName"></div>
                                <small id="forecastImportFileSize"></small>
                            </div>
                            <button type="button" class="raw-modal-fc-remove" id="forecastImportFileRemove" aria-label="Hapus file">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="sf-xlsx-rules">
                        <div class="sf-xlsx-rule">
                            <span class="sf-xlsx-rule-ic" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                            </span>
                            <div class="sf-xlsx-rule-body">
                                <div class="sf-xlsx-rule-text">Satu sheet per bulan, nama sheet = nama bulan</div>
                                <div class="sf-xlsx-month-chips">
                                    <?php foreach ($monthLabels as $mLabel): ?>
                                        <span class="sf-xlsx-month-chip"><?= htmlspecialchars($mLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="sf-xlsx-rule">
                            <span class="sf-xlsx-rule-ic" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/></svg>
                            </span>
                            <div class="sf-xlsx-rule-body">
                                <div class="sf-xlsx-rule-text">Baris pertama berisi kolom</div>
                                <div class="sf-xlsx-col-chips">
                                    <span class="sf-xlsx-col-chip">Nomor Material</span>
                                    <span class="sf-xlsx-col-chip">Nama Material</span>
                                    <span class="sf-xlsx-col-chip">Forecast</span>
                                </div>
                            </div>
                        </div>

                        <div class="sf-xlsx-rule">
                            <span class="sf-xlsx-rule-ic" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/></svg>
                            </span>
                            <div class="sf-xlsx-rule-body">
                                <div class="sf-xlsx-rule-text">Nomor material harus ada di master Produk Jadi</div>
                            </div>
                        </div>

                        <div class="sf-xlsx-rule">
                            <span class="sf-xlsx-rule-ic" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 4v5c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V7l7-4z"/><path d="M9.5 12.2l1.8 1.8 3.5-3.8"/></svg>
                            </span>
                            <div class="sf-xlsx-rule-body">
                                <div class="sf-xlsx-rule-text">Bulan yang tidak diunggah tetap dipertahankan</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="raw-modal-footer">
                    <button type="button" class="raw-modal-btn is-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="raw-modal-btn is-green" id="forecastImportSubmitBtn" disabled>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                        Impor Forecast
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(() => {
    const modal = document.getElementById('modalImportForecast');
    const fileInput = document.getElementById('forecastImportFile');
    const dropzone = document.getElementById('forecastImportDropzone');
    const fileCard = document.getElementById('forecastImportFileCard');
    const fileNameEl = document.getElementById('forecastImportFileName');
    const fileSizeEl = document.getElementById('forecastImportFileSize');
    const removeBtn = document.getElementById('forecastImportFileRemove');
    const submitBtn = document.getElementById('forecastImportSubmitBtn');
    if (!modal || !fileInput || !dropzone || !fileCard || !submitBtn) return;

    const formatSize = (bytes) => (
        bytes > 1048576
            ? `${(bytes / 1048576).toFixed(1)} MB`
            : `${Math.max(1, Math.round(bytes / 1024))} KB`
    );

    const setFile = (file) => {
        dropzone.hidden = Boolean(file);
        fileCard.hidden = !file;
        submitBtn.disabled = !file;
        if (file) {
            if (fileNameEl) fileNameEl.textContent = file.name;
            if (fileSizeEl) fileSizeEl.textContent = formatSize(file.size);
        }
    };

    dropzone.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            fileInput.click();
        }
    });

    fileInput.addEventListener('change', () => {
        setFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
    });

    if (removeBtn) {
        removeBtn.addEventListener('click', () => {
            fileInput.value = '';
            setFile(null);
        });
    }

    ['dragenter', 'dragover'].forEach((eventName) => {
        dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.add('is-drag');
        });
    });

    ['dragleave', 'drop'].forEach((eventName) => {
        dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.remove('is-drag');
        });
    });

    dropzone.addEventListener('drop', (event) => {
        const droppedFile = event.dataTransfer && event.dataTransfer.files ? event.dataTransfer.files[0] : null;
        if (!droppedFile || !/\.xlsx$/i.test(droppedFile.name)) return;
        if (typeof DataTransfer !== 'undefined') {
            const dt = new DataTransfer();
            dt.items.add(droppedFile);
            fileInput.files = dt.files;
        }
        setFile(droppedFile);
    });

    modal.addEventListener('hidden.bs.modal', () => {
        fileInput.value = '';
        setFile(null);
    });
})();
</script>

<!-- Modal Hapus Data Forecast / Sales per Bulan atau Tahun -->
<div class="modal fade" id="modalDeleteSalesForecast" tabindex="-1" aria-labelledby="modalDeleteSalesForecastLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered raw-modal-dialog is-sm">
        <div class="modal-content raw-modal-content">
            <form action="/forecast-sales/delete-period" method="POST" id="deletePeriodSalesForecastForm" class="raw-modal-form">
                <input type="hidden" name="redirect_chart_tab" data-sync-chart-tab value="<?= htmlspecialchars($initialChartTab, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="delete_target" id="deletePeriodTarget" value="both">
                <input type="hidden" name="delete_scope" id="deletePeriodScope" value="months">

                <div class="raw-modal-header">
                    <div class="raw-modal-icon is-red" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 011-1h6a1 1 0 011 1v2"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                    </div>
                    <div>
                        <h2 class="raw-modal-title" id="modalDeleteSalesForecastLabel">Hapus Data Forecast &amp; Sales</h2>
                        <p class="raw-modal-subtitle">Pilih bulan atau satu tahun penuh agar data di periode lain tetap aman.</p>
                    </div>
                </div>

                <div class="raw-modal-body">
                    <div class="raw-modal-field">
                        <label>Jenis data yang dihapus</label>
                        <div class="sf-del-targets" role="tablist" aria-label="Jenis data yang dihapus">
                            <button type="button" class="sf-del-target is-active" data-del-target="both" role="tab" aria-selected="true">Forecast &amp; Sales</button>
                            <button type="button" class="sf-del-target" data-del-target="forecast" role="tab" aria-selected="false">Forecast saja</button>
                            <button type="button" class="sf-del-target" data-del-target="sales" role="tab" aria-selected="false">Kebutuhan Sales</button>
                        </div>
                    </div>

                    <div class="raw-modal-g2">
                        <div class="raw-modal-field">
                            <label for="deletePeriodYear">Tahun</label>
                            <div class="raw-modal-in">
                                <input type="number" id="deletePeriodYear" name="delete_year" class="raw-modal-input"
                                    min="2000" max="2100" value="<?= (int) $year ?>" required>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label>Cakupan penghapusan</label>
                            <div class="sf-del-scopes" role="radiogroup" aria-label="Cakupan penghapusan">
                                <button type="button" class="sf-del-scope is-active" data-del-scope="months" role="radio" aria-checked="true">Pilih bulan</button>
                                <button type="button" class="sf-del-scope" data-del-scope="year" role="radio" aria-checked="false">1 tahun penuh</button>
                            </div>
                        </div>
                    </div>

                    <div class="raw-modal-field" id="deletePeriodMonthsWrap">
                        <div class="sf-del-months-head">
                            <label class="mb-0">Pilih bulan yang ingin dihapus</label>
                            <div class="sf-del-months-quick">
                                <button type="button" id="deleteMonthsSelectAll">Pilih semua</button>
                                <span>&middot;</span>
                                <button type="button" id="deleteMonthsClearAll">Bersihkan</button>
                            </div>
                        </div>
                        <?php
                        $preselectedDelMonth = $selectedForecastMonth !== ''
                            ? (int) substr($selectedForecastMonth, 5, 2)
                            : 0;
                        ?>
                        <div class="sf-del-months-grid" id="deletePeriodMonthsGrid">
                            <?php foreach ($monthLabels as $mIdx => $mLabel): $mNum = $mIdx + 1; $isChecked = $mNum === $preselectedDelMonth; ?>
                                <label class="sf-del-month-chip <?= $isChecked ? 'is-selected' : '' ?>">
                                    <input type="checkbox" name="delete_months[]" value="<?= $mNum ?>" <?= $isChecked ? 'checked' : '' ?> hidden>
                                    <span><?= htmlspecialchars($mLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="sf-del-warning" id="deletePeriodSummary" role="status" aria-live="polite"></div>
                </div>

                <div class="raw-modal-footer">
                    <button type="button" class="raw-modal-btn is-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="raw-modal-btn is-danger" id="deletePeriodSubmitBtn" disabled>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 011-1h6a1 1 0 011 1v2"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/></svg>
                        <span>Hapus Data</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('deletePeriodSalesForecastForm');
    if (!form) return;
    const targetInput = document.getElementById('deletePeriodTarget');
    const scopeInput = document.getElementById('deletePeriodScope');
    const yearInput = document.getElementById('deletePeriodYear');
    const monthsWrap = document.getElementById('deletePeriodMonthsWrap');
    const summaryEl = document.getElementById('deletePeriodSummary');
    const submitBtn = document.getElementById('deletePeriodSubmitBtn');
    const selectAllBtn = document.getElementById('deleteMonthsSelectAll');
    const clearAllBtn = document.getElementById('deleteMonthsClearAll');
    const targetBtns = Array.from(form.querySelectorAll('[data-del-target]'));
    const scopeBtns = Array.from(form.querySelectorAll('[data-del-scope]'));
    const monthCheckboxes = Array.from(form.querySelectorAll('input[name="delete_months[]"]'));
    const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    const syncUI = () => {
        const yearVal = parseInt(yearInput?.value || '0', 10) || '';
        const scope = scopeInput?.value === 'year' ? 'year' : 'months';
        const target = targetInput?.value || 'both';
        const targetLabel = target === 'forecast'
            ? 'Forecast saja'
            : (target === 'sales' ? 'Kebutuhan Sales saja' : 'Forecast & Kebutuhan Sales');

        if (monthsWrap) monthsWrap.hidden = scope === 'year';

        const checkedMonths = monthCheckboxes
            .filter((cb) => cb.checked)
            .map((cb) => Number(cb.value))
            .filter((n) => n >= 1 && n <= 12);

        monthCheckboxes.forEach((cb) => {
            const chip = cb.closest('.sf-del-month-chip');
            if (chip) chip.classList.toggle('is-selected', cb.checked);
        });

        const valid = Boolean(yearVal && (scope === 'year' || checkedMonths.length > 0));
        if (submitBtn) submitBtn.disabled = !valid;

        if (!summaryEl) return;
        if (!yearVal) {
            summaryEl.textContent = 'Isi tahun terlebih dahulu.';
            return;
        }
        if (scope === 'year') {
            summaryEl.innerHTML = `Akan menghapus <strong>${targetLabel}</strong> untuk <strong>seluruh tahun ${yearVal} (Jan–Des)</strong>. Data di tahun lain tetap aman.`;
        } else if (checkedMonths.length === 0) {
            summaryEl.textContent = 'Pilih minimal satu bulan di atas untuk dihapus.';
        } else {
            const names = checkedMonths.map((m) => shortMonths[m - 1]).join(', ');
            summaryEl.innerHTML = `Akan menghapus <strong>${targetLabel}</strong> untuk <strong>${names} ${yearVal}</strong>. Bulan dan tahun lainnya tetap aman.`;
        }
    };

    targetBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            if (targetInput) targetInput.value = btn.dataset.delTarget || 'both';
            targetBtns.forEach((item) => {
                const active = item === btn;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            syncUI();
        });
    });

    scopeBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            if (scopeInput) scopeInput.value = btn.dataset.delScope === 'year' ? 'year' : 'months';
            scopeBtns.forEach((item) => {
                const active = item === btn;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-checked', active ? 'true' : 'false');
            });
            syncUI();
        });
    });

    monthCheckboxes.forEach((cb) => cb.addEventListener('change', syncUI));
    if (yearInput) yearInput.addEventListener('input', syncUI);

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', () => {
            monthCheckboxes.forEach((cb) => { cb.checked = true; });
            syncUI();
        });
    }
    if (clearAllBtn) {
        clearAllBtn.addEventListener('click', () => {
            monthCheckboxes.forEach((cb) => { cb.checked = false; });
            syncUI();
        });
    }

    form.addEventListener('submit', () => {
        if (submitBtn) {
            submitBtn.disabled = true;
            const label = submitBtn.querySelector('span');
            if (label) label.textContent = 'Menghapus...';
        }
    });

    syncUI();
})();
</script>

<!-- Modal Generate Forecast -->
<div class="modal fade" id="modalGenerateForecast" tabindex="-1" aria-labelledby="modalGenerateForecastLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered raw-modal-dialog is-sm">
        <div class="modal-content raw-modal-content">
            <form action="/forecast-sales/generate" method="POST" id="generateForecastForm" class="raw-modal-form">
                <input type="hidden" name="redirect_section" value="needs">
                <input type="hidden" name="redirect_chart_tab" data-sync-chart-tab value="<?= htmlspecialchars($initialChartTab, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="horizon_months" id="genForecastHorizon" value="3">
                <input type="hidden" name="keep_other_months" id="genForecastKeepOther" value="1">

                <div class="raw-modal-header">
                    <div class="raw-modal-icon is-blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 16l.9 2.1L22 19l-2.1.9L19 22l-.9-2.1L16 19l2.1-.9L19 16z"/></svg>
                    </div>
                    <div>
                        <h2 class="raw-modal-title" id="modalGenerateForecastLabel">Generate Forecast AI Gemini</h2>
                        <p class="raw-modal-subtitle">Proyeksi berbasis AI Gemini dari seluruh histori penjualan aktual BigQuery &amp; SO lokal.</p>
                    </div>
                </div>

                <div class="raw-modal-body">
                    <?php
                    $geminiConfigured = ! empty(\App\Config\AppConfig::getGeminiApiKey());
                    $geminiActiveModel = \App\Config\AppConfig::getGeminiModel();
                    ?>
                    <div class="sf-gen-ai-status <?= $geminiConfigured ? 'is-ready' : 'is-fallback' ?>">
                        <?php if ($geminiConfigured): ?>
                            <i class="fas fa-sparkles" aria-hidden="true"></i>
                            <span><strong>AI Gemini aktif</strong> (<code><?= htmlspecialchars($geminiActiveModel, ENT_QUOTES, 'UTF-8') ?></code>) &middot; Diproses hemat token per batch, otomatis fallback jika kuota limit.</span>
                        <?php else: ?>
                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                            <span>API Key Gemini belum diisi di <a href="/settings" class="fw-semibold">Pengaturan AI &amp; Data</a>. Sementara akan memakai perhitungan fallback otomatis.</span>
                        <?php endif; ?>
                    </div>

                    <div class="raw-modal-g2">
                        <div class="raw-modal-field">
                            <label for="genForecastYear">Tahun target</label>
                            <div class="raw-modal-in">
                                <input type="number" id="genForecastYear" name="forecast_year" class="raw-modal-input"
                                    min="2020" max="2100" value="<?= (int) $year ?>" required>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="genForecastStartMonth">Mulai dari bulan</label>
                            <div class="raw-modal-in">
                                <?php
                                $defaultGenStartMonth = $selectedForecastMonth !== ''
                                    ? (int) substr($selectedForecastMonth, 5, 2)
                                    : ((int) $year === (int) date('Y') ? (int) date('n') : 1);
                                ?>
                                <select id="genForecastStartMonth" name="start_month" class="raw-modal-select">
                                    <?php foreach ($monthNames as $mIdx => $mName): ?>
                                        <option value="<?= $mIdx + 1 ?>" <?= ($mIdx + 1) === $defaultGenStartMonth ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="raw-modal-field">
                        <label>Jumlah bulan (horizon)</label>
                        <div class="sf-gen-horizons" role="group" aria-label="Pilih jumlah bulan forecast">
                            <?php foreach ([1, 2, 3, 4, 5, 6, 12] as $hOption): ?>
                                <button type="button" class="sf-gen-horizon-btn <?= $hOption === 3 ? 'is-active' : '' ?>"
                                    data-gen-horizon="<?= $hOption ?>" aria-pressed="<?= $hOption === 3 ? 'true' : 'false' ?>">
                                    <?= $hOption ?> bln
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="sf-gen-preview" aria-live="polite">
                        <div class="sf-gen-preview-head">
                            <span>Periode yang akan dihitung</span>
                            <strong id="genForecastPreviewCount">3 bulan</strong>
                        </div>
                        <div class="sf-gen-preview-chips" id="genForecastPreviewChips"></div>
                    </div>

                    <div class="raw-modal-field mb-0 mt-3">
                        <label>Bulan di luar rentang pilihan</label>
                        <div class="sf-gen-modes" role="radiogroup" aria-label="Perilaku bulan di luar rentang">
                            <button type="button" class="sf-gen-mode is-active" data-gen-keep="1" role="radio" aria-checked="true">
                                <strong>Pertahankan nilai bulan lain</strong>
                                <small>Hanya bulan terpilih yang diperbarui; bulan lainnya tetap aman.</small>
                            </button>
                            <button type="button" class="sf-gen-mode" data-gen-keep="0" role="radio" aria-checked="false">
                                <strong>Kosongkan bulan lain</strong>
                                <small>Bulan di luar rentang pada tahun target di-set 0.</small>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="raw-modal-footer">
                    <button type="button" class="raw-modal-btn is-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="raw-modal-btn is-primary" id="genForecastSubmitBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>
                        <span>Generate Forecast</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('generateForecastForm');
    if (!form) return;
    const yearInput = document.getElementById('genForecastYear');
    const startSelect = document.getElementById('genForecastStartMonth');
    const horizonInput = document.getElementById('genForecastHorizon');
    const keepInput = document.getElementById('genForecastKeepOther');
    const previewCount = document.getElementById('genForecastPreviewCount');
    const previewChips = document.getElementById('genForecastPreviewChips');
    const submitBtn = document.getElementById('genForecastSubmitBtn');
    const horizonBtns = Array.from(form.querySelectorAll('[data-gen-horizon]'));
    const modeBtns = Array.from(form.querySelectorAll('[data-gen-keep]'));
    const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    const renderPreview = () => {
        const baseYear = parseInt(yearInput?.value || '2026', 10) || 2026;
        const startMonth = Math.max(1, Math.min(12, parseInt(startSelect?.value || '1', 10) || 1));
        const horizon = Math.max(1, Math.min(12, parseInt(horizonInput?.value || '3', 10) || 3));
        if (previewCount) previewCount.textContent = `${horizon} bulan`;
        if (!previewChips) return;
        previewChips.replaceChildren();
        for (let step = 0; step < horizon; step++) {
            const absMonth = (baseYear * 12) + (startMonth - 1) + step;
            const yr = Math.floor(absMonth / 12);
            const mIdx = absMonth % 12;
            const chip = document.createElement('span');
            chip.className = 'sf-gen-preview-chip';
            chip.textContent = `${shortMonths[mIdx]} ${yr}`;
            previewChips.appendChild(chip);
        }
    };

    horizonBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const val = btn.dataset.genHorizon || '3';
            if (horizonInput) horizonInput.value = val;
            horizonBtns.forEach((item) => {
                const active = item === btn;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            renderPreview();
        });
    });

    modeBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const val = btn.dataset.genKeep === '0' ? '0' : '1';
            if (keepInput) keepInput.value = val;
            modeBtns.forEach((item) => {
                const active = item === btn;
                item.classList.toggle('is-active', active);
                item.setAttribute('aria-checked', active ? 'true' : 'false');
            });
        });
    });

    if (yearInput) yearInput.addEventListener('input', renderPreview);
    if (startSelect) startSelect.addEventListener('change', renderPreview);

    form.addEventListener('submit', () => {
        if (submitBtn) {
            submitBtn.disabled = true;
            const label = submitBtn.querySelector('span');
            if (label) label.textContent = 'Menghitung...';
        }
    });

    renderPreview();
})();
</script>

<!-- Modal Input Data Sales / Quotation / SO -->
<div class="modal fade" id="modalAddSales" tabindex="-1" aria-labelledby="modalAddSalesLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered sales-input-modal-dialog">
        <div class="modal-content sales-input-modal-content">
            <form action="/forecast-sales/store-sales" method="POST" id="addSalesForm">
                <input type="hidden" name="redirect_year" value="<?= (int)$year ?>">
                <input type="hidden" name="redirect_section" value="<?= htmlspecialchars($activeSection) ?>">
                <input type="hidden" name="redirect_chart_tab" id="addSalesRedirectChartTab" data-sync-chart-tab
                    value="<?= htmlspecialchars($initialChartTab ?? 'comparison', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_period" id="addSalesRedirectPeriod" value="<?= htmlspecialchars($selectedForecastMonth, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_source" id="addSalesRedirectSource" value="<?= htmlspecialchars($effectiveSourceFilter ?? 'forecast', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="doc_type" id="addSalesDocType" value="sales_order">

                <div class="modal-header sales-input-modal-header">
                    <div class="d-flex align-items-center gap-3">
                        <span class="sales-input-header-icon" aria-hidden="true">
                            <i class="fas fa-arrow-trend-up"></i>
                        </span>
                        <div>
                            <h5 class="modal-title fw-bold mb-0" id="modalAddSalesLabel">Input Data Penjualan</h5>
                            <div class="sales-input-header-sub">Catat penjualan aktual, quotation, atau sales order.</div>
                        </div>
                    </div>
                </div>

                <div class="modal-body sales-input-modal-body">
                    <?php if (empty($products)): ?>
                    <div class="alert alert-warning small mb-3">
                        Belum ada master produk jadi. Silakan tambahkan produk di <a href="/master/products"
                            class="fw-bold">Cek Finish Good (Produk)</a> terlebih dahulu.
                    </div>
                    <?php endif; ?>

                    <div class="sales-input-doc-tabs mb-3" role="tablist" aria-label="Jenis data penjualan">
                        <button type="button" class="sales-input-doc-tab is-active" data-sales-doc-type="sales_order"
                            role="tab" aria-selected="true">Sales Order</button>
                        <button type="button" class="sales-input-doc-tab" data-sales-doc-type="quotation"
                            role="tab" aria-selected="false">Quotation</button>
                        <button type="button" class="sales-input-doc-tab" data-sales-doc-type="history"
                            role="tab" aria-selected="false">Penjualan Aktual</button>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="addSalesMonth" class="sales-input-label">Periode bulan</label>
                            <div class="sales-input-field">
                                <i class="fa-regular fa-calendar sales-input-icon" aria-hidden="true"></i>
                                <input type="month" id="addSalesMonth" name="sale_month"
                                    class="sales-input-control" value="<?= date('Y-m') ?>" required>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="addSalesProduct" class="sales-input-label">Produk jadi</label>
                            <div class="sales-input-field">
                                <i class="fas fa-cube sales-input-icon" aria-hidden="true"></i>
                                <select id="addSalesProduct" name="product_id" class="sales-input-control sales-input-select" required>
                                    <option value="">Pilih produk jadi</option>
                                    <?php foreach ($products as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>" data-unit="<?= htmlspecialchars((string) ($p['unit'] ?? 'Kg'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($p['code'] . ' — ' . $p['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="addSalesCustomer" class="sales-input-label">Nama pelanggan</label>
                        <div class="sales-input-field">
                            <i class="fa-regular fa-user sales-input-icon" aria-hidden="true"></i>
                            <input type="text" id="addSalesCustomer" name="customer_name" class="sales-input-control" required
                                placeholder="Contoh: PT Pelanggan Industri / PDAM">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="addSalesQuantity" class="sales-input-label">Kuantitas terjual / order</label>
                            <div class="sales-input-field">
                                <i class="fas fa-bag-shopping sales-input-icon" aria-hidden="true"></i>
                                <input type="number" id="addSalesQuantity" step="0.01" min="0.01" name="quantity"
                                    class="sales-input-control font-monospace" required placeholder="Contoh: 2.500">
                                <span class="sales-input-suffix" id="addSalesQtyUnit">Kg</span>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="addSalesUnitPrice" class="sales-input-label">Harga satuan</label>
                            <div class="sales-input-field">
                                <span class="sales-input-prefix">Rp</span>
                                <input type="number" id="addSalesUnitPrice" step="1" min="0" name="unit_price"
                                    class="sales-input-control font-monospace" value="0" placeholder="0">
                            </div>
                        </div>
                    </div>

                    <div class="sales-input-estimate-box mb-3">
                        <span class="sales-input-estimate-label">Estimasi nilai total</span>
                        <strong class="sales-input-estimate-value font-monospace" id="addSalesEstimatedTotal">Rp 0</strong>
                    </div>

                    <div>
                        <label for="addSalesNotes" class="sales-input-label">Catatan <span class="fw-normal text-muted">(opsional)</span></label>
                        <div class="sales-input-field">
                            <i class="fa-regular fa-file-lines sales-input-icon" aria-hidden="true"></i>
                            <input type="text" id="addSalesNotes" name="notes" class="sales-input-control"
                                placeholder="Contoh: Kontrak pengiriman bulanan">
                        </div>
                    </div>
                </div>

                <div class="modal-footer sales-input-modal-footer">
                    <button type="button" class="btn sales-input-cancel-btn" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn sales-input-submit-btn" id="addSalesSubmitBtn" disabled>
                        <i class="fas fa-check me-1" aria-hidden="true"></i> Simpan Data Sales
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (() => {
        const form = document.getElementById('addSalesForm');
        if (!form) return;
        const docTypeInput = document.getElementById('addSalesDocType');
        const docTabs = Array.from(form.querySelectorAll('[data-sales-doc-type]'));
        const monthInput = document.getElementById('addSalesMonth');
        const productSelect = document.getElementById('addSalesProduct');
        const customerInput = document.getElementById('addSalesCustomer');
        const qtyInput = document.getElementById('addSalesQuantity');
        const qtyUnit = document.getElementById('addSalesQtyUnit');
        const priceInput = document.getElementById('addSalesUnitPrice');
        const estimateEl = document.getElementById('addSalesEstimatedTotal');
        const submitBtn = document.getElementById('addSalesSubmitBtn');

        docTabs.forEach(tab => {
            tab.addEventListener('click', () => {
                const value = tab.dataset.salesDocType || 'history';
                if (docTypeInput) docTypeInput.value = value;
                docTabs.forEach(btn => {
                    const active = btn === tab;
                    btn.classList.toggle('is-active', active);
                    btn.setAttribute('aria-selected', active ? 'true' : 'false');
                });
            });
        });

        const syncUnit = () => {
            if (!productSelect || !qtyUnit) return;
            const selected = productSelect.options[productSelect.selectedIndex];
            const unit = selected && selected.dataset && selected.dataset.unit ? selected.dataset.unit.trim() : '';
            qtyUnit.textContent = unit || 'Kg';
        };

        const syncEstimateAndSubmit = () => {
            const qty = Math.max(0, Number(qtyInput?.value || 0));
            const price = Math.max(0, Number(priceInput?.value || 0));
            const total = Math.round(qty * price);
            if (estimateEl) {
                estimateEl.textContent = `Rp ${total.toLocaleString('id-ID')}`;
            }
            if (submitBtn) {
                const valid = Boolean(
                    monthInput?.value &&
                    productSelect?.value &&
                    customerInput?.value.trim() &&
                    qty > 0
                );
                submitBtn.disabled = !valid;
            }
        };

        if (productSelect) {
            productSelect.addEventListener('change', () => {
                syncUnit();
                syncEstimateAndSubmit();
            });
        }
        [monthInput, customerInput, qtyInput, priceInput].forEach(el => {
            if (!el) return;
            el.addEventListener('input', syncEstimateAndSubmit);
            el.addEventListener('change', syncEstimateAndSubmit);
        });

        syncUnit();
        syncEstimateAndSubmit();
    })();
</script>

<script>
    function initSalesHistoryDatePickers() {
        const pickers = Array.from(document.querySelectorAll('[data-sales-date-picker]'));
        if (pickers.length === 0) return;

        const parseDate = value => {
            const parts = String(value || '').split('-').map(Number);
            if (parts.length !== 3 || parts.some(part => !Number.isFinite(part))) return null;
            const date = new Date(parts[0], parts[1] - 1, parts[2]);
            return date.getFullYear() === parts[0] && date.getMonth() === parts[1] - 1 && date.getDate() === parts[
                    2] ?
                date :
                null;
        };
        const toIsoDate = date => [
            date.getFullYear(),
            String(date.getMonth() + 1).padStart(2, '0'),
            String(date.getDate()).padStart(2, '0')
        ].join('-');
        const longDate = new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
        const shortDate = new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric'
        });
        const monthNamesFull = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        let activePicker = null;

        const pickerParts = picker => ({
            input: picker.querySelector('[data-native-date]'),
            trigger: picker.querySelector('[data-date-trigger]'),
            display: picker.querySelector('[data-date-display]'),
            calendar: picker.querySelector('[data-date-calendar]'),
            monthSelect: picker.querySelector('[data-calendar-month]'),
            yearSelect: picker.querySelector('[data-calendar-year]'),
            days: picker.querySelector('[data-calendar-days]'),
            previous: picker.querySelector('[data-calendar-prev]'),
            next: picker.querySelector('[data-calendar-next]'),
            clear: picker.querySelector('[data-calendar-clear]'),
            today: picker.querySelector('[data-calendar-today]'),
            range: picker.querySelector('[data-calendar-range]')
        });
        const allowed = (isoDate, minDate, maxDate) =>
            (!minDate || isoDate >= minDate) && (!maxDate || isoDate <= maxDate);

        const updateBounds = () => {
            const start = document.getElementById('bigquerySalesStartDate');
            const end = document.getElementById('bigquerySalesEndDate');
            if (!start || !end) return;

            const startPicker = start.closest('[data-sales-date-picker]');
            const endPicker = end.closest('[data-sales-date-picker]');
            const rangeMin = startPicker.dataset.rangeMin || '';
            const rangeMax = startPicker.dataset.rangeMax || '';
            start.min = rangeMin;
            start.max = end.value || rangeMax;
            end.min = start.value || rangeMin;
            end.max = rangeMax;
        };

        const closePicker = (picker, restoreFocus) => {
            const parts = pickerParts(picker);
            parts.calendar.hidden = true;
            parts.trigger.setAttribute('aria-expanded', 'false');
            picker.classList.remove('is-open');
            if (activePicker === picker) activePicker = null;
            if (restoreFocus) parts.trigger.focus();
        };

        const renderCalendar = picker => {
            const parts = pickerParts(picker);
            const value = parts.input.value;
            const minDate = parts.input.min;
            const maxDate = parts.input.max;
            const startInputVal = document.getElementById('bigquerySalesStartDate')?.value || '';
            const endInputVal = document.getElementById('bigquerySalesEndDate')?.value || '';
            const hasActiveRange = Boolean(startInputVal && endInputVal && startInputVal <= endInputVal);
            const minDateValue = picker.dataset.rangeMin || '';
            const maxDateValue = picker.dataset.rangeMax || '';
            const minDateParsed = parseDate(minDateValue);
            const maxDateParsed = parseDate(maxDateValue);
            const minMonth = minDateParsed ? minDateParsed.getFullYear() * 12 + minDateParsed.getMonth() : null;
            const maxMonth = maxDateParsed ? maxDateParsed.getFullYear() * 12 + maxDateParsed.getMonth() : null;

            if (parts.yearSelect) {
                const startYear = minDateParsed ? Math.min(minDateParsed.getFullYear(), picker.viewYear) : picker.viewYear - 5;
                const endYear = maxDateParsed ? Math.max(maxDateParsed.getFullYear(), picker.viewYear) : picker.viewYear + 5;
                parts.yearSelect.replaceChildren();
                for (let yr = startYear; yr <= endYear; yr++) {
                    const opt = document.createElement('option');
                    opt.value = String(yr);
                    opt.textContent = String(yr);
                    if (yr === picker.viewYear) opt.selected = true;
                    parts.yearSelect.appendChild(opt);
                }
            }

            if (parts.monthSelect) {
                parts.monthSelect.replaceChildren();
                monthNamesFull.forEach((label, mIdx) => {
                    const opt = document.createElement('option');
                    opt.value = String(mIdx);
                    opt.textContent = label;
                    const monthIndex = picker.viewYear * 12 + mIdx;
                    if ((minMonth !== null && monthIndex < minMonth) || (maxMonth !== null && monthIndex > maxMonth)) {
                        opt.disabled = true;
                    }
                    if (mIdx === picker.viewMonth) opt.selected = true;
                    parts.monthSelect.appendChild(opt);
                });
            }

            const firstOfMonth = new Date(picker.viewYear, picker.viewMonth, 1);
            const leadingDays = (firstOfMonth.getDay() + 6) % 7;
            const daysInMonth = new Date(picker.viewYear, picker.viewMonth + 1, 0).getDate();
            const cellCount = Math.ceil((leadingDays + daysInMonth) / 7) * 7;
            parts.days.replaceChildren();

            for (let index = 0; index < cellCount; index++) {
                const date = new Date(picker.viewYear, picker.viewMonth, index - leadingDays + 1);
                const isoDate = toIsoDate(date);
                const dayButton = document.createElement('button');
                dayButton.type = 'button';
                dayButton.className = 'sales-history-calendar-day';
                dayButton.textContent = String(date.getDate());
                dayButton.setAttribute('aria-label', longDate.format(date));
                dayButton.setAttribute('aria-pressed', isoDate === value ? 'true' : 'false');
                dayButton.disabled = !allowed(isoDate, minDate, maxDate);

                if (date.getMonth() !== picker.viewMonth) dayButton.classList.add('is-outside-month');
                if (hasActiveRange) {
                    if (isoDate > startInputVal && isoDate < endInputVal) {
                        dayButton.classList.add('is-in-range');
                    } else if (isoDate === startInputVal && startInputVal < endInputVal) {
                        dayButton.classList.add('is-range-start');
                    } else if (isoDate === endInputVal && startInputVal < endInputVal) {
                        dayButton.classList.add('is-range-end');
                    }
                }
                if (isoDate === value) dayButton.classList.add('is-selected');
                if (isoDate === toIsoDate(new Date())) dayButton.classList.add('is-today');
                dayButton.addEventListener('click', () => {
                    parts.input.value = isoDate;
                    parts.input.required = true;
                    parts.input.dispatchEvent(new Event('change', {
                        bubbles: true
                    }));
                    updateBounds();
                    updateDisplays();
                    closePicker(picker, true);
                });
                parts.days.appendChild(dayButton);
            }

            const hasAvailableRange = Boolean(minDateParsed && maxDateParsed);
            parts.range.classList.toggle('has-range', hasAvailableRange);
            parts.range.textContent = hasAvailableRange ?
                `${shortDate.format(minDateParsed)} – ${shortDate.format(maxDateParsed)}` :
                'Rentang data belum tersedia';
            const viewMonth = picker.viewYear * 12 + picker.viewMonth;
            parts.previous.disabled = minMonth !== null && viewMonth <= minMonth;
            parts.next.disabled = maxMonth !== null && viewMonth >= maxMonth;

            const todayIso = toIsoDate(new Date());
            parts.today.disabled = !allowed(todayIso, minDateValue, maxDateValue) ||
                !allowed(todayIso, parts.input.min, parts.input.max);
            parts.clear.disabled = value === '';
        };

        const updateDisplays = () => {
            pickers.forEach(picker => {
                const parts = pickerParts(picker);
                const date = parseDate(parts.input.value);
                parts.display.textContent = date ? longDate.format(date) : 'Pilih tanggal';
                parts.display.classList.toggle('is-placeholder', !date);
                parts.input.required = Boolean(date);
                if (!parts.calendar.hidden) renderCalendar(picker);
            });
        };

        const openPicker = picker => {
            if (activePicker && activePicker !== picker) closePicker(activePicker, false);
            const parts = pickerParts(picker);
            const currentDate = parseDate(parts.input.value) || parseDate(parts.input.min) || new Date();
            picker.viewYear = currentDate.getFullYear();
            picker.viewMonth = currentDate.getMonth();
            activePicker = picker;
            picker.classList.add('is-open');
            parts.calendar.hidden = false;
            parts.trigger.setAttribute('aria-expanded', 'true');
            renderCalendar(picker);
        };

        pickers.forEach(picker => {
            const parts = pickerParts(picker);
            const input = parts.input;
            const label = document.querySelector(`label[for="${input.id}"]`);
            picker.classList.add('is-enhanced');
            parts.trigger.hidden = false;
            input.required = Boolean(input.value);

            parts.trigger.addEventListener('click', () => {
                if (parts.calendar.hidden) openPicker(picker);
                else closePicker(picker, false);
            });
            if (label) {
                label.addEventListener('click', event => {
                    event.preventDefault();
                    openPicker(picker);
                });
            }
            parts.previous.addEventListener('click', () => {
                picker.viewMonth--;
                if (picker.viewMonth < 0) {
                    picker.viewMonth = 11;
                    picker.viewYear--;
                }
                renderCalendar(picker);
            });
            parts.next.addEventListener('click', () => {
                picker.viewMonth++;
                if (picker.viewMonth > 11) {
                    picker.viewMonth = 0;
                    picker.viewYear++;
                }
                renderCalendar(picker);
            });
            if (parts.monthSelect) {
                parts.monthSelect.addEventListener('change', () => {
                    const nextMonth = Number(parts.monthSelect.value);
                    if (Number.isInteger(nextMonth) && nextMonth >= 0 && nextMonth <= 11) {
                        picker.viewMonth = nextMonth;
                        renderCalendar(picker);
                    }
                });
            }
            if (parts.yearSelect) {
                parts.yearSelect.addEventListener('change', () => {
                    const nextYear = Number(parts.yearSelect.value);
                    if (!Number.isInteger(nextYear)) return;
                    picker.viewYear = nextYear;
                    const minParsed = parseDate(picker.dataset.rangeMin || '');
                    const maxParsed = parseDate(picker.dataset.rangeMax || '');
                    const minAbs = minParsed ? minParsed.getFullYear() * 12 + minParsed.getMonth() : null;
                    const maxAbs = maxParsed ? maxParsed.getFullYear() * 12 + maxParsed.getMonth() : null;
                    let targetAbs = picker.viewYear * 12 + picker.viewMonth;
                    if (minAbs !== null && targetAbs < minAbs) targetAbs = minAbs;
                    if (maxAbs !== null && targetAbs > maxAbs) targetAbs = maxAbs;
                    picker.viewYear = Math.floor(targetAbs / 12);
                    picker.viewMonth = targetAbs % 12;
                    renderCalendar(picker);
                });
            }
            parts.clear.addEventListener('click', () => {
                input.value = '';
                input.required = false;
                input.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
                updateBounds();
                updateDisplays();
                closePicker(picker, true);
            });
            parts.today.addEventListener('click', () => {
                const today = toIsoDate(new Date());
                if (!allowed(today, input.min, input.max)) return;
                input.value = today;
                input.required = true;
                input.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
                updateBounds();
                updateDisplays();
                closePicker(picker, true);
            });
            input.addEventListener('change', () => {
                updateBounds();
                updateDisplays();
            });
        });

        updateBounds();
        updateDisplays();
        document.addEventListener('pointerdown', event => {
            if (activePicker && !event.target.closest('[data-sales-date-picker]')) {
                closePicker(activePicker, false);
            }
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && activePicker) closePicker(activePicker, true);
        });
        const form = pickers[0].closest('form');
        if (form) {
            form.addEventListener('submit', event => {
                updateBounds();
                const start = document.getElementById('bigquerySalesStartDate');
                const end = document.getElementById('bigquerySalesEndDate');
                if (start.value && end.value && start.value > end.value) {
                    event.preventDefault();
                    end.setCustomValidity('Periode sampai harus sama atau setelah Periode mulai.');
                    end.reportValidity();
                    end.addEventListener('change', () => end.setCustomValidity(''), {
                        once: true
                    });
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const historyChartRegion = document.getElementById('monthlySalesHistoryChartRegion');
        const historyRequestId = historyChartRegion ? historyChartRegion.dataset.requestId : '';
        if (historyChartRegion) {
            window.addEventListener('error', event => {
                console.error(
                    `[sales-history-chart] request_id=${historyRequestId || 'untracked'} stage=window_error message=${event.message || 'Unknown JavaScript error'}`
                );
            });
        }

        initSalesHistoryDatePickers();

        <?php if ($activeSection === 'history'): ?>
        const historyChart = document.getElementById('monthlySalesHistoryChart');
        const historyLabels = @json($bq_history_month_labels);
        const historyValues = @json($bq_history_month_totals);
        const historyStatus = document.getElementById('monthlySalesHistoryChartStatus');
        const historyLogPrefix = `[sales-history-chart] request_id=${historyRequestId || 'untracked'}`;

        console.info(
            `${historyLogPrefix} stage=payload_received labels=${Array.isArray(historyLabels) ? historyLabels.length : -1} dataset_values=${Array.isArray(historyValues) ? historyValues.length : -1} canvas_present=${historyChart ? 'yes' : 'no'} statistics_available=${historyChartRegion && historyChartRegion.dataset.statisticsAvailable === 'true' ? 'yes' : 'no'}`
        );

        const showHistoryChartError = (stage, message, error = null) => {
            if (historyStatus) {
                historyStatus.textContent = `${message} (ID: ${historyRequestId || 'tidak tersedia'})`;
                historyStatus.hidden = false;
            }
            if (historyChart) historyChart.hidden = true;
            console.error(
                `${historyLogPrefix} stage=${stage}${error ? ` error=${error instanceof Error ? error.message : String(error)}` : ''}`
            );
        };

        if (!historyChart) {
            console.info(
                `${historyLogPrefix} stage=not_rendered reason=server_gate statistics_available=${historyChartRegion && historyChartRegion.dataset.statisticsAvailable === 'true' ? 'yes' : 'no'} has_data=${historyChartRegion && historyChartRegion.dataset.hasData === 'true' ? 'yes' : 'no'}`
            );
            return;
        }

        if (typeof Chart === 'undefined') {
            showHistoryChartError('chart_library_missing', 'Library grafik gagal dimuat. Muat ulang halaman.');
            return;
        }

        const payloadIsValid = Array.isArray(historyLabels) &&
            Array.isArray(historyValues) &&
            historyLabels.length > 0 &&
            historyLabels.length === historyValues.length &&
            historyValues.every(value => typeof value === 'number' && Number.isFinite(value));
        if (!payloadIsValid) {
            showHistoryChartError('invalid_payload',
                'Data grafik kosong atau tidak sesuai. Muat ulang halaman.');
            return;
        }

        try {
            const historyCaptionEl = document.getElementById('monthlySalesHistoryCaption');
            const historyMonthShortMap = {
                Januari: 'Jan', Februari: 'Feb', Maret: 'Mar', April: 'Apr',
                Mei: 'Mei', Juni: 'Jun', Juli: 'Jul', Agustus: 'Agu',
                September: 'Sep', Oktober: 'Okt', November: 'Nov', Desember: 'Des',
                January: 'Jan', February: 'Feb', March: 'Mar', May: 'Mei',
                June: 'Jun', July: 'Jul', August: 'Agu', October: 'Okt', December: 'Des'
            };
            let currentHistoryLabels = historyLabels.slice();
            let currentHistoryValues = historyValues.slice();
            let maxHistoryValue = Math.max(...currentHistoryValues, 0);
            let peakIndex = currentHistoryValues.indexOf(maxHistoryValue);
            const formatTonValue = (val) => Number(val || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
            const updateHistoryCaption = (idx) => {
                if (!historyCaptionEl || idx === -1 || currentHistoryLabels[idx] === undefined) {
                    if (historyCaptionEl) historyCaptionEl.hidden = true;
                    return;
                }
                const labelText = String(currentHistoryLabels[idx]);
                const valText = formatTonValue(currentHistoryValues[idx]);
                historyCaptionEl.textContent = '';
                const strongEl = document.createElement('strong');
                strongEl.textContent = labelText;
                historyCaptionEl.appendChild(strongEl);
                historyCaptionEl.appendChild(document.createTextNode(` · ${valText} Ton`));
                historyCaptionEl.hidden = false;
            };
            const barColors = (context) => {
                const chart = context.chart;
                const area = chart.chartArea;
                const isPeak = context.dataIndex === peakIndex && maxHistoryValue > 0;
                if (!area) return isPeak ? '#1d4ed8' : '#3b82f6';
                const grad = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                if (isPeak) {
                    grad.addColorStop(0, '#1d4ed8');
                    grad.addColorStop(1, '#1e40af');
                } else {
                    grad.addColorStop(0, '#60a5fa');
                    grad.addColorStop(1, '#2563eb');
                }
                return grad;
            };

            const historyChartInstance = new Chart(historyChart, {
                type: 'bar',
                data: {
                    labels: currentHistoryLabels,
                    datasets: [{
                        label: 'Penjualan Aktual (Ton)',
                        data: currentHistoryValues,
                        backgroundColor: barColors,
                        hoverBackgroundColor: '#1d4ed8',
                        borderWidth: 0,
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 48
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    onHover: (_, activeElements) => {
                        if (activeElements && activeElements.length > 0) {
                            updateHistoryCaption(activeElements[0].index);
                        } else if (peakIndex !== -1) {
                            updateHistoryCaption(peakIndex);
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ` ${formatTonValue(ctx.parsed.y)} Ton`
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            border: {
                                display: false
                            },
                            ticks: {
                                color: '#64748b',
                                font: { size: 11 },
                                callback: function (value) {
                                    const raw = this.getLabelForValue ? this.getLabelForValue(value) : currentHistoryLabels[value];
                                    const parts = String(raw || '').trim().split(/\s+/);
                                    if (parts.length === 2 && /^\d{4}$/.test(parts[1])) {
                                        const mShort = historyMonthShortMap[parts[0]] || parts[0].slice(0, 3);
                                        return `${mShort} ${parts[1].slice(-2)}`;
                                    }
                                    return raw;
                                }
                            }
                        },
                        y: {
                            beginAtZero: true,
                            border: {
                                display: false
                            },
                            grid: {
                                color: '#f1f5f9'
                            },
                            ticks: {
                                color: '#64748b',
                                font: { size: 11 },
                                callback: (v) => Number(v).toLocaleString('id-ID')
                            }
                        }
                    }
                }
            });
            if (peakIndex !== -1) {
                updateHistoryCaption(peakIndex);
            }
            window.__updateSalesHistoryChart = (nextLabels, nextValues, statsAvailable, hasData) => {
                const valid = Boolean(
                    statsAvailable &&
                    hasData &&
                    Array.isArray(nextLabels) &&
                    Array.isArray(nextValues) &&
                    nextLabels.length > 0 &&
                    nextLabels.length === nextValues.length
                );
                if (!valid) {
                    if (historyStatus) {
                        historyStatus.textContent = 'Tidak ada data grafik pada rentang tanggal yang dipilih.';
                        historyStatus.hidden = false;
                    }
                    historyChart.hidden = true;
                    if (historyCaptionEl) historyCaptionEl.hidden = true;
                    return;
                }
                if (historyStatus) historyStatus.hidden = true;
                historyChart.hidden = false;
                currentHistoryLabels = nextLabels.map(String);
                currentHistoryValues = nextValues.map((v) => Number(v) || 0);
                maxHistoryValue = Math.max(...currentHistoryValues, 0);
                peakIndex = currentHistoryValues.indexOf(maxHistoryValue);
                historyChartInstance.data.labels = currentHistoryLabels;
                historyChartInstance.data.datasets[0].data = currentHistoryValues;
                historyChartInstance.update();
                updateHistoryCaption(peakIndex);
            };
            console.info(
                `${historyLogPrefix} stage=initialized labels=${historyLabels.length} dataset_values=${historyValues.length}`
            );
        } catch (error) {
            showHistoryChartError('initialization_failed',
                'Grafik tidak dapat ditampilkan. Muat ulang halaman.', error);
        }
        return;
        <?php endif; ?>

        const hasChartLib = typeof Chart !== 'undefined';

        const chartLabels = @json($comparison_chart_labels);
        const forecastValues = @json($comparison_chart_forecast);
        const realizationValues = @json($comparison_chart_realization);
        const salesChartLabels = @json($sales_chart_labels ?? []);
        const salesChartValues = @json($sales_chart_values ?? []);

        const shortMonthMap = {
            Januari: 'Jan',
            Februari: 'Feb',
            Maret: 'Mar',
            April: 'Apr',
            Mei: 'Mei',
            Juni: 'Jun',
            Juli: 'Jul',
            Agustus: 'Agu',
            September: 'Sep',
            Oktober: 'Okt',
            November: 'Nov',
            Desember: 'Des'
        };

        const buildPeriodChartOptions = () => ({
            responsive: true,
            maintainAspectRatio: false,
            layout: {
                padding: {
                    bottom: 6
                }
            },
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        title: (items) => {
                            const first = items?.[0];
                            const liveLabels = first?.chart?.data?.labels || [];
                            const idx = first?.dataIndex;
                            return typeof idx === 'number' && liveLabels[idx] !== undefined ?
                                String(liveLabels[idx]) :
                                '';
                        }
                    }
                }
            },
            scales: {
                x: {
                    ticks: {
                        autoSkip: false,
                        maxRotation: 0,
                        minRotation: 0,
                        padding: 6,
                        font: {
                            size: 11
                        },
                        callback: function(value) {
                            const liveLabels = this?.chart?.data?.labels || [];
                            const rawLabel = this.getLabelForValue ? this.getLabelForValue(value) :
                                liveLabels[value];
                            const text = String(rawLabel ?? '').trim();
                            const parts = text.split(/\s+/);
                            if (parts.length === 2 && /^\d{4}$/.test(parts[1])) {
                                const monthLabel = liveLabels.length > 4 ?
                                    (shortMonthMap[parts[0]] || parts[0].slice(0, 3)) :
                                    parts[0];
                                return [monthLabel, parts[1]];
                            }
                            return text;
                        }
                    }
                },
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Kuantitas (Kg)'
                    }
                }
            }
        });

        let activeSalesLabels = Array.isArray(salesChartLabels) ? salesChartLabels.slice() : [];
        let activeSalesValues = Array.isArray(salesChartValues) ? salesChartValues.slice() : [];

        const comparisonChart = document.getElementById('forecastActualBarChart');
        const comparisonInstances = [];
        if (hasChartLib && comparisonChart) {
            comparisonInstances.push(new Chart(comparisonChart, {
                type: 'bar',
                data: {
                    labels: chartLabels.slice(),
                    datasets: [{
                            label: 'Forecast',
                            data: forecastValues.slice(),
                            backgroundColor: '#1D4ED8',
                            borderColor: '#1D4ED8',
                            borderWidth: 1,
                            borderRadius: 4
                        },
                        {
                            label: 'Realisasi',
                            data: realizationValues.slice(),
                            backgroundColor: '#F59E0B',
                            borderColor: '#F59E0B',
                            borderWidth: 1,
                            borderRadius: 4
                        }
                    ]
                },
                options: buildPeriodChartOptions()
            }));
        }
        const trendChart = document.getElementById('forecastActualLineChart');
        if (hasChartLib && trendChart) {
            comparisonInstances.push(new Chart(trendChart, {
                type: 'line',
                data: {
                    labels: chartLabels.slice(),
                    datasets: [{
                            label: 'Forecast',
                            data: forecastValues.slice(),
                            borderColor: '#1D4ED8',
                            backgroundColor: 'rgba(29, 78, 216, 0.1)',
                            borderWidth: 2,
                            tension: 0.25,
                            pointRadius: 3
                        },
                        {
                            label: 'Realisasi',
                            data: realizationValues.slice(),
                            borderColor: '#F59E0B',
                            backgroundColor: 'rgba(245, 158, 11, 0.1)',
                            borderWidth: 2,
                            tension: 0.25,
                            pointRadius: 3
                        }
                    ]
                },
                options: buildPeriodChartOptions()
            }));
        }

        const salesInstances = [];
        let salesChartsInitialized = false;

        function ensureSalesChartsRendered() {
            if (!hasChartLib) return;
            if (salesChartsInitialized) {
                salesInstances.forEach((instance) => {
                    instance.data.labels = activeSalesLabels.slice();
                    instance.data.datasets[0].data = activeSalesValues.slice();
                    instance.update();
                    instance.resize();
                });
                return;
            }
            if (!Array.isArray(activeSalesLabels) || activeSalesLabels.length === 0) return;

            const salesBarEl = document.getElementById('salesNeedsBarChart');
            if (salesBarEl) {
                salesInstances.push(new Chart(salesBarEl, {
                    type: 'bar',
                    data: {
                        labels: activeSalesLabels.slice(),
                        datasets: [{
                            label: 'Kebutuhan Sales',
                            data: activeSalesValues.slice(),
                            backgroundColor: '#0D9488',
                            borderColor: '#0D9488',
                            borderWidth: 1,
                            borderRadius: 4,
                            maxBarThickness: 42
                        }]
                    },
                    options: buildPeriodChartOptions()
                }));
            }

            const salesLineEl = document.getElementById('salesNeedsLineChart');
            if (salesLineEl) {
                salesInstances.push(new Chart(salesLineEl, {
                    type: 'line',
                    data: {
                        labels: activeSalesLabels.slice(),
                        datasets: [{
                            label: 'Kebutuhan Sales',
                            data: activeSalesValues.slice(),
                            borderColor: '#0D9488',
                            backgroundColor: 'rgba(13, 148, 136, 0.12)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.25,
                            pointRadius: 3
                        }]
                    },
                    options: buildPeriodChartOptions()
                }));
            }

            salesChartsInitialized = true;
        }

        const chartSwitcher = document.querySelector('[data-chart-switcher]');
        const monthNav = document.querySelector('[data-month-nav]');
        const combinedListHeading = document.getElementById('combinedListHeading');
        const stateScriptEl = document.getElementById('fullYearMonthStateData');
        let fullYearState = null;
        if (stateScriptEl && stateScriptEl.textContent) {
            try {
                fullYearState = JSON.parse(stateScriptEl.textContent);
            } catch (_) {
                fullYearState = null;
            }
        }

        let currentChartTab = chartSwitcher?.dataset?.initialChartTab === 'sales' ? 'sales' : 'comparison';
        const salesSummaryEl = chartSwitcher ? chartSwitcher.querySelector('[data-chart-sales-summary]') : null;
        const salesTotalEl = chartSwitcher ? chartSwitcher.querySelector('[data-chart-sales-total]') : null;
        const salesBadgeEl = chartSwitcher ? chartSwitcher.querySelector('[data-chart-sales-badge]') : null;
        const salesEmptyEl = document.querySelector('[data-sales-chart-empty]');
        const salesGridEl = document.querySelector('[data-sales-chart-grid]');
        const addSalesRedirectChartTabEl = document.getElementById('addSalesRedirectChartTab');
        const addSalesRedirectPeriodEl = document.getElementById('addSalesRedirectPeriod');
        const addSalesRedirectSourceEl = document.getElementById('addSalesRedirectSource');

        const getSelectedMonthDisplayName = () => {
            const selectedMonth = monthNav ? (monthNav.dataset.selectedMonth || '') : '';
            if (!selectedMonth) return '';
            if (fullYearState && Array.isArray(fullYearState.periods)) {
                const idx = fullYearState.periods.indexOf(selectedMonth);
                if (idx !== -1 && fullYearState.labels && fullYearState.labels[idx]) {
                    return String(fullYearState.labels[idx]);
                }
            }
            return selectedMonth;
        };

        const syncCombinedListHeading = (monthDisplayOverride) => {
            if (!combinedListHeading) return;
            const prefix = currentChartTab === 'sales' ? 'Daftar Kebutuhan Sales' : 'Daftar Forecast';
            const monthDisplay = typeof monthDisplayOverride === 'string' ?
                monthDisplayOverride :
                getSelectedMonthDisplayName();
            combinedListHeading.textContent = monthDisplay ? `${prefix} ${monthDisplay}` : prefix;
        };

        const buildUrlWithChartTab = (baseHref, explicitMonth) => {
            try {
                const parsed = new URL(baseHref || window.location.href, window.location.origin);
                parsed.pathname = '/forecast-sales';
                parsed.searchParams.set('section', 'needs');
                const activeYear = (fullYearState && fullYearState.year) ?
                    String(fullYearState.year) :
                    (document.getElementById('forecastYear')?.value || parsed.searchParams.get('year') ||
                        '');
                if (activeYear) {
                    parsed.searchParams.set('year', activeYear);
                }
                const resolvedMonth = typeof explicitMonth === 'string' ?
                    explicitMonth :
                    (monthNav ? (monthNav.dataset.selectedMonth || '') : '');
                if (resolvedMonth) {
                    parsed.searchParams.set('period_start', resolvedMonth);
                    parsed.searchParams.set('period_end', resolvedMonth);
                } else {
                    parsed.searchParams.delete('period_start');
                    parsed.searchParams.delete('period_end');
                }
                if (currentChartTab === 'sales') {
                    parsed.searchParams.set('chart_tab', 'sales');
                } else {
                    parsed.searchParams.delete('chart_tab');
                }
                if (window.__salesForecastTable && typeof window.__salesForecastTable.getSourceFilter ===
                    'function') {
                    const liveSource = window.__salesForecastTable.getSourceFilter();
                    if (liveSource === 'sales' || liveSource === 'forecast') {
                        parsed.searchParams.set('source', liveSource);
                    } else {
                        parsed.searchParams.delete('source');
                    }
                }
                return `${parsed.pathname}${parsed.search}`;
            } catch (_) {
                return baseHref || `${window.location.pathname}${window.location.search}`;
            }
        };

        const syncAddSalesRedirectState = (updateHistoryUrl, explicitUrl) => {
            const currentMonth = monthNav ? (monthNav.dataset.selectedMonth || '') : '';
            document.querySelectorAll('[data-sync-chart-tab]').forEach((input) => {
                input.value = currentChartTab;
            });
            if (addSalesRedirectPeriodEl) {
                addSalesRedirectPeriodEl.value = currentMonth;
            }
            const liveUrl = explicitUrl || buildUrlWithChartTab(window.location.href, currentMonth);
            if (updateHistoryUrl) {
                try {
                    window.history.replaceState({
                        month: currentMonth,
                        chartTab: currentChartTab
                    }, '', liveUrl);
                } catch (_) {
                    // Ignore replaceState errors
                }
            }
            if (window.__salesForecastTable && typeof window.__salesForecastTable.syncLinks ===
                'function') {
                window.__salesForecastTable.syncLinks(liveUrl, currentChartTab);
            }
            const selectedMonthNumber = /^\d{4}-\d{2}$/.test(currentMonth) ? currentMonth.slice(5, 7) : '';
            document.querySelectorAll('[data-year-nav-link]').forEach((yearLink) => {
                try {
                    const parsed = new URL(yearLink.getAttribute('href'), window.location.origin);
                    const linkYear = parsed.searchParams.get('year') || '';
                    if (selectedMonthNumber && /^\d{4}$/.test(linkYear)) {
                        parsed.searchParams.set('period_start', `${linkYear}-${selectedMonthNumber}`);
                        parsed.searchParams.set('period_end', `${linkYear}-${selectedMonthNumber}`);
                    } else {
                        parsed.searchParams.delete('period_start');
                        parsed.searchParams.delete('period_end');
                    }
                    if (currentChartTab === 'sales') {
                        parsed.searchParams.set('chart_tab', 'sales');
                        parsed.searchParams.set('source', 'sales');
                    } else {
                        parsed.searchParams.delete('chart_tab');
                        parsed.searchParams.set('source', 'forecast');
                    }
                    yearLink.setAttribute('href', `${parsed.pathname}${parsed.search}`);
                } catch (_) {
                    // Keep original href
                }
            });
        };

        const dashboardMainEl = document.querySelector('.sales-forecast-dashboard-main');
        const kpiGroupEls = Array.from(document.querySelectorAll('[data-kpi-group]'));
        const kpiSalesTotalLabel = document.getElementById('kpiSalesTotalLabel');
        const kpiSalesTotalValue = document.getElementById('kpiSalesTotalValue');

        const syncKpiMode = () => {
            if (dashboardMainEl) {
                dashboardMainEl.dataset.kpiMode = currentChartTab === 'sales' ? 'sales' : 'comparison';
            }
            kpiGroupEls.forEach((el) => {
                el.hidden = el.dataset.kpiGroup !== currentChartTab;
            });
        };

        const syncSalesSummaryVisibility = () => {
            if (!salesSummaryEl) return;
            salesSummaryEl.hidden = currentChartTab !== 'sales' || activeSalesValues.length === 0;
        };

        let activateChartTabFn = null;
        if (chartSwitcher) {
            const tabs = Array.from(chartSwitcher.querySelectorAll('[data-chart-panel-tab]'));
            const panels = Array.from(chartSwitcher.querySelectorAll('[data-chart-panel]'));

            const activateChartTab = (tabName, updateHistoryUrl = true, syncTableSource = false) => {
                const target = tabName === 'sales' ? 'sales' : 'comparison';
                currentChartTab = target;
                tabs.forEach((tab) => {
                    const isActive = tab.dataset.chartPanelTab === target;
                    tab.classList.toggle('is-active', isActive);
                    tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
                panels.forEach((panel) => {
                    panel.hidden = panel.dataset.chartPanel !== target;
                });
                if (syncTableSource && window.__salesForecastTable && typeof window.__salesForecastTable
                    .setSourceFilter === 'function') {
                    const targetSource = target === 'sales' ? 'sales' : 'forecast';
                    window.__salesForecastTable.setSourceFilter(targetSource);
                    if (addSalesRedirectSourceEl) {
                        addSalesRedirectSourceEl.value = targetSource;
                    }
                }
                syncKpiMode();
                syncSalesSummaryVisibility();
                syncCombinedListHeading();
                syncAddSalesRedirectState(updateHistoryUrl);

                window.requestAnimationFrame(() => {
                    if (target === 'sales') {
                        ensureSalesChartsRendered();
                    } else {
                        comparisonInstances.forEach((instance) => instance.resize());
                    }
                });
            };
            activateChartTabFn = activateChartTab;

            tabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    activateChartTab(tab.dataset.chartPanelTab, true, true);
                });
            });

            document.addEventListener('salesForecastSourceFilterChanged', (event) => {
                const source = event?.detail?.source || 'all';
                if (addSalesRedirectSourceEl) {
                    addSalesRedirectSourceEl.value = source;
                }
                if (source === 'sales') {
                    activateChartTab('sales', true, false);
                } else if (source === 'forecast' || source === 'all') {
                    activateChartTab('comparison', true, false);
                }
            });

            const addSalesFormEl = document.getElementById('addSalesForm');
            if (addSalesFormEl) {
                addSalesFormEl.addEventListener('submit', () => syncAddSalesRedirectState(false));
            }

            if (currentChartTab === 'sales') {
                ensureSalesChartsRendered();
            }
            syncAddSalesRedirectState(false);
        }

        // Smooth in-place month switching (no page reload, no scroll reset, preserves active chart tab)
        const formatKgSummary = (value) => {
            const num = Number(value) || 0;
            const fixed = num.toFixed(2);
            const [intPart, decPart] = fixed.split('.');
            const formattedInt = Number(intPart).toLocaleString('id-ID');
            return decPart === '00' ? `${formattedInt} Kg` : `${formattedInt},${decPart} Kg`;
        };

        const kpiDifferenceLabel = document.getElementById('kpiDifferenceLabel');
        const kpiDifferenceValue = document.getElementById('kpiDifferenceValue');
        const kpiDifferenceStatus = document.getElementById('kpiDifferenceStatus');
        const kpiForecastLabel = document.getElementById('kpiForecastLabel');
        const kpiForecastValue = document.getElementById('kpiForecastValue');
        const kpiRealizationLabel = document.getElementById('kpiRealizationLabel');
        const kpiRealizationValue = document.getElementById('kpiRealizationValue');

        const applySelectedMonth = (selectedMonth, targetHref, pushHistory, keepTablePage = false) => {
            if (!fullYearState || !Array.isArray(fullYearState.periods)) return;
            const periods = fullYearState.periods;
            const labels = fullYearState.labels || [];
            const forecastArr = fullYearState.forecast || [];
            const realizationArr = fullYearState.realization || [];
            const realizationPeriodSet = new Set(fullYearState.realization_periods || []);
            const forecastAll = fullYearState.forecast_all || forecastArr;
            const realizationAll = fullYearState.realization_all || realizationArr;
            const salesMonthly = fullYearState.sales_monthly || [];
            const yearNum = fullYearState.year || '';
            const selectedIdx = selectedMonth ? periods.indexOf(selectedMonth) : -1;
            const monthDisplayName = selectedIdx !== -1 ? (labels[selectedIdx] || selectedMonth) : '';

            if (monthNav) {
                monthNav.dataset.selectedMonth = selectedMonth || '';
                monthNav.querySelectorAll('[data-month-pill]').forEach((pill) => {
                    const isActive = (pill.dataset.monthPill || '') === (selectedMonth || '');
                    pill.classList.toggle('btn-primary', isActive);
                    pill.classList.toggle('btn-light', !isActive);
                    pill.classList.toggle('text-muted', !isActive);
                });
            }

            const forecastTotal = selectedIdx !== -1 ?
                Number(forecastAll[selectedIdx] || 0) :
                Number(fullYearState.forecast_total || 0);
            const realizationTotal = fullYearState.realization_available ?
                (selectedIdx !== -1 ?
                    Number(realizationAll[selectedIdx] || 0) :
                    Number(fullYearState.realization_total || 0)) :
                null;

            if (kpiDifferenceLabel) {
                kpiDifferenceLabel.textContent = monthDisplayName ?
                    `Selisih ${monthDisplayName}` :
                    `Selisih Secara Keseluruhan · ${yearNum}`;
            }
            const setKpiKgValue = (el, qty, prefix = '') => {
                if (!el) return;
                if (qty === null || qty === undefined) {
                    el.textContent = '—';
                    return;
                }
                const formatted = formatKgSummary(qty).replace(/\s*Kg$/i, '');
                el.textContent = '';
                const unitSpan = document.createElement('span');
                unitSpan.className = 'sales-forecast-kpi-unit';
                unitSpan.textContent = 'Kg';
                el.append(document.createTextNode(`${prefix}${formatted} `), unitSpan);
            };
            if (kpiDifferenceValue) {
                if (realizationTotal === null) {
                    setKpiKgValue(kpiDifferenceValue, null);
                    if (kpiDifferenceStatus) kpiDifferenceStatus.textContent =
                        'Data realisasi tidak tersedia';
                } else {
                    const diffVal = Math.round((forecastTotal - realizationTotal) * 100) / 100;
                    const isOver = diffVal > 0;
                    const isUnder = 0 > diffVal;
                    const diffPrefix = isOver ? '+' : (isUnder ? '-' : '');
                    setKpiKgValue(kpiDifferenceValue, Math.abs(diffVal), diffPrefix);
                    if (kpiDifferenceStatus) {
                        kpiDifferenceStatus.textContent = isOver ? 'Overforecast' : (isUnder ?
                            'Underforecast' : 'Sesuai');
                    }
                }
            }
            if (kpiForecastLabel) {
                kpiForecastLabel.textContent = monthDisplayName ?
                    `Forecast ${monthDisplayName}` :
                    `Forecast Secara Keseluruhan · ${yearNum}`;
            }
            if (kpiForecastValue) {
                setKpiKgValue(kpiForecastValue, forecastTotal);
            }
            if (kpiRealizationLabel) {
                kpiRealizationLabel.textContent = monthDisplayName ?
                    `Realisasi ${monthDisplayName}` :
                    `Realisasi Secara Keseluruhan · ${yearNum}`;
            }
            if (kpiRealizationValue) {
                setKpiKgValue(kpiRealizationValue, realizationTotal);
            }
            syncCombinedListHeading(monthDisplayName);

            // Update Forecast vs Realisasi charts in place
            const nextCompLabels = [];
            const nextCompForecast = [];
            const nextCompRealization = [];
            periods.forEach((period, idx) => {
                if (selectedMonth && period !== selectedMonth) return;
                const fVal = Number(forecastArr[idx] || 0);
                if (!(fVal > 0) || !realizationPeriodSet.has(period)) return;
                nextCompLabels.push(labels[idx] || period);
                nextCompForecast.push(fVal);
                nextCompRealization.push(Number(realizationArr[idx] || 0));
            });
            comparisonInstances.forEach((instance) => {
                instance.data.labels = nextCompLabels;
                instance.data.datasets[0].data = nextCompForecast;
                instance.data.datasets[1].data = nextCompRealization;
                instance.update();
            });

            // Update Kebutuhan Sales charts in place
            let hasAnySales = false;
            let salesActiveMonths = 0;
            let salesTotalQty = 0;
            const candidateSalesLabels = [];
            const candidateSalesValues = [];
            periods.forEach((period, idx) => {
                if (selectedMonth && period !== selectedMonth) return;
                const sVal = Number(salesMonthly[idx] || 0);
                candidateSalesLabels.push(labels[idx] || period);
                candidateSalesValues.push(sVal);
                salesTotalQty += sVal;
                if (sVal > 0) {
                    hasAnySales = true;
                    salesActiveMonths += 1;
                }
            });

            activeSalesLabels = hasAnySales ? candidateSalesLabels : [];
            activeSalesValues = hasAnySales ? candidateSalesValues : [];

            if (salesBadgeEl) {
                salesBadgeEl.textContent = `${salesActiveMonths} bln`;
                salesBadgeEl.hidden = salesActiveMonths === 0;
            }
            if (salesTotalEl) {
                salesTotalEl.textContent = formatKgSummary(salesTotalQty);
            }
            if (kpiSalesTotalLabel) {
                kpiSalesTotalLabel.textContent = monthDisplayName ?
                    `Total Kebutuhan Sales ${monthDisplayName}` :
                    `Total Kebutuhan Sales Secara Keseluruhan · ${yearNum}`;
            }
            if (kpiSalesTotalValue) {
                setKpiKgValue(kpiSalesTotalValue, salesTotalQty);
            }
            if (salesEmptyEl) salesEmptyEl.hidden = hasAnySales;
            if (salesGridEl) salesGridEl.hidden = !hasAnySales;
            syncSalesSummaryVisibility();

            if (hasAnySales && currentChartTab === 'sales') {
                window.requestAnimationFrame(() => ensureSalesChartsRendered());
            } else if (salesChartsInitialized) {
                salesInstances.forEach((instance) => {
                    instance.data.labels = activeSalesLabels.slice();
                    instance.data.datasets[0].data = activeSalesValues.slice();
                    instance.update();
                });
            }

            const resolvedHref = buildUrlWithChartTab(targetHref, selectedMonth || '');
            if (pushHistory && resolvedHref) {
                try {
                    window.history.pushState({
                        month: selectedMonth || '',
                        chartTab: currentChartTab
                    }, '', resolvedHref);
                } catch (_) {
                    // Ignore pushState errors
                }
            }
            if (!keepTablePage && window.__salesForecastTable) {
                window.__salesForecastTable.setMonth(selectedMonth || '', resolvedHref, currentChartTab);
            }
            syncAddSalesRedirectState(false, resolvedHref);
        };

        document.addEventListener('salesForecastRowDeleted', (event) => {
            if (!fullYearState || !Array.isArray(fullYearState.periods)) return;
            const detail = event?.detail || {};
            const deleteType = detail.type || '';
            const removedItems = Array.isArray(detail.removedItems) ? detail.removedItems : [];
            if (removedItems.length === 0) return;

            const periods = fullYearState.periods;
            removedItems.forEach((item) => {
                const idx = periods.indexOf(item.period || '');
                if (idx === -1) return;
                const qty = Number(item.quantity || 0);
                if (deleteType === 'sales' && Array.isArray(fullYearState.sales_monthly)) {
                    fullYearState.sales_monthly[idx] = Math.max(0, Math.round((Number(
                        fullYearState.sales_monthly[idx] || 0) - qty) * 100) / 100);
                } else if (deleteType === 'forecast') {
                    if (Array.isArray(fullYearState.forecast)) {
                        fullYearState.forecast[idx] = Math.max(0, Math.round((Number(
                            fullYearState.forecast[idx] || 0) - qty) * 100) / 100);
                    }
                    if (Array.isArray(fullYearState.forecast_all)) {
                        fullYearState.forecast_all[idx] = Math.max(0, Math.round((Number(
                            fullYearState.forecast_all[idx] || 0) - qty) * 100) / 100);
                    }
                }
            });
            if (deleteType === 'forecast' && Array.isArray(fullYearState.forecast_all)) {
                fullYearState.forecast_total = Math.round(
                    fullYearState.forecast_all.reduce((sum, val) => sum + Number(val || 0), 0) * 100
                ) / 100;
            }
            const activeMonth = monthNav ? (monthNav.dataset.selectedMonth || '') : '';
            const currentHref = `${window.location.pathname}${window.location.search}`;
            applySelectedMonth(activeMonth, currentHref, false, true);
        });

        const deleteAllForm = document.getElementById('deleteAllSalesForecastForm');
        if (deleteAllForm) {
            deleteAllForm.addEventListener('submit', (event) => {
                event.preventDefault();
                if (!window.confirm('Hapus semua data kebutuhan/penjualan dan forecast? Tindakan ini tidak dapat dibatalkan.')) {
                    return;
                }
                const submitBtn = deleteAllForm.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;
                window.fetch(deleteAllForm.getAttribute('action') || '/forecast-sales/delete-all', {
                    method: 'POST',
                    body: new FormData(deleteAllForm),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                })
                    .then((response) => {
                        if (!response.ok) throw new Error('Delete all failed');
                        return response.json();
                    })
                    .then((payload) => {
                        if (!payload || payload.success !== true) throw new Error('Delete all rejected');
                        const activeMonth = monthNav ? (monthNav.dataset.selectedMonth || '') : '';
                        const currentHref = `${window.location.pathname}${window.location.search}`;
                        if (window.__salesForecastTable && typeof window.__salesForecastTable.replaceRows === 'function') {
                            window.__salesForecastTable.replaceRows([], activeMonth, currentHref, currentChartTab);
                        }
                        if (fullYearState && Array.isArray(fullYearState.periods)) {
                            fullYearState.forecast = fullYearState.periods.map(() => 0);
                            fullYearState.forecast_all = fullYearState.periods.map(() => 0);
                            fullYearState.forecast_total = 0;
                            fullYearState.sales_monthly = fullYearState.periods.map(() => 0);
                            applySelectedMonth(activeMonth, currentHref, false, true);
                        }
                    })
                    .catch(() => {
                        deleteAllForm.submit();
                    })
                    .finally(() => {
                        if (submitBtn) submitBtn.disabled = false;
                    });
            });
        }

        let fullYearHydrationPromise = null;
        const ensureFullYearHydrated = (targetMonth, targetHref) => {
            if (fullYearState && fullYearState.full_year_loaded) {
                return Promise.resolve(true);
            }
            const allMonthsUrl = monthNav?.dataset?.allMonthsUrl;
            if (!allMonthsUrl || typeof window.fetch !== 'function') {
                return Promise.resolve(false);
            }
            if (fullYearHydrationPromise) return fullYearHydrationPromise;

            fullYearHydrationPromise = window.fetch(allMonthsUrl, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                })
                .then((response) => {
                    if (!response.ok) throw new Error('Failed to load full-year data');
                    return response.text();
                })
                .then((html) => {
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const fetchedStateEl = doc.getElementById('fullYearMonthStateData');
                    const fetchedRows = Array.from(doc.querySelectorAll(
                        '#combinedNeedsTable tbody tr[data-combined-row]'));
                    if (!fetchedStateEl || !fetchedStateEl.textContent) return false;
                    fullYearState = JSON.parse(fetchedStateEl.textContent);
                    fullYearState.full_year_loaded = true;
                    if (window.__salesForecastTable) {
                        window.__salesForecastTable.replaceRows(fetchedRows, targetMonth,
                            buildUrlWithChartTab(targetHref, targetMonth), currentChartTab);
                    }
                    return true;
                })
                .catch(() => {
                    fullYearHydrationPromise = null;
                    return false;
                });

            return fullYearHydrationPromise;
        };

        if (monthNav && fullYearState) {
            const pills = Array.from(monthNav.querySelectorAll('[data-month-pill]'));
            pills.forEach((pill) => {
                pill.addEventListener('click', (event) => {
                    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
                        event.button !== 0) {
                        return;
                    }
                    event.preventDefault();
                    const targetMonth = pill.dataset.monthPill || '';
                    const targetHref = pill.getAttribute('href') || '';
                    if (fullYearState.full_year_loaded) {
                        applySelectedMonth(targetMonth, targetHref, true);
                        return;
                    }
                    pill.style.opacity = '0.65';
                    ensureFullYearHydrated(targetMonth, targetHref).then((ok) => {
                        pill.style.opacity = '';
                        if (ok) {
                            applySelectedMonth(targetMonth, targetHref, true);
                        } else if (targetHref) {
                            window.location.href = buildUrlWithChartTab(targetHref);
                        }
                    });
                });
            });

            window.addEventListener('popstate', () => {
                const params = new URLSearchParams(window.location.search);
                const pStart = params.get('period_start') || '';
                const pEnd = params.get('period_end') || '';
                const targetMonth = pStart && pStart === pEnd ? pStart : '';
                const popChartTab = params.get('chart_tab') === 'sales' ? 'sales' : 'comparison';
                const popSource = params.get('source');
                if (activateChartTabFn) {
                    activateChartTabFn(popChartTab, false, !popSource);
                }
                if (popSource && window.__salesForecastTable && typeof window.__salesForecastTable
                    .setSourceFilter === 'function') {
                    window.__salesForecastTable.setSourceFilter(popSource);
                }
                const currentHref = `${window.location.pathname}${window.location.search}`;
                if (fullYearState && fullYearState.full_year_loaded) {
                    applySelectedMonth(targetMonth, currentHref, false);
                } else {
                    ensureFullYearHydrated(targetMonth, currentHref).then((ok) => {
                        if (ok) applySelectedMonth(targetMonth, currentHref, false);
                    });
                }
            });
        }
    });

</script>

@include('layouts.footer')
