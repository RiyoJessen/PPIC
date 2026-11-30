@php
$record = $record ?? [];
$isForecast = ($source ?? '') === 'forecast';
$pageTitle = $isForecast ? 'Detail Forecast Sales' : 'Detail Dokumen Sales';
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
@endphp
@include('layouts.header')

<div class="container-fluid py-4" style="max-width: 1500px;">
    <a href="/forecast-sales?section=needs" class="btn btn-outline-secondary btn-sm mb-3">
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
        ?>
        <style>
            .forecast-detail-card { border: 1px solid #e5eaf2; border-radius: 16px; background: #fff; }
            .forecast-detail-kicker { color: #748096; font-size: .78rem; }
            .forecast-detail-code { color: #111827; font-size: clamp(1.8rem, 4vw, 2.35rem); font-weight: 800; letter-spacing: -.04em; }
            .forecast-detail-pill { display: inline-flex; align-items: center; gap: .45rem; padding: .42rem .8rem; border-radius: 999px; font-size: .78rem; }
            .forecast-detail-bar { height: 12px; background: #edf0f5; border-radius: 999px; overflow: hidden; }
            .forecast-detail-bar > span { display: block; height: 100%; border-radius: inherit; }
            .forecast-info-row { display: flex; gap: .75rem; padding: .85rem 0; border-bottom: 1px solid #f0f2f6; }
            .forecast-info-row:last-child { border-bottom: 0; padding-bottom: 0; }
            .forecast-info-icon { display: grid; place-items: center; width: 34px; height: 34px; flex: 0 0 34px; border-radius: 10px; background: #eef3ff; color: #2563eb; }
            .forecast-insight { border-left: 3px solid #2563eb; }
        </style>

        <section class="forecast-detail-card p-4 p-md-4 mb-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <div class="forecast-detail-kicker mb-1">Nomor material</div>
                    <div class="forecast-detail-code"><?= $escape($record['product_code'] ?? '') ?></div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <span class="forecast-detail-pill bg-primary-subtle text-primary"><i class="far fa-calendar"></i><?= $escape($periodLabel) ?></span>
                        <span class="forecast-detail-pill border text-dark"><i class="far fa-file-alt"></i><?= $escape($record['method'] ?? '') ?></span>
                    </div>
                </div>
                <div class="text-md-end">
                    <div class="forecast-detail-kicker mb-2">Keterangan evaluasi</div>
                    <span class="forecast-detail-pill bg-<?= $evaluationTone ?>-subtle text-<?= $evaluationTone ?> fw-semibold"><i class="fas fa-chart-line"></i><?= $escape($evaluationName) ?></span>
                </div>
            </div>
        </section>

        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-8">
                <section class="forecast-detail-card h-100 p-4">
                    <h6 class="fw-bold mb-4">Evaluasi Forecast</h6>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1"><span class="forecast-detail-kicker">Forecast</span><strong><?= number_format($forecastValue, 0, ',', '.') ?> <?= $unit ?></strong></div>
                        <div class="forecast-detail-bar"><span class="bg-success" style="width: <?= $forecastWidth ?>%"></span></div>
                    </div>
                    <div class="mb-4">
                        <div class="d-flex justify-content-between mb-1"><span class="forecast-detail-kicker">Realisasi</span><strong><?= number_format($realizationValue, 0, ',', '.') ?> <?= $unit ?></strong></div>
                        <div class="forecast-detail-bar"><span class="bg-secondary" style="width: <?= $realizationWidth ?>%"></span></div>
                    </div>
                    <hr class="border-light-subtle">
                    <div class="row g-3 pt-1">
                        <div class="col-6"><div class="forecast-detail-kicker">Selisih</div><div class="fs-4 fw-bold text-<?= $evaluationTone ?>"><?= $evaluation['difference'] > 0 ? '+' : '' ?><?= number_format((float) $evaluation['difference'], 0, ',', '.') ?> <small class="fs-6"><?= $unit ?></small></div></div>
                        <div class="col-6"><div class="forecast-detail-kicker">Persentase error</div><div class="fs-4 fw-bold text-<?= $evaluationTone ?>"><?= number_format((float) $evaluation['error_percentage'], 2, ',', '.') ?>%</div></div>
                    </div>
                </section>
            </div>
            <div class="col-12 col-lg-4">
                <section class="forecast-detail-card h-100 p-4">
                    <h6 class="fw-bold mb-2">Informasi Data</h6>
                    <div class="forecast-info-row">
                        <span class="forecast-info-icon rounded-circle bg-primary text-white"><i class="fas fa-user"></i></span>
                        <div><div class="forecast-detail-kicker">Diunggah oleh</div><div class="fw-semibold"><?= $escape(($record['uploader_name'] ?? '') ?: 'Tidak tersedia') ?></div></div>
                    </div>
                    <div class="forecast-info-row">
                        <span class="forecast-info-icon"><i class="far fa-clock"></i></span>
                        <div><div class="forecast-detail-kicker">Update terakhir</div><div class="fw-semibold"><?= $escape($record['updated_at'] ?: 'Tidak tersedia') ?></div></div>
                    </div>
                    <div class="forecast-info-row">
                        <span class="forecast-info-icon"><i class="far fa-sticky-note"></i></span>
                        <div><div class="forecast-detail-kicker">Catatan</div><div class="fw-semibold"><?= nl2br($escape($record['notes'] ?: 'Tidak ada catatan.')) ?></div></div>
                    </div>
                </section>
            </div>
        </div>

        <section class="forecast-detail-card forecast-insight p-4">
            <h6 class="fw-bold mb-1">AI Insight</h6>
            <div class="small text-secondary"><?= $escape($evaluation['insight'] ?? '') ?></div>
        </section>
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
