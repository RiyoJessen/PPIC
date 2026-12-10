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
$summaryPeriod = $selectedForecastMonth !== ''
    ? $selectedForecastMonth
    : (string) (end($available_forecast_months) ?: '');
$summaryMonthIndex = $summaryPeriod !== '' ? (int) substr($summaryPeriod, 5, 2) - 1 : -1;
$summaryMonthLabel = $summaryMonthIndex >= 0 ? ($monthNames[$summaryMonthIndex] ?? '') : '';
$summaryForecast = 0.0;
$summaryRealization = null;
$formatSummaryQuantity = static function (float $quantity): string {
    if (abs($quantity) >= 1000000) return number_format($quantity / 1000000, 2, ',', '.') . ' jt';
    if (abs($quantity) >= 1000) return number_format($quantity / 1000, 2, ',', '.') . ' rb';
    return number_format($quantity, 0, ',', '.');
};
if ($summaryPeriod !== '' && str_starts_with($summaryPeriod, '2026-')) {
    $summaryChartIndex = (int) substr($summaryPeriod, 5, 2) - 5;
    if ($summaryChartIndex >= 0 && $summaryChartIndex < count($comparison_chart_forecast ?? [])) {
        $summaryForecast = (float) $comparison_chart_forecast[$summaryChartIndex];
        if (!empty($comparison_chart_realization_available)) {
            $summaryRealization = (float) ($comparison_chart_realization[$summaryChartIndex] ?? 0);
        }
    }
}
$detailReturnQuery = ['section' => $activeSection, 'year' => (int) $year];
foreach (['product_id', 'source', 'period_start', 'period_end', 'search', 'page', 'per_page'] as $returnKey) {
    if (isset($_GET[$returnKey]) && is_string($_GET[$returnKey])) {
        $detailReturnQuery[$returnKey] = $_GET[$returnKey];
    }
}
$detailReturnTo = '/forecast-sales?'.http_build_query($detailReturnQuery);
@endphp
@include('layouts.header')

<div class="sales-forecast-page-sticky sales-forecast-dashboard-top">
<div class="card border-0 shadow-sm mb-3 sales-forecast-dashboard-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark"><i class="fas fa-chart-line text-primary me-2"></i>Pusat Kebutuhan &amp; Forecast PPIC</h5>
                <p class="text-muted small mb-0">Pantau kebutuhan penjualan, hasil peramalan (forecast), serta perbandingan antara permintaan dan realisasi sebagai dasar perencanaan kebutuhan bahan baku dan persediaan.</p>
            </div>
        </div>
        <nav class="sales-forecast-tabs" aria-label="Navigasi Sales & Forecast">
                <a href="/forecast-sales?section=needs&year=<?= (int)$year ?>"
                    class="btn sales-forecast-tab <?= $activeSection === 'needs' ? 'is-active' : '' ?>"
                    <?= $activeSection === 'needs' ? 'aria-current="page"' : '' ?>>
                    Kebutuhan &amp; Forecast
                </a>
                <a href="/forecast-sales?section=history&year=<?= (int)$year ?>"
                class="btn sales-forecast-tab <?= $activeSection === 'history' ? 'is-active' : '' ?>"
                <?= $activeSection === 'history' ? 'aria-current="page"' : '' ?>>
                    Riwayat Penjualan
             </a>
        </nav>
    </div>
</div>

</div>

