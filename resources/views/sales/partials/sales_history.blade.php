<?php
$bqPeriodSelected = ! empty($bq_history_period_selected);
$bqStartMonthVal = (string) ($bq_history_start_month ?? '');
$bqEndMonthVal = (string) ($bq_history_end_month ?? '');
$bqStartYearInit = preg_match('/^(\d{4})-(\d{2})$/', $bqStartMonthVal, $sm) ? (int) $sm[1] : 0;
$bqStartMonInit = isset($sm[2]) ? (int) $sm[2] : 0;
$bqEndYearInit = preg_match('/^(\d{4})-(\d{2})$/', $bqEndMonthVal, $em) ? (int) $em[1] : 0;
$bqEndMonInit = isset($em[2]) ? (int) $em[2] : 0;

$bqMonthOptions = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$bqShortPeriodLabel = static function (string $label): string {
    $map = [
        'Januari' => 'Jan', 'Februari' => 'Feb', 'Maret' => 'Mar', 'April' => 'Apr',
        'Mei' => 'Mei', 'Juni' => 'Jun', 'Juli' => 'Jul', 'Agustus' => 'Agu',
        'September' => 'Sep', 'Oktober' => 'Okt', 'November' => 'Nov', 'Desember' => 'Des',
    ];
    $short = strtr($label, $map);

    return str_replace(' - ', ' – ', $short);
};
$bqFullPeriodLabelDisplay = str_replace(' - ', ' – ', (string) ($bq_history_period_label ?? ''));
$bqShortPeriodLabelDisplay = $bqShortPeriodLabel((string) ($bq_history_period_label ?? ''));
$bqMaxSelectableYear = max((int) date('Y') + 1, $bqStartYearInit, $bqEndYearInit, 2027);
$bqMinSelectableYear = min(2014, $bqStartYearInit > 0 ? $bqStartYearInit : 2014, $bqEndYearInit > 0 ? $bqEndYearInit : 2014);
$bqYearOptions = range($bqMaxSelectableYear, $bqMinSelectableYear);

$bqFirstRow = $bq_history_total > 0
    ? (($bq_history_page - 1) * $bq_history_per_page) + 1
    : 0;
$bqCurrentYear = (int) date('Y');
$bqCurrentMonth = (int) date('n');
$bqThisMonthYm = sprintf('%04d-%02d', $bqCurrentYear, $bqCurrentMonth);
$bqThreeMonthsAgo = (new \DateTimeImmutable($bqThisMonthYm.'-01'))->modify('-2 months')->format('Y-m');
$bqSixMonthsAgo = (new \DateTimeImmutable($bqThisMonthYm.'-01'))->modify('-5 months')->format('Y-m');
?>

