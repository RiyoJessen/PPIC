@php
$record = $record ?? [];
$isForecast = ($source ?? '') === 'forecast';
$pageTitle = $isForecast ? 'Detail Forecast Sales' : 'Detail Dokumen Sales';
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
@endphp
@include('layouts.header')

<div class="<?= $isForecast ? 'material-detail-page forecast-detail-page' : 'container-fluid py-4 sales-document-detail' ?> <?= !empty($_GET['edit']) && $_GET['edit'] === '1' ? 'is-editing' : '' ?>">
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
            .forecast-insight { border-left: 3px solid #2563eb; }
            .forecast-insight .small { font-size: 1rem; line-height: 1.5; }
            .forecast-detail-page .material-detail-section-heading h2 { font-size: 1.3rem; }
            .forecast-detail-page .material-detail-section-heading p { font-size: 1rem; }
            .forecast-edit-toolbar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; padding: 1rem 1.25rem; margin-bottom: 1rem; }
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
                .forecast-edit-toolbar { align-items: flex-start; }
                .forecast-period-editor { grid-template-columns: 1fr; gap: .5rem; }
                .forecast-period-legend { padding-top: .5rem; }
            }
            @media (max-width: 479.98px) { .forecast-detail-page .forecast-detail-summary { grid-template-columns: 1fr; } }
        </style>

        <?php if ($editing): ?><form method="POST" action="/forecast-sales/update-detail" id="forecastEditForm"><?php endif; ?>
        <?php if ($editing): ?>
            <input type="hidden" name="id" value="<?= $forecastId ?>">
            <input type="hidden" name="old_period" value="<?= $escape($periodValue) ?>">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
        <?php endif; ?>

        <header class="material-detail-heading forecast-detail-heading">
            <div>
                <span class="material-detail-code"><?= $escape($record['product_code'] ?? '') ?></span>
                <h1><?= $escape($record['product_name'] ?? '') ?></h1>
                <div class="forecast-detail-header-meta">
                    <?php if ($editing): ?>
                        <span class="forecast-detail-pill bg-primary-subtle text-primary"><i class="far fa-calendar"></i><span id="forecastHeaderPeriod"><?= $escape($monthNames[$selectedMonthIndex] . ' ' . $calendarYear) ?></span></span>
                    <?php else: ?>
                        <span class="forecast-detail-pill bg-primary-subtle text-primary"><i class="far fa-calendar"></i><?= $escape($periodLabel) ?></span>
                        <span class="forecast-detail-pill border text-dark"><i class="far fa-file-alt"></i><?= $escape($record['method'] ?? '') ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="forecast-detail-header-actions">
                <?php if (!$editing): ?>
                    <a class="btn btn-primary" href="/forecast-sales/detail?source=forecast&amp;id=<?= $forecastId ?>&amp;period=<?= urlencode($periodValue) ?>&amp;edit=1"><i class="fas fa-pen me-2"></i>Edit Data</a>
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

        <?php if ($editing): ?>
            <div class="forecast-detail-card forecast-edit-toolbar">
                <div><strong><i class="fas fa-pen text-primary me-2"></i>Edit Data</strong><div class="small text-muted">Klik Simpan Perubahan untuk memperbarui data.</div></div>
                <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="/forecast-sales/detail?source=forecast&amp;id=<?= $forecastId ?>&amp;period=<?= urlencode($periodValue) ?>">Batal</a><button class="btn btn-success" type="submit"><i class="fas fa-check me-1"></i>Simpan Perubahan</button></div>
            </div>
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
                    <p>Riwayat sumber dan perubahan data forecast ini.</p>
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
                <div class="forecast-info-row">
                    <span class="forecast-info-icon"><i class="far fa-sticky-note"></i></span>
                    <div class="flex-grow-1"><div class="forecast-detail-kicker">Catatan</div><div class="fw-semibold forecast-view-only"><?= nl2br($escape($record['notes'] ?: 'Tidak ada catatan.')) ?></div><?php if ($editing): ?><textarea name="notes" class="form-control forecast-edit-only" rows="2"><?= $escape($record['notes'] ?? '') ?></textarea><?php endif; ?></div>
                </div>
            </div>
        </section>

        <section class="material-detail-section">
            <div class="material-detail-section-heading">
                <div>
                    <h2>AI Insight</h2>
                    <p>Analisis perbandingan forecast dan realisasi.</p>
                </div>
            </div>
            <div class="forecast-detail-card forecast-insight p-4">
                <div class="small text-secondary"><?= $escape($evaluation['insight'] ?? '') ?></div>
            </div>
        </section>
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
            const insight = document.querySelector('.forecast-insight .text-secondary');
            const fmt = value => Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
            const draftForecastValues = { ...forecastMonthData, [periodInput.value]: Number(input.value) };
            let selectedPeriod = periodInput.value;
            let calendarYear = Number(selectedPeriod.slice(0, 4));
            let actual = realizationAvailable && Object.prototype.hasOwnProperty.call(realizationMonthData, selectedPeriod)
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
                    insight.textContent = realizationStatusMessage || 'Realisasi BigQuery hanya dievaluasi untuk periode Mei–September 2026.';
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
                insight.textContent = text;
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
                actual = realizationAvailable && Object.prototype.hasOwnProperty.call(realizationMonthData, period)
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
        .sales-document-detail { max-width: 980px; margin: 0 auto; color: #17233c; background: #f1f5fb; }
        .sales-document-back { display: inline-flex; align-items: center; gap: .35rem; margin-bottom: 1.1rem; color: #2454de; font-size: .82rem; text-decoration: none; }
        .sales-document-back:hover { color: #173fb3; }
        .sales-document-heading { display: flex; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; margin-bottom: 1rem; border-bottom: 1px solid #dfe6f0; }
        .sales-document-code { display: inline-block; padding: .3rem .6rem; border-radius: .55rem; background: #dceaff; color: #2563eb; font-size: .9rem; font-weight: 700; }
        .sales-document-heading h1 { margin: .45rem 0 .4rem; color: #10233f; font-size: 1.45rem; font-weight: 750; }
        .sales-document-meta { display: flex; flex-wrap: wrap; gap: .45rem; }
        .sales-document-pill { display: inline-flex; align-items: center; padding: .28rem .65rem; border: 1px solid #d9e2f0; border-radius: 999px; background: #fff; color: #345071; font-size: .74rem; }
        .sales-document-pill-period { border-color: #d7e6ff; background: #e4efff; color: #2454de; }
        .sales-document-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .65rem; margin-bottom: 1.25rem; }
        .sales-document-summary-card { min-width: 0; min-height: 78px; padding: .75rem .85rem; border: 1px solid #dce4ef; border-radius: .8rem; background: #fff; }
        .sales-document-summary-card span { display: block; margin-bottom: .28rem; color: #62728c; font-size: .75rem; }
        .sales-document-summary-card strong { display: block; min-height: 1.5rem; color: #10233f; font-size: 1.1rem; font-weight: 750; }
        .sales-document-summary-card .sales-document-needs-value { color: #10233f; }
        .sales-document-list-heading { margin-bottom: .55rem; }
        .sales-document-list-heading h2 { margin: 0; color: #10233f; font-size: 1rem; font-weight: 750; }
        .sales-document-list-heading p { margin: .15rem 0 0; color: #62728c; font-size: .78rem; }
        .sales-document-list-card { overflow: hidden; border: 1px solid #dce4ef; border-radius: .8rem; background: #fff; }
        .sales-document-controls { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .65rem .75rem; border-bottom: 1px solid #dce4ef; }
        .sales-document-filters { display: inline-flex; gap: .15rem; padding: .18rem; border: 1px solid #dce4ef; border-radius: .55rem; background: #f7f9fc; }
        .sales-document-filter { padding: .3rem .65rem; border: 0; border-radius: .4rem; background: transparent; color: #566984; font-size: .72rem; }
        .sales-document-filter.is-active { background: #fff; color: #2454de; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
        .sales-document-search { width: min(230px, 48%); padding: .42rem .65rem; border: 1px solid #dce4ef; border-radius: .5rem; font-size: .75rem; }
        .sales-document-table-wrap { overflow-x: auto; }
        .sales-document-table { width: 100%; min-width: 680px; margin: 0; border-collapse: collapse; font-size: .75rem; }
        .sales-document-table th { padding: .55rem .65rem; border-bottom: 1px solid #dce4ef; background: #f8fafc; color: #52647e; font-size: .68rem; font-weight: 600; white-space: nowrap; }
        .sales-document-table td { padding: .58rem .65rem; border-bottom: 1px solid #dce4ef; color: #17233c; vertical-align: middle; }
        .sales-document-table tfoot td { border-bottom: 0; background: #f8fafc; font-weight: 750; }
        .sales-document-number { color: #112b53; font-weight: 650; }
        .sales-document-customer { white-space: nowrap; }
        .sales-document-kind { display: inline-block; padding: .2rem .55rem; border-radius: 999px; background: #fff2c7; color: #8a5a00; font-size: .67rem; font-weight: 650; }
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
