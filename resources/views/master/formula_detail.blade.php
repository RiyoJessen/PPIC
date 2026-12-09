@php
$pageTitle = 'Detail Formula - ' . $formula['formula_code'];
$totalPercentage = (float) $formula['total_fraction'] * 100;
$compositionComplete = abs($totalPercentage - 100) <= 0.01;
@endphp
@include('layouts.header')

<div class="material-detail-page formula-detail-page">
    <a href="/master/boms" class="material-detail-back">
        <i class="fas fa-arrow-left"></i> Kembali ke Data Formula
    </a>

    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code"><?= htmlspecialchars($formula['formula_code']) ?></span>
            <h1><?= htmlspecialchars($formula['product_name']) ?></h1>
            <p>Rincian komposisi formula Vaslina berdasarkan workbook.</p>
            <?php if ($formula['formula_code'] === 'YB01'): ?>
                <small class="formula-product-meta">Label sementara; kode formula tidak dicantumkan di workbook.</small>
            <?php endif; ?>
        </div>
        <span class="formula-status-badge <?= $compositionComplete ? 'is-active' : 'is-draft' ?>">
            <?= $compositionComplete ? 'Total mendekati 100%' : 'Total sumber tidak mencapai 100%' ?>
        </span>
    </header>

    <section class="material-detail-summary">
        <div>
            <span>Kode formula</span>
            <strong><?= htmlspecialchars($formula['formula_code']) ?></strong>
        </div>
        <div>
            <span>Total komposisi</span>
            <strong><?= number_format($totalPercentage, 4, ',', '.') ?>%</strong>
        </div>
        <div>
            <span>Jumlah bahan</span>
            <strong><?= count($formula['items']) ?> bahan</strong>
        </div>
        <div>
            <span>Produk / pelanggan</span>
            <strong><?= count($formula['products']) ?> relasi</strong>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Komposisi bahan</h2>
                <p>Persentase setiap bahan sebagaimana tercatat pada workbook sumber.</p>
            </div>
            <span><?= count($formula['items']) ?> bahan</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Bahan baku</th>
                            <th class="text-end">Persentase</th>
                            <th>Proporsi komposisi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($formula['items'] as $item): ?>
                            <?php $itemPercentage = (float) $item['fraction'] * 100; ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($item['material_code']) ?></strong></td>
                                <td class="text-end font-monospace"><?= number_format($itemPercentage, 4, ',', '.') ?>%</td>
                                <td>
                                    <div class="formula-composition-meter" role="img" aria-label="<?= htmlspecialchars($item['material_code']) ?> <?= number_format($itemPercentage, 4, ',', '.') ?> persen">
                                        <span style="width: <?= number_format(min(100, max(0, $itemPercentage)), 4, '.', '') ?>%"></span>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>Total</th>
                            <th class="text-end font-monospace"><?= number_format($totalPercentage, 4, ',', '.') ?>%</th>
                            <th>
                                <span class="formula-composition-label <?= $compositionComplete ? 'is-matched' : 'is-mismatch' ?>">
                                    <?= $compositionComplete ? 'Mendekati 100%' : 'Nilai asli workbook; tidak dinormalisasi' ?>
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
                <p>Produk jadi, nomor material (Nomat), dan customer yang menggunakan varian formula ini.</p>
            </div>
            <span><?= count($formula['products']) ?> relasi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nomat</th>
                            <th>Produk</th>
                            <th>Pelanggan / Customer</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($formula['products'])): ?>
                            <tr><td colspan="3" class="material-storage-empty">Belum ada produk atau pelanggan yang terhubung di workbook.</td></tr>
                        <?php else: ?>
                            <?php foreach ($formula['products'] as $product): ?>
                                <tr>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($product['nomat'] ?: '-') ?></span></td>
                                    <td><strong><?= htmlspecialchars($product['product_name']) ?></strong></td>
                                    <td><?= htmlspecialchars($product['customer_name'] ?: 'Tidak dicantumkan') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="alert alert-info mb-0">
            Komposisi katalog diperlakukan sebagai BOM. Sistem mencocokkan Nomat ke kode Finish Good dan kode bahan ke master Raw Material secara otomatis. Jika produk belum memiliki BOM aktif, formula ini diaktifkan; jika sudah ada BOM aktif, formula disimpan sebagai versi nonaktif dan BOM aktif tidak diganti. Pastikan kode produk, kode material, dan satuannya cocok agar BOM terbentuk lengkap.
        </div>
    </section>
</div>

@include('layouts.footer')
