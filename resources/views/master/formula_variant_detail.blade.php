@php
$bomCode = $bom['version'] ?? $formula['formula_code'];
$productName = $product['name'] ?? $formula['product_name'];
$hasBom = $bom !== null;
$basis = $bom ? (float) $bom['batch_size'] : 0.0;
$sourcePercentage = (float) $total_source_fraction * 100;
$displayPercentage = $sourcePercentage;
if (!$formula && $basis > 0) {
    $displayPercentage = ((float) $total_batch_quantity / $basis) * 100;
}
$compositionComplete = abs($displayPercentage - 100) <= 0.01;
$itemCount = count($items);
$statusLabel = $bom
    ? ((int) $bom['is_active'] === 1 ? 'BOM aktif' : 'Alternatif / draf')
    : 'Formula katalog';
$createdBy = trim((string) ($bom['created_by_name'] ?? '')) ?: 'Tidak tersedia';
$updatedBy = trim((string) ($bom['updated_by_name'] ?? '')) ?: 'Belum ada perubahan';
$lastUpdated = !empty($bom['updated_at'])
    ? date('d-m-Y H:i', strtotime($bom['updated_at']))
    : (!empty($bom['created_at'])
        ? date('d-m-Y H:i', strtotime($bom['created_at']))
        : 'Tidak tersedia');
$changeNote = trim((string) ($bom['change_note'] ?? ''));
if ($changeNote === '' && $bom) {
    $changeNote = trim((string) ($bom['notes'] ?? ''));
}
$changeNote = $changeNote !== '' ? $changeNote : 'Tidak ada catatan.';
@endphp
@include('layouts.header')