<?php if ($activeSection === 'needs'): ?>
    <div class="card mb-4 sales-forecast-actions sales-forecast-dashboard-actions">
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
                    <button type="submit" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-wand-magic-sparkles me-1"></i> Generate Forecast <?= (int)$year ?>
                    </button>
                </form>
                <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportForecast">
                    <i class="fas fa-file-excel me-1"></i> Upload Forecast Excel
                </button>
                <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalBulkForecast">
                    <i class="fas fa-table-cells-large me-1"></i> Edit Forecast
                </button>
                <form action="/forecast-sales/delete-all" method="POST" class="d-inline sales-forecast-delete-action" onsubmit="return confirm('Hapus semua data kebutuhan/penjualan dan forecast? Tindakan ini tidak dapat dibatalkan.')">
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
<div class="modal fade" id="modalBulkForecast" tabindex="-1" aria-labelledby="modalBulkForecastLabel" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-xl-down modal-lg">
        <div class="modal-content">
            <form action="/forecast-sales/update-bulk" method="POST" id="bulkForecastForm">
                <input type="hidden" name="forecast_year" value="<?= (int) $year ?>">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-bold" id="modalBulkForecastLabel">Edit Forecast</h5>
                        <div class="small text-muted">Tahun <?= (int) $year ?> &middot; Perubahan dilakukan melalui unggahan file.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded-3 p-3 mb-3 bg-light">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-8">
                                <label for="bulkForecastFile" class="form-label small fw-semibold">File perubahan Forecast (CSV atau Excel .xlsx)</label>
                                <input type="file" id="bulkForecastFile" class="form-control form-control-sm" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                            </div>
                            <div class="col-6 col-md-2"><button type="button" class="btn btn-outline-primary btn-sm w-100" id="bulkForecastLoadFile"><i class="fas fa-upload me-1"></i>Muat file</button></div>
                            <div class="col-6 col-md-2"><button type="button" class="btn btn-link btn-sm px-0" id="bulkForecastDownloadTemplate"><i class="fas fa-download me-1"></i>Template CSV</button></div>
                        </div>
                        <div class="small text-muted mt-2">CSV: Kode Produk, Nama Produk (opsional), Januari sampai Desember. Kode harus terdaftar. Bulan kosong tidak mengubah Forecast. XLSX dapat memakai format kolom yang sama atau format sheet per bulan yang sudah tersedia.</div>
                        <div id="bulkForecastUploadFeedback" class="small mt-2" aria-live="polite"></div>
                    </div>
                    <div class="mb-3">
                        <label for="bulkForecastMode" class="form-label small fw-semibold">Terapkan nilai file sebagai</label>
                        <select id="bulkForecastMode" name="mode" class="form-select form-select-sm">
                            <option value="replace">Ganti dengan nilai dari file</option>
                            <option value="add">Tambahkan ke nilai saat ini</option>
                            <option value="subtract">Kurangi dari nilai saat ini</option>
                        </select>
                    </div>
                    <div class="alert alert-info py-2 small" id="bulkForecastPreview" aria-live="polite">Unggah file untuk melihat pratinjau perubahan.</div>
                    <div class="table-responsive" id="bulkForecastPreviewWrap" hidden>
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light"><tr><th>Kode Produk</th><th>Nama Produk</th><th>Bulan</th><th class="text-end">Nilai Saat Ini</th><th class="text-end">Nilai File</th><th class="text-end">Hasil</th></tr></thead>
                            <tbody id="bulkForecastPreviewRows"></tbody>
                        </table>
                    </div>
                    <div id="bulkForecastChanges"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="bulkForecastSubmit" disabled><i class="fas fa-check me-1"></i>Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($activeSection === 'needs'): ?>

