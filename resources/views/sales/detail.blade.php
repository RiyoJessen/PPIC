@php
$record = $record ?? [];
$isForecast = ($source ?? '') === 'forecast';
$pageTitle = $isForecast ? 'Detail Forecast Sales' : 'Detail Dokumen Sales';
$backYear = (int) substr((string) ($record['period'] ?? $record['sale_month'] ?? date('Y-m')), 0, 4);
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
@endphp
@include('layouts.header')

<div class="<?= $isForecast ? 'material-detail-page forecast-detail-page' : 'container-fluid py-4 forecast-detail-page' ?> <?= !empty($_GET['edit']) && $_GET['edit'] === '1' ? 'is-editing' : '' ?>">
    <a href="/forecast-sales?section=needs&amp;year=<?= $backYear ?>" class="<?= $isForecast ? 'material-detail-back' : 'btn btn-outline-secondary btn-sm mb-3' ?>">
        <i class="fas fa-arrow-left me-1"></i> Kembali ke Sales &amp; Forecast
    </a>

    <?php if ($isForecast): ?>
        <?php
        $forecastValue = (float) ($evaluation['forecast_quantity'] ?? 0);
        $realizationValue = (float) ($evaluation['realization_quantity'] ?? 0);
        $chartMax = max($forecastValue, $realizationValue, 1);
        $forecastWidth = min(100, ($forecastValue / $chartMax) * 100);
        $realizationWidth = min(100, ($realizationValue / $chartMax) * 100);
        $evaluationName = (string) ($evaluation['evaluation'] ?? 'Sesuai');
        $evaluationTone = $evaluationName === 'Overforecast' ? 'danger' : ($evaluationName === 'Underforecast' ? 'warning' : 'success');
        $periodLabel = date('F Y', strtotime(($record['period'] ?? date('Y-m')) . '-01'));
        $unit = $escape($evaluation['product_unit'] ?? '');
        $editing = (($_GET['edit'] ?? '') === '1');
        $productId = (int) ($record['product_id'] ?? 0);
        $forecastId = (int) ($_GET['id'] ?? 0);
        $periodValue = (string) ($record['period'] ?? '');
        ?>
        <style>
            .forecast-detail-card { border: 1px solid #e5eaf2; border-radius: 16px; background: #fff; }
            .forecast-detail-kicker { color: #748096; font-size: .95rem; }
            .forecast-detail-pill { display: inline-flex; align-items: center; gap: .45rem; padding: .42rem .8rem; border-radius: 999px; font-size: .9rem; }
            .forecast-detail-bar { height: 12px; background: #edf0f5; border-radius: 999px; overflow: hidden; }
            .forecast-detail-bar > span { display: block; height: 100%; border-radius: inherit; }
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
            .forecast-edit-only { display: none !important; }
            .forecast-detail-page.is-editing .forecast-edit-only { display: block !important; }
            .forecast-detail-page.is-editing .forecast-view-only { display: none !important; }
            @media (max-width: 991.98px) { .forecast-detail-page .forecast-detail-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            @media (max-width: 767.98px) {
                .forecast-info-panel { grid-template-columns: 1fr; }
                .forecast-detail-header-actions { align-items: flex-start; }
                .forecast-edit-toolbar { align-items: flex-start; }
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
                        <label class="forecast-detail-kicker" for="forecastPeriod">Periode</label>
                        <input id="forecastPeriod" type="month" name="period" class="form-control form-control-sm" value="<?= $escape($periodValue) ?>" required>
                        <span class="form-text">Nilai disimpan untuk bulan yang dipilih; data bulan lain tetap.</span>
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
            <div class="forecast-detail-card forecast-edit-toolbar">
                <div><strong><i class="fas fa-pen text-primary me-2"></i>Mode Edit</strong><div class="small text-muted">Kolom evaluasi dihitung otomatis. Simpan untuk menerapkan perubahan.</div></div>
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
                <strong><?= number_format($realizationValue, 0, ',', '.') ?> <?= $unit ?></strong>
                <div class="forecast-detail-bar"><span class="bg-secondary" style="width: <?= $realizationWidth ?>%"></span></div>
            </div>
            <div>
                <span>Selisih</span>
                <strong id="differenceValue" class="fs-4 text-<?= $evaluationTone ?>"><?= $evaluation['difference'] > 0 ? '+' : '' ?><?= number_format((float) $evaluation['difference'], 0, ',', '.') ?> <small class="fs-6"><?= $unit ?></small></strong>
            </div>
            <div>
                <span>Persentase error</span>
                <strong id="errorValue" class="fs-4 text-<?= $evaluationTone ?>"><?= number_format((float) $evaluation['error_percentage'], 2, ',', '.') ?>%</strong>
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
            const actual = <?= json_encode($realizationValue) ?>;
            const unit = <?= json_encode($unit) ?>;
            const badge = document.getElementById('evaluationBadge');
            const diff = document.getElementById('differenceValue');
            const error = document.getElementById('errorValue');
            const bar = document.getElementById('forecastBar');
            const insight = document.querySelector('.forecast-insight .text-secondary');
            const fmt = value => Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
            input.addEventListener('input', () => {
                const forecast = Math.max(0, Number(input.value) || 0);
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
                insight.textContent = text;
            });
        })();
        </script>
        <?php endif; ?>
    <?php else: ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0">
                <i class="<?= $isForecast ? 'fas fa-chart-line text-primary' : 'fas fa-file-invoice text-primary' ?> me-2"></i>
                <?= $isForecast ? 'Detail Forecast' : 'Detail Dokumen Sales' ?>
            </h5>
        </div>
        <div class="card-body p-3 p-md-4">
            <div class="row g-3">
                    <div class="col-12 col-md-6"><div class="text-muted small">Dokumen</div><div class="fw-semibold"><?= $escape($record['doc_number'] ?? '') ?></div></div>
                    <div class="col-12 col-md-6"><div class="text-muted small">Jenis</div><div class="fw-semibold"><?= ($record['doc_type'] ?? '') === 'sales_order' ? 'Sales Order (SO)' : 'Quotation' ?></div></div>
                    <div class="col-12 col-md-6"><div class="text-muted small">Nomor material</div><div class="fw-semibold"><?= $escape($record['product_code'] ?? '') ?></div></div>
                    <div class="col-12 col-md-6"><div class="text-muted small">Periode</div><div class="fw-semibold"><?= $escape($record['sale_month'] ?? '') ?></div></div>
                    <div class="col-12 col-md-6"><div class="text-muted small">Pelanggan</div><div class="fw-semibold"><?= $escape($record['customer_name'] ?? '') ?></div></div>
                    <div class="col-12 col-md-6"><div class="text-muted small">Total nilai</div><div class="fw-semibold">Rp <?= number_format((float) ($record['total_amount'] ?? 0), 0, ',', '.') ?></div></div>
                    <div class="col-12"><div class="text-muted small">Catatan</div><div><?= nl2br($escape($record['notes'] ?: 'Tidak ada catatan.')) ?></div></div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

@include('layouts.footer')
