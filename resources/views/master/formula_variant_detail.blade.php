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
@endphp
@include('layouts.header')

<div class="material-detail-page">
    <a href="/master/boms" class="material-detail-back">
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
            <span>Basis batch</span>
            <strong><?= $hasBom ? number_format($basis, 2, ',', '.') . ' ' . htmlspecialchars($bom['unit']) : 'Belum ditetapkan' ?></strong>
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
                    <h2>Parameter produksi</h2>
                    <p>Basis dan parameter yang digunakan saat menghitung kebutuhan produksi.</p>
                </div>
            </div>
            <section class="material-detail-summary formula-variant-parameters">
                <div><span>Yield</span><strong><?= number_format((float) $bom['yield_pct'], 2, ',', '.') ?>%</strong></div>
                <div><span>Scrap</span><strong><?= number_format((float) $bom['scrap_pct'], 2, ',', '.') ?>%</strong></div>
                <div><span>Status</span><strong><?= htmlspecialchars($statusLabel) ?></strong></div>
                <div><span>Sumber formula</span><strong><?= $formula ? htmlspecialchars($formula['formula_code']) : 'Input manual' ?></strong></div>
            </section>
        </section>
    <?php endif; ?>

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
                            <th class="text-end">Jumlah per batch</th>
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
                                        ? number_format((float) $item['quantity_per_batch'], 2, ',', '.') . ' ' . htmlspecialchars($item['unit'])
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
                                <?= $hasBom ? number_format((float) $total_batch_quantity, 2, ',', '.') . ' ' . htmlspecialchars($bom['unit']) : '—' ?>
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
                        <tr><th>Nomat</th><th>Produk</th><th>Pelanggan</th><th>Finish Good di sistem</th><th>BOM aktif</th></tr>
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

    <?php if ($bom && !empty($bom['notes'])): ?>
        <section class="material-detail-section">
            <div class="alert alert-light border mb-0"><strong>Catatan:</strong> <?= nl2br(htmlspecialchars($bom['notes'])) ?></div>
        </section>
    <?php endif; ?>
</div>

@include('layouts.footer')
