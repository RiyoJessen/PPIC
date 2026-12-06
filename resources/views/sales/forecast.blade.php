@php
$activeSection = $_GET['section'] ?? 'needs';
if (!in_array($activeSection, ['needs', 'history'], true)) {
    $activeSection = 'needs';
}
$pageTitle = 'Pusat Kebutuhan & Forecast PPIC';
$monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$selectedForecastMonth = isset($period_start, $period_end)
    && $period_start === $period_end
    && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period_start)
    ? $period_start
    : '';
$detailReturnQuery = ['section' => $activeSection, 'year' => (int) $year];
foreach (['product_id', 'source', 'period_start', 'period_end', 'search', 'page'] as $returnKey) {
    if (isset($_GET[$returnKey]) && is_string($_GET[$returnKey])) {
        $detailReturnQuery[$returnKey] = $_GET[$returnKey];
    }
}
$detailReturnTo = '/forecast-sales?'.http_build_query($detailReturnQuery);
@endphp
@include('layouts.header')

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark"><i class="fas fa-chart-line text-primary me-2"></i>Pusat Kebutuhan &amp; Forecast PPIC</h5>
                <p class="text-muted small mb-0">Pantau kebutuhan penjualan, hasil peramalan (forecast), serta perbandingan antara permintaan dan realisasi sebagai dasar perencanaan kebutuhan bahan baku dan persediaan.</p>
            </div>
        </div>
        <nav class="row g-2 border-top pt-3" aria-label="Navigasi Sales & Forecast">
            <div class="col-12 col-md-6">
                <a href="/forecast-sales?section=needs&year=<?= (int)$year ?>" class="btn w-100 py-2 <?= $activeSection === 'needs' ? 'btn-primary' : 'btn-light' ?>">
                    <i class="fas fa-layer-group me-2"></i>Kebutuhan &amp; Forecast
                </a>
            </div>
            <div class="col-12 col-md-6">
                <a href="/forecast-sales?section=history&year=<?= (int)$year ?>" class="btn w-100 py-2 <?= $activeSection === 'history' ? 'btn-primary' : 'btn-light' ?>">
                    <i class="fas fa-clock-rotate-left me-2"></i>Riwayat Penjualan
                </a>
            </div>
        </nav>
    </div>
</div>