<div class="card border-0 shadow-sm mb-4 sales-history-unified-card" id="bqSalesHistoryRoot">
    <!-- Filter Periode Bulan (Selalu di Atas) -->
    <section class="sales-history-panel sales-history-month-bar">
        <form method="GET" action="/forecast-sales" class="bq-month-filter-form" id="salesHistoryFilterForm" novalidate>
            <input type="hidden" name="section" value="history">
            <input type="hidden" name="year" value="<?= (int) $year ?>">
            <input type="hidden" id="bigquerySalesHistorySort" name="bq_sort" value="<?= htmlspecialchars((string) ($bq_history_sort ?? 'default'), ENT_QUOTES, 'UTF-8') ?>">

            <div class="bq-month-filter-group">
                <label class="bq-month-filter-label">Bulan Mulai</label>
                <div class="bq-month-select-pair">
                    <div class="bq-grid-picker" data-bq-picker="month" data-bq-target="bqStartMonthSelect">
                        <input type="hidden" id="bqStartMonthSelect" value="<?= $bqStartMonInit > 0 ? sprintf('%02d', $bqStartMonInit) : '' ?>">
                        <button type="button" class="bq-picker-trigger bq-picker-trigger--month" data-bq-picker-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="Pilih bulan mulai">
                            <span data-bq-picker-label><?= $bqStartMonInit > 0 ? htmlspecialchars($bqMonthOptions[$bqStartMonInit], ENT_QUOTES, 'UTF-8') : 'Bulan' ?></span>
                            <i class="fas fa-chevron-down bq-picker-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="bq-picker-popover" data-bq-picker-popover role="dialog" aria-label="Pilih bulan mulai" hidden></div>
                    </div>

                    <div class="bq-grid-picker" data-bq-picker="year" data-bq-target="bqStartYearSelect">
                        <input type="hidden" id="bqStartYearSelect" value="<?= $bqStartYearInit > 0 ? (int) $bqStartYearInit : '' ?>">
                        <button type="button" class="bq-picker-trigger bq-picker-trigger--year" data-bq-picker-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="Pilih tahun mulai">
                            <span data-bq-picker-label><?= $bqStartYearInit > 0 ? (int) $bqStartYearInit : 'Tahun' ?></span>
                            <i class="fas fa-chevron-down bq-picker-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="bq-picker-popover" data-bq-picker-popover role="dialog" aria-label="Pilih tahun mulai" hidden></div>
                    </div>
                </div>
            </div>

            <div class="bq-month-filter-sep" aria-hidden="true">
                <i class="fas fa-arrow-right"></i>
            </div>

            <div class="bq-month-filter-group">
                <label class="bq-month-filter-label">Bulan Sampai</label>
                <div class="bq-month-select-pair">
                    <div class="bq-grid-picker" data-bq-picker="month" data-bq-target="bqEndMonthSelect">
                        <input type="hidden" id="bqEndMonthSelect" value="<?= $bqEndMonInit > 0 ? sprintf('%02d', $bqEndMonInit) : '' ?>">
                        <button type="button" class="bq-picker-trigger bq-picker-trigger--month" data-bq-picker-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="Pilih bulan sampai">
                            <span data-bq-picker-label><?= $bqEndMonInit > 0 ? htmlspecialchars($bqMonthOptions[$bqEndMonInit], ENT_QUOTES, 'UTF-8') : 'Bulan' ?></span>
                            <i class="fas fa-chevron-down bq-picker-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="bq-picker-popover" data-bq-picker-popover role="dialog" aria-label="Pilih bulan sampai" hidden></div>
                    </div>

                    <div class="bq-grid-picker" data-bq-picker="year" data-bq-target="bqEndYearSelect">
                        <input type="hidden" id="bqEndYearSelect" value="<?= $bqEndYearInit > 0 ? (int) $bqEndYearInit : '' ?>">
                        <button type="button" class="bq-picker-trigger bq-picker-trigger--year" data-bq-picker-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="Pilih tahun sampai">
                            <span data-bq-picker-label><?= $bqEndYearInit > 0 ? (int) $bqEndYearInit : 'Tahun' ?></span>
                            <i class="fas fa-chevron-down bq-picker-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="bq-picker-popover" data-bq-picker-popover role="dialog" aria-label="Pilih tahun sampai" hidden></div>
                    </div>
                </div>
            </div>

            <div class="bq-month-filter-actions">
                <button type="submit" id="bqApplyMonthBtn" class="btn btn-primary btn-sm bq-apply-btn">
                    <i class="fas fa-search me-1" aria-hidden="true"></i>
                    <span>Tampilkan Data</span>
                </button>
                <button type="button" id="bigquerySalesResetBtn" class="sales-history-reset-btn" title="Kosongkan periode">
                    <i class="fas fa-rotate-left" aria-hidden="true"></i> Reset
                </button>
            </div>
        </form>

        <div id="bqMonthValidationAlert" class="alert alert-warning small mt-3 mb-0 py-2 px-3" role="alert" hidden></div>
    </section>

    <!-- State Awal: Belum Memilih Periode Bulan -->
    <section class="bq-select-period-state" id="bqSelectPeriodState" <?= $bqPeriodSelected ? 'hidden' : '' ?>>
        <div class="bq-select-period-icon" aria-hidden="true">
            <i class="fa-regular fa-calendar-days"></i>
        </div>
        <h6 class="bq-select-period-title">Pilih periode bulan untuk melihat data</h6>
        <div class="bq-quick-range-wrap" aria-label="Pintasan periode cepat">
            <span class="bq-quick-range-label">Pintasan cepat:</span>
            <button type="button" class="bq-quick-range-chip"
                data-bq-quick-start="<?= htmlspecialchars($bqThisMonthYm, ENT_QUOTES, 'UTF-8') ?>"
                data-bq-quick-end="<?= htmlspecialchars($bqThisMonthYm, ENT_QUOTES, 'UTF-8') ?>">
                Bulan ini
            </button>
            <button type="button" class="bq-quick-range-chip"
                data-bq-quick-start="<?= htmlspecialchars($bqThreeMonthsAgo, ENT_QUOTES, 'UTF-8') ?>"
                data-bq-quick-end="<?= htmlspecialchars($bqThisMonthYm, ENT_QUOTES, 'UTF-8') ?>">
                3 bulan terakhir
            </button>
            <button type="button" class="bq-quick-range-chip"
                data-bq-quick-start="<?= htmlspecialchars($bqSixMonthsAgo, ENT_QUOTES, 'UTF-8') ?>"
                data-bq-quick-end="<?= htmlspecialchars($bqThisMonthYm, ENT_QUOTES, 'UTF-8') ?>">
                6 bulan terakhir
            </button>
            <button type="button" class="bq-quick-range-chip"
                data-bq-quick-start="<?= $bqCurrentYear ?>-01"
                data-bq-quick-end="<?= $bqCurrentYear ?>-12">
                Tahun <?= $bqCurrentYear ?>
            </button>
        </div>
    </section>

    <!-- Konten Data (Muncul Setelah Periode Dipilih) -->
    <div id="bqHistoryContentWrap" <?= $bqPeriodSelected ? '' : 'hidden' ?>>
        <div class="sales-history-kpi-grid">
            <div class="sales-history-kpi-card is-blue">
                <div class="bq-kpi-head">
                    <span class="bq-kpi-title">Total penjualan aktual</span>
                    <span class="bq-kpi-period-pill" id="bqKpiTotalPeriod"><?= htmlspecialchars($bqShortPeriodLabelDisplay, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="sales-history-kpi-value" id="bqKpiTotalValue">
                    <?php if (! empty($bq_history_statistics_available) && ! empty($bq_history_has_data)): ?>
                        <strong><?= number_format((float) ($history_summary['total_sales_tons'] ?? 0), 2, ',', '.') ?></strong>
                        <span>Ton</span>
                    <?php else: ?>
                        <span class="text-muted">Tidak ada data</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="sales-history-kpi-card is-amber">
                <div class="bq-kpi-head">
                    <span class="bq-kpi-title">Jumlah transaksi</span>
                    <span class="bq-kpi-period-pill" id="bqKpiTxPeriod"><?= htmlspecialchars($bqShortPeriodLabelDisplay, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="sales-history-kpi-value" id="bqKpiTxValue">
                    <?php if (! empty($bq_history_statistics_available) && ! empty($bq_history_has_data)): ?>
                        <strong><?= number_format((int) ($history_summary['transaction_count'] ?? 0), 0, ',', '.') ?></strong>
                        <span>transaksi</span>
                    <?php else: ?>
                        <span class="text-muted">Tidak ada data</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="bqHistoryErrorAlert" class="alert alert-warning small mb-0" role="status"
            <?= ($bq_history_error ?? null) !== null ? '' : 'hidden' ?>>
            <?= htmlspecialchars((string) ($bq_history_error ?? ''), ENT_QUOTES, 'UTF-8') ?>
        </div>

        <section class="sales-history-panel bq-chart-panel">
            <div class="sales-history-panel-head">
                <h6 class="sales-history-panel-title mb-0">Tren penjualan bulanan</h6>
                <span class="sales-history-unit-pill bq-unit-pill">Satuan: Ton</span>
            </div>
            <div class="sales-history-chart-box">
                <div id="monthlySalesHistoryChartRegion" class="h-100 position-relative">
                    <div id="monthlySalesHistoryChartStatus"
                        class="bq-chart-empty-status text-muted small text-center px-3"
                        role="status"
                        <?= ($bqPeriodSelected && ! empty($bq_history_statistics_available) && ! empty($bq_history_has_data)) ? 'hidden' : '' ?>>
                        Tidak ada data grafik pada periode bulan yang dipilih.
                    </div>
                    <canvas id="monthlySalesHistoryChart"
                        <?= ($bqPeriodSelected && ! empty($bq_history_statistics_available) && ! empty($bq_history_has_data)) ? '' : 'hidden' ?>></canvas>
                </div>
            </div>
            <div class="sales-history-chart-caption bq-chart-footer" id="monthlySalesHistoryCaption" hidden></div>
        </section>

        <section class="sales-history-panel sales-history-table-panel" id="bigquerySalesHistory">
            <div class="bq-table-toolbar">
                <div>
                    <h6 class="sales-history-panel-title mb-0">Daftar transaksi penjualan</h6>
                    <div class="bq-table-period-sub" id="bqTablePeriodSub">
                        Periode: <?= htmlspecialchars($bqFullPeriodLabelDisplay, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                </div>
                <div class="bq-table-search-wrap">
                    <i class="fas fa-search bq-table-search-icon" aria-hidden="true"></i>
                    <input type="search" id="bigquerySalesSearch" name="bq_search"
                        class="form-control form-control-sm bq-table-search-input"
                        value="<?= htmlspecialchars((string) ($bq_history_search ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        maxlength="100"
                        placeholder="Cari nomor material atau nama produk">
                </div>
            </div>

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
                        <?php if (($bq_history_error ?? null) !== null): ?>
                        <tr>
                            <td colspan="8" class="text-center text-warning py-4" role="status"><?= htmlspecialchars((string) $bq_history_error, ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                        <?php elseif (empty($bq_history_rows)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Tidak ada data penjualan BigQuery pada periode bulan yang dipilih.</td>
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
                <?= ((int) ($bq_history_total ?? 0)) === 0 ? 'hidden' : '' ?>>
                <div class="finish-product-page-size">
                    <label for="bigquerySalesHistoryPageSize">Tampilkan</label>
                    <select id="bigquerySalesHistoryPageSize" aria-label="Jumlah baris riwayat per halaman">
                        <?php foreach ([50, 100, 150, 500, 1000] as $historyPageSize): ?>
                        <option value="<?= $historyPageSize ?>" <?= (int) ($bq_history_per_page ?? 50) === $historyPageSize ? 'selected' : '' ?>><?= $historyPageSize ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span>data</span>
                </div>
                <span class="finish-product-page-status" id="bigquerySalesHistoryPageStatus" aria-live="polite">
                    <?php $bqVisibleStart = ((int) ($bq_history_total ?? 0)) > 0 ? (($bq_history_page - 1) * $bq_history_per_page) + 1 : 0; ?>
                    Menampilkan <?= number_format($bqVisibleStart, 0, ',', '.') ?>–<?= number_format(min($bq_history_page * $bq_history_per_page, (int) $bq_history_total), 0, ',', '.') ?> dari <?= number_format((int) $bq_history_total, 0, ',', '.') ?> baris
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
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const updateStickyTableOffset = () => {
        const topNav = document.querySelector('#page-content-wrapper > nav.navbar');
        const pageHeader = document.querySelector('.sales-forecast-page-sticky');
        const navH = topNav ? Math.round(topNav.getBoundingClientRect().height) : 92;
        const headerH = pageHeader ? Math.round(pageHeader.getBoundingClientRect().height) : 148;
        const tableTop = Math.max(navH, navH + headerH - 1);
        document.documentElement.style.setProperty('--sales-history-table-top', `${tableTop}px`);
    };
    updateStickyTableOffset();
    window.addEventListener('resize', updateStickyTableOffset);
    const stickyPageHeaderEl = document.querySelector('.sales-forecast-page-sticky');
    if (stickyPageHeaderEl && typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(updateStickyTableOffset).observe(stickyPageHeaderEl);
    }

    const form = document.getElementById('salesHistoryFilterForm');
    const startMonthSel = document.getElementById('bqStartMonthSelect');
    const startYearSel = document.getElementById('bqStartYearSelect');
    const endMonthSel = document.getElementById('bqEndMonthSelect');
    const endYearSel = document.getElementById('bqEndYearSelect');
    const applyBtn = document.getElementById('bqApplyMonthBtn');
    const resetBtn = document.getElementById('bigquerySalesResetBtn');
    const validationAlert = document.getElementById('bqMonthValidationAlert');
    const selectPeriodState = document.getElementById('bqSelectPeriodState');
    const contentWrap = document.getElementById('bqHistoryContentWrap');
    const errorAlert = document.getElementById('bqHistoryErrorAlert');

    const kpiTotalPeriodEl = document.getElementById('bqKpiTotalPeriod');
    const kpiTotalValueEl = document.getElementById('bqKpiTotalValue');
    const kpiTxPeriodEl = document.getElementById('bqKpiTxPeriod');
    const kpiTxValueEl = document.getElementById('bqKpiTxValue');
    const tablePeriodSubEl = document.getElementById('bqTablePeriodSub');

    const chartCanvas = document.getElementById('monthlySalesHistoryChart');
    const chartStatusEl = document.getElementById('monthlySalesHistoryChartStatus');
    const chartCaptionEl = document.getElementById('monthlySalesHistoryCaption');

    const body = document.getElementById('bigquerySalesHistoryTableBody');
    const previous = document.getElementById('bigquerySalesHistoryPrevious');
    const next = document.getElementById('bigquerySalesHistoryNext');
    const status = document.getElementById('bigquerySalesHistoryPageStatus');
    const pageNumber = document.getElementById('bigquerySalesHistoryPageNumber');
    const pagination = document.getElementById('bigquerySalesHistoryPagination');
    const pageSizeSelect = document.getElementById('bigquerySalesHistoryPageSize');
    const searchInput = document.getElementById('bigquerySalesSearch');
    const sortInput = document.getElementById('bigquerySalesHistorySort');
    const sortTriggers = Array.from(document.querySelectorAll('#bigquerySalesHistoryTable [data-bq-history-sort]'));

    const syncStartInput = document.getElementById('syncBigQueryStartMonth');
    const syncEndInput = document.getElementById('syncBigQueryEndMonth');
    const syncForm = document.getElementById('syncBigQueryHistoryForm');
    const syncBtn = document.getElementById('syncBigQueryHistoryBtn');

    if (!form || !startMonthSel || !startYearSel || !endMonthSel || !endYearSel) return;

    let currentPage = <?= (int) ($bq_history_page ?? 1) ?>;
    let lastPage = <?= (int) ($bq_history_last_page ?? 1) ?>;
    let total = <?= (int) ($bq_history_total ?? 0) ?>;
    let perPage = <?= (int) ($bq_history_per_page ?? 50) ?>;
    let periodSelected = <?= $bqPeriodSelected ? 'true' : 'false' ?>;
    let activeStartYm = <?= json_encode($bqStartMonthVal) ?>;
    let activeEndYm = <?= json_encode($bqEndMonthVal) ?>;
    let searchTimer = null;
    let activeRequest = null;
    let activeHistorySortMenu = null;

    // --- Chart.js Lazy Instance ---
    let historyChartInstance = null;
    let currentHistoryLabels = @json($bq_history_month_labels ?? []);
    let currentHistoryValues = @json($bq_history_month_totals ?? []);
    let maxHistoryValue = 0;
    let peakIndex = -1;
    let activeBarIndex = -1;

    const historyShortMonthMap = {
        Januari: 'Jan', Februari: 'Feb', Maret: 'Mar', April: 'Apr',
        Mei: 'Mei', Juni: 'Jun', Juli: 'Jul', Agustus: 'Agu',
        September: 'Sep', Oktober: 'Okt', November: 'Nov', Desember: 'Des'
    };

    const formatShortPeriodRange = (fullLabel) => {
        let out = String(fullLabel || '');
        Object.keys(historyShortMonthMap).forEach((fullM) => {
            out = out.split(fullM).join(historyShortMonthMap[fullM]);
        });
        return out.replace(/\s*-\s*/g, ' – ');
    };

    const formatFullPeriodRange = (fullLabel) => String(fullLabel || '').replace(/\s*-\s*/g, ' – ');

    const formatTon = (val) => Number(val || 0).toLocaleString('id-ID', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    const formatAxisTick = (label) => {
        const parts = String(label || '').trim().split(/\s+/);
        if (parts.length === 2 && /^\d{4}$/.test(parts[1])) {
            const shortM = historyShortMonthMap[parts[0]] || parts[0].slice(0, 3);
            return `${shortM} ${parts[1].slice(-2)}`;
        }
        return String(label || '');
    };

    const updateHistoryCaption = (idx) => {
        if (!chartCaptionEl) return;
        if (idx < 0 || idx >= currentHistoryLabels.length) {
            chartCaptionEl.hidden = true;
            return;
        }
        const sum = currentHistoryValues.reduce((acc, v) => acc + (Number(v) || 0), 0);
        const avg = currentHistoryValues.length > 0 ? (sum / currentHistoryValues.length) : 0;

        chartCaptionEl.textContent = '';

        const rightWrap = document.createElement('div');
        rightWrap.className = 'bq-chart-footer-right';
        const avgStrong = document.createElement('strong');
        avgStrong.textContent = `${formatTon(avg)} Ton`;
        rightWrap.append(
            document.createTextNode('Rata-rata '),
            avgStrong,
            document.createTextNode(' / bulan')
        );

        chartCaptionEl.append(rightWrap);
        chartCaptionEl.hidden = false;
    };

    const activeBarHighlightPlugin = {
        id: 'bqActiveBarHighlight',
        afterDatasetsDraw(chart) {
            const meta = chart.getDatasetMeta(0);
            if (!meta || !meta.data || activeBarIndex < 0 || activeBarIndex >= meta.data.length) return;
            const bar = meta.data[activeBarIndex];
            const val = Number(currentHistoryValues[activeBarIndex] || 0);
            if (!bar || val <= 0) return;
            const { ctx } = chart;
            ctx.save();
            ctx.font = '700 11.5px "Plus Jakarta Sans", system-ui, sans-serif';
            ctx.fillStyle = '#1e3a8a';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            ctx.fillText(formatTon(val), bar.x, Math.max(14, bar.y - 6));
            ctx.restore();
        }
    };

    const renderOrUpdateChart = (labels, values, statsAvailable, hasData) => {
        if (!chartCanvas) return;
        const valid = (
            typeof Chart !== 'undefined' &&
            statsAvailable &&
            hasData &&
            Array.isArray(labels) &&
            Array.isArray(values) &&
            labels.length > 0 &&
            labels.length === values.length
        );

        if (!valid) {
            if (chartStatusEl) {
                chartStatusEl.textContent = 'Tidak ada data grafik pada periode bulan yang dipilih.';
                chartStatusEl.hidden = false;
            }
            chartCanvas.hidden = true;
            if (chartCaptionEl) chartCaptionEl.hidden = true;
            return;
        }

        if (chartStatusEl) chartStatusEl.hidden = true;
        chartCanvas.hidden = false;

        currentHistoryLabels = labels.map(String);
        currentHistoryValues = values.map((v) => Number(v) || 0);
        maxHistoryValue = Math.max(...currentHistoryValues, 0);
        peakIndex = currentHistoryValues.indexOf(maxHistoryValue);
        activeBarIndex = peakIndex;

        if (!historyChartInstance) {
            const ctx = chartCanvas.getContext('2d');
            const makeBarGradient = (isHighlight) => {
                const grad = ctx.createLinearGradient(0, 0, 0, 260);
                if (isHighlight) {
                    grad.addColorStop(0, '#2563eb');
                    grad.addColorStop(1, '#17389e');
                } else {
                    grad.addColorStop(0, '#7cb8ff');
                    grad.addColorStop(1, '#5b9bff');
                }
                return grad;
            };
            historyChartInstance = new Chart(chartCanvas, {
                type: 'bar',
                plugins: [activeBarHighlightPlugin],
                data: {
                    labels: currentHistoryLabels,
                    datasets: [{
                        label: 'Penjualan Aktual (Ton)',
                        data: currentHistoryValues,
                        backgroundColor: (context) => makeBarGradient(context.dataIndex === activeBarIndex),
                        hoverBackgroundColor: (context) => makeBarGradient(true),
                        borderRadius: { topLeft: 10, topRight: 10, bottomLeft: 0, bottomRight: 0 },
                        borderSkipped: 'bottom',
                        maxBarThickness: 54,
                        categoryPercentage: 0.62,
                        barPercentage: 0.72,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: {
                        padding: { top: 18, right: 6, left: 4, bottom: 0 }
                    },
                    onClick: (_event, elements) => {
                        if (elements && elements.length > 0) {
                            activeBarIndex = elements[0].index;
                            historyChartInstance.update();
                            updateHistoryCaption(activeBarIndex);
                        }
                    },
                    onHover: (event, elements) => {
                        if (event && event.native && event.native.target) {
                            event.native.target.style.cursor = elements.length ? 'pointer' : 'default';
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            padding: 10,
                            cornerRadius: 10,
                            callbacks: {
                                label: (context) => ` ${formatTon(context.parsed.y)} Ton`
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { color: '#e2e8f0' },
                            ticks: {
                                maxRotation: 0,
                                autoSkip: true,
                                maxTicksLimit: 14,
                                padding: 8,
                                color: (ctxTick) => (ctxTick.index === activeBarIndex ? '#1d4ed8' : '#64748b'),
                                font: (ctxTick) => ({
                                    size: 12,
                                    weight: ctxTick.index === activeBarIndex ? '700' : '500',
                                    family: '"Plus Jakarta Sans", system-ui, sans-serif'
                                }),
                                callback: function (val) {
                                    const raw = this.getLabelForValue ? this.getLabelForValue(val) : currentHistoryLabels[val];
                                    return formatAxisTick(raw);
                                }
                            }
                        },
                        y: {
                            beginAtZero: true,
                            grace: '12%',
                            border: { display: false },
                            grid: { color: '#f1f5f9' },
                            ticks: {
                                color: '#94a3b8',
                                padding: 8,
                                font: { size: 11.5, family: '"Plus Jakarta Sans", system-ui, sans-serif' },
                                callback: (v) => Number(v).toLocaleString('id-ID')
                            }
                        }
                    }
                }
            });
        } else {
            historyChartInstance.data.labels = currentHistoryLabels;
            historyChartInstance.data.datasets[0].data = currentHistoryValues;
            historyChartInstance.update();
            historyChartInstance.resize();
        }
        updateHistoryCaption(activeBarIndex);
    };

    // Initialize SSR chart if page loaded with selected months
    if (periodSelected && <?= (! empty($bq_history_statistics_available) && ! empty($bq_history_has_data)) ? 'true' : 'false' ?>) {
        renderOrUpdateChart(currentHistoryLabels, currentHistoryValues, true, true);
    }

    // --- Helpers ---
    const showValidation = (msg) => {
        if (!validationAlert) return;
        if (!msg) {
            validationAlert.hidden = true;
            validationAlert.textContent = '';
            return;
        }
        validationAlert.textContent = msg;
        validationAlert.hidden = false;
    };

    const syncHeaderHiddenMonths = () => {
        if (syncStartInput) syncStartInput.value = activeStartYm;
        if (syncEndInput) syncEndInput.value = activeEndYm;
    };
    syncHeaderHiddenMonths();

    const getSelectedMonthRange = () => {
        const sm = startMonthSel.value;
        const sy = startYearSel.value;
        const em = endMonthSel.value;
        const ey = endYearSel.value;

        const hasStart = sm !== '' && sy !== '';
        const hasEnd = em !== '' && ey !== '';

        if (!hasStart && !hasEnd) {
            return { error: 'Silakan pilih Bulan & Tahun Mulai terlebih dahulu.' };
        }
        if ((sm !== '' && sy === '') || (sm === '' && sy !== '')) {
            return { error: 'Lengkapi pilihan Bulan dan Tahun Mulai.' };
        }
        if ((em !== '' && ey === '') || (em === '' && ey !== '')) {
            return { error: 'Lengkapi pilihan Bulan dan Tahun Sampai.' };
        }

        const startYm = hasStart ? `${sy}-${sm}` : `${ey}-${em}`;
        const endYm = hasEnd ? `${ey}-${em}` : `${sy}-${sm}`;

        if (startYm > endYm) {
            return { error: 'Bulan Mulai tidak boleh lebih akhir daripada Bulan Sampai.' };
        }
        return { startYm, endYm, error: null };
    };

    // --- Custom 3x4 Grid Popovers untuk Bulan & Tahun ---
    const pickerMinYear = <?= (int) $bqMinSelectableYear ?>;
    const pickerMaxYear = <?= (int) $bqMaxSelectableYear ?>;
    const pickerCurrentYear = <?= (int) $bqCurrentYear ?>;
    const pickerCurrentMonth = <?= (int) $bqCurrentMonth ?>;
    const pickerMonthFull = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    const pickerMonthShort = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
    ];
    const pickerEls = Array.from(document.querySelectorAll('[data-bq-picker]'));
    let activePickerEl = null;

    const syncAllPickerDisplays = () => {
        pickerEls.forEach((el) => {
            const type = el.getAttribute('data-bq-picker');
            const targetId = el.getAttribute('data-bq-target');
            const input = targetId ? document.getElementById(targetId) : null;
            const labelEl = el.querySelector('[data-bq-picker-label]');
            const triggerEl = el.querySelector('[data-bq-picker-trigger]');
            if (!input || !labelEl || !triggerEl) return;

            const val = String(input.value || '').trim();
            if (type === 'month') {
                const idx = parseInt(val, 10) - 1;
                const hasVal = idx >= 0 && idx < 12;
                labelEl.textContent = hasVal ? pickerMonthFull[idx] : 'Bulan';
                triggerEl.classList.toggle('has-value', hasVal);
            } else {
                const hasVal = /^\d{4}$/.test(val);
                labelEl.textContent = hasVal ? val : 'Tahun';
                triggerEl.classList.toggle('has-value', hasVal);
            }
        });
    };

    const closeAllPickers = () => {
        pickerEls.forEach((el) => {
            el.classList.remove('is-open');
            const trigger = el.querySelector('[data-bq-picker-trigger]');
            const popover = el.querySelector('[data-bq-picker-popover]');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
            if (popover) popover.hidden = true;
        });
        activePickerEl = null;
    };

    const renderMonthPopover = (pickerEl) => {
        const targetId = pickerEl.getAttribute('data-bq-target');
        const input = targetId ? document.getElementById(targetId) : null;
        const popover = pickerEl.querySelector('[data-bq-picker-popover]');
        if (!input || !popover) return;

        const selectedVal = String(input.value || '');
        popover.replaceChildren();

        const header = document.createElement('div');
        header.className = 'bq-picker-head is-month-only';
        const title = document.createElement('span');
        title.className = 'bq-picker-range-title';
        title.textContent = 'Pilih Bulan';
        header.appendChild(title);
        popover.appendChild(header);

        const grid = document.createElement('div');
        grid.className = 'bq-picker-grid';
        for (let m = 1; m <= 12; m++) {
            const code = String(m).padStart(2, '0');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'bq-picker-tile';
            btn.textContent = pickerMonthShort[m - 1];
            btn.title = pickerMonthFull[m - 1];
            if (selectedVal === code) btn.classList.add('is-selected');
            else if (m === pickerCurrentMonth) btn.classList.add('is-current');
            btn.addEventListener('click', () => {
                input.value = code;
                mirrorStartToEmptyEnd();
                syncAllPickerDisplays();
                closeAllPickers();
            });
            grid.appendChild(btn);
        }
        popover.appendChild(grid);
    };

    const renderYearPopover = (pickerEl, pageIndex) => {
        const targetId = pickerEl.getAttribute('data-bq-target');
        const input = targetId ? document.getElementById(targetId) : null;
        const popover = pickerEl.querySelector('[data-bq-picker-popover]');
        if (!input || !popover) return;

        const totalPages = Math.max(1, Math.ceil((pickerMaxYear - pickerMinYear + 1) / 12));
        const safePage = Math.max(0, Math.min(pageIndex, totalPages - 1));
        const pageStart = pickerMinYear + (safePage * 12);
        const pageEnd = pageStart + 11;
        const selectableEnd = Math.min(pageEnd, pickerMaxYear);
        const selectedVal = parseInt(String(input.value || ''), 10) || 0;

        popover.replaceChildren();

        const header = document.createElement('div');
        header.className = 'bq-picker-head';

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'bq-picker-nav';
        prevBtn.setAttribute('aria-label', 'Rentang tahun sebelumnya');
        prevBtn.disabled = safePage <= 0;
        prevBtn.innerHTML = '<i class="fas fa-chevron-left" aria-hidden="true"></i>';
        prevBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            renderYearPopover(pickerEl, safePage - 1);
        });

        const title = document.createElement('span');
        title.className = 'bq-picker-range-title';
        title.textContent = pageStart === selectableEnd ? String(pageStart) : `${pageStart} – ${selectableEnd}`;

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'bq-picker-nav';
        nextBtn.setAttribute('aria-label', 'Rentang tahun berikutnya');
        nextBtn.disabled = safePage >= totalPages - 1;
        nextBtn.innerHTML = '<i class="fas fa-chevron-right" aria-hidden="true"></i>';
        nextBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            renderYearPopover(pickerEl, safePage + 1);
        });

        header.append(prevBtn, title, nextBtn);
        popover.appendChild(header);

        const grid = document.createElement('div');
        grid.className = 'bq-picker-grid';
        for (let y = pageStart; y <= pageEnd; y++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'bq-picker-tile';
            btn.textContent = String(y);
            if (y > pickerMaxYear) {
                btn.disabled = true;
                btn.classList.add('is-disabled');
            } else {
                if (selectedVal === y) btn.classList.add('is-selected');
                else if (y === pickerCurrentYear) btn.classList.add('is-current');
                btn.addEventListener('click', () => {
                    input.value = String(y);
                    mirrorStartToEmptyEnd();
                    syncAllPickerDisplays();
                    closeAllPickers();
                });
            }
            grid.appendChild(btn);
        }
        popover.appendChild(grid);
    };

    const openPicker = (pickerEl) => {
        if (activePickerEl === pickerEl) {
            closeAllPickers();
            return;
        }
        closeAllPickers();

        const type = pickerEl.getAttribute('data-bq-picker');
        const targetId = pickerEl.getAttribute('data-bq-target');
        const input = targetId ? document.getElementById(targetId) : null;
        const trigger = pickerEl.querySelector('[data-bq-picker-trigger]');
        const popover = pickerEl.querySelector('[data-bq-picker-popover]');
        if (!trigger || !popover) return;

        if (type === 'month') {
            renderMonthPopover(pickerEl);
        } else {
            const chosenYr = input ? (parseInt(String(input.value || ''), 10) || 0) : 0;
            const anchorYr = (chosenYr >= pickerMinYear && chosenYr <= pickerMaxYear) ? chosenYr : pickerCurrentYear;
            const initialPage = Math.max(0, Math.floor((anchorYr - pickerMinYear) / 12));
            renderYearPopover(pickerEl, initialPage);
        }

        pickerEl.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
        popover.hidden = false;
        popover.classList.remove('is-align-right');
        const popRect = popover.getBoundingClientRect();
        if (popRect.right > window.innerWidth - 12) {
            popover.classList.add('is-align-right');
        }
        activePickerEl = pickerEl;
    };

    pickerEls.forEach((pickerEl) => {
        const trigger = pickerEl.querySelector('[data-bq-picker-trigger]');
        if (!trigger) return;
        trigger.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            openPicker(pickerEl);
        });
    });

    document.addEventListener('pointerdown', (e) => {
        if (activePickerEl && !activePickerEl.contains(e.target)) {
            closeAllPickers();
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && activePickerEl) {
            closeAllPickers();
        }
    });

    // Convenience: if user fills Start Month + Year while End is still blank, mirror it to End
    const mirrorStartToEmptyEnd = () => {
        if (startMonthSel.value && startYearSel.value && !endMonthSel.value && !endYearSel.value) {
            endMonthSel.value = startMonthSel.value;
            endYearSel.value = startYearSel.value;
        }
    };
    syncAllPickerDisplays();

    const setApplyLoading = (loading) => {
        if (!applyBtn) return;
        applyBtn.disabled = loading;
        const label = applyBtn.querySelector('span');
        const icon = applyBtn.querySelector('i');
        if (label) label.textContent = loading ? 'Memuat data...' : 'Tampilkan Data';
        if (icon) icon.className = loading ? 'fas fa-spinner fa-spin me-1' : 'fas fa-search me-1';
    };

    const showTableMessage = (message) => {
        if (!body) return;
        body.replaceChildren();
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 8;
        cell.className = 'text-center text-muted py-4';
        cell.textContent = message;
        row.appendChild(cell);
        body.appendChild(row);
    };

    const renderRows = (rows) => {
        if (!body) return;
        body.replaceChildren();
        if (!rows.length) {
            showTableMessage('Tidak ada data penjualan BigQuery pada periode bulan yang dipilih.');
            return;
        }
        const columns = ['PRODUCT_NUMBER', 'PRODUCT_NAME', 'DATA_DATE', 'CUSTOMER', 'CUSTOMER_NAME', 'QTY_DELIVERED_KG', 'NET_REVENUE'];
        rows.forEach((item, index) => {
            const row = document.createElement('tr');
            row.dataset.bqHistoryRow = '1';
            const dateText = String(item.DATA_DATE || '');
            const dateParts = dateText.split('-');
            const period = dateParts.length >= 3
                ? `${dateParts[2].slice(0, 2)}/${dateParts[1]}/${dateParts[0]}`
                : (dateParts.length === 2 ? `${dateParts[1]}/${dateParts[0]}` : dateText);
            const values = [
                String((currentPage - 1) * perPage + index + 1),
                String(item[columns[0]] ?? ''),
                String(item[columns[1]] ?? ''),
                period,
                String(item[columns[3]] ?? ''),
                String(item[columns[4]] ?? ''),
                String(item[columns[5]] ?? ''),
                String(item[columns[6]] ?? '')
            ];
            values.forEach((value, cellIndex) => {
                const cell = document.createElement('td');
                cell.textContent = value;
                if (cellIndex === 0) cell.className = 'text-center text-muted';
                if (cellIndex === 1 || cellIndex === 4) cell.className = 'font-monospace text-nowrap';
                if (cellIndex === 3) cell.className = 'text-nowrap';
                if (cellIndex === 6 || cellIndex === 7) cell.className = 'text-end font-monospace text-nowrap';
                row.appendChild(cell);
            });
            body.appendChild(row);
        });
    };

    const updatePagination = () => {
        if (!pagination || !status || !pageNumber || !previous || !next) return;
        const first = total ? (currentPage - 1) * perPage + 1 : 0;
        const last = Math.min(currentPage * perPage, total);
        status.textContent = `Menampilkan ${first.toLocaleString('id-ID')}–${last.toLocaleString('id-ID')} dari ${total.toLocaleString('id-ID')} baris`;
        pageNumber.textContent = `${currentPage} / ${lastPage}`;
        previous.disabled = currentPage <= 1;
        next.disabled = currentPage >= lastPage;
        pagination.hidden = total === 0;
    };

    const updateKpiAndChart = (result) => {
        if (!result || !result.stats_included) return;
        const periodLabel = String(result.period_label || '');
        const shortPeriod = formatShortPeriodRange(periodLabel);
        const fullPeriod = formatFullPeriodRange(periodLabel);
        if (kpiTotalPeriodEl) kpiTotalPeriodEl.textContent = shortPeriod;
        if (kpiTxPeriodEl) kpiTxPeriodEl.textContent = shortPeriod;
        if (tablePeriodSubEl) tablePeriodSubEl.textContent = `Periode: ${fullPeriod}`;

        const statsOk = Boolean(result.statistics_available && result.has_data && result.summary);
        if (kpiTotalValueEl) {
            kpiTotalValueEl.textContent = '';
            if (statsOk) {
                const strong = document.createElement('strong');
                strong.textContent = formatTon(result.summary.total_sales_tons);
                const unit = document.createElement('span');
                unit.textContent = 'Ton';
                kpiTotalValueEl.append(strong, document.createTextNode(' '), unit);
            } else {
                const muted = document.createElement('span');
                muted.className = 'text-muted';
                muted.textContent = 'Tidak ada data';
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
                muted.textContent = 'Tidak ada data';
                kpiTxValueEl.appendChild(muted);
            }
        }

        renderOrUpdateChart(
            Array.isArray(result.month_labels) ? result.month_labels : [],
            Array.isArray(result.month_totals) ? result.month_totals : [],
            Boolean(result.statistics_available),
            Boolean(result.has_data)
        );
    };

    const syncBrowserUrl = (startYm, endYm) => {
        try {
            const nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('section', 'history');
            nextUrl.searchParams.delete('bq_start_date');
            nextUrl.searchParams.delete('bq_end_date');
            if (startYm && endYm) {
                nextUrl.searchParams.set('bq_start_month', startYm);
                nextUrl.searchParams.set('bq_end_month', endYm);
            } else {
                nextUrl.searchParams.delete('bq_start_month');
                nextUrl.searchParams.delete('bq_end_month');
            }
            window.history.replaceState(null, '', `${nextUrl.pathname}${nextUrl.search}`);
        } catch (_) {}
    };

    const loadHistory = async (page, includeStats = false) => {
        if (!activeStartYm || !activeEndYm) return;
        activeRequest?.abort();
        activeRequest = new AbortController();

        const params = new URLSearchParams({
            section: 'history',
            ajax: 'history-data',
            year: '<?= (int) $year ?>',
            bq_search: searchInput ? searchInput.value : '',
            bq_start_month: activeStartYm,
            bq_end_month: activeEndYm,
            bq_sort: sortInput ? sortInput.value : 'default',
            bq_per_page: String(perPage),
            bq_page: String(page),
        });
        if (includeStats) params.set('include_stats', '1');

        if (includeStats) setApplyLoading(true);
        if (contentWrap) contentWrap.classList.add('is-loading');
        if (body) body.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(`/forecast-sales?${params.toString()}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                signal: activeRequest.signal
            });
            if (!response.ok) throw new Error('Data riwayat penjualan tidak dapat dimuat.');
            const result = await response.json();

            periodSelected = true;
            if (selectPeriodState) selectPeriodState.hidden = true;
            if (contentWrap) contentWrap.hidden = false;

            currentPage = Number(result.page) || 1;
            lastPage = Number(result.last_page) || 1;
            total = Number(result.total) || 0;
            perPage = Number(result.per_page) || perPage;
            if (pageSizeSelect) pageSizeSelect.value = String(perPage);

            if (result.error) {
                if (errorAlert) {
                    errorAlert.textContent = result.error;
                    errorAlert.hidden = false;
                }
                showTableMessage(result.error);
            } else {
                if (errorAlert) errorAlert.hidden = true;
                renderRows(Array.isArray(result.rows) ? result.rows : []);
                updateKpiAndChart(result);
            }
            updatePagination();
            syncHeaderHiddenMonths();
            if (includeStats) syncBrowserUrl(activeStartYm, activeEndYm);
        } catch (error) {
            if (error.name !== 'AbortError') {
                if (selectPeriodState) selectPeriodState.hidden = true;
                if (contentWrap) contentWrap.hidden = false;
                showTableMessage(error.message || 'Terjadi kendala saat memuat data.');
            }
        } finally {
            if (includeStats) setApplyLoading(false);
            if (contentWrap) contentWrap.classList.remove('is-loading');
            if (body) body.removeAttribute('aria-busy');
        }
    };

    const applyRangeAndLoad = (startYm, endYm) => {
        showValidation('');
        closeAllPickers();
        const [sy, sm] = startYm.split('-');
        const [ey, em] = endYm.split('-');
        startYearSel.value = sy;
        startMonthSel.value = sm;
        endYearSel.value = ey;
        endMonthSel.value = em;
        syncAllPickerDisplays();
        activeStartYm = startYm;
        activeEndYm = endYm;
        loadHistory(1, true);
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const range = getSelectedMonthRange();
        if (range.error) {
            showValidation(range.error);
            return;
        }
        applyRangeAndLoad(range.startYm, range.endYm);
    });

    // Quick-range chips
    document.querySelectorAll('[data-bq-quick-start]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const s = chip.getAttribute('data-bq-quick-start') || '';
            const e = chip.getAttribute('data-bq-quick-end') || '';
            if (s && e) applyRangeAndLoad(s, e);
        });
    });

    // Reset back to "Pilih periode bulan untuk melihat data" without hitting BigQuery
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            activeRequest?.abort();
            closeAllPickers();
            showValidation('');
            startMonthSel.value = '';
            startYearSel.value = '';
            endMonthSel.value = '';
            endYearSel.value = '';
            syncAllPickerDisplays();
            if (searchInput) searchInput.value = '';
            if (sortInput) sortInput.value = 'default';
            activeStartYm = '';
            activeEndYm = '';
            periodSelected = false;
            total = 0;
            currentPage = 1;
            lastPage = 1;
            if (contentWrap) contentWrap.hidden = true;
            if (selectPeriodState) selectPeriodState.hidden = false;
            if (errorAlert) errorAlert.hidden = true;
            syncHeaderHiddenMonths();
            syncBrowserUrl('', '');
            fetch('/forecast-sales?section=history&ajax=history-reset', {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            }).catch(() => {});
        });
    }

    // Search, pagination, page-size, sort
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            if (!periodSelected) return;
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => loadHistory(1, false), 450);
        });
    }
    if (pageSizeSelect) {
        pageSizeSelect.addEventListener('change', () => {
            perPage = Number(pageSizeSelect.value) || 50;
            if (periodSelected) loadHistory(1, false);
        });
    }
    if (previous) {
        previous.addEventListener('click', () => {
            if (periodSelected && currentPage > 1) loadHistory(currentPage - 1, false);
        });
    }
    if (next) {
        next.addEventListener('click', () => {
            if (periodSelected && currentPage < lastPage) loadHistory(currentPage + 1, false);
        });
    }

    // Sort menus
    const closeHistorySortMenu = () => {
        if (!activeHistorySortMenu) return;
        activeHistorySortMenu.trigger.setAttribute('aria-expanded', 'false');
        activeHistorySortMenu.menu.remove();
        activeHistorySortMenu = null;
    };
    const updateHistorySortIndicators = () => {
        sortTriggers.forEach((trigger) => {
            const header = trigger.closest('th');
            const prefix = `${trigger.dataset.bqHistorySort}-`;
            const isActive = sortInput && sortInput.value.startsWith(prefix);
            const direction = isActive ? sortInput.value.slice(prefix.length) : '';
            if (header) {
                header.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none');
            }
        });
    };
    const openHistorySortMenu = (trigger) => {
        if (activeHistorySortMenu && activeHistorySortMenu.trigger === trigger) {
            closeHistorySortMenu();
            return;
        }
        closeHistorySortMenu();
        const sortField = trigger.dataset.bqHistorySort;
        const sortType = trigger.dataset.sortType;
        const options = sortType === 'number'
            ? [{ label: 'Terkecil', value: `${sortField}-asc` }, { label: 'Terbesar', value: `${sortField}-desc` }]
            : [{ label: 'A – Z', value: `${sortField}-asc` }, { label: 'Z – A', value: `${sortField}-desc` }];
        const menu = document.createElement('div');
        menu.className = 'dropdown-menu show shadow';
        menu.setAttribute('role', 'menu');
        menu.style.cssText = 'position:fixed;z-index:1090;display:block;min-width:170px;';
        options.forEach((opt) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'dropdown-item small';
            item.textContent = opt.label;
            item.addEventListener('click', () => {
                if (sortInput) sortInput.value = opt.value;
                updateHistorySortIndicators();
                closeHistorySortMenu();
                if (periodSelected) loadHistory(1, false);
            });
            menu.appendChild(item);
        });
        const divider = document.createElement('div');
        divider.className = 'dropdown-divider';
        menu.appendChild(divider);
        const resetItem = document.createElement('button');
        resetItem.type = 'button';
        resetItem.className = 'dropdown-item small';
        resetItem.textContent = 'Reset urutan';
        resetItem.addEventListener('click', () => {
            if (sortInput) sortInput.value = 'default';
            updateHistorySortIndicators();
            closeHistorySortMenu();
            if (periodSelected) loadHistory(1, false);
        });
        menu.appendChild(resetItem);
        document.body.appendChild(menu);

        const rect = trigger.getBoundingClientRect();
        const menuRect = menu.getBoundingClientRect();
        menu.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - menuRect.width - 8))}px`;
        menu.style.top = `${Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - menuRect.height - 8))}px`;
        trigger.setAttribute('aria-expanded', 'true');
        activeHistorySortMenu = { trigger, menu };
    };
    sortTriggers.forEach((t) => t.addEventListener('click', () => openHistorySortMenu(t)));
    document.addEventListener('pointerdown', (e) => {
        if (activeHistorySortMenu && !activeHistorySortMenu.menu.contains(e.target) && !activeHistorySortMenu.trigger.contains(e.target)) {
            closeHistorySortMenu();
        }
    });
    window.addEventListener('scroll', closeHistorySortMenu, true);
    window.addEventListener('resize', closeHistorySortMenu);
    updateHistorySortIndicators();

    // BigQuery Sync button spinner
    if (syncForm && syncBtn) {
        syncForm.addEventListener('submit', () => {
            syncHeaderHiddenMonths();
            syncBtn.disabled = true;
            syncBtn.classList.add('is-syncing');
            const labelEl = syncBtn.querySelector('span');
            if (labelEl) labelEl.textContent = 'Menyinkronkan...';
        });
    }
});
</script>
