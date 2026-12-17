<?php
$fgData = $fg_availability ?? [];
$fgYear = (int) ($fgData['year'] ?? $year ?? date('Y'));
$fgStartMonth = (int) ($fgData['start_month'] ?? 1);
$fgHorizon = (int) ($fgData['horizon'] ?? 3);
$fgSource = (string) ($fgData['source'] ?? 'forecast');
$fgStatusFilter = (string) ($fgData['status_filter'] ?? 'all');
$fgHorizonLabel = (string) ($fgData['horizon_label'] ?? '');
$fgPeriods = is_array($fgData['periods'] ?? null) ? $fgData['periods'] : [];
$fgSummary = is_array($fgData['summary'] ?? null) ? $fgData['summary'] : [];
$fgRows = is_array($fgData['rows'] ?? null) ? $fgData['rows'] : [];
$fgAvailableYears = ! empty($available_years) ? $available_years : [$fgYear - 1, $fgYear, $fgYear + 1];

$fgMonthNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

$fgFormatQty = static function (float $qty): string {
    $formatted = number_format($qty, 2, ',', '.');

    return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
};

$fgBuildUrl = static function (array $overrides = []) use ($fgYear, $fgStartMonth, $fgHorizon, $fgSource): string {
    $params = array_merge([
        'section' => 'availability',
        'year' => $fgYear,
        'fg_start_month' => $fgStartMonth,
        'fg_horizon' => $fgHorizon,
        'fg_source' => $fgSource,
    ], $overrides);

    return '/forecast-sales?'.http_build_query($params);
};

$fgCurrentReturnUrl = $fgBuildUrl();
$fgTotalProducts = (int) ($fgSummary['total_products_with_demand'] ?? 0);
$fgShortageCount = (int) ($fgSummary['shortage_count'] ?? 0);
$fgAvailableCount = (int) ($fgSummary['available_count'] ?? 0);
$fgNoBomShortageCount = (int) ($fgSummary['no_bom_shortage_count'] ?? 0);
$fgTotalShortage = (float) ($fgSummary['total_shortage'] ?? 0);
$fgTotalDemand = (float) ($fgSummary['total_demand'] ?? 0);
$fgTotalStock = (float) ($fgSummary['total_fg_stock'] ?? 0);
$fgTotalBatches = (int) ($fgSummary['total_batches'] ?? 0);
$fgStockSnapshotDate = trim((string) ($fgData['fg_stock_snapshot_date'] ?? ''));
$fgStockSnapshotLabel = '';
if ($fgStockSnapshotDate !== '') {
    $snapDt = \DateTimeImmutable::createFromFormat('!Y-m-d', $fgStockSnapshotDate);
    if ($snapDt && $snapDt->format('Y-m-d') === $fgStockSnapshotDate) {
        $fgStockSnapshotLabel = $snapDt->format('d').' '.($fgMonthNames[(int) $snapDt->format('n')] ?? '').' '.$snapDt->format('Y');
    }
}

$fgSourceLabel = match ($fgSource) {
    'sales' => 'Kebutuhan Sales (Quotation & SO)',
    'combined' => 'Gabungan Forecast + Kebutuhan Sales',
    default => 'Forecast Sales',
};
?>

