@php
$record = $record ?? [];
$isForecast = ($source ?? '') === 'forecast';
$pageTitle = $isForecast ? 'Detail Forecast Sales' : 'Detail Dokumen Sales';
$backYear = (int) substr((string) ($record['period'] ?? $record['sale_month'] ?? date('Y-m')), 0, 4);
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
@endphp
@include('layouts.header')

<div class="container-fluid py-4 forecast-detail-page <?= !empty($_GET['edit']) && $_GET['edit'] === '1' ? 'is-editing' : '' ?>">
    <a href="/forecast-sales?section=needs&amp;year=<?= $backYear ?>" class="btn btn-outline-secondary btn-sm mb-3">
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
            .forecast-detail-page { width: 100%; max-width: 1800px; margin-inline: auto; }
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
            .forecast-edit-only { display: none !important; }
            .forecast-detail-page.is-editing .forecast-edit-only { display: block !important; }
            .forecast-detail-page.is-editing .forecast-view-only { display: none !important; }
        </style>

        <div class="d-flex justify-content-end mb-3 forecast-view-only">
            <a class="btn btn-primary" href="/forecast-sales/detail?source=forecast&amp;id=<?= $forecastId ?>&amp;period=<?= urlencode($periodValue) ?>&amp;edit=1"><i class="fas fa-pen me-2"></i>Edit Data</a>
        </div>
        <?php if ($editing): ?><form method="POST" action="/forecast-sales/update-detail" id="forecastEditForm"><?php endif; ?>
        <?php if ($editing): ?>
            <input type="hidden" name="id" value="<?= $forecastId ?>">
            <input type="hidden" name="old_period" value="<?= $escape($periodValue) ?>">
            <div class="forecast-detail-card p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3 border-primary">
                <div><strong><i class="fas fa-pen text-primary me-2"></i>Mode Edit</strong><div class="small text-muted">Kolom evaluasi dihitung otomatis. Simpan untuk menerapkan perubahan.</div></div>
                <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="/forecast-sales/detail?source=forecast&amp;id=<?= $forecastId ?>&amp;period=<?= urlencode($periodValue) ?>">Batal</a><button class="btn btn-success" type="submit"><i class="fas fa-check me-1"></i>Simpan Perubahan</button></div>
            </div>
        <?php endif; ?>

        <section class="forecast-detail-card p-4 p-md-4 mb-3">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <div class="forecast-detail-kicker mb-1">Nomor Produk</div>
                    <div class="forecast-detail-code"><?= $escape($record['product_code'] ?? '') ?></div>
                    <div class="small text-muted"><?= $escape($record['product_name'] ?? '') ?></div>
                    <?php if ($editing): ?>
                        <input type="hidden" name="product_id" value="<?= $productId ?>">
                        <label class="small text-muted">Periode</label><input type="month" name="period" class="form-control" value="<?= $escape($periodValue) ?>" required>
                        <div class="form-text">Nilai disimpan untuk bulan yang dipilih; data bulan lain tetap.</div>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <span class="forecast-detail-pill bg-primary-subtle text-primary"><i class="far fa-calendar"></i><?= $escape($periodLabel) ?></span>
                        <span class="forecast-detail-pill border text-dark"><i class="far fa-file-alt"></i><?= $escape($record['method'] ?? '') ?></span>
                    </div>
                </div>
                <div class="text-md-end">
                    <div class="forecast-detail-kicker mb-2">Keterangan evaluasi</div>
                    <span id="evaluationBadge" class="forecast-detail-pill bg-<?= $evaluationTone ?>-subtle text-<?= $evaluationTone ?> fw-semibold"><i class="fas fa-chart-line"></i><?= $escape($evaluationName) ?></span>
                </div>
            </div>
        </section>

        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-8">
                <section class="forecast-detail-card h-100 p-4">
                    <h6 class="fw-bold mb-4">Evaluasi Forecast</h6>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1"><span class="forecast-detail-kicker">Forecast</span><strong><span class="forecast-view-only"><?= number_format($forecastValue, 0, ',', '.') ?></span><?php if ($editing): ?><input id="forecastQuantity" name="forecast_quantity" type="number" min="0" step="0.01" class="form-control form-control-sm forecast-edit-only" value="<?= $forecastValue ?>" required style="max-width:160px"><?php endif; ?> <?= $unit ?></strong></div>
                        <div class="forecast-detail-bar"><span id="forecastBar" class="bg-success" style="width: <?= $forecastWidth ?>%"></span></div>
                    </div>
                    <div class="mb-4">
                        <div class="d-flex justify-content-between mb-1"><span class="forecast-detail-kicker">Realisasi</span><strong><?= number_format($realizationValue, 0, ',', '.') ?> <?= $unit ?></strong></div>
                        <div class="forecast-detail-bar"><span class="bg-secondary" style="width: <?= $realizationWidth ?>%"></span></div>
                    </div>
                    <hr class="border-light-subtle">
                    <div class="row g-3 pt-1">
                        <div class="col-6"><div class="forecast-detail-kicker">Selisih</div><div id="differenceValue" class="fs-4 fw-bold text-<?= $evaluationTone ?>"><?= $evaluation['difference'] > 0 ? '+' : '' ?><?= number_format((float) $evaluation['difference'], 0, ',', '.') ?> <small class="fs-6"><?= $unit ?></small></div></div>
                        <div class="col-6"><div class="forecast-detail-kicker">Persentase error</div><div id="errorValue" class="fs-4 fw-bold text-<?= $evaluationTone ?>"><?= number_format((float) $evaluation['error_percentage'], 2, ',', '.') ?>%</div></div>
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
                        <span class="forecast-info-icon"><i class="fas fa-user-pen"></i></span>
                        <div><div class="forecast-detail-kicker">Diubah oleh</div><div class="fw-semibold"><?= $escape(($record['updated_by_name'] ?? '') ?: 'Belum ada perubahan') ?></div></div>
                    </div>
                    <div class="forecast-info-row">
                        <span class="forecast-info-icon"><i class="far fa-sticky-note"></i></span>
                        <div class="flex-grow-1"><div class="forecast-detail-kicker">Catatan</div><div class="fw-semibold forecast-view-only"><?= nl2br($escape($record['notes'] ?: 'Tidak ada catatan.')) ?></div><?php if ($editing): ?><textarea name="notes" class="form-control forecast-edit-only" rows="2"><?= $escape($record['notes'] ?? '') ?></textarea><?php endif; ?></div>
                    </div>
                </section>
            </div>
        </div>

        <section class="forecast-detail-card forecast-insight p-4">
            <h6 class="fw-bold mb-1">AI Insight</h6>
            <div class="small text-secondary"><?= $escape($evaluation['insight'] ?? '') ?></div>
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