<div class="card border-0 shadow-sm mb-4 sales-forecast-dashboard-main">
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
        <nav class="d-flex flex-nowrap gap-2 overflow-auto pb-1 sales-forecast-months" aria-label="Pilih bulan forecast">
            <?php
                $allMonthQuery = ['section' => 'needs', 'year' => (int) $year, 'source' => $source_filter];
                if ($selected_product_id !== null) $allMonthQuery['product_id'] = (int) $selected_product_id;
                if ($search !== '') $allMonthQuery['search'] = $search;
            ?>
            <a href="/forecast-sales?<?= htmlspecialchars(http_build_query($allMonthQuery), ENT_QUOTES, 'UTF-8') ?>"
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
    <div class="sales-forecast-kpis border-bottom">
        <div class="sales-forecast-kpi">
            <div class="small text-muted">Jumlah Data</div>
            <div class="fs-4 fw-bold text-dark"><?= number_format((int)$combined_total, 0, ',', '.') ?></div>
        </div>
        <div class="sales-forecast-kpi">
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
        <div class="sales-forecast-kpi">
            <div class="small text-muted">Forecast <?= htmlspecialchars($summaryMonthLabel ?: 'Terpilih') ?> <?= htmlspecialchars($summaryPeriod ? substr($summaryPeriod, 0, 4) : (string) $year) ?></div>
            <div class="fs-4 fw-bold text-dark"><?= htmlspecialchars($formatSummaryQuantity($summaryForecast)) ?></div>
        </div>
        <div class="sales-forecast-kpi">
            <div class="small text-muted">Realisasi <?= htmlspecialchars($summaryMonthLabel ?: 'Terpilih') ?> <?= htmlspecialchars($summaryPeriod ? substr($summaryPeriod, 0, 4) : (string) $year) ?></div>
            <div class="fs-4 fw-bold text-dark"><?= $summaryRealization === null ? '—' : number_format($summaryRealization / 1000, 2, ',', '.') . ' rb' ?></div>
        </div>
    </div>

    <!-- ============ 2. GRAFIK (di atas pencarian) ============ -->
    <div class="sales-forecast-chart-section border-bottom">
        <?php if (empty($comparison_chart_realization_available) && !empty($comparison_chart_realization_status_message)): ?>
            <div class="alert alert-warning py-2 small" role="status">
                <?= htmlspecialchars((string) $comparison_chart_realization_status_message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <div class="row g-0 sales-forecast-charts">
            <div class="col-12 col-xl-6">
                <div class="sales-forecast-chart h-100">
                    <div class="sales-forecast-chart-title"><span>Forecast vs Realisasi per Periode</span><span class="sales-forecast-chart-legend"><i class="forecast"></i>Forecast <i class="realization"></i>Realisasi</span></div>
                    <div class="sales-forecast-chart-canvas"><canvas id="forecastActualBarChart"></canvas></div>
                </div>
            </div>
            <div class="col-12 col-xl-6">
                <div class="sales-forecast-chart h-100">
                    <div class="sales-forecast-chart-title"><span>Tren Forecast &amp; Realisasi</span><span class="sales-forecast-chart-legend"><i class="forecast"></i>Forecast <i class="realization"></i>Realisasi</span></div>
                    <div class="sales-forecast-chart-canvas"><canvas id="forecastActualLineChart"></canvas></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ 3. DAFTAR FORECAST (pencarian + tabel) ============ -->
    <div class="px-3 py-3 border-bottom sales-forecast-list-sticky">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
            <span class="fw-semibold">Daftar Forecast<?= $selectedForecastMonth !== '' ? ' ' . htmlspecialchars($monthNames[(int)substr($selectedForecastMonth, 5, 2) - 1] . ' ' . substr($selectedForecastMonth, 0, 4)) : '' ?></span>
            <span class="small text-muted" id="combinedDataCount"><?= number_format((int)$combined_total, 0, ',', '.') ?> data</span>
        </div>
        <div class="row g-2">
            <div class="col-12">
                <label for="combinedSearch" class="visually-hidden">Cari nomor atau nama material</label>
                <input type="search" id="combinedSearch" name="search" class="form-control form-control-sm rounded-pill" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nomor atau nama material...">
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
        const rows = Array.from(table.querySelectorAll('[data-combined-row]'));
        const originalIndexes = new Map(rows.map((row, index) => [row, index]));
        const noResults = document.getElementById('combinedNoResults');
        const pageStatus = document.getElementById('combinedPageStatus');
        const pageNumber = document.getElementById('combinedPageNumber');
        const dataCount = document.getElementById('combinedDataCount');
        const previousPage = document.getElementById('combinedPreviousPage');
        const nextPage = document.getElementById('combinedNextPage');
        let currentPage = 1;
        let currentSort = null;
        let currentSourceFilter = ['all', 'forecast', 'sales'].includes(table.dataset.initialSourceFilter)
            ? table.dataset.initialSourceFilter
            : 'all';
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
            activeHeaderMenu = { trigger, menu };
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
            const options = sortType === 'number'
                ? [
                    { label: 'Terkecil – Terbesar', direction: 'asc' },
                    { label: 'Terbesar – Terkecil', direction: 'desc' },
                ]
                : [
                    { label: 'A – Z', direction: 'asc' },
                    { label: 'Z – A', direction: 'desc' },
                ];
            openHeaderMenu(trigger, menu => {
                options.forEach(option => {
                    menu.appendChild(createMenuItem(
                        option.label,
                        currentSort && currentSort.key === sortKey && currentSort.direction === option.direction,
                        () => {
                            currentSort = { key: sortKey, type: sortType, direction: option.direction };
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
            const options = [
                { label: 'Semua Data', value: 'all' },
                { label: 'Forecast', value: 'forecast' },
                { label: 'Kebutuhan Sales', value: 'sales' },
            ];
            openHeaderMenu(trigger, menu => {
                options.forEach(option => {
                    menu.appendChild(createMenuItem(option.label, currentSourceFilter === option.value, () => {
                        currentSourceFilter = option.value;
                        closeHeaderMenu();
                        trigger.focus();
                        currentPage = 1;
                        updateCombinedList();
                    }, true));
                });
            });
        }

        document.addEventListener('pointerdown', event => {
            if (activeHeaderMenu && !activeHeaderMenu.menu.contains(event.target) && !activeHeaderMenu.trigger.contains(event.target)) {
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
                window.scrollTo({top: Math.max(0, window.scrollY + scrollAdjustment), behavior: 'auto'});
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
                    const comparison = currentSort.type === 'number'
                        ? Number(leftValue) - Number(rightValue)
                        : leftValue.localeCompare(rightValue, 'id', { sensitivity: 'base' });
                    return comparison === 0
                        ? originalIndexes.get(left) - originalIndexes.get(right)
                        : comparison * direction;
                });
            }
            const matches = orderedRows.filter(row => {
                const matchesSource = currentSourceFilter === 'all' || row.dataset.source === currentSourceFilter;
                const matchesSearch = `${row.dataset.search || ''} ${row.textContent}`.toLowerCase().includes(query);
                return matchesSource && matchesSearch;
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
                if (header) header.setAttribute('aria-sort', isActive ? (currentSort.direction === 'asc' ? 'ascending' : 'descending') : 'none');
            });
            const sourceFilterTrigger = table.querySelector('[data-combined-filter-toggle="source"]');
            if (sourceFilterTrigger) {
                const activeFilterLabel = currentSourceFilter === 'forecast'
                    ? 'Forecast'
                    : currentSourceFilter === 'sales'
                        ? 'Kebutuhan Sales'
                        : 'Semua Data';
                sourceFilterTrigger.setAttribute('aria-label', `Filter Sumber Data: ${activeFilterLabel}`);
                sourceFilterTrigger.title = `Filter Sumber Data: ${activeFilterLabel}`;
            }
            matches.forEach((row, index) => {
                row.querySelector('[data-combined-row-number]').textContent = String(index + 1);
            });
            if (noResults) noResults.hidden = matches.length > 0;
            dataCount.textContent = `${matches.length.toLocaleString('id-ID')} data`;
            pageStatus.textContent = matches.length
                ? `Menampilkan ${(start + 1).toLocaleString('id-ID')}–${Math.min(start + pageSize, matches.length).toLocaleString('id-ID')} dari ${matches.length.toLocaleString('id-ID')} data`
                : 'Tidak ada data yang ditampilkan';
            pageNumber.textContent = `${currentPage} / ${pageCount}`;
            previousPage.disabled = currentPage <= 1 || matches.length === 0;
            nextPage.disabled = currentPage >= pageCount || matches.length === 0;
            pagination.hidden = rows.length === 0;
        }

        searchInput.addEventListener('input', () => { currentPage = 1; updateCombinedList(); });
        pageSizeSelect.addEventListener('change', () => { currentPage = 1; updateCombinedList(); });
        previousPage.addEventListener('click', () => changeCombinedPage(-1));
        nextPage.addEventListener('click', () => changeCombinedPage(1));
        table.querySelectorAll('[data-combined-sort]').forEach(trigger => {
            trigger.addEventListener('click', () => {
                openSortMenu(trigger, trigger.dataset.combinedSort, trigger.dataset.sortType);
            });
        });
        const sourceFilterTrigger = table.querySelector('[data-combined-filter-toggle="source"]');
        if (sourceFilterTrigger) {
            sourceFilterTrigger.addEventListener('click', () => {
                openSourceFilterMenu(sourceFilterTrigger);
            });
        }
        updateCombinedList();
    });
    </script>

    <div class="table-responsive sales-forecast-table-responsive">
        <table class="table table-hover align-middle mb-0 small" id="combinedNeedsTable" data-initial-source-filter="<?= htmlspecialchars($source_filter, ENT_QUOTES, 'UTF-8') ?>">
            <thead class="table-light">
                <tr>
                    <th class="text-center">No.</th>
                    <th>Nomor Produk</th>
                    <th aria-sort="none"><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-combined-sort="productName" data-sort-type="text" aria-haspopup="true" aria-expanded="false">Nama Produk <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-combined-filter-toggle="source" aria-haspopup="true" aria-expanded="false" aria-label="Filter Sumber Data: Semua Data">Sumber Data <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th class="text-end" aria-sort="none"><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-combined-sort="quantity" data-sort-type="number" aria-haspopup="true" aria-expanded="false">Kuantitas (Kg) <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($combined_rows as $rowIndex => $row): ?>
                        <tr data-combined-row data-source="<?= htmlspecialchars($row['source'], ENT_QUOTES, 'UTF-8') ?>" data-product-name="<?= htmlspecialchars((string) $row['product_name'], ENT_QUOTES, 'UTF-8') ?>" data-quantity="<?= htmlspecialchars((string) $row['quantity'], ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars(implode(' ', [(string) $row['display_id'], (string) $row['product_code'], (string) $row['product_name'], (string) ($row['customer_name'] ?? ''), (string) ($row['method'] ?? ''), (string) ($row['notes'] ?? '')]), ENT_QUOTES, 'UTF-8') ?>">
                            <td class="text-center text-muted"><span data-combined-row-number><?= $rowIndex + 1 ?></span></td>
                            <td class="font-monospace"><?= htmlspecialchars($row['product_code']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['product_name']) ?></div>
                                <?php if ($row['source'] === 'sales'): ?>
                                    <div class="small text-muted"><?= htmlspecialchars($row['customer_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?php if ($row['source'] === 'forecast'): ?>Forecast<?php elseif ($row['source'] === 'sales'): ?>Kebutuhan Sales<?php endif; ?></td>
                            <td class="text-end font-monospace fw-bold text-nowrap">
                                <?= number_format((float)$row['quantity'], 0, ',', '.') ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center align-items-center gap-1">
                                    <a href="/forecast-sales/detail?source=<?= urlencode($row['source']) ?>&id=<?= (int)$row['id'] ?>&period=<?= urlencode($row['period']) ?>&amp;return_to=<?= rawurlencode($detailReturnTo) ?>" class="detail-action-button">Detail <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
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
                <tr id="combinedNoResults" hidden><td colspan="6" class="text-center text-muted py-4">Tidak ada data yang sesuai dengan pencarian atau sumber data.</td></tr>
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
            document.documentElement.style.setProperty('--sales-forecast-list-header-top', `${listTop}px`);
            document.documentElement.style.setProperty('--sales-forecast-table-header-top', `${listTop + listHeader.offsetHeight}px`);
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
            <button type="button" id="combinedPreviousPage" aria-label="Halaman sebelumnya"><i class="fas fa-chevron-left"></i></button>
            <span id="combinedPageNumber"></span>
            <button type="button" id="combinedNextPage" aria-label="Halaman berikutnya"><i class="fas fa-chevron-right"></i></button>
        </div>
    </div>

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
    <div class="card-header bg-white py-3">
        <div class="fw-bold"><i class="fas fa-database text-primary me-2"></i>Riwayat Penjualan</div>
        <div class="small text-muted mt-1">Menampilkan data transaksi penjualan berdasarkan periode, produk, dan pelanggan sebagai dasar analisis kebutuhan serta perencanaan persediaan.</div>
    </div>
    <div class="px-3 py-3 bg-light border-bottom sales-history-filter-panel">
        <form method="GET" action="/forecast-sales" class="row g-3 align-items-end sales-history-filter-form" id="salesHistoryFilterForm">
            <input type="hidden" name="section" value="history">
            <input type="hidden" name="year" value="<?= (int)$year ?>">
            <div class="col-12 col-md-6 col-lg-6">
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
            <div class="col-6 col-md-3 col-lg-3">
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
            <div class="col-6 col-md-3 col-lg-3">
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
            <input
                    type="hidden"
                    id="bigquerySalesHistorySort"
                    name="bq_sort"
                    value="<?= htmlspecialchars($bq_history_sort, ENT_QUOTES, 'UTF-8') ?>"
                >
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
            document.documentElement.style.setProperty('--sales-history-table-top', `${filterTop + filterPanel.offsetHeight}px`);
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
        if (!form || !body || !previous || !next || !status || !pageNumber || !pagination || !pageSizeSelect || !searchInput || !startDateInput || !endDateInput || !sortInput) return;
        const sortTriggers = Array.from(document.querySelectorAll('#bigquerySalesHistoryTable [data-bq-history-sort]'));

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
            const options = sortType === 'number'
                ? [
                    { label: 'Terkecil – Terbesar', value: `${sortField}-asc` },
                    { label: 'Terbesar – Terkecil', value: `${sortField}-desc` },
                ]
                : [
                    { label: 'A – Z', value: `${sortField}-asc` },
                    { label: 'Z – A', value: `${sortField}-desc` },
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
            const left = Math.max(8, Math.min(triggerRect.left, window.innerWidth - menuRect.width - 8));
            const top = Math.min(triggerRect.bottom + 4, window.innerHeight - menuRect.height - 8);
            menu.style.left = `${left}px`;
            menu.style.top = `${Math.max(8, top)}px`;
            trigger.setAttribute('aria-expanded', 'true');
            activeHistorySortMenu = { trigger, menu };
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
                        direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none'
                    );
                }
            });
        };
        document.addEventListener('pointerdown', event => {
            if (activeHistorySortMenu
                && !activeHistorySortMenu.menu.contains(event.target)
                && !activeHistorySortMenu.trigger.contains(event.target)) {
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
            const columns = ['PRODUCT_NUMBER', 'PRODUCT_NAME', 'DATA_DATE', 'CUSTOMER', 'CUSTOMER_NAME', 'QTY_DELIVERED_KG', 'NET_REVENUE'];
            rows.forEach((item, index) => {
                const row = document.createElement('tr');
                row.dataset.bqHistoryRow = '1';
                const dateText = String(item.DATA_DATE || '');
                const dateParts = dateText.split('-');
                const period = dateParts.length >= 2 ? `${dateParts[1]}/${dateParts[0]}` : dateText;
                const values = [String((currentPage - 1) * perPage + index + 1), String(item[columns[0]] ?? ''), String(item[columns[1]] ?? ''), period, String(item[columns[3]] ?? ''), String(item[columns[4]] ?? ''), String(item[columns[5]] ?? ''), String(item[columns[6]] ?? '')];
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
            const first = total ? (currentPage - 1) * perPage + 1 : 0;
            const last = Math.min(currentPage * perPage, total);
            status.textContent = `Menampilkan ${first.toLocaleString('id-ID')}–${last.toLocaleString('id-ID')} dari ${total.toLocaleString('id-ID')} baris`;
            pageNumber.textContent = `${currentPage} / ${lastPage}`;
            previous.disabled = currentPage <= 1;
            next.disabled = currentPage >= lastPage;
            pagination.hidden = total === 0;
        };
        const loadHistory = async page => {
            activeRequest?.abort();
            activeRequest = new AbortController();
            const params = new URLSearchParams({
                section: 'history', ajax: 'history-data', year: '<?= (int) $year ?>',
                bq_search: searchInput.value,
                bq_start_date: startDateInput.value,
                bq_end_date: endDateInput.value,
                bq_sort: sortInput.value,
                bq_per_page: String(perPage),
                bq_page: String(page),
            });
            body.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(`/forecast-sales?${params.toString()}`, {headers: {'Accept': 'application/json'}, cache: 'no-store', signal: activeRequest.signal});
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
                }
                updatePagination();
            } catch (error) {
                if (error.name !== 'AbortError') showMessage(error.message || 'Terjadi kendala saat memuat data.');
            } finally {
                body.removeAttribute('aria-busy');
            }
        };

        form.addEventListener('submit', event => { event.preventDefault(); loadHistory(1); });
        searchInput.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => loadHistory(1), 450);
        });
        startDateInput.addEventListener('change', () => loadHistory(1));
        endDateInput.addEventListener('change', () => loadHistory(1));
        pageSizeSelect.addEventListener('change', () => {
            perPage = Number(pageSizeSelect.value) || 50;
            loadHistory(1);
        });
        previous.addEventListener('click', () => { if (currentPage > 1) loadHistory(currentPage - 1); });
        next.addEventListener('click', () => { if (currentPage < lastPage) loadHistory(currentPage + 1); });
    });
    </script>
    <?php
    $bqFirstRow = $bq_history_total > 0
        ? (($bq_history_page - 1) * $bq_history_per_page) + 1
        : 0;
    ?>
    <div class="table-responsive sales-history-sticky-table-wrap">
        <table class="table table-hover align-middle mb-0 small" id="bigquerySalesHistoryTable">
            <thead class="table-light">
                <tr>
                    <th class="text-center text-nowrap">Nomor</th>
                    <th class="text-nowrap">Nomor Material</th>
                    <th aria-sort="none"><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-bq-history-sort="product" data-sort-type="text" aria-haspopup="true" aria-expanded="false">Nama Produk <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th class="text-nowrap">Periode Penjualan</th>
                    <th class="text-nowrap">Kode Pelanggan</th>
                    <th aria-sort="none"><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-bq-history-sort="customer" data-sort-type="text" aria-haspopup="true" aria-expanded="false">Nama Pelanggan <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th class="text-end text-nowrap" aria-sort="none"><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-bq-history-sort="quantity" data-sort-type="number" aria-haspopup="true" aria-expanded="false">Kuantitas (KG) <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
                    <th class="text-end text-nowrap" aria-sort="none"><button type="button" class="btn btn-link p-0 text-decoration-none text-dark fw-semibold" data-bq-history-sort="revenue" data-sort-type="number" aria-haspopup="true" aria-expanded="false">Pendapatan Bersih (Rp) <i class="fas fa-caret-down small text-secondary" aria-hidden="true"></i></button></th>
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
                        <td colspan="8" class="text-center text-muted py-4">Tidak ada data penjualan BigQuery yang sesuai dengan filter.</td>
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
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['QTY_DELIVERED_KG'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($bqRow['NET_REVENUE'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="finish-product-pagination sales-history-pagination px-3" id="bigquerySalesHistoryPagination" <?= $bq_history_total === 0 ? 'hidden' : '' ?>>
        <div class="finish-product-page-size">
            <label for="bigquerySalesHistoryPageSize">Tampilkan</label>
            <select id="bigquerySalesHistoryPageSize" aria-label="Jumlah baris riwayat per halaman">
                <?php foreach ([50, 100, 150] as $historyPageSize): ?>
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
            <button type="button" id="bigquerySalesHistoryPrevious" aria-label="Halaman sebelumnya" <?= $bq_history_page <= 1 ? 'disabled' : '' ?>><i class="fas fa-chevron-left"></i></button>
            <span id="bigquerySalesHistoryPageNumber"><?= (int) $bq_history_page ?> / <?= (int) $bq_history_last_page ?></span>
            <button type="button" id="bigquerySalesHistoryNext" aria-label="Halaman berikutnya" <?= $bq_history_page >= $bq_history_last_page ? 'disabled' : '' ?>><i class="fas fa-chevron-right"></i></button>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(() => {
    const form = document.getElementById('bulkForecastForm');
    if (!form) return;
    const mode = document.getElementById('bulkForecastMode');
    const fileInput = document.getElementById('bulkForecastFile');
    const loadButton = document.getElementById('bulkForecastLoadFile');
    const templateButton = document.getElementById('bulkForecastDownloadTemplate');
    const feedback = document.getElementById('bulkForecastUploadFeedback');
    const preview = document.getElementById('bulkForecastPreview');
    const previewWrap = document.getElementById('bulkForecastPreviewWrap');
    const previewRows = document.getElementById('bulkForecastPreviewRows');
    const hiddenChanges = document.getElementById('bulkForecastChanges');
    const submitButton = document.getElementById('bulkForecastSubmit');
    const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const templateProducts = <?= json_encode(array_map(static fn (array $item): array => ['code' => $item['code'], 'name' => $item['name']], $bulk_forecast_rows ?? []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    let uploadedChanges = [];
    const numberFormat = value => new Intl.NumberFormat('id-ID', {maximumFractionDigits: 2}).format(value);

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
            if (!Number.isFinite(entered) || entered < 0 || result < 0 || result > 999999999) invalid = true;
            products.add(change.product_id);
            const row = document.createElement('tr');
            [change.code, change.name, monthNames[Number(change.month.slice(1)) - 1] || change.month,
                numberFormat(current), numberFormat(entered), numberFormat(result)].forEach((value, index) => {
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
        preview.classList.toggle('alert-danger', invalid);
        preview.classList.toggle('alert-info', !invalid);
        preview.textContent = invalid
            ? 'Hasil perubahan tidak valid. Periksa nilai; pengurangan tidak boleh menghasilkan angka negatif.'
            : uploadedChanges.length === 0
                ? 'Unggah file untuk melihat pratinjau perubahan.'
                : `${uploadedChanges.length} nilai bulan dari ${products.size} produk akan diperbarui. Pastikan nilai saat ini, nilai file, dan hasil sudah sesuai.`;
    }

    mode.addEventListener('change', renderPreview);
    loadButton.addEventListener('click', async () => {
        const file = fileInput.files[0];
        if (!file) {
            feedback.textContent = 'Pilih file CSV atau Excel terlebih dahulu.';
            feedback.className = 'small mt-2 text-danger';
            return;
        }
        if (uploadedChanges.length && !window.confirm('Pratinjau file sebelumnya akan diganti. Lanjutkan?')) return;
        const data = new FormData();
        data.append('forecast_bulk_file', file);
        data.append('forecast_year', form.querySelector('[name="forecast_year"]').value);
        loadButton.disabled = true;
        feedback.textContent = 'Membaca file dan mencocokkan kode produk...';
        feedback.className = 'small mt-2 text-muted';
        try {
            const response = await fetch('/forecast-sales/preview-bulk-upload', {method: 'POST', body: data, cache: 'no-store'});
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'File tidak dapat diproses.');
            uploadedChanges = result.changes;
            renderPreview();
            feedback.textContent = `${result.cells} nilai bulan dari ${result.products} produk berhasil dimuat.`;
            feedback.className = 'small mt-2 text-success';
        } catch (error) {
            feedback.textContent = error.message;
            feedback.className = 'small mt-2 text-danger';
        } finally {
            loadButton.disabled = false;
        }
    });
    templateButton.addEventListener('click', () => {
        const header = ['Kode Produk', 'Nama Produk', ...monthNames];
        const quote = value => `"${String(value).replaceAll('"', '""')}"`;
        const lines = [header, ...templateProducts.map(product => [product.code, product.name, ...Array(12).fill('')])];
        const csv = '\uFEFF' + lines.map(line => line.map(quote).join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob([csv], {type: 'text/csv;charset=utf-8'}));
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
        if (!window.confirm(`Simpan ${uploadedChanges.length} perubahan forecast dengan mode ${mode.options[mode.selectedIndex].text}?`)) event.preventDefault();
    });
})();
</script>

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
                    { label: 'Forecast', data: forecastValues, backgroundColor: '#1D4ED8', borderColor: '#1D4ED8', borderWidth: 1, borderRadius: 4 },
                    { label: 'Realisasi', data: realizationValues, backgroundColor: '#F59E0B', borderColor: '#F59E0B', borderWidth: 1, borderRadius: 4 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, layout: { padding: { bottom: 12 } }, plugins: { legend: { display: false } }, scales: { x: { ticks: { autoSkip: false, maxRotation: 0, minRotation: 0, padding: 8 } }, y: { beginAtZero: true } } }
        });
    }
    const trendChart = document.getElementById('forecastActualLineChart');
    if (trendChart) {
        new Chart(trendChart, {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [
                    { label: 'Forecast', data: forecastValues, borderColor: '#1D4ED8', backgroundColor: 'rgba(29, 78, 216, 0.1)', borderWidth: 2, tension: 0.25, pointRadius: 3 },
                    { label: 'Realisasi', data: realizationValues, borderColor: '#F59E0B', backgroundColor: 'rgba(245, 158, 11, 0.1)', borderWidth: 2, tension: 0.25, pointRadius: 3 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, layout: { padding: { bottom: 12 } }, plugins: { legend: { display: false } }, scales: { x: { ticks: { autoSkip: false, maxRotation: 0, minRotation: 0, padding: 8 } }, y: { beginAtZero: true } } }
        });
    }
});
</script>

@include('layouts.footer')