<?php if ($activeSection === 'needs'): ?>
    <div class="card mb-4">
        <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h6 class="fw-bold mb-1">Data Kebutuhan &amp; Forecast</h6>
                <p class="text-muted small mb-0">Forecast ditampilkan per bulan sebagai prediksi, bukan dokumen pesanan pelanggan.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalAddSales">
                    <i class="fas fa-plus-circle me-1"></i> Input Kebutuhan Sales
                </button>
                <form action="/forecast-sales/generate" method="POST" class="d-inline">
                    <input type="hidden" name="forecast_year" value="<?= (int)$year ?>">
                    <input type="hidden" name="redirect_section" value="needs">
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fas fa-wand-magic-sparkles me-1"></i> Generate Forecast <?= (int)$year ?>
                    </button>
                </form>
                <button class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportForecast">
                    <i class="fas fa-file-excel me-1"></i> Upload Forecast Excel
                </button>
                <form action="/forecast-sales/delete-all" method="POST" class="d-inline" onsubmit="return confirm('Hapus semua data kebutuhan/penjualan dan forecast? Tindakan ini tidak dapat dibatalkan.')">
                    <input type="hidden" name="year" value="<?= (int)$year ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="fas fa-trash-alt me-1"></i> Hapus Semua Data
                    </button>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($activeSection === 'needs'): ?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
            <span class="fw-bold"><i class="fas fa-calendar-days text-primary me-2"></i>Periode Forecast</span>
            <form method="GET" action="/forecast-sales" class="d-flex align-items-center gap-2">
                <input type="hidden" name="section" value="needs">
                <label for="forecastYear" class="small text-muted mb-0">Tahun</label>
                <input id="forecastYear" type="number" name="year" min="2000" max="2100" value="<?= (int)$year ?>" class="form-control form-control-sm" style="width: 100px" required>
                <button type="submit" class="btn btn-outline-primary btn-sm">Tampilkan</button>
            </form>
        </div>
        <nav class="d-flex flex-nowrap gap-2 overflow-auto pb-1" aria-label="Pilih bulan forecast">
            <?php if (empty($available_forecast_months)): ?>
                <span class="small text-muted">Belum ada data forecast untuk tahun <?= (int)$year ?>.</span>
            <?php endif; ?>
            <?php foreach ($available_forecast_months as $monthValue): ?>
                <?php
                    $monthIndex = (int) substr($monthValue, 5, 2) - 1;
                    $monthLabel = $monthLabels[$monthIndex] ?? '';
                    $monthQuery = [
                        'section' => 'needs',
                        'year' => (int)$year,
                        'period_start' => $monthValue,
                        'period_end' => $monthValue,
                        'source' => $source_filter,
                    ];
                    if ($selected_product_id !== null) {
                        $monthQuery['product_id'] = (int) $selected_product_id;
                    }
                    if ($search !== '') {
                        $monthQuery['search'] = $search;
                    }
                ?>
                <a href="/forecast-sales?<?= htmlspecialchars(http_build_query($monthQuery), ENT_QUOTES, 'UTF-8') ?>"
                    class="btn btn-sm rounded-pill px-3 flex-shrink-0 <?= $selectedForecastMonth === $monthValue ? 'btn-primary' : 'btn-light text-muted' ?>">
                    <?= htmlspecialchars($monthLabel) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
    <div class="card-body border-bottom py-3">
        <div class="row g-3">
            <div class="col-6 col-md-6">
                <div class="small text-muted">Jumlah Data</div>
                <div class="fs-5 fw-semibold text-dark"><?= number_format((int)$combined_total, 0, ',', '.') ?></div>
            </div>
            <div class="col-6 col-md-6">
                <div class="small text-muted">Sumber Data</div>
                <div class="fw-semibold text-dark">
                    <?php if ($source_filter === 'forecast'): ?>
                        Forecast
                    <?php elseif ($source_filter === 'sales'): ?>
                        Kebutuhan Sales
                    <?php else: ?>
                        Forecast &amp; Kebutuhan Sales
                    <?php endif; ?>
                </div>
                <div class="small text-muted">
                    <?= $selectedForecastMonth !== ''
                        ? htmlspecialchars($monthNames[(int)substr($selectedForecastMonth, 5, 2) - 1] . ' ' . substr($selectedForecastMonth, 0, 4))
                        : 'Semua periode yang sesuai filter' ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ 2. GRAFIK (di atas pencarian) ============ -->
    <div class="px-3 px-md-4 pt-3 pb-4 border-bottom">
        <div class="mb-3 ps-2">
            <h6 class="fw-bold text-dark mb-1"><i class="fas fa-chart-column text-primary me-2"></i>Grafik Forecast &amp; Realisasi</h6>

        </div>
        <?php if (empty($comparison_chart_realization_available) && !empty($comparison_chart_realization_status_message)): ?>
            <div class="alert alert-warning py-2 small" role="status">
                <?= htmlspecialchars((string) $comparison_chart_realization_status_message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-12 col-xl-6">
                <div class="border rounded-3 h-100">
                    <div class="px-3 py-2 border-bottom fw-semibold">Forecast vs Realisasi per Periode</div>
                    <div class="p-3"><div style="height:260px"><canvas id="forecastActualBarChart"></canvas></div></div>
                </div>
            </div>
            <div class="col-12 col-xl-6">
                <div class="border rounded-3 h-100">
                    <div class="px-3 py-2 border-bottom fw-semibold">Tren Forecast &amp; Realisasi</div>
                    <div class="p-3"><div style="height:260px"><canvas id="forecastActualLineChart"></canvas></div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ 3. DAFTAR FORECAST (pencarian + tabel) ============ -->
    <div class="px-3 py-3 border-bottom">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
            <span class="fw-semibold">Daftar Forecast<?= $selectedForecastMonth !== '' ? ' ' . htmlspecialchars($monthNames[(int)substr($selectedForecastMonth, 5, 2) - 1] . ' ' . substr($selectedForecastMonth, 0, 4)) : '' ?></span>
            <span class="small text-muted"><?= number_format((int)$combined_total, 0, ',', '.') ?> data</span>
        </div>
        <form method="GET" action="/forecast-sales" class="row g-2">
            <input type="hidden" name="section" value="needs">
            <input type="hidden" name="year" value="<?= (int)$year ?>">
            <?php if ($selected_product_id !== null): ?>
                <input type="hidden" name="product_id" value="<?= (int)$selected_product_id ?>">
            <?php endif; ?>
            <?php if (!empty($period_start)): ?>
                <input type="hidden" name="period_start" value="<?= htmlspecialchars($period_start) ?>">
            <?php endif; ?>
            <?php if (!empty($period_end)): ?>
                <input type="hidden" name="period_end" value="<?= htmlspecialchars($period_end) ?>">
            <?php endif; ?>
            <div class="col-12 col-md-8">
                <label for="combinedSearch" class="visually-hidden">Cari nomor atau nama material</label>
                <input type="search" id="combinedSearch" name="search" class="form-control form-control-sm rounded-pill" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nomor atau nama material...">
            </div>
            <div class="col-7 col-md-2">
                <label for="combinedSource" class="visually-hidden">Sumber data</label>
                <select id="combinedSource" name="source" class="form-select form-select-sm">
                    <option value="all" <?= $source_filter === 'all' ? 'selected' : '' ?>>Semua sumber data</option>
                    <option value="forecast" <?= $source_filter === 'forecast' ? 'selected' : '' ?>>Forecast</option>
                    <option value="sales" <?= $source_filter === 'sales' ? 'selected' : '' ?>>Kebutuhan Sales</option>
                </select>
            </div>
            <div class="col-5 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Cari"><i class="fas fa-magnifying-glass"></i></button>
                <a href="/forecast-sales?section=needs&year=<?= (int)$year ?>" class="btn btn-outline-secondary btn-sm" title="Reset filter"><i class="fas fa-rotate-left"></i></a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small" id="combinedNeedsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-center">No.</th>
                    <th>Nomor Produk</th>
                    <th>Nama Produk</th>
                    <th class="text-end">Forecast (Kg)</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($combined_rows)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada data yang sesuai dengan filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($combined_rows as $rowIndex => $row): ?>
                        <tr>
                            <td class="text-center text-muted"><?= (($combined_page - 1) * $combined_per_page) + $rowIndex + 1 ?></td>
                            <td class="font-monospace"><?= htmlspecialchars($row['product_code']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['product_name']) ?></div>
                                <?php if ($row['source'] === 'sales'): ?>
                                    <div class="small text-muted"><?= htmlspecialchars($row['customer_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-monospace fw-bold text-nowrap">
                                <?= number_format((float)$row['quantity'], 0, ',', '.') ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center align-items-center gap-1">
                                    <a href="/forecast-sales/detail?source=<?= urlencode($row['source']) ?>&id=<?= (int)$row['id'] ?>&period=<?= urlencode($row['period']) ?>&amp;return_to=<?= rawurlencode($detailReturnTo) ?>" class="btn btn-outline-secondary btn-sm py-1">Detail</a>
                                    <?php if ($row['source'] === 'sales'): ?>
                                        <div class="btn-group btn-group-sm">
                                            <?php if ($row['status'] === 'quotation'): ?>
                                                <a href="/forecast-sales/status?id=<?= (int)$row['id'] ?>&status=confirmed_so&year=<?= (int)$year ?>&section=needs" class="btn btn-outline-primary" title="Konfirmasi menjadi SO">SO</a>
                                            <?php elseif ($row['status'] === 'confirmed_so'): ?>
                                                <a href="/forecast-sales/status?id=<?= (int)$row['id'] ?>&status=fulfilled&year=<?= (int)$year ?>&section=needs" class="btn btn-outline-success" title="Tandai selesai">Selesai</a>
                                            <?php endif; ?>
                                            <a href="/forecast-sales/delete-sales?id=<?= (int)$row['id'] ?>&year=<?= (int)$year ?>&section=needs" class="btn btn-outline-danger" title="Hapus" onclick="return confirm('Hapus data <?= htmlspecialchars($row['display_id']) ?>?')"><i class="fas fa-trash-alt"></i></a>
                                        </div>
                                    <?php else: ?>
                                        <a href="/forecast-sales/delete-forecast?id=<?= (int)$row['id'] ?>&year=<?= (int)substr($row['period'], 0, 4) ?>&section=needs" class="btn btn-outline-danger btn-sm" title="Hapus forecast" onclick="return confirm('Hapus seluruh forecast tahunan produk ini?')"><i class="fas fa-trash-alt"></i></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($combined_last_page > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <small class="text-muted">Halaman <?= (int)$combined_page ?> dari <?= (int)$combined_last_page ?></small>
            <nav aria-label="Pagination kebutuhan dan forecast">
                <ul class="pagination pagination-sm mb-0">
                    <?php for ($pageNumber = 1; $pageNumber <= $combined_last_page; $pageNumber++): ?>
                        <?php $pageQuery = $_GET; $pageQuery['page'] = $pageNumber; ?>
                        <li class="page-item <?= $pageNumber === (int)$combined_page ? 'active' : '' ?>">
                            <a class="page-link" href="/forecast-sales?<?= htmlspecialchars(http_build_query($pageQuery), ENT_QUOTES, 'UTF-8') ?>"><?= $pageNumber ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>

</div><!-- penutup satu kartu utama -->

<?php endif; ?>

<!-- Ringkasan Riwayat Penjualan BigQuery -->
<?php if ($activeSection === 'history'): ?>
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="row g-2">
            <div class="col-12 col-sm-6">
                <div class="card h-100">
                    <div class="card-body p-3">
                        <div class="text-muted small"><i class="fas fa-weight-hanging me-1"></i> Total Penjualan Aktual (<?= htmlspecialchars($bq_history_period_label, ENT_QUOTES, 'UTF-8') ?>)</div>
                        <div class="fs-5 fw-bold text-dark mt-1">
                            <?php if ($bq_history_statistics_available && $bq_history_has_data): ?>
                                <?= number_format((float)$history_summary['total_sales_tons'], 2, ',', '.') ?> Ton
                            <?php else: ?>
                                <span class="text-muted">Tidak tersedia</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6">
                <div class="card h-100">
                    <div class="card-body p-3">
                        <div class="text-muted small"><i class="fas fa-receipt me-1"></i> Jumlah Transaksi (<?= htmlspecialchars($bq_history_period_label, ENT_QUOTES, 'UTF-8') ?>)</div>
                        <div class="fs-5 fw-bold text-dark mt-1">
                            <?php if ($bq_history_statistics_available && $bq_history_has_data): ?>
                                <?= number_format((int)$history_summary['transaction_count'], 0, ',', '.') ?> transaksi
                            <?php else: ?>
                                <span class="text-muted">Tidak tersedia</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <?php if ($bq_history_error !== null): ?>
            <div class="alert alert-warning small mb-0" role="status"><?= htmlspecialchars($bq_history_error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php elseif (!$bq_history_has_data): ?>
            <div class="alert alert-info small mb-0" role="status">Belum ada data penjualan aktual di BigQuery.</div>
        <?php elseif (!$bq_history_statistics_available): ?>
            <div class="alert alert-warning small mb-0" role="status">Ringkasan penjualan BigQuery tidak tersedia saat ini.</div>
        <?php endif; ?>
    </div>
    <div class="col-12">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="fas fa-chart-column text-primary me-2"></i> Tren Penjualan Bulanan (<?= htmlspecialchars($bq_history_period_label, ENT_QUOTES, 'UTF-8') ?>)</span>
                <span class="badge bg-light text-muted border">Satuan: Ton</span>
            </div>
            <div class="card-body">
                <div style="height: 235px;">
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
                    <div
                        id="monthlySalesHistoryChartRegion"
                        class="h-100 position-relative"
                        data-request-id="<?= htmlspecialchars((string) ($bq_history_diagnostic_id ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        data-statistics-available="<?= ! empty($bq_history_statistics_available) ? 'true' : 'false' ?>"
                        data-has-data="<?= ! empty($bq_history_has_data) ? 'true' : 'false' ?>"
                    >
                    <?php if ($bq_history_error !== null): ?>
                        <div class="h-100 d-flex align-items-center justify-content-center text-warning small text-center px-3" role="status"><?= htmlspecialchars($bq_history_error, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php elseif ($bq_history_statistics_available && $bq_history_has_data): ?>
                        <div id="monthlySalesHistoryChartStatus" class="alert alert-warning small mb-2" role="status" aria-live="polite" hidden></div>
                        <canvas id="monthlySalesHistoryChart" data-request-id="<?= htmlspecialchars((string) ($bq_history_diagnostic_id ?? ''), ENT_QUOTES, 'UTF-8') ?>"></canvas>
                    <?php else: ?>
                        <div class="h-100 d-flex align-items-center justify-content-center text-muted small">Grafik tidak tersedia.</div>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($activeSection === 'history'): ?>
<div class="card border-0 shadow-sm mb-4" id="bigquerySalesHistory">
    <?php
    $bqResetQuery = ['section' => 'history', 'year' => (int)$year];
    $bqResetUrl = '/forecast-sales?' . http_build_query($bqResetQuery) . '#bigquerySalesHistory';
    ?>
    <div class="card-header bg-white py-3">
        <div class="fw-bold"><i class="fas fa-database text-primary me-2"></i>Riwayat Penjualan</div>
        <div class="small text-muted mt-1">Menampilkan data transaksi penjualan berdasarkan periode, produk, dan pelanggan sebagai dasar analisis kebutuhan serta perencanaan persediaan.</div>
    </div>
    <div class="px-3 py-3 bg-light border-bottom sales-history-filter-panel">
        <form method="GET" action="/forecast-sales" class="row g-3 align-items-end sales-history-filter-form">
            <input type="hidden" name="section" value="history">
            <input type="hidden" name="year" value="<?= (int)$year ?>">
            <div class="col-12 col-md-6 col-lg-3">
                <label for="bigquerySalesSearch" class="form-label sales-history-filter-label">Nomor material atau nama produk</label>
                <input
                    type="search"
                    id="bigquerySalesSearch"
                    name="bq_search"
                    class="form-control form-control-sm sales-history-filter-control sales-history-search-control"
                    value="<?= htmlspecialchars($bq_history_search, ENT_QUOTES, 'UTF-8') ?>"
                    maxlength="100"
                    placeholder="Cari nomor material atau nama produk"
                >
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label id="bigquerySalesStartDateLabel" for="bigquerySalesStartDate" class="form-label sales-history-filter-label">Periode mulai</label>
                <div class="sales-history-date-picker" data-sales-date-picker data-date-role="start"
                     data-range-min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>"
                     data-range-max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="sales-history-date-input">
                        <i class="fa-regular fa-calendar sales-history-date-icon" aria-hidden="true"></i>
                        <input
                            type="date"
                            id="bigquerySalesStartDate"
                            name="bq_start_date"
                            class="form-control form-control-sm sales-history-filter-control sales-history-date-control sales-history-native-date"
                            data-native-date
                            min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>"
                            max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>"
                            value="<?= htmlspecialchars($bq_history_start_date, ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>
                    <button
                        type="button"
                        class="sales-history-date-trigger"
                        data-date-trigger
                        aria-haspopup="dialog"
                        aria-expanded="false"
                        aria-controls="bigquerySalesStartCalendar"
                        aria-labelledby="bigquerySalesStartDateLabel"
                        hidden
                    >
                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                        <span data-date-display>Pilih tanggal</span>
                        <i class="fas fa-chevron-down sales-history-date-chevron" aria-hidden="true"></i>
                    </button>
                    <div id="bigquerySalesStartCalendar" class="sales-history-calendar" data-date-calendar role="dialog" aria-label="Pilih tanggal mulai" hidden>
                        <div class="sales-history-calendar-header">
                            <button type="button" class="sales-history-calendar-nav" data-calendar-prev aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                            <div class="sales-history-calendar-title" data-calendar-title></div>
                            <button type="button" class="sales-history-calendar-nav" data-calendar-next aria-label="Bulan berikutnya"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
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
            <div class="col-6 col-md-3 col-lg-2">
                <label id="bigquerySalesEndDateLabel" for="bigquerySalesEndDate" class="form-label sales-history-filter-label">Periode sampai</label>
                <div class="sales-history-date-picker sales-history-date-picker--end" data-sales-date-picker data-date-role="end"
                     data-range-min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>"
                     data-range-max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="sales-history-date-input">
                        <i class="fa-regular fa-calendar sales-history-date-icon" aria-hidden="true"></i>
                        <input
                            type="date"
                            id="bigquerySalesEndDate"
                            name="bq_end_date"
                            class="form-control form-control-sm sales-history-filter-control sales-history-date-control sales-history-native-date"
                            data-native-date
                            min="<?= htmlspecialchars($bq_history_min_date, ENT_QUOTES, 'UTF-8') ?>"
                            max="<?= htmlspecialchars($bq_history_max_date, ENT_QUOTES, 'UTF-8') ?>"
                            value="<?= htmlspecialchars($bq_history_end_date, ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>
                    <button
                        type="button"
                        class="sales-history-date-trigger"
                        data-date-trigger
                        aria-haspopup="dialog"
                        aria-expanded="false"
                        aria-controls="bigquerySalesEndCalendar"
                        aria-labelledby="bigquerySalesEndDateLabel"
                        hidden
                    >
                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                        <span data-date-display>Pilih tanggal</span>
                        <i class="fas fa-chevron-down sales-history-date-chevron" aria-hidden="true"></i>
                    </button>
                    <div id="bigquerySalesEndCalendar" class="sales-history-calendar" data-date-calendar role="dialog" aria-label="Pilih tanggal sampai" hidden>
                        <div class="sales-history-calendar-header">
                            <button type="button" class="sales-history-calendar-nav" data-calendar-prev aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                            <div class="sales-history-calendar-title" data-calendar-title></div>
                            <button type="button" class="sales-history-calendar-nav" data-calendar-next aria-label="Bulan berikutnya"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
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
            <div class="col-12 col-md-6 col-lg-3">
                <label for="bigquerySalesHistorySort" class="form-label sales-history-filter-label">Sort By</label>
                <select
                    id="bigquerySalesHistorySort"
                    name="bq_sort"
                    class="form-select form-select-sm sales-history-filter-control"
                    aria-label="Urutkan riwayat penjualan"
                    onchange="this.form.submit()"
                >
                    <option value="default" <?= $bq_history_sort === 'default' ? 'selected' : '' ?>>Urutan standar</option>
                    <option value="product-asc" <?= $bq_history_sort === 'product-asc' ? 'selected' : '' ?>>Nama Produk A-Z</option>
                    <option value="product-desc" <?= $bq_history_sort === 'product-desc' ? 'selected' : '' ?>>Nama Produk Z-A</option>
                    <option value="customer-asc" <?= $bq_history_sort === 'customer-asc' ? 'selected' : '' ?>>Nama Pelanggan A-Z</option>
                    <option value="customer-desc" <?= $bq_history_sort === 'customer-desc' ? 'selected' : '' ?>>Nama Pelanggan Z-A</option>
                    <option value="quantity-asc" <?= $bq_history_sort === 'quantity-asc' ? 'selected' : '' ?>>Kuantitas KG Terendah</option>
                    <option value="quantity-desc" <?= $bq_history_sort === 'quantity-desc' ? 'selected' : '' ?>>Kuantitas KG Tertinggi</option>
                    <option value="revenue-asc" <?= $bq_history_sort === 'revenue-asc' ? 'selected' : '' ?>>Pendapatan Bersih Terendah</option>
                    <option value="revenue-desc" <?= $bq_history_sort === 'revenue-desc' ? 'selected' : '' ?>>Pendapatan Bersih Tertinggi</option>
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 sales-history-filter-submit">
                    <i class="fas fa-magnifying-glass me-1"></i> Cari
                </button>
                <a href="<?= htmlspecialchars($bqResetUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary btn-sm sales-history-filter-reset" title="Reset filter" aria-label="Reset filter">
                    <i class="fas fa-rotate-left"></i>
                </a>
            </div>
        </form>
    </div>
    <?php
    $bqFirstRow = $bq_history_total > 0
        ? (($bq_history_page - 1) * $bq_history_per_page) + 1
        : 0;
    ?>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small" id="bigquerySalesHistoryTable">
            <thead class="table-light">
                <tr>
                    <th class="text-center text-nowrap">Nomor</th>
                    <th class="text-nowrap">Nomor Material</th>
                    <th>Nama Produk</th>
                    <th class="text-nowrap">Periode Penjualan</th>
                    <th class="text-nowrap">Kode Pelanggan</th>
                    <th>Nama Pelanggan</th>
                    <th class="text-end text-nowrap">Kuantitas</th>
                    <th class="text-nowrap">Satuan Transaksi</th>
                    <th class="text-end text-nowrap">Kuantitas KG</th>
                    <th class="text-end text-nowrap">Pendapatan Bersih</th>
                </tr>
            </thead>
            <tbody>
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
                        <td colspan="10" class="text-center text-warning py-4" role="status"><?= htmlspecialchars($bq_history_error, ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php elseif (empty($bq_history_rows)): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">Tidak ada data penjualan BigQuery yang sesuai dengan filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($bq_history_rows as $bqRowIndex => $bqRow): ?>
                        <?php
                        $bqPeriodTimestamp = strtotime((string) ($bqRow['DATA_DATE'] ?? ''));
                        $bqPeriodLabel = $bqPeriodTimestamp === false
                            ? (string) ($bqRow['DATA_DATE'] ?? '')
                            : date('m/Y', $bqPeriodTimestamp);
                        ?>
                        <tr data-bq-history-row="1">
                            <td class="text-center text-muted"><?= $bqFirstRow + $bqRowIndex ?></td>
                            <td class="font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['PRODUCT_NUMBER'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($bqRow['PRODUCT_NAME'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-nowrap"><?= htmlspecialchars($bqPeriodLabel, ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['CUSTOMER'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($bqRow['CUSTOMER_NAME'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['QTY_DELIVERED'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-nowrap"><?= htmlspecialchars((string) ($bqRow['UN_INVOICE_QTY'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['QTY_DELIVERED_KG'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['NET_REVENUE'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($bq_history_last_page > 1): ?>
        <?php
        $bqPageStart = max(1, $bq_history_page - 2);
        $bqPageEnd = min($bq_history_last_page, $bq_history_page + 2);
        $bqPageUrl = static function (int $pageNumber) use ($year, $bq_history_search, $bq_history_start_date, $bq_history_end_date, $bq_history_sort): string {
            return '/forecast-sales?' . http_build_query([
                'section' => 'history',
                'year' => (int)$year,
                'bq_search' => $bq_history_search,
                'bq_start_date' => $bq_history_start_date,
                'bq_end_date' => $bq_history_end_date,
                'bq_sort' => $bq_history_sort,
                'bq_page' => $pageNumber,
            ]) . '#bigquerySalesHistory';
        };
        ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <small class="text-muted">Halaman <?= (int)$bq_history_page ?> dari <?= (int)$bq_history_last_page ?></small>
            <nav aria-label="Pagination riwayat penjualan BigQuery">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $bq_history_page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= htmlspecialchars($bqPageUrl(max(1, $bq_history_page - 1)), ENT_QUOTES, 'UTF-8') ?>" aria-label="Halaman sebelumnya">Sebelumnya</a>
                    </li>
                    <?php for ($bqPageNumber = $bqPageStart; $bqPageNumber <= $bqPageEnd; $bqPageNumber++): ?>
                        <li class="page-item <?= $bqPageNumber === $bq_history_page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($bqPageUrl($bqPageNumber), ENT_QUOTES, 'UTF-8') ?>" aria-current="<?= $bqPageNumber === $bq_history_page ? 'page' : 'false' ?>"><?= $bqPageNumber ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $bq_history_page >= $bq_history_last_page ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= htmlspecialchars($bqPageUrl(min($bq_history_last_page, $bq_history_page + 1)), ENT_QUOTES, 'UTF-8') ?>" aria-label="Halaman berikutnya">Berikutnya</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="modal fade" id="modalImportForecast" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="/forecast-sales/import-xlsx" method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fas fa-file-excel text-success me-2"></i>Upload Forecast Excel</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="forecastImportYear" class="form-label small fw-semibold">Tahun Forecast</label>
                        <input type="number" id="forecastImportYear" name="forecast_year" class="form-control form-control-sm" min="2000" max="2100" value="<?= (int)$year ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="forecastUploaderName" class="form-label small fw-semibold">Upload by</label>
                        <input type="text" id="forecastUploaderName" name="uploader_name" class="form-control form-control-sm" maxlength="120" autocomplete="name" placeholder="Nama pengunggah" required>
                    </div>
                    <div class="mb-2">
                        <label for="forecastImportFile" class="form-label small fw-semibold">File Excel (.xlsx)</label>
                        <input type="file" id="forecastImportFile" name="forecast_file" class="form-control form-control-sm" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                    </div>
                    <div class="small text-muted">
                        Satu sheet untuk setiap bulan, dengan nama sheet berupa nama bulan (contoh: Mei). Baris pertama berisi kolom <strong>Nomor Material</strong>, <strong>Nama Material</strong>, dan <strong>Forecast</strong>. Nomor material harus sudah terdaftar di master Produk Jadi. Nilai bulan yang tidak diunggah tetap dipertahankan.
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-upload me-1"></i>Impor Forecast</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Input Data Sales / Quotation / SO -->
<div class="modal fade" id="modalAddSales" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="/forecast-sales/store-sales" method="POST">
                <input type="hidden" name="redirect_year" value="<?= (int)$year ?>">
                <input type="hidden" name="redirect_section" value="<?= htmlspecialchars($activeSection) ?>">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fas fa-plus-circle text-primary me-2"></i> Input Data Penjualan / Quotation / SO</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if (empty($products)): ?>
                        <div class="alert alert-warning small">
                            Belum ada master produk jadi. Silakan tambahkan produk di <a href="/master/products" class="fw-bold">Cek Finish Good (Produk)</a> terlebih dahulu.
                        </div>
                    <?php endif; ?>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Jenis Data</label>
                            <select name="doc_type" class="form-select form-select-sm">
                                <option value="history">Riwayat Penjualan Aktual</option>
                                <option value="sales_order">Sales Order (SO)</option>
                                <option value="quotation">Quotation (Penawaran)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Periode Bulan</label>
                            <input type="month" name="sale_month" class="form-control form-control-sm font-monospace" value="<?= date('Y-m') ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Produk Jadi</label>
                        <select name="product_id" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Produk Jadi --</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['code'] . ' — ' . $p['name'] . ' (' . $p['unit'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Pelanggan</label>
                        <input type="text" name="customer_name" class="form-control form-control-sm" required placeholder="Contoh: PT Pelanggan Industri / PDAM">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Kuantitas Terjual / Order</label>
                            <input type="number" step="0.01" min="0.01" name="quantity" class="form-control form-control-sm font-monospace" required placeholder="Contoh: 2500">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Harga Satuan (Rp)</label>
                            <input type="number" step="1" min="0" name="unit_price" class="form-control form-control-sm font-monospace" value="0">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold">Catatan (Opsional)</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Kontrak pengiriman bulanan">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Simpan Data Sales</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function initSalesHistoryDatePickers() {
    const pickers = Array.from(document.querySelectorAll('[data-sales-date-picker]'));
    if (pickers.length === 0) return;

    const parseDate = value => {
        const parts = String(value || '').split('-').map(Number);
        if (parts.length !== 3 || parts.some(part => !Number.isFinite(part))) return null;
        const date = new Date(parts[0], parts[1] - 1, parts[2]);
        return date.getFullYear() === parts[0] && date.getMonth() === parts[1] - 1 && date.getDate() === parts[2]
            ? date
            : null;
    };
    const toIsoDate = date => [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0')
    ].join('-');
    const longDate = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    const shortDate = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    const monthDate = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' });
    let activePicker = null;

    const pickerParts = picker => ({
        input: picker.querySelector('[data-native-date]'),
        trigger: picker.querySelector('[data-date-trigger]'),
        display: picker.querySelector('[data-date-display]'),
        calendar: picker.querySelector('[data-date-calendar]'),
        title: picker.querySelector('[data-calendar-title]'),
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
        const firstOfMonth = new Date(picker.viewYear, picker.viewMonth, 1);
        const leadingDays = (firstOfMonth.getDay() + 6) % 7;
        const daysInMonth = new Date(picker.viewYear, picker.viewMonth + 1, 0).getDate();
        const cellCount = Math.ceil((leadingDays + daysInMonth) / 7) * 7;
        parts.title.textContent = monthDate.format(firstOfMonth);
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
            if (isoDate === value) dayButton.classList.add('is-selected');
            if (isoDate === toIsoDate(new Date())) dayButton.classList.add('is-today');
            dayButton.addEventListener('click', () => {
                parts.input.value = isoDate;
                parts.input.required = true;
                parts.input.dispatchEvent(new Event('change', { bubbles: true }));
                updateBounds();
                updateDisplays();
                closePicker(picker, true);
            });
            parts.days.appendChild(dayButton);
        }

        const minDateValue = picker.dataset.rangeMin || '';
        const maxDateValue = picker.dataset.rangeMax || '';
        const minDateParsed = parseDate(minDateValue);
        const maxDateParsed = parseDate(maxDateValue);
        const hasAvailableRange = Boolean(minDateParsed && maxDateParsed);
        parts.range.classList.toggle('has-range', hasAvailableRange);
        parts.range.textContent = hasAvailableRange
            ? `Rentang data ${shortDate.format(minDateParsed)} – ${shortDate.format(maxDateParsed)}`
            : 'Rentang data belum tersedia';
        const minMonth = minDateParsed ? minDateParsed.getFullYear() * 12 + minDateParsed.getMonth() : null;
        const maxMonth = maxDateParsed ? maxDateParsed.getFullYear() * 12 + maxDateParsed.getMonth() : null;
        const viewMonth = picker.viewYear * 12 + picker.viewMonth;
        parts.previous.disabled = minMonth !== null && viewMonth <= minMonth;
        parts.next.disabled = maxMonth !== null && viewMonth >= maxMonth;

        const todayIso = toIsoDate(new Date());
        parts.today.disabled = !allowed(todayIso, minDateValue, maxDateValue)
            || !allowed(todayIso, parts.input.min, parts.input.max);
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
        parts.clear.addEventListener('click', () => {
            input.value = '';
            input.required = false;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            updateBounds();
            updateDisplays();
            closePicker(picker, true);
        });
        parts.today.addEventListener('click', () => {
            const today = toIsoDate(new Date());
            if (!allowed(today, input.min, input.max)) return;
            input.value = today;
            input.required = true;
            input.dispatchEvent(new Event('change', { bubbles: true }));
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
                end.addEventListener('change', () => end.setCustomValidity(''), { once: true });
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

        const payloadIsValid = Array.isArray(historyLabels)
            && Array.isArray(historyValues)
            && historyLabels.length > 0
            && historyLabels.length === historyValues.length
            && historyValues.every(value => typeof value === 'number' && Number.isFinite(value));
        if (!payloadIsValid) {
            showHistoryChartError('invalid_payload', 'Data grafik kosong atau tidak sesuai. Muat ulang halaman.');
            return;
        }

        try {
            new Chart(historyChart, {
                type: 'bar',
                data: {
                    labels: historyLabels,
                    datasets: [{
                        label: 'Penjualan Aktual (Ton)',
                        data: historyValues,
                        backgroundColor: 'rgba(37, 99, 235, 0.75)',
                        borderColor: '#2563eb',
                        borderWidth: 1,
                        borderRadius: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' }
                    },
                    scales: {
                        y: { beginAtZero: true }
                    }
                }
            });
            console.info(
                `${historyLogPrefix} stage=initialized labels=${historyLabels.length} dataset_values=${historyValues.length}`
            );
        } catch (error) {
            showHistoryChartError('initialization_failed', 'Grafik tidak dapat ditampilkan. Muat ulang halaman.', error);
        }
        return;
    <?php endif; ?>

    if (typeof Chart === 'undefined') return;

    const chartLabels = @json($comparison_chart_labels);
    const forecastValues = @json($comparison_chart_forecast);
    const realizationValues = @json($comparison_chart_realization);
    const comparisonChart = document.getElementById('forecastActualBarChart');
    if (comparisonChart) {
        new Chart(comparisonChart, {
            type: 'bar',
            data: {
                labels: chartLabels,
                datasets: [
                    { label: 'Forecast', data: forecastValues, backgroundColor: 'rgba(22, 163, 74, 0.75)', borderColor: '#16a34a', borderWidth: 1, borderRadius: 4 },
                    { label: 'Realisasi', data: realizationValues, backgroundColor: 'rgba(37, 99, 235, 0.75)', borderColor: '#2563eb', borderWidth: 1, borderRadius: 4 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true } } }
        });
    }
    const trendChart = document.getElementById('forecastActualLineChart');
    if (trendChart) {
        new Chart(trendChart, {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [
                    { label: 'Forecast', data: forecastValues, borderColor: '#16a34a', backgroundColor: 'rgba(22, 163, 74, 0.1)', borderWidth: 2, tension: 0.25, pointRadius: 3 },
                    { label: 'Realisasi', data: realizationValues, borderColor: '#2563eb', backgroundColor: 'rgba(37, 99, 235, 0.1)', borderWidth: 2, tension: 0.25, pointRadius: 3 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true } } }
        });
    }
});
</script>

@include('layouts.footer')
