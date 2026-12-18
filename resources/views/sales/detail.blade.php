@php
$record = $record ?? [];
$isForecast = ($source ?? '') === 'forecast';
$pageTitle = $isForecast ? 'Detail Forecast Sales' : 'Detail Dokumen Sales';
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
@endphp
@include('layouts.header')

<div class="<?= $isForecast ? 'material-detail-page forecast-detail-page' : 'material-detail-page sales-document-detail' ?> <?= !empty($_GET['edit']) && $_GET['edit'] === '1' ? 'is-editing' : '' ?>">
    <a href="<?= $escape($back_url ?? '/forecast-sales') ?>" class="<?= $isForecast ? 'material-detail-back' : 'sales-document-back' ?>">
        <i class="fas fa-arrow-left me-1"></i> Kembali ke Sales &amp; Forecast
    </a>

    <?php if ($isForecast): ?>
        <?php
        $forecastValue = (float) ($evaluation['forecast_quantity'] ?? 0);
        $realizationAvailable = (bool) ($realization_available ?? false);
        $realizationValue = $realizationAvailable ? (float) ($evaluation['realization_quantity'] ?? 0) : null;
        $chartMax = max($forecastValue, $realizationValue ?? 0, 1);
        $forecastWidth = min(100, ($forecastValue / $chartMax) * 100);
        $realizationWidth = $realizationAvailable ? min(100, ($realizationValue / $chartMax) * 100) : 0;
        $realizationBarClass = ! $realizationAvailable
            ? 'bg-secondary'
            : ($realizationValue === $forecastValue ? 'bg-success' : 'bg-forecast-mismatch');
        $evaluationName = (string) ($evaluation['evaluation'] ?? 'Tidak tersedia');
        $evaluationTone = $evaluationName === 'Overforecast'
            ? 'danger'
            : ($evaluationName === 'Underforecast' ? 'warning' : ($evaluationName === 'Sesuai' ? 'success' : 'secondary'));
        $realizationStatusMessage = (string) ($realization_status_message ?? '');
        $periodLabel = date('F Y', strtotime(($record['period'] ?? date('Y-m')) . '-01'));
        $unit = $escape($evaluation['product_unit'] ?? '');
        $editing = (($_GET['edit'] ?? '') === '1');
        $productId = (int) ($record['product_id'] ?? 0);
        $forecastId = (int) ($_GET['id'] ?? 0);
        $periodValue = (string) ($record['period'] ?? '');
        $detailBaseUrl = '/forecast-sales/detail?source=forecast&id='.$forecastId
            .'&period='.rawurlencode($periodValue)
            .'&return_to='.rawurlencode((string) ($back_url ?? '/forecast-sales'));
        $editUrl = $detailBaseUrl.'&edit=1';
        $monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $selectedMonthIndex = (int) substr($periodValue, 5, 2) - 1;
        $calendarYear = (int) substr($periodValue, 0, 4);
        $currentMonth = date('Y-m');
        $forecastMonths = array_fill_keys($forecast_months ?? [], true);
        ?>
        <style>
            .forecast-detail-card { border: 1px solid #e5eaf2; border-radius: 16px; background: #fff; }
            .forecast-detail-kicker { color: #748096; font-size: .95rem; }
            .forecast-detail-pill { display: inline-flex; align-items: center; gap: .45rem; padding: .42rem .8rem; border-radius: 999px; font-size: .9rem; }
            .forecast-detail-bar { height: 12px; background: #edf0f5; border-radius: 999px; overflow: hidden; }
            .forecast-detail-bar > span { display: block; height: 100%; border-radius: inherit; }
            .forecast-detail-bar > .bg-forecast-mismatch { background-color: #f97316; }
            .forecast-detail-header-actions { display: flex; flex-direction: column; align-items: flex-end; gap: .75rem; }
            .forecast-detail-header-meta { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; margin-top: .55rem; }
            .forecast-detail-summary > div { min-height: 135px; }
            .forecast-detail-summary .forecast-detail-bar { margin-top: .7rem; }
            .forecast-detail-summary > div > span { font-size: 1rem; font-weight: 600; }
            .forecast-detail-summary > div:nth-child(-n + 2) > strong { font-size: 1.35rem; }
            .forecast-info-panel { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1.5rem; padding: .5rem 1.25rem; border: 1px solid #e2e8f0; border-radius: .8rem; background: rgba(255, 255, 255, .9); box-shadow: 0 4px 14px rgba(15, 23, 42, .035); }
            .forecast-info-row { display: flex; gap: .75rem; padding: .85rem 0; border-bottom: 1px solid #f0f2f6; }
            .forecast-info-row .fw-semibold { font-size: 1.1rem; }
            .forecast-info-icon { display: grid; place-items: center; width: 34px; height: 34px; flex: 0 0 34px; border-radius: 10px; background: #eef3ff; color: #2563eb; }
            .forecast-detail-page .material-detail-section-heading h2 { font-size: 1.3rem; }
            .forecast-detail-page .material-detail-section-heading p { font-size: 1rem; }
            .forecast-edit-header-state { color: #64748b; font-size: .82rem; font-weight: 600; }
            .forecast-edit-header-controls { display: flex; flex-wrap: wrap; gap: .5rem; }
            .forecast-period-editor { display: grid; grid-template-columns: minmax(0, 320px) minmax(0, 1fr); align-items: start; gap: 2rem; max-width: 820px; padding: 1.25rem; margin-bottom: 1.25rem; box-shadow: 0 12px 30px rgba(15, 23, 42, .08); }
            .forecast-period-picker { min-width: 0; }
            .forecast-period-picker > label { display: block; margin-bottom: .45rem; color: #64748b; font-size: .82rem; font-weight: 600; }
            .forecast-period-trigger { display: flex; align-items: center; gap: .6rem; width: 100%; padding: .65rem .8rem; border: 1px solid #b8c9ff; border-radius: .75rem; background: #fff; color: #17233c; text-align: left; box-shadow: 0 0 0 3px rgba(37, 99, 235, .08); }
            .forecast-period-trigger > i:first-child { color: #2563eb; }
            .forecast-period-trigger > span { flex: 1; font-weight: 600; }
            .forecast-period-trigger > i:last-child { color: #748096; font-size: .8rem; }
            .forecast-period-picker.is-collapsed .forecast-month-panel { display: none; }
            .forecast-period-picker.is-collapsed .forecast-period-trigger > i:last-child { transform: rotate(180deg); }
            .forecast-month-panel { margin-top: .6rem; padding: .8rem; border: 1px solid #e8edf5; border-radius: 1rem; background: #fff; box-shadow: 0 12px 24px rgba(15, 23, 42, .1); }
            .forecast-month-year { display: flex; align-items: center; justify-content: space-between; margin-bottom: .65rem; }
            .forecast-month-year strong { color: #17233c; font-size: 1.1rem; }
            .forecast-year-button { display: grid; place-items: center; width: 2.3rem; height: 2.3rem; border: 1px solid #e5eaf2; border-radius: .65rem; background: #fff; color: #475569; }
            .forecast-year-button:hover { border-color: #9db5ff; color: #2563eb; }
            .forecast-month-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .4rem; }
            .forecast-month-button { position: relative; min-height: 2.55rem; padding: .4rem .25rem; border: 1px solid #e5eaf2; border-radius: .65rem; background: #fff; color: #25324a; font-size: .85rem; }
            .forecast-month-button:hover { border-color: #9db5ff; background: #f7f9ff; }
            .forecast-month-button.is-current { border-color: #6d93ff; color: #2454de; }
            .forecast-month-button.is-selected { border-color: #2563eb; background: #2f65e8; color: #fff; font-weight: 700; }
            .forecast-month-button.has-data::after { position: absolute; top: .28rem; right: .3rem; width: .38rem; height: .38rem; border-radius: 50%; background: #16a34a; content: ''; }
            .forecast-month-footer { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding-top: .7rem; margin-top: .7rem; border-top: 1px solid #eef1f6; color: #64748b; font-size: .75rem; }
            .forecast-month-data-key { display: inline-flex; align-items: center; gap: .4rem; }
            .forecast-month-data-key::before { width: .42rem; height: .42rem; border-radius: 50%; background: #16a34a; content: ''; }
            .forecast-current-month { padding: .35rem .7rem; border: 0; border-radius: 999px; background: #eef3ff; color: #2454de; font-size: .75rem; font-weight: 600; }
            .forecast-period-legend { padding-top: 2rem; color: #64748b; font-size: .82rem; }
            .forecast-period-legend strong { display: block; margin-bottom: .55rem; color: #25324a; }
            .forecast-period-legend p { margin: .55rem 0 0; line-height: 1.55; }
            .forecast-legend-row { display: flex; align-items: center; gap: .5rem; margin-top: .45rem; }
            .forecast-legend-selected { width: .85rem; height: .85rem; border-radius: .25rem; background: #2f65e8; }
            .forecast-legend-current { width: .85rem; height: .85rem; border: 1px solid #6d93ff; border-radius: .25rem; }
            .forecast-edit-only { display: none !important; }
            .forecast-detail-page.is-editing .forecast-edit-only { display: block !important; }
            .forecast-detail-page.is-editing .forecast-view-only { display: none !important; }
            @media (max-width: 991.98px) { .forecast-detail-page .forecast-detail-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            @media (max-width: 767.98px) {
                .forecast-info-panel { grid-template-columns: 1fr; }
                .forecast-detail-header-actions { align-items: flex-start; }
                .forecast-period-editor { grid-template-columns: 1fr; gap: .5rem; }
                .forecast-period-legend { padding-top: .5rem; }
            }
            @media (max-width: 479.98px) { .forecast-detail-page .forecast-detail-summary { grid-template-columns: 1fr; } }
            .fx-card { padding: 1.25rem 1.4rem; }
            .forecast-detail-page .forecast-detail-heading { background: linear-gradient(135deg, #f4f8ff 0%, #ffffff 70%); border: 1px solid #e3eaf6; border-radius: 14px; padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; }
            .forecast-detail-page .forecast-detail-heading .material-detail-code { font-size: 1rem; padding: .2rem .6rem; margin-bottom: .35rem; }
            .fx-hero { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1rem; margin-bottom: 1rem; }
            .fx-hero-value { font-size: 2rem; font-weight: 800; color: #0f172a; line-height: 1; font-variant-numeric: tabular-nums; }
            .fx-hero-value small { font-size: .9rem; font-weight: 600; color: #64748b; margin-left: .2rem; }
            .fx-hero-pill { display: inline-flex; align-items: center; gap: .35rem; padding: .3rem .75rem; border-radius: 999px; font-size: .8rem; font-weight: 600; }
            .fx-hero-pill.is-up { background: #dcfce7; color: #15803d; }
            .fx-hero-pill.is-down { background: #fee2e2; color: #b91c1c; }
            .fx-hero-pill.is-flat { background: #f1f5f9; color: #475569; }
            .fx-compare-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1.4rem; }
            @media (max-width: 767.98px) { .fx-compare-grid { grid-template-columns: 1fr; } }
            .fx-compare-card { border: 1px solid #e6ecf5; border-radius: 10px; padding: .7rem .9rem; display: flex; flex-direction: column; gap: .15rem; background: #f8fafc; }
            .fx-compare-title { font-size: .78rem; color: #64748b; }
            .fx-compare-card strong { font-size: 1.15rem; color: #0f172a; font-variant-numeric: tabular-nums; }
            .fx-compare-card strong small { font-size: .75rem; font-weight: 600; color: #64748b; }
            .fx-compare-diff { font-size: .78rem; font-weight: 600; }
            .fx-compare-diff.is-up { color: #15803d; }
            .fx-compare-diff.is-down { color: #b91c1c; }
            .fx-compare-diff.is-flat { color: #475569; }
            .fx-subtitle { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #64748b; margin: 0 0 .6rem; }
            .fx-steps { list-style: none; padding: 0; margin: 0 0 1.25rem; display: grid; grid-template-columns: repeat(var(--fx-cols, 4), minmax(0, 1fr)); gap: .75rem; }
            @media (max-width: 991.98px) { .fx-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            @media (max-width: 575.98px) { .fx-steps { grid-template-columns: 1fr; } }
            .fx-steps li { border: 1px solid #e6ecf5; border-radius: 10px; padding: .8rem .9rem; background: #fff; display: flex; flex-direction: column; gap: .35rem; min-width: 0; }
            .fx-steps li.is-final { background: #eef5ff; border-color: #bcd3fb; }
            .fx-step-top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
            .fx-step-num { flex: 0 0 1.6rem; height: 1.6rem; border-radius: 50%; background: #e2e8f0; color: #475569; font-weight: 700; font-size: .78rem; display: flex; align-items: center; justify-content: center; }
            .fx-steps li.is-final .fx-step-num { background: #2563eb; color: #fff; }
            .fx-step-result { font-weight: 800; font-size: 1.15rem; color: #0f172a; white-space: nowrap; font-variant-numeric: tabular-nums; }
            .fx-step-title { font-weight: 700; font-size: .86rem; color: #1e293b; }
            .fx-step-formula { font-size: .8rem; color: #475569; overflow-wrap: anywhere; }
            .fx-step-evidence { font-size: .74rem; color: #94a3b8; overflow-wrap: anywhere; }
            .fx-reasons-box { border: 1px solid #e6ecf5; background: #f8fafc; border-radius: 10px; padding: .8rem 1rem; margin-bottom: 1.1rem; }
            .fx-reasons { margin: 0; padding-left: 1.1rem; font-size: .84rem; color: #475569; }
            .fx-reasons li { margin-bottom: .2rem; }
            .fx-eval { display: flex; gap: .6rem; align-items: baseline; font-size: .84rem; color: #64748b; }
            .fx-eval-label { font-weight: 700; color: #475569; white-space: nowrap; }
            .sp-head { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; margin-bottom: .9rem; }
            .sales-pattern-grid { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: .45rem; }
            @media (max-width: 991.98px) { .sales-pattern-grid { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
            .sales-pattern-cell { border: 1px solid #e5e7eb; border-radius: 10px; padding: .5rem .3rem; text-align: center; background: #f8fafc; }
            .sales-pattern-cell.is-peak { background: #f0fdf4; border-color: #bbf7d0; }
            .sales-pattern-cell.is-low { background: #fefce8; border-color: #fde68a; }
            .sales-pattern-cell.is-empty { color: #94a3b8; }
            .sales-pattern-cell.is-target { border-color: #2563eb; box-shadow: 0 0 0 1px #2563eb; }
            .sales-pattern-month { font-size: .75rem; font-weight: 600; color: #475569; }
            .sales-pattern-prob { font-size: 1rem; font-weight: 700; color: #0f172a; }
            .sales-pattern-qty { font-size: .68rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-variant-numeric: tabular-nums; }
            .sp-legend { display: flex; flex-wrap: wrap; gap: .4rem 1.1rem; margin-top: .7rem; font-size: .76rem; color: #64748b; }
            .sp-dot { display: inline-block; width: .7rem; height: .7rem; border-radius: .2rem; margin-right: .35rem; vertical-align: -1px; border: 1px solid #e5e7eb; background: #f8fafc; }
            .sp-dot.is-peak { background: #f0fdf4; border-color: #bbf7d0; }
            .sp-dot.is-low { background: #fefce8; border-color: #fde68a; }
            .sp-evidence { margin-top: 1rem; padding-top: .85rem; border-top: 1px solid #eef2f7; }
            .sp-evidence summary { cursor: pointer; font-size: .85rem; font-weight: 600; color: #2563eb; }
            .sales-history-matrix { font-size: .76rem; }
            .sales-history-matrix td, .sales-history-matrix th { white-space: nowrap; padding: .35rem .4rem; font-variant-numeric: tabular-nums; }
            .sales-history-matrix td.is-sold { color: #166534; }
            .sales-history-matrix td.is-zero { background: #fef2f2; color: #b91c1c; }
            .sales-history-matrix td.is-outside { color: #cbd5e1; }
            .sales-history-matrix .is-target { background-color: #eff6ff; }
        </style>

        <?php if ($editing): ?><form method="POST" action="/forecast-sales/update-detail" id="forecastEditForm"><?php endif; ?>
        <?php if ($editing): ?>
            <input type="hidden" name="id" value="<?= $forecastId ?>">
            <input type="hidden" name="old_period" value="<?= $escape($periodValue) ?>">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <input type="hidden" name="return_to" value="<?= $escape($back_url ?? '') ?>">
        <?php endif; ?>

        <header class="material-detail-heading forecast-detail-heading">
            <div>
                <span class="material-detail-code"><?= $escape($record['product_code'] ?? '') ?></span>
                <h1><?= $escape($record['product_name'] ?? '') ?></h1>
                <div class="forecast-detail-header-meta">
                    <span class="forecast-detail-pill bg-primary-subtle text-primary"><i class="far fa-calendar"></i><span id="forecastHeaderPeriod"><?= $editing ? $escape($monthNames[$selectedMonthIndex].' '.$calendarYear) : $escape($periodLabel) ?></span></span>
                    <span class="forecast-detail-pill border text-dark"><i class="far fa-file-alt"></i><?= $escape($record['method'] ?? '') ?></span>
                    <?php if ($editing): ?><span class="forecast-detail-pill bg-warning-subtle text-warning-emphasis fw-semibold"><i class="fas fa-pen"></i>Mode pengeditan Forecast</span><?php endif; ?>
                </div>
            </div>
            <div class="forecast-detail-header-actions">
                <?php if ($editing): ?>
                    <div class="forecast-edit-header-state">Perubahan belum disimpan</div>
                    <div class="forecast-edit-header-controls">
                        <a class="btn btn-outline-secondary" href="<?= $escape($detailBaseUrl) ?>">Batal</a>
                        <button class="btn btn-success" type="submit"><i class="fas fa-check me-1"></i>Simpan Perubahan</button>
                    </div>
                <?php else: ?>
                    <a class="btn btn-primary" href="<?= $escape($editUrl) ?>"><i class="fas fa-pen me-2"></i>Edit Data</a>
                <?php endif; ?>
                <div class="text-md-end">
                    <div class="forecast-detail-kicker mb-2">Keterangan evaluasi</div>
                    <span id="evaluationBadge" class="forecast-detail-pill bg-<?= $evaluationTone ?>-subtle text-<?= $evaluationTone ?> fw-semibold"><i class="fas fa-chart-line"></i><?= $escape($evaluationName) ?></span>
                </div>
            </div>
        </header>

        <?php if ($editing): ?>
            <section class="forecast-detail-card forecast-period-editor" aria-label="Pilih periode forecast">
                <div class="forecast-period-picker" id="forecastMonthPicker">
                    <label for="forecastPeriodTrigger">Periode forecast</label>
                    <input type="hidden" id="forecastPeriod" name="period" value="<?= $escape($periodValue) ?>">
                    <button id="forecastPeriodTrigger" class="forecast-period-trigger" type="button" aria-haspopup="true" aria-expanded="true">
                        <i class="far fa-calendar"></i>
                        <span id="forecastPeriodLabel"><?= $escape($monthNames[$selectedMonthIndex] . ' ' . $calendarYear) ?></span>
                        <i class="fas fa-chevron-up"></i>
                    </button>
                    <div class="forecast-month-panel">
                        <div class="forecast-month-year">
                            <button id="forecastPreviousYear" class="forecast-year-button" type="button" aria-label="Tahun sebelumnya"><i class="fas fa-chevron-left"></i></button>
                            <strong id="forecastCalendarYear"><?= $calendarYear ?></strong>
                            <button id="forecastNextYear" class="forecast-year-button" type="button" aria-label="Tahun berikutnya"><i class="fas fa-chevron-right"></i></button>
                        </div>
                        <div class="forecast-month-grid" id="forecastMonthGrid" role="group" aria-label="Pilih bulan">
                            <?php foreach ($monthLabels as $monthIndex => $monthLabel): ?>
                                <?php
                                $monthPeriod = sprintf('%04d-%02d', $calendarYear, $monthIndex + 1);
                                $monthClasses = ['forecast-month-button'];
                                if ($monthPeriod === $periodValue) {
                                    $monthClasses[] = 'is-selected';
                                }
                                if ($monthPeriod === $currentMonth) {
                                    $monthClasses[] = 'is-current';
                                }
                                if (isset($forecastMonths[$monthPeriod])) {
                                    $monthClasses[] = 'has-data';
                                }
                                ?>
                                <button class="<?= implode(' ', $monthClasses) ?>" type="button" data-month="<?= sprintf('%02d', $monthIndex + 1) ?>" aria-pressed="<?= $monthPeriod === $periodValue ? 'true' : 'false' ?>" aria-label="<?= $escape($monthNames[$monthIndex] . ' ' . $calendarYear) ?><?= isset($forecastMonths[$monthPeriod]) ? ', sudah ada data forecast' : '' ?>">
                                    <?= $escape($monthLabel) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="forecast-month-footer">
                            <span class="forecast-month-data-key">Sudah ada data</span>
                            <button id="forecastCurrentMonth" class="forecast-current-month" type="button">Bulan ini</button>
                        </div>
                    </div>
                </div>
                <aside class="forecast-period-legend" aria-label="Keterangan kalender">
                    <strong>Keterangan</strong>
                    <div class="forecast-legend-row"><span class="forecast-legend-selected"></span>Bulan terpilih</div>
                    <div class="forecast-legend-row"><span class="forecast-legend-current"></span>Bulan ini</div>
                    <div class="forecast-legend-row"><span class="forecast-month-data-key"></span>Bulan yang sudah punya data</div>
                    <p>Gunakan panah untuk mengganti tahun. Pilih bulan untuk memperbarui nilai forecast bulan tersebut.</p>
                </aside>
            </section>
        <?php endif; ?>

        <section class="material-detail-summary forecast-detail-summary">
            <div>
                <span>Forecast</span>
                <strong class="forecast-view-only"><?= number_format($forecastValue, 0, ',', '.') ?> <?= $unit ?></strong>
                <?php if ($editing): ?><input id="forecastQuantity" name="forecast_quantity" type="number" min="0" step="0.01" class="form-control form-control-sm forecast-edit-only" value="<?= $forecastValue ?>" required><?php endif; ?>
                <div class="forecast-detail-bar"><span id="forecastBar" class="bg-success" style="width: <?= $forecastWidth ?>%"></span></div>
            </div>
            <div>
                <span>Realisasi</span>
                <strong id="realizationQuantity"><?= $realizationAvailable ? number_format($realizationValue, 0, ',', '.').' '.$unit : 'Tidak tersedia' ?></strong>
                <?php if (!$realizationAvailable): ?><small class="d-block text-muted mt-1"><?= $escape($realizationStatusMessage) ?></small><?php endif; ?>
                <div class="forecast-detail-bar"><span id="realizationBar" class="<?= $realizationBarClass ?>" style="width: <?= $realizationWidth ?>%"></span></div>
            </div>
            <div>
                <span>Selisih</span>
                <strong id="differenceValue" class="fs-4 text-<?= $evaluationTone ?>"><?php if ($realizationAvailable): ?><?= $evaluation['difference'] > 0 ? '+' : '' ?><?= number_format((float) $evaluation['difference'], 0, ',', '.') ?> <small class="fs-6"><?= $unit ?></small><?php else: ?>Tidak tersedia<?php endif; ?></strong>
            </div>
            <div>
                <span>Persentase error</span>
                <strong id="errorValue" class="fs-4 text-<?= $evaluationTone ?>"><?= $realizationAvailable ? number_format((float) $evaluation['error_percentage'], 2, ',', '.').'%' : 'Tidak tersedia' ?></strong>
            </div>
        </section>

        <section class="material-detail-section">
            <div class="material-detail-section-heading">
                <div>
                    <h2>Informasi Data</h2>
                </div>
            </div>
            <div class="forecast-info-panel">
                <div class="forecast-info-row">
                    <span class="forecast-info-icon rounded-circle bg-primary text-white"><i class="fas fa-user"></i></span>
                    <div><div class="forecast-detail-kicker">Diunggah oleh</div><div class="fw-semibold"><?= $escape(($record['uploader_name'] ?? '') ?: 'Tidak tersedia') ?></div></div>
                </div>
                <div class="forecast-info-row">
                    <span class="forecast-info-icon"><i class="far fa-clock"></i></span>
                    <div><div class="forecast-detail-kicker">Update terakhir</div><div class="fw-semibold"><?= $escape($record['updated_at'] ?: 'Tidak tersedia') ?></div></div>
                </div>
                <div class="forecast-info-row">
                    <span class="forecast-info-icon"><i class="fas fa-user-pen"></i></span>
                    <div><div class="forecast-detail-kicker">Diubah oleh</div><div class="fw-semibold"><?= $escape(($record['updated_by_name'] ?? '') ?: 'Belum ada perubahan') ?></div></div>
                </div>
                <?php
                $displayNotes = trim((string) ($record['notes'] ?? ''));
                if (!empty($is_ai_generated)) {
                    $displayNotes = 'Data dibuat dari Forecast AI';
                }
                ?>
                <div class="forecast-info-row">
                    <span class="forecast-info-icon"><i class="far fa-sticky-note"></i></span>
                    <div class="flex-grow-1"><div class="forecast-detail-kicker">Catatan</div><div class="fw-semibold"><?= nl2br($escape($displayNotes ?: 'Tidak ada catatan.')) ?></div></div>
                </div>
            </div>
        </section>

        <?php
        $explain = is_array($forecast_explanation ?? null) ? $forecast_explanation : null;
        $salesPatternInfo = is_array($sales_pattern ?? null) ? $sales_pattern : null;
        $patternTargetMm = substr((string) $periodValue, 5, 2);
        ?>

        <section class="material-detail-section" id="forecastExplanationSection">
            <div class="material-detail-section-heading">
                <div>
                    <h2>Penjelasan Forecast</h2>
                    <p>Dari mana angka forecast ini berasal dan kenapa naik atau turun.</p>
                </div>
            </div>
            <div class="forecast-detail-card fx-card">
                <?php if ($explain !== null): ?>
                    <?php
                    $heroCmp = $explain['comparisons'][0] ?? null;
                    $heroDir = (string) ($heroCmp['direction'] ?? 'flat');
                    $heroWord = $heroDir === 'up' ? 'Naik' : ($heroDir === 'down' ? 'Turun' : 'Relatif sama');
                    $heroIcon = $heroDir === 'up' ? 'fa-caret-up' : ($heroDir === 'down' ? 'fa-caret-down' : 'fa-equals');
                    $stepCount = count($explain['steps'] ?? []);
                    $stepCols = $stepCount <= 4 ? max(1, $stepCount) : 3;
                    ?>
                    <div class="fx-hero" title="<?= $escape((string) $explain['headline']) ?>">
                        <div class="fx-hero-value"><?= number_format($forecastValue, 0, ',', '.') ?><small><?= $unit ?></small></div>
                        <?php if ($heroCmp !== null): ?>
                            <span class="fx-hero-pill is-<?= $escape($heroDir) ?>">
                                <i class="fas <?= $heroIcon ?>"></i><?= $escape($heroWord) ?> dibanding <?= $escape(lcfirst((string) $heroCmp['title'])) ?> (<?= number_format((float) $heroCmp['value'], 0, ',', '.') ?> <?= $unit ?>)
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($explain['comparisons'])): ?>
                        <div class="fx-compare-grid">
                            <?php foreach ($explain['comparisons'] as $cmp): ?>
                                <?php
                                $cmpDir = (string) ($cmp['direction'] ?? 'flat');
                                $cmpIcon = $cmpDir === 'up' ? 'fa-caret-up' : ($cmpDir === 'down' ? 'fa-caret-down' : 'fa-equals');
                                ?>
                                <div class="fx-compare-card">
                                    <span class="fx-compare-title"><?= $escape((string) $cmp['title']) ?></span>
                                    <strong><?= number_format((float) $cmp['value'], 0, ',', '.') ?> <small><?= $unit ?></small></strong>
                                    <span class="fx-compare-diff is-<?= $escape($cmpDir) ?>">
                                        <i class="fas <?= $cmpIcon ?> me-1"></i><?= $escape((string) $cmp['diff_text']) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="fx-subtitle">Langkah perhitungan</div>
                    <ol class="fx-steps" style="--fx-cols: <?= $stepCols ?>">
                        <?php foreach ($explain['steps'] as $stepIndex => $step): ?>
                            <li class="<?= !empty($step['is_final']) ? 'is-final' : '' ?>">
                                <div class="fx-step-top">
                                    <span class="fx-step-num"><?= (int) $stepIndex + 1 ?></span>
                                    <span class="fx-step-result"><?= $escape((string) $step['result']) ?></span>
                                </div>
                                <div class="fx-step-title"><?= $escape((string) $step['title']) ?></div>
                                <div class="fx-step-formula"><?= $escape((string) $step['formula']) ?></div>
                                <?php if (!empty($step['evidence'])): ?>
                                    <div class="fx-step-evidence"><?= $escape((string) $step['evidence']) ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>

                    <?php if (!empty($explain['reasons'])): ?>
                        <div class="fx-reasons-box">
                            <div class="fx-subtitle">Kenapa berbeda dengan bulan sebelumnya</div>
                            <ul class="fx-reasons">
                                <?php foreach ($explain['reasons'] as $reason): ?>
                                    <li><?= $escape((string) $reason) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="text-secondary small">Belum ada histori penjualan yang bisa dipakai untuk menjelaskan angka forecast ini.</div>
                <?php endif; ?>

                <div class="fx-eval">
                    <span class="fx-eval-label">Evaluasi realisasi:</span>
                    <span class="forecast-insight-eval-text"><?= $escape($evaluation['insight'] ?? '') ?></span>
                </div>
            </div>
        </section>

        <?php if ($salesPatternInfo !== null && !empty($salesPatternInfo['months'])): ?>
        <?php
        $patTone = (string) ($salesPatternInfo['tone'] ?? 'secondary');
        $patIsWeighted = !empty($salesPatternInfo['uses_weights']);
        ?>
        <section class="material-detail-section" id="salesPatternSection">
            <div class="material-detail-section-heading">
                <div>
                    <h2>Pola Penjualan Bulanan</h2>
                    <p>Peluang produk laku di tiap bulan, dari <?= (int) ($salesPatternInfo['window_months'] ?? 0) ?> bulan histori terakhir.</p>
                </div>
            </div>
            <div class="forecast-detail-card fx-card">
                <div class="sp-head">
                    <span class="forecast-detail-pill py-1 px-2 small bg-<?= $escape($patTone) ?>-subtle text-<?= $escape($patTone === 'warning' ? 'warning-emphasis' : ($patTone === 'light' ? 'secondary' : $patTone)) ?> fw-semibold">
                        <i class="far fa-calendar-alt"></i><?= $escape((string) ($salesPatternInfo['label'] ?? '')) ?>
                    </span>
                    <span class="small text-secondary"><?= $escape((string) ($salesPatternInfo['description'] ?? '')) ?></span>
                </div>

                <div class="sales-pattern-grid">
                    <?php foreach ($salesPatternInfo['months'] as $pmm => $pInfo): ?>
                        <?php
                        $pProb = (float) ($pInfo['prob'] ?? 0);
                        $pClass = !empty($pInfo['is_peak']) ? 'is-peak' : ($pProb > 0 ? 'is-low' : 'is-empty');
                        ?>
                        <div class="sales-pattern-cell <?= $pClass ?> <?= $pmm === $patternTargetMm ? 'is-target' : '' ?>"
                            title="Laku <?= (int) ($pInfo['sold'] ?? 0) ?> dari <?= (int) ($pInfo['obs'] ?? 0) ?> tahun<?= $patIsWeighted ? ' · bobot forecast '.number_format((float) ($pInfo['weight'] ?? 1), 2, ',', '.').'×' : '' ?>">
                            <div class="sales-pattern-month"><?= $escape((string) ($pInfo['label'] ?? $pmm)) ?></div>
                            <div class="sales-pattern-prob"><?= number_format($pProb * 100, 0, ',', '.') ?>%</div>
                            <div class="sales-pattern-qty"><?= (float) ($pInfo['avg_when_sold'] ?? 0) > 0 ? '±'.number_format((float) $pInfo['avg_when_sold'], 0, ',', '.') : '—' ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="sp-legend">
                    <span><i class="sp-dot is-peak"></i>Biasa laku (≥ 60% tahun)</span>
                    <span><i class="sp-dot is-low"></i>Kadang laku</span>
                    <span><i class="sp-dot is-empty"></i>Tidak pernah laku</span>
                    <span>Angka bawah = rata-rata qty saat laku (<?= $unit ?>)</span>
                </div>

                <?php if ($explain !== null && !empty($explain['history_rows'])): ?>
                    <?php
                    $patMonthsInfo = $explain['pattern_months'] ?? [];
                    $tMm = (string) $explain['target_month'];
                    $tInfo = $patMonthsInfo[$tMm] ?? [];
                    ?>
                    <details class="sp-evidence">
                        <summary>Lihat bukti histori bulanan</summary>
                        <p class="small text-secondary mt-2 mb-2">
                            Contoh kolom <?= $escape((string) $explain['target_month_name']) ?>: laku <?= (int) ($tInfo['sold'] ?? 0) ?> dari <?= (int) ($tInfo['obs'] ?? 0) ?> tahun = <?= number_format(((float) ($tInfo['prob'] ?? 0)) * 100, 0, ',', '.') ?>%.
                            Yang dihitung hanya periode <?= $escape((string) $explain['window_label']) ?>; sel abu-abu di luar periode itu.
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle text-center sales-history-matrix mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-start">Tahun</th>
                                        <?php foreach ($patMonthsInfo as $hmm => $hInfo): ?>
                                            <th class="<?= $hmm === $tMm ? 'is-target' : '' ?>"><?= $escape((string) ($hInfo['label'] ?? $hmm)) ?></th>
                                        <?php endforeach; ?>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($explain['history_rows'] as $hRow): ?>
                                        <tr>
                                            <td class="text-start fw-semibold"><?= (int) $hRow['year'] ?></td>
                                            <?php foreach ($hRow['cells'] as $hmm => $cell): ?>
                                                <?php if ($cell === null): ?>
                                                    <td class="text-muted <?= $hmm === $tMm ? 'is-target' : '' ?>">–</td>
                                                <?php else: ?>
                                                    <?php $cellQty = (float) $cell['qty']; ?>
                                                    <td class="<?= $cell['in_window'] ? ($cellQty > 0 ? 'is-sold' : 'is-zero') : 'is-outside' ?> <?= $hmm === $tMm ? 'is-target' : '' ?>"><?= $cellQty > 0 ? number_format($cellQty, 0, ',', '.') : '0' ?></td>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            <td class="text-end fw-semibold"><?= number_format((float) $hRow['total'], 0, ',', '.') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="fw-semibold">
                                        <td class="text-start">Laku</td>
                                        <?php foreach ($patMonthsInfo as $hmm => $hInfo): ?>
                                            <td class="<?= $hmm === $tMm ? 'is-target' : '' ?>"><?= (int) ($hInfo['sold'] ?? 0) ?>/<?= (int) ($hInfo['obs'] ?? 0) ?></td>
                                        <?php endforeach; ?>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>
        <?php if ($editing): ?></form>
        <script>
        (() => {
            const input = document.getElementById('forecastQuantity');
            if (!input) return;
            const unit = <?= json_encode($unit) ?>;
            const forecastMonthData = <?= json_encode($forecast_month_data ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const realizationMonthData = <?= json_encode($realization_month_data ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const realizationAvailable = <?= json_encode($realizationAvailable) ?>;
            const realizationStatusMessage = <?= json_encode($realizationStatusMessage) ?>;
            const currentMonth = <?= json_encode($currentMonth) ?>;
            const monthNames = <?= json_encode($monthNames, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const periodInput = document.getElementById('forecastPeriod');
            const periodLabel = document.getElementById('forecastPeriodLabel');
            const headerPeriod = document.getElementById('forecastHeaderPeriod');
            const calendarYearLabel = document.getElementById('forecastCalendarYear');
            const monthButtons = Array.from(document.querySelectorAll('#forecastMonthGrid [data-month]'));
            const monthPicker = document.getElementById('forecastMonthPicker');
            const periodTrigger = document.getElementById('forecastPeriodTrigger');
            const badge = document.getElementById('evaluationBadge');
            const diff = document.getElementById('differenceValue');
            const error = document.getElementById('errorValue');
            const bar = document.getElementById('forecastBar');
            const realizationDisplay = document.getElementById('realizationQuantity');
            const realizationBar = document.getElementById('realizationBar');
            const insight = document.querySelector('.forecast-insight-eval-text') || document.querySelector('.forecast-insight .text-secondary');
            const fmt = value => Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
            const draftForecastValues = { ...forecastMonthData, [periodInput.value]: Number(input.value) };
            let selectedPeriod = periodInput.value;
            let calendarYear = Number(selectedPeriod.slice(0, 4));
            let actual = Object.prototype.hasOwnProperty.call(realizationMonthData, selectedPeriod)
                ? Number(realizationMonthData[selectedPeriod])
                : null;

            const updateEvaluation = () => {
                const forecast = Math.max(0, Number(input.value) || 0);
                if (actual === null) {
                    badge.className = 'forecast-detail-pill bg-secondary-subtle text-secondary fw-semibold';
                    badge.innerHTML = '<i class="fas fa-chart-line"></i>Tidak tersedia';
                    diff.className = 'fs-4 fw-bold text-secondary';
                    diff.textContent = 'Tidak tersedia';
                    error.className = 'fs-4 fw-bold text-secondary';
                    error.textContent = 'Tidak tersedia';
                    realizationDisplay.textContent = 'Tidak tersedia';
                    bar.style.width = '0%';
                    realizationBar.style.width = '0%';
                    realizationBar.classList.remove('bg-success', 'bg-forecast-mismatch');
                    realizationBar.classList.add('bg-secondary');
                    if (insight) {
                        insight.textContent = realizationStatusMessage || 'Belum ada data realisasi penjualan di BigQuery untuk periode ini.';
                    }
                    return;
                }
                const delta = forecast - actual;
                const denominator = Math.max(forecast, actual);
                const pct = denominator > 0 ? Math.abs(delta) / denominator * 100 : 0;
                const label = delta > 0 ? 'Overforecast' : (delta < 0 ? 'Underforecast' : 'Sesuai');
                const tone = delta > 0 ? 'danger' : (delta < 0 ? 'warning' : 'success');
                const text = delta > 0 ? 'Prediksi lebih tinggi daripada realisasi. Tinjau kembali pola tren dan asumsi musiman.' : (delta < 0 ? 'Realisasi melampaui prediksi. Tinjau kapasitas dan perbarui proyeksi periode berikutnya.' : 'Prediksi sesuai dengan realisasi. Pertahankan pemantauan pola permintaan.');
                badge.className = `forecast-detail-pill bg-${tone}-subtle text-${tone} fw-semibold`;
                badge.innerHTML = '<i class="fas fa-chart-line"></i>' + label;
                diff.className = `fs-4 fw-bold text-${tone}`;
                diff.innerHTML = `${delta > 0 ? '+' : ''}${fmt(delta)} <small class="fs-6">${unit}</small>`;
                error.className = `fs-4 fw-bold text-${tone}`;
                error.textContent = fmt(pct) + '%';
                bar.style.width = (denominator > 0 ? forecast / denominator * 100 : 0) + '%';
                realizationBar.style.width = (denominator > 0 ? actual / denominator * 100 : 0) + '%';
                realizationBar.classList.remove('bg-secondary');
                realizationBar.classList.toggle('bg-success', delta === 0);
                realizationBar.classList.toggle('bg-forecast-mismatch', delta !== 0);
                if (insight) {
                    insight.textContent = text;
                }
            };

            const renderCalendar = () => {
                calendarYearLabel.textContent = calendarYear;
                monthButtons.forEach(button => {
                    const month = `${calendarYear}-${button.dataset.month}`;
                    const hasData = Number(forecastMonthData[month] || 0) > 0;
                    button.classList.toggle('is-selected', month === selectedPeriod);
                    button.classList.toggle('is-current', month === currentMonth);
                    button.classList.toggle('has-data', hasData);
                    button.setAttribute('aria-pressed', month === selectedPeriod ? 'true' : 'false');
                    const monthIndex = Number(button.dataset.month) - 1;
                    button.setAttribute('aria-label', `${monthNames[monthIndex]} ${calendarYear}${hasData ? ', sudah ada data forecast' : ''}`);
                });
            };

            const selectPeriod = period => {
                selectedPeriod = period;
                calendarYear = Number(period.slice(0, 4));
                periodInput.value = period;
                const monthIndex = Number(period.slice(5, 7)) - 1;
                const label = `${monthNames[monthIndex]} ${calendarYear}`;
                periodLabel.textContent = label;
                headerPeriod.textContent = label;
                input.value = Number(draftForecastValues[period] || 0);
                actual = Object.prototype.hasOwnProperty.call(realizationMonthData, period)
                    ? Number(realizationMonthData[period])
                    : null;
                realizationDisplay.textContent = actual === null
                    ? 'Tidak tersedia'
                    : `${Number(actual).toLocaleString('id-ID', { maximumFractionDigits: 0 })} ${unit}`;
                renderCalendar();
                updateEvaluation();
                periodTrigger.setAttribute('aria-expanded', 'false');
                monthPicker.classList.add('is-collapsed');
            };

            input.addEventListener('input', () => {
                draftForecastValues[selectedPeriod] = Number(input.value) || 0;
                updateEvaluation();
            });
            monthButtons.forEach(button => {
                button.addEventListener('click', () => {
                    selectPeriod(`${calendarYear}-${button.dataset.month}`);
                });
            });
            document.getElementById('forecastPreviousYear').addEventListener('click', () => {
                if (calendarYear > 1000) {
                    calendarYear--;
                    renderCalendar();
                }
            });
            document.getElementById('forecastNextYear').addEventListener('click', () => {
                if (calendarYear < 9999) {
                    calendarYear++;
                    renderCalendar();
                }
            });
            document.getElementById('forecastCurrentMonth').addEventListener('click', () => {
                selectPeriod(currentMonth);
            });
            periodTrigger.addEventListener('click', () => {
                const expanded = periodTrigger.getAttribute('aria-expanded') === 'true';
                periodTrigger.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                monthPicker.classList.toggle('is-collapsed', expanded);
            });
            renderCalendar();
        })();
        </script>
        <?php endif; ?>
    <?php else: ?>
    <?php
    $saleMonth = (string) ($record['sale_month'] ?? '');
    $saleMonthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $saleMonthIndex = (int) substr($saleMonth, 5, 2) - 1;
    $saleMonthLabel = isset($saleMonthNames[$saleMonthIndex])
        ? $saleMonthNames[$saleMonthIndex].' '.substr($saleMonth, 0, 4)
        : $saleMonth;
    $salesDocumentTypes = $sales_document_types ?? [];
    $salesDocumentTypeLabels = [];
    if (in_array('quotation', $salesDocumentTypes, true)) {
        $salesDocumentTypeLabels[] = 'Quotation';
    }
    if (in_array('sales_order', $salesDocumentTypes, true)) {
        $salesDocumentTypeLabels[] = 'Sales Order';
    }
    $salesDocumentTypeLabel = implode(' & ', $salesDocumentTypeLabels);
    $salesDocuments = $sales_documents ?? [];
    $salesSummaryQuantity = (float) ($sales_summary_quantity ?? 0);
    $salesSummaryTotal = (float) ($sales_summary_total ?? 0);
    ?>
    <style>
        .sales-document-detail { color: #17233c; }
        .sales-document-back { display: inline-flex; align-items: center; gap: .35rem; margin-bottom: 1.1rem; color: #2454de; font-size: .95rem; text-decoration: none; }
        .sales-document-back:hover { color: #173fb3; }
        .sales-document-heading { display: flex; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; margin-bottom: 1rem; border-bottom: 1px solid #dfe6f0; }
        .sales-document-code { display: inline-block; padding: .3rem .6rem; border-radius: .55rem; background: #dceaff; color: #2563eb; font-size: .9rem; font-weight: 700; }
        .sales-document-heading h1 { margin: .45rem 0 .4rem; color: #10233f; font-size: 1.7rem; font-weight: 750; }
        .sales-document-meta { display: flex; flex-wrap: wrap; gap: .5rem; }
        .sales-document-pill { display: inline-flex; align-items: center; padding: .42rem .8rem; border: 1px solid #d9e2f0; border-radius: 999px; background: #fff; color: #345071; font-size: .9rem; }
        .sales-document-pill-period { border-color: #d7e6ff; background: #e4efff; color: #2454de; }
        .sales-document-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; margin-bottom: 1.7rem; }
        .sales-document-summary-card { min-width: 0; min-height: 135px; padding: 1rem 1.1rem; border: 1px solid #dce4ef; border-radius: .8rem; background: #fff; }
        .sales-document-summary-card span { display: block; margin-bottom: .35rem; color: #62728c; font-size: 1rem; }
        .sales-document-summary-card strong { display: block; min-height: 1.5rem; color: #10233f; font-size: 1.35rem; font-weight: 750; }
        .sales-document-summary-card .sales-document-needs-value { color: #10233f; }
        .sales-document-list-heading { margin-bottom: .55rem; }
        .sales-document-list-heading h2 { margin: 0; color: #10233f; font-size: 1.3rem; font-weight: 750; }
        .sales-document-list-heading p { margin: .15rem 0 0; color: #62728c; font-size: 1rem; }
        .sales-document-list-card { overflow: hidden; border: 1px solid #dce4ef; border-radius: .8rem; background: #fff; }
        .sales-document-controls { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .8rem .9rem; border-bottom: 1px solid #dce4ef; }
        .sales-document-filters { display: inline-flex; gap: .15rem; padding: .18rem; border: 1px solid #dce4ef; border-radius: .55rem; background: #f7f9fc; }
        .sales-document-filter { padding: .4rem .75rem; border: 0; border-radius: .4rem; background: transparent; color: #566984; font-size: .9rem; }
        .sales-document-filter.is-active { background: #fff; color: #2454de; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
        .sales-document-search { width: min(280px, 48%); padding: .55rem .75rem; border: 1px solid #dce4ef; border-radius: .5rem; font-size: .9rem; }
        .sales-document-table-wrap { overflow-x: auto; }
        .sales-document-table { width: 100%; min-width: 760px; margin: 0; border-collapse: collapse; font-size: .9rem; }
        .sales-document-table th { padding: .75rem .8rem; border-bottom: 1px solid #dce4ef; background: #f8fafc; color: #52647e; font-size: .82rem; font-weight: 600; white-space: nowrap; }
        .sales-document-table td { padding: .8rem; border-bottom: 1px solid #dce4ef; color: #17233c; vertical-align: middle; }
        .sales-document-table tfoot td { border-bottom: 0; background: #f8fafc; font-weight: 750; }
        .sales-document-number { color: #112b53; font-weight: 650; }
        .sales-document-customer { white-space: nowrap; }
        .sales-document-kind { display: inline-block; padding: .28rem .65rem; border-radius: 999px; background: #fff2c7; color: #8a5a00; font-size: .82rem; font-weight: 650; }
        .sales-document-kind.is-order { background: #d3f8e8; color: #08734a; }
        @media (max-width: 767.98px) {
            .sales-document-detail { padding: 1rem !important; }
            .sales-document-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .sales-document-controls { align-items: flex-start; flex-direction: column; }
            .sales-document-search { width: 100%; }
        }
        @media (max-width: 420px) { .sales-document-summary { grid-template-columns: 1fr; } }
    </style>

    <header class="sales-document-heading">
        <div>
            <span class="sales-document-code"><?= $escape($record['product_code'] ?? '') ?></span>
            <h1><?= $escape($record['product_name'] ?? '') ?></h1>
            <div class="sales-document-meta">
                <span class="sales-document-pill sales-document-pill-period"><?= $escape($saleMonthLabel) ?></span>
                <?php if ($salesDocumentTypeLabel !== ''): ?>
                    <span class="sales-document-pill"><?= $escape($salesDocumentTypeLabel) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <section class="sales-document-summary" aria-label="Ringkasan kebutuhan sales">
        <div class="sales-document-summary-card">
            <span>Kebutuhan sales</span>
            <strong class="sales-document-needs-value"><?= number_format($salesSummaryQuantity, 0, ',', '.') ?> <?= $escape($record['product_unit'] ?? '') ?></strong>
        </div>
        <div class="sales-document-summary-card">
            <span>Realisasi</span>
            <strong></strong>
        </div>
        <div class="sales-document-summary-card">
            <span>Selisih</span>
            <strong></strong>
        </div>
        <div class="sales-document-summary-card">
            <span>Persentase error</span>
            <strong></strong>
        </div>
    </section>

    <section>
        <div class="sales-document-list-heading">
            <h2>Daftar Dokumen</h2>
            <p>Quotation dan Sales Order yang memuat material <?= $escape($record['product_code'] ?? '') ?>.</p>
        </div>
        <div class="sales-document-list-card" id="salesDocumentList">
            <div class="sales-document-controls">
                <div class="sales-document-filters" role="group" aria-label="Filter jenis dokumen">
                    <button type="button" class="sales-document-filter is-active" data-sales-document-filter="all" aria-pressed="true">Semua</button>
                    <button type="button" class="sales-document-filter" data-sales-document-filter="quotation" aria-pressed="false">Quotation</button>
                    <button type="button" class="sales-document-filter" data-sales-document-filter="sales_order" aria-pressed="false">SO</button>
                </div>
                <input type="search" class="sales-document-search" id="salesDocumentSearch" placeholder="Cari pelanggan atau dokumen" aria-label="Cari pelanggan atau dokumen">
            </div>
            <div class="sales-document-table-wrap">
                <table class="sales-document-table">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nomor Pelanggan</th>
                            <th>Nama Pelanggan</th>
                            <th>Dokumen</th>
                            <th>Jenis</th>
                            <th class="text-end">Total Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salesDocuments as $documentIndex => $document): ?>
                            <?php
                            $documentKind = $document['doc_type'] === 'sales_order' || $document['status'] === 'confirmed_so'
                                ? 'sales_order'
                                : 'quotation';
                            $documentAmount = (float) $document['total_amount'];
                            ?>
                            <tr
                                data-sales-document-row
                                data-document-kind="<?= $escape($documentKind) ?>"
                                data-customer-name="<?= $escape($document['customer_name']) ?>"
                                data-document-number="<?= $escape($document['doc_number']) ?>"
                                data-total-value="<?= $escape($documentAmount) ?>"
                            >
                                <td><span data-row-number><?= $documentIndex + 1 ?></span></td>
                                <td></td>
                                <td class="sales-document-customer"><?= $escape($document['customer_name']) ?></td>
                                <td class="sales-document-number"><?= $escape($document['doc_number']) ?></td>
                                <td><span class="sales-document-kind <?= $documentKind === 'sales_order' ? 'is-order' : '' ?>"><?= $documentKind === 'sales_order' ? 'SO' : 'Quotation' ?></span></td>
                                <td class="text-end">Rp <?= number_format($documentAmount, 0, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr data-sales-document-no-results hidden>
                            <td colspan="6" class="text-center text-muted py-3">Tidak ada dokumen yang sesuai dengan pencarian.</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" class="text-end">Total</td>
                            <td class="text-end" id="salesDocumentTotalValue">Rp <?= number_format($salesSummaryTotal, 0, ',', '.') ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </section>
    <script>
    (() => {
        const list = document.getElementById('salesDocumentList');
        if (!list) return;
        const rows = Array.from(list.querySelectorAll('[data-sales-document-row]'));
        const search = document.getElementById('salesDocumentSearch');
        const filters = Array.from(list.querySelectorAll('[data-sales-document-filter]'));
        const noResults = list.querySelector('[data-sales-document-no-results]');
        const totalValue = document.getElementById('salesDocumentTotalValue');
        let activeFilter = 'all';
        const formatAmount = amount => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(amount);

        const updateRows = () => {
            const query = search.value.trim().toLocaleLowerCase('id-ID');
            let visibleCount = 0;
            let visibleTotal = 0;
            rows.forEach(row => {
                const searchableText = `${row.dataset.customerName} ${row.dataset.documentNumber}`.toLocaleLowerCase('id-ID');
                const matchesFilter = activeFilter === 'all' || row.dataset.documentKind === activeFilter;
                const matchesSearch = query === '' || searchableText.includes(query);
                const visible = matchesFilter && matchesSearch;
                row.hidden = !visible;
                if (visible) {
                    visibleCount++;
                    visibleTotal += Number(row.dataset.totalValue) || 0;
                    row.querySelector('[data-row-number]').textContent = String(visibleCount);
                }
            });
            noResults.hidden = visibleCount > 0;
            totalValue.textContent = `Rp ${formatAmount(visibleTotal)}`;
        };

        filters.forEach(button => button.addEventListener('click', () => {
            activeFilter = button.dataset.salesDocumentFilter;
            filters.forEach(filter => {
                const selected = filter === button;
                filter.classList.toggle('is-active', selected);
                filter.setAttribute('aria-pressed', String(selected));
            });
            updateRows();
        }));
        search.addEventListener('input', updateRows);
        updateRows();
    })();
    </script>
    <?php endif; ?>
</div>

@include('layouts.footer')