<div class="material-detail-page formula-detail-page">
    <a href="<?= !empty($return_family) ? '/master/boms?family='.rawurlencode($return_family) : '/master/boms' ?>" class="material-detail-back">
        <i class="fas fa-arrow-left"></i> Kembali ke Data Formula
    </a>

    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code"><?= htmlspecialchars($bomCode) ?></span>
            <h1><?= htmlspecialchars($productName) ?></h1>
            <p>Rincian BOM dan formula produk.</p>
        </div>
        <span class="formula-status-badge <?= $bom && (int) $bom['is_active'] === 1 ? 'is-active' : 'is-draft' ?>">
            <?= htmlspecialchars($statusLabel) ?>
        </span>
    </header>

    <section class="material-detail-summary">
        <div>
            <span>Versi formula</span>
            <strong><?= htmlspecialchars($bomCode) ?></strong>
        </div>
        <div>
            <span>Basis batch (Kg)</span>
            <strong><?= $hasBom ? number_format($basis, 2, ',', '.') : 'Belum ditetapkan' ?></strong>
        </div>
        <div>
            <span>Total komposisi</span>
            <strong><?= number_format($displayPercentage, 4, ',', '.') ?>%</strong>
        </div>
        <div>
            <span>Jumlah bahan</span>
            <strong><?= $itemCount ?> bahan</strong>
        </div>
    </section>

    <?php if ($hasBom): ?>
        <section class="material-detail-section">
            <div class="material-detail-section-heading">
                <div>
                    <h2>Informasi BOM</h2>
                    <p>Status dan sumber formula yang digunakan.</p>
                </div>
            </div>
            <section class="material-detail-summary">
                <div><span>Status</span><strong><?= htmlspecialchars($statusLabel) ?></strong></div>
                <div><span>Sumber formula</span><strong><?= $formula ? htmlspecialchars($formula['formula_code']) : 'Input manual' ?></strong></div>
            </section>
        </section>
    <?php endif; ?>

    <section class="material-detail-section formula-information-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Informasi Data</h2>
                <p>Riwayat sumber dan perubahan data formula ini.</p>
            </div>
        </div>
        <div class="formula-info-panel">
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="fas fa-user"></i></span>
                <div><div class="formula-info-label">Dibuat oleh</div><div class="fw-semibold"><?= htmlspecialchars($createdBy) ?></div></div>
            </div>
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="far fa-clock"></i></span>
                <div><div class="formula-info-label">Update terakhir</div><div class="fw-semibold"><?= htmlspecialchars($lastUpdated) ?></div></div>
            </div>
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="fas fa-user-pen"></i></span>
                <div><div class="formula-info-label">Diubah oleh</div><div class="fw-semibold"><?= htmlspecialchars($updatedBy) ?></div></div>
            </div>
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="far fa-sticky-note"></i></span>
                <div class="flex-grow-1"><div class="formula-info-label">Catatan</div><div class="fw-semibold"><?= nl2br(htmlspecialchars($changeNote)) ?></div></div>
            </div>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Komposisi bahan</h2>
                <p><?= $formula ? 'Persentase sumber workbook dan jumlah bahan pada basis batch.' : 'Jumlah bahan yang digunakan per basis batch.' ?></p>
            </div>
            <span><?= $itemCount ?> bahan</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Bahan baku</th>
                            <th class="text-end">Jumlah per batch (Kg)</th>
                            <th class="text-end">Persentase sumber</th>
                            <th>Proporsi komposisi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php
                            $itemPercentage = $item['source_fraction'] !== null
                                ? (float) $item['source_fraction'] * 100
                                : ($basis > 0 && $item['quantity_per_batch'] !== null
                                    ? ((float) $item['quantity_per_batch'] / $basis) * 100
                                    : 0.0);
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($item['material_name']) ?></strong>
                                    <div class="material-storage-meta"><?= htmlspecialchars($item['material_code']) ?></div>
                                </td>
                                <td class="text-end font-monospace">
                                    <?= $item['quantity_per_batch'] !== null
                                        ? number_format((float) $item['quantity_per_batch'], 2, ',', '.')
                                        : '—' ?>
                                </td>
                                <td class="text-end font-monospace">
                                    <?= $item['source_fraction'] !== null
                                        ? number_format((float) $item['source_fraction'] * 100, 4, ',', '.') . '%'
                                        : ($basis > 0 ? number_format($itemPercentage, 4, ',', '.') . '%' : '—') ?>
                                </td>
                                <td>
                                    <div class="formula-composition-meter" role="img" aria-label="<?= htmlspecialchars($item['material_code']) ?> <?= number_format($itemPercentage, 4, ',', '.') ?> persen">
                                        <span style="width: <?= number_format(min(100, max(0, $itemPercentage)), 4, '.', '') ?>%"></span>
                                    </div>
                                    <?php if (!empty($item['notes'])): ?>
                                        <small class="material-storage-meta"><?= htmlspecialchars($item['notes']) ?></small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>Total</th>
                            <th class="text-end font-monospace">
                                <?= $hasBom ? number_format((float) $total_batch_quantity, 2, ',', '.') : '—' ?>
                            </th>
                            <th class="text-end font-monospace"><?= number_format($displayPercentage, 4, ',', '.') ?>%</th>
                            <th>
                                <span class="formula-composition-label <?= $compositionComplete ? 'is-matched' : 'is-mismatch' ?>">
                                    <?= $compositionComplete ? 'Sesuai 100%' : 'Komposisi sumber ditampilkan apa adanya' ?>
                                </span>
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Produk dan pelanggan</h2>
                <p>Relasi produk dari workbook serta status kecocokannya dengan master Finish Good.</p>
            </div>
            <span><?= count($product_relations) ?> relasi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr><th>Nomor material</th><th>Produk</th><th>Pelanggan</th><th>Finish Good di sistem</th><th>BOM aktif</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($product_relations)): ?>
                            <tr><td colspan="5" class="material-storage-empty">Tidak ada relasi produk/pelanggan dari workbook.</td></tr>
                        <?php else: ?>
                            <?php foreach ($product_relations as $relation): ?>
                                <tr>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($relation['nomat'] ?: '-') ?></span></td>
                                    <td><strong><?= htmlspecialchars($relation['product_name']) ?></strong></td>
                                    <td><?= htmlspecialchars($relation['customer_name'] ?: 'Tidak dicantumkan') ?></td>
                                    <td><?= htmlspecialchars($relation['master_product_name'] ?? 'Belum cocok') ?></td>
                                    <td><?= htmlspecialchars($relation['active_bom_version'] ?? 'Belum ada') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

</div>

@include('layouts.footer')