<div class="card border-0 shadow-sm mb-4 fg-avail-card">
    <div class="card-body p-3 p-md-4">
        <!-- Toolbar Filter Periode & Sumber -->
        <div class="fg-avail-toolbar">
            <div class="fg-avail-toolbar-group">
                <span class="fg-avail-label">Sumber Kebutuhan</span>
                <div class="fg-avail-segmented" role="group" aria-label="Pilih sumber kebutuhan">
                    <a href="<?= htmlspecialchars($fgBuildUrl(['fg_source' => 'forecast']), ENT_QUOTES, 'UTF-8') ?>"
                        class="fg-avail-seg-btn <?= $fgSource === 'forecast' ? 'is-active' : '' ?>">
                        Forecast
                    </a>
                    <a href="<?= htmlspecialchars($fgBuildUrl(['fg_source' => 'sales']), ENT_QUOTES, 'UTF-8') ?>"
                        class="fg-avail-seg-btn <?= $fgSource === 'sales' ? 'is-active' : '' ?>">
                        Kebutuhan Sales
                    </a>
                    <a href="<?= htmlspecialchars($fgBuildUrl(['fg_source' => 'combined']), ENT_QUOTES, 'UTF-8') ?>"
                        class="fg-avail-seg-btn <?= $fgSource === 'combined' ? 'is-active' : '' ?>">
                        Gabungan
                    </a>
                </div>
            </div>

            <form method="GET" action="/forecast-sales" class="fg-avail-toolbar-group fg-avail-period-form" id="fgAvailabilityPeriodForm">
                <input type="hidden" name="section" value="availability">
                <input type="hidden" name="fg_horizon" value="<?= $fgHorizon ?>">
                <input type="hidden" name="fg_source" value="<?= htmlspecialchars($fgSource, ENT_QUOTES, 'UTF-8') ?>">

                <span class="fg-avail-label">Mulai Periode</span>
                <div class="fg-avail-select-row">
                    <select name="fg_start_month" class="form-select form-select-sm fg-avail-select" aria-label="Bulan mulai" onchange="this.form.submit()">
                        <?php foreach ($fgMonthNames as $mNum => $mName): ?>
                            <option value="<?= $mNum ?>" <?= $fgStartMonth === $mNum ? 'selected' : '' ?>><?= $mName ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="year" class="form-select form-select-sm fg-avail-select fg-avail-select-year" aria-label="Tahun mulai" onchange="this.form.submit()">
                        <?php foreach ($fgAvailableYears as $availYr): ?>
                            <option value="<?= (int) $availYr ?>" <?= $fgYear === (int) $availYr ? 'selected' : '' ?>><?= (int) $availYr ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>

            <div class="fg-avail-toolbar-group">
                <span class="fg-avail-label">Rentang Cek</span>
                <div class="fg-avail-horizon-pills" role="group" aria-label="Rentang bulan pengecekan">
                    <?php foreach ([1, 2, 3, 6, 12] as $h): ?>
                        <a href="<?= htmlspecialchars($fgBuildUrl(['fg_horizon' => $h]), ENT_QUOTES, 'UTF-8') ?>"
                            class="fg-avail-horizon-pill <?= $fgHorizon === $h ? 'is-active' : '' ?>">
                            <?= $h ?> bln
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Ringkasan Periode Aktif -->
        <div class="fg-avail-context-bar">
            <div class="fg-avail-context-main">
                <i class="fas fa-cubes text-primary" aria-hidden="true"></i>
                <span>
                    Evaluasi stok Finish Good terhadap <strong><?= htmlspecialchars($fgSourceLabel, ENT_QUOTES, 'UTF-8') ?></strong>
                    untuk periode <strong><?= htmlspecialchars($fgHorizonLabel, ENT_QUOTES, 'UTF-8') ?></strong>
                    (<?= count($fgPeriods) ?> bulan · perhitungan stok berjalan berurutan<?= $fgStockSnapshotLabel !== '' ? ' · stok BigQuery per '.$fgStockSnapshotLabel : '' ?>)
                </span>
            </div>
            <a href="/master/products" class="fg-avail-master-link">
                Kelola Stok Finish Good <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        <!-- KPI Strip -->
        <div class="fg-avail-kpi-strip">
            <div class="fg-avail-kpi">
                <span class="fg-avail-kpi-label">Perlu Produksi</span>
                <strong class="fg-avail-kpi-value <?= $fgShortageCount > 0 ? 'text-danger' : 'text-dark' ?>">
                    <?= number_format($fgShortageCount, 0, ',', '.') ?> <small>produk</small>
                </strong>
                <span class="fg-avail-kpi-sub">dari <?= number_format($fgTotalProducts, 0, ',', '.') ?> produk berkebutuhan</span>
            </div>

            <div class="fg-avail-kpi">
                <span class="fg-avail-kpi-label">Stok FG Cukup</span>
                <strong class="fg-avail-kpi-value text-success">
                    <?= number_format($fgAvailableCount, 0, ',', '.') ?> <small>produk</small>
                </strong>
                <span class="fg-avail-kpi-sub">Total stok FG: <?= $fgFormatQty($fgTotalStock) ?> Kg</span>
            </div>

            <div class="fg-avail-kpi">
                <span class="fg-avail-kpi-label">Total Kekurangan Produksi</span>
                <strong class="fg-avail-kpi-value text-dark">
                    <?= $fgFormatQty($fgTotalShortage) ?> <small>Kg</small>
                </strong>
                <span class="fg-avail-kpi-sub">Total kebutuhan: <?= $fgFormatQty($fgTotalDemand) ?> Kg</span>
            </div>

            <div class="fg-avail-kpi">
                <span class="fg-avail-kpi-label">Estimasi Total Batch</span>
                <strong class="fg-avail-kpi-value text-primary">
                    <?= number_format($fgTotalBatches, 0, ',', '.') ?> <small>batch</small>
                </strong>
                <span class="fg-avail-kpi-sub">
                    <?php if ($fgNoBomShortageCount > 0): ?>
                        <span class="text-warning-emphasis"><?= $fgNoBomShortageCount ?> produk kurang belum ada BOM</span>
                    <?php else: ?>
                        Berdasarkan basis batch BOM/produk
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <!-- Search & Status Filter Pills -->
        <div class="fg-avail-list-controls">
            <div class="fg-avail-search-wrap">
                <i class="fas fa-search fg-avail-search-icon" aria-hidden="true"></i>
                <input type="search" id="fgAvailSearchInput" class="form-control fg-avail-search-input"
                    placeholder="Cari kode atau nama produk Finish Good..." autocomplete="off">
            </div>

            <div class="fg-avail-status-pills" id="fgAvailStatusPills" role="group" aria-label="Filter status ketersediaan">
                <button type="button" class="fg-avail-status-pill <?= $fgStatusFilter === 'all' ? 'is-active' : '' ?>" data-fg-filter="all">
                    Semua <span class="fg-avail-pill-count"><?= $fgTotalProducts ?></span>
                </button>
                <button type="button" class="fg-avail-status-pill <?= $fgStatusFilter === 'shortage' ? 'is-active' : '' ?>" data-fg-filter="shortage">
                    <span class="fg-avail-dot is-shortage"></span> Perlu Produksi <span class="fg-avail-pill-count"><?= $fgShortageCount ?></span>
                </button>
                <button type="button" class="fg-avail-status-pill <?= $fgStatusFilter === 'available' ? 'is-active' : '' ?>" data-fg-filter="available">
                    <span class="fg-avail-dot is-available"></span> Stok Cukup <span class="fg-avail-pill-count"><?= $fgAvailableCount ?></span>
                </button>
                <?php if ($fgNoBomShortageCount > 0): ?>
                    <button type="button" class="fg-avail-status-pill <?= $fgStatusFilter === 'no_bom' ? 'is-active' : '' ?>" data-fg-filter="no_bom">
                        <span class="fg-avail-dot is-nobom"></span> Belum Ada BOM <span class="fg-avail-pill-count"><?= $fgNoBomShortageCount ?></span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tabel Ketersediaan Finish Good -->
        <?php if (empty($fgRows)): ?>
            <div class="fg-avail-empty">
                <div class="fg-avail-empty-icon">
                    <i class="fas fa-box-open" aria-hidden="true"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">Belum ada kebutuhan pada periode <?= htmlspecialchars($fgHorizonLabel, ENT_QUOTES, 'UTF-8') ?></h6>
                <p class="text-muted small mb-3">
                    Tidak ditemukan data <?= htmlspecialchars($fgSourceLabel, ENT_QUOTES, 'UTF-8') ?> pada periode ini.
                    Silakan pilih bulan/tahun lain, atau input/generate Forecast terlebih dahulu di tab <strong>Kebutuhan &amp; Forecast</strong>.
                </p>
                <a href="/forecast-sales?section=needs&year=<?= $fgYear ?>" class="btn btn-primary btn-sm px-3">
                    <i class="fas fa-arrow-left me-1"></i> Ke Tab Kebutuhan &amp; Forecast
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive fg-avail-table-wrap">
                <table class="table align-middle mb-0 fg-avail-table" id="fgAvailabilityTable">
                    <thead>
                        <tr>
                            <th>Produk Finish Good</th>
                            <th class="text-end">Stok FG Saat Ini</th>
                            <th class="text-end">Kebutuhan (<?= count($fgPeriods) === 1 ? htmlspecialchars($fgPeriods[0]['label'], ENT_QUOTES, 'UTF-8') : count($fgPeriods).' Bln' ?>)</th>
                            <th class="text-end">Sisa / Kekurangan</th>
                            <th class="text-end">Estimasi Batch</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fgRows as $row): ?>
                            <?php
                            $isShortage = ($row['status'] ?? '') === 'shortage';
                            $hasBom = ! empty($row['has_active_bom']);
                            $unit = (string) ($row['unit'] ?? 'Kg');
                            $stockQty = (float) ($row['finished_good_stock'] ?? 0);
                            $demandQty = (float) ($row['total_demand'] ?? 0);
                            $shortageQty = (float) ($row['total_shortage'] ?? 0);
                            $endingStock = (float) ($row['ending_stock'] ?? 0);
                            $coveragePct = (float) ($row['coverage_pct'] ?? 0);
                            $batchBasis = (float) ($row['batch_basis'] ?? 0);
                            $estBatches = (int) ($row['estimated_batches'] ?? 0);
                            $monthly = is_array($row['monthly'] ?? null) ? $row['monthly'] : [];
                            $searchHaystack = strtolower(trim($row['product_code'].' '.$row['product_name'].' '.$row['product_category']));

                            $formulaCheckUrl = '/master/products/detail?'.http_build_query([
                                'id' => (int) $row['product_id'],
                                'target_output' => number_format($shortageQty > 0 ? $shortageQty : $demandQty, 2, '.', ''),
                                'period' => $fgHorizonLabel,
                                'return_to' => $fgCurrentReturnUrl,
                            ]).'#bomHistorySection';
                            $productDetailUrl = '/master/products/detail?'.http_build_query([
                                'id' => (int) $row['product_id'],
                                'return_to' => $fgCurrentReturnUrl,
                            ]);
                            $bomVersionCount = (int) ($row['bom_version_count'] ?? 0);
                            $activeBomReady = $row['active_bom_ready'] ?? null;
                            $activeBomShortCount = (int) ($row['active_bom_short_count'] ?? 0);
                            $readyAltCount = (int) ($row['ready_alternative_count'] ?? 0);
                            ?>
                            <tr data-fg-row
                                data-fg-status="<?= $isShortage ? 'shortage' : 'available' ?>"
                                data-fg-has-bom="<?= $hasBom ? '1' : '0' ?>"
                                data-fg-search="<?= htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') ?>">
                                <td>
                                    <div class="fg-avail-product-name">
                                        <a href="<?= htmlspecialchars($isShortage ? $formulaCheckUrl : $productDetailUrl, ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-dark fw-semibold">
                                            <?= htmlspecialchars($row['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </a>
                                    </div>
                                    <div class="fg-avail-product-meta">
                                        <span class="font-monospace"><?= htmlspecialchars($row['product_code'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php if (! empty($row['product_category'])): ?>
                                            <span aria-hidden="true">&middot;</span>
                                            <span class="fg-avail-cat-tag"><?= htmlspecialchars((string) $row['product_category'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endif; ?>
                                        <span aria-hidden="true">&middot;</span>
                                        <?php if ($hasBom): ?>
                                            <span class="fg-avail-bom-tag is-ready" title="Formula aktif: <?= htmlspecialchars($row['active_bom_version'], ENT_QUOTES, 'UTF-8') ?>">
                                                BOM <?= htmlspecialchars($row['active_bom_version'], ENT_QUOTES, 'UTF-8') ?><?= $bomVersionCount > 1 ? ' ('.$bomVersionCount.' versi)' : '' ?>
                                            </span>
                                            <?php if ($activeBomReady === true): ?>
                                                <span class="fg-avail-mat-pill is-ready" title="Semua bahan baku untuk BOM aktif tersedia di stok BigQuery">
                                                    Bahan siap
                                                </span>
                                            <?php elseif ($activeBomReady === false): ?>
                                                <span class="fg-avail-mat-pill <?= $readyAltCount > 0 ? 'is-alt' : 'is-short' ?>"
                                                    title="<?= $activeBomShortCount ?> bahan kurang pada BOM aktif<?= $readyAltCount > 0 ? ', tersedia '.$readyAltCount.' formula alternatif yang bahannya cukup' : '' ?>">
                                                    <?= $activeBomShortCount ?> bahan kurang<?= $readyAltCount > 0 ? ' · '.$readyAltCount.' alternatif siap' : '' ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="fg-avail-bom-tag is-missing">Belum ada BOM</span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td class="text-end">
                                    <div class="fg-avail-num fw-semibold text-dark">
                                        <?= $fgFormatQty($stockQty) ?> <span class="fg-avail-unit"><?= htmlspecialchars($unit, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <div class="fg-avail-cov-wrap" title="Stok saat ini menutup <?= number_format($coveragePct, 1, ',', '.') ?>% dari total kebutuhan periode">
                                        <div class="fg-avail-cov-bar">
                                            <span class="<?= $isShortage ? ($coveragePct > 0 ? 'is-partial' : 'is-empty') : 'is-full' ?>"
                                                style="width: <?= min(100, max(0, $coveragePct)) ?>%;"></span>
                                        </div>
                                        <span class="fg-avail-cov-text"><?= number_format($coveragePct, 0, ',', '.') ?>%</span>
                                    </div>
                                </td>

                                <td class="text-end">
                                    <div class="fg-avail-num fw-semibold text-dark">
                                        <?= $fgFormatQty($demandQty) ?> <span class="fg-avail-unit"><?= htmlspecialchars($unit, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <?php if (count($monthly) > 1): ?>
                                        <div class="fg-avail-month-chips">
                                            <?php foreach ($monthly as $mItem): ?>
                                                <?php
                                                $mDemand = (float) ($mItem['demand_qty'] ?? 0);
                                                if ($mDemand <= 0) {
                                                    continue;
                                                }
                                                $mShortage = (float) ($mItem['shortage_qty'] ?? 0);
                                                $mIsShort = ($mItem['status'] ?? '') === 'shortage';
                                                $mTitle = sprintf(
                                                    '%s · Stok awal: %s %s · Kebutuhan: %s %s · %s',
                                                    $mItem['label'],
                                                    $fgFormatQty((float) $mItem['opening_stock']),
                                                    $unit,
                                                    $fgFormatQty($mDemand),
                                                    $unit,
                                                    $mIsShort
                                                        ? 'Kurang '.$fgFormatQty($mShortage).' '.$unit
                                                        : 'Sisa '.$fgFormatQty((float) $mItem['ending_stock']).' '.$unit
                                                );
                                                ?>
                                                <span class="fg-avail-mchip <?= $mIsShort ? 'is-shortage' : 'is-ok' ?>"
                                                    title="<?= htmlspecialchars($mTitle, ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars($mItem['short_label'], ENT_QUOTES, 'UTF-8') ?>:
                                                    <?= $mIsShort ? '-'.$fgFormatQty($mShortage) : 'Cukup' ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php elseif ($fgSource === 'combined'): ?>
                                        <div class="fg-avail-subnote">
                                            Forecast <?= $fgFormatQty((float) $row['total_forecast']) ?> · Sales <?= $fgFormatQty((float) $row['total_sales']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end">
                                    <?php if ($isShortage): ?>
                                        <div class="fg-avail-num fw-bold text-danger">
                                            -<?= $fgFormatQty($shortageQty) ?> <span class="fg-avail-unit"><?= htmlspecialchars($unit, ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <?php if (! empty($row['first_shortage_period']) && count($monthly) > 1): ?>
                                            <div class="fg-avail-subnote text-danger-emphasis">
                                                Mulai kurang: <?= htmlspecialchars((string) $row['first_shortage_period'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="fg-avail-subnote text-danger-emphasis">Perlu diproduksi</div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="fg-avail-num fw-semibold text-success">
                                            +<?= $fgFormatQty($endingStock) ?> <span class="fg-avail-unit"><?= htmlspecialchars($unit, ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <div class="fg-avail-subnote text-muted">Proyeksi sisa stok</div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end">
                                    <?php if ($isShortage && $estBatches > 0): ?>
                                        <div class="fg-avail-num fw-semibold text-dark"><?= number_format($estBatches, 0, ',', '.') ?> batch</div>
                                        <div class="fg-avail-subnote">basis <?= $fgFormatQty($batchBasis) ?> <?= htmlspecialchars($unit, ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php elseif ($isShortage): ?>
                                        <span class="text-muted small">Basis belum diatur</span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <?php if ($isShortage): ?>
                                        <span class="fg-avail-badge is-shortage">Perlu Produksi</span>
                                    <?php else: ?>
                                        <span class="fg-avail-badge is-available">Stok Cukup</span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end">
                                    <?php if ($isShortage): ?>
                                        <a href="<?= htmlspecialchars($formulaCheckUrl, ENT_QUOTES, 'UTF-8') ?>"
                                            class="btn btn-sm fg-avail-action-btn is-primary"
                                            title="Buka Detail Finish Good untuk cek ketersediaan bahan dan pilih formula BOM untuk kekurangan <?= $fgFormatQty($shortageQty) ?> <?= htmlspecialchars($unit, ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="fas fa-flask me-1" aria-hidden="true"></i>Pilih Formula &amp; Bahan
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= htmlspecialchars($productDetailUrl, ENT_QUOTES, 'UTF-8') ?>"
                                            class="btn btn-sm fg-avail-action-btn is-neutral">
                                            Detail FG
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="fg-avail-empty d-none" id="fgAvailNoMatchState">
                <div class="fg-avail-empty-icon">
                    <i class="fas fa-filter" aria-hidden="true"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">Tidak ada produk yang cocok</h6>
                <p class="text-muted small mb-0">Coba ubah kata kunci pencarian atau pilih filter status <strong>Semua</strong>.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('fgAvailabilityTable');
    if (!table) return;

    const searchInput = document.getElementById('fgAvailSearchInput');
    const pillContainer = document.getElementById('fgAvailStatusPills');
    const noMatchState = document.getElementById('fgAvailNoMatchState');
    const rows = Array.from(table.querySelectorAll('tbody tr[data-fg-row]'));
    let activeFilter = <?= json_encode($fgStatusFilter) ?> || 'all';

    function applyFilter() {
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visibleCount = 0;

        rows.forEach((row) => {
            const status = row.getAttribute('data-fg-status') || '';
            const hasBom = row.getAttribute('data-fg-has-bom') === '1';
            const haystack = row.getAttribute('data-fg-search') || '';

            let statusMatch = true;
            if (activeFilter === 'shortage') {
                statusMatch = status === 'shortage';
            } else if (activeFilter === 'available') {
                statusMatch = status === 'available';
            } else if (activeFilter === 'no_bom') {
                statusMatch = status === 'shortage' && !hasBom;
            }

            const queryMatch = query === '' || haystack.includes(query);
            const show = statusMatch && queryMatch;
            row.classList.toggle('d-none', !show);
            if (show) visibleCount++;
        });

        const tableWrap = table.closest('.fg-avail-table-wrap');
        if (tableWrap) tableWrap.classList.toggle('d-none', visibleCount === 0);
        if (noMatchState) noMatchState.classList.toggle('d-none', visibleCount > 0);
    }

    if (pillContainer) {
        pillContainer.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-fg-filter]');
            if (!btn) return;
            activeFilter = btn.getAttribute('data-fg-filter') || 'all';
            pillContainer.querySelectorAll('[data-fg-filter]').forEach((el) => {
                el.classList.toggle('is-active', el === btn);
            });
            applyFilter();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
    }

    applyFilter();
});
</script>
