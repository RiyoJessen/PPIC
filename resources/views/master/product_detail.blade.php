@php
$pageTitle = 'Detail Finish Good - ' . $product['name'];
$stockUpdatedAt = !empty($product['stock_updated_at'])
    ? date('d M Y, H:i', strtotime($product['stock_updated_at']))
    : 'Belum tercatat';
$lastProducedAt = !empty($last_produced_at)
    ? date('d M Y, H:i', strtotime($last_produced_at))
    : 'Belum tersedia';
$sourceLabel = ($product['data_source'] ?? 'ACTUAL') === 'SIMULATED' ? 'Simulasi' : 'Aktual';
$formatQuantity = static function (float $quantity): string {
    $formatted = number_format($quantity, 2, ',', '.');

    return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
};
$movementLabels = [
    'in_production' => 'Barang masuk - hasil produksi',
    'in_receipt' => 'Barang masuk',
    'in_adjustment' => 'Penyesuaian masuk',
    'out_sales' => 'Barang keluar - penjualan',
    'out_transfer' => 'Barang keluar - transfer',
    'out_adjustment' => 'Penyesuaian keluar',
];
@endphp
@include('layouts.header')

<div class="material-detail-page finish-good-detail-page">
    <a href="/master/products" class="material-detail-back">
        <i class="fas fa-arrow-left"></i> Kembali ke Finish Good
    </a>

    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code"><?= htmlspecialchars($product['code']) ?></span>
            <h1><?= htmlspecialchars($product['name']) ?></h1>
            <p><?= htmlspecialchars($product['category'] ?? 'Produk jadi') ?></p>
            <?php if (!empty($product['description'])): ?>
                <p class="product-detail-description"><?= htmlspecialchars($product['description']) ?></p>
            <?php endif; ?>
        </div>
        <div class="product-detail-header-badges">
            <span class="finish-product-active <?= (int) ($product['is_active'] ?? 1) === 1 ? 'is-active' : 'is-inactive' ?>">
                <?= (int) ($product['is_active'] ?? 1) === 1 ? 'Aktif' : 'Nonaktif' ?>
            </span>
            <span class="product-data-source <?= $sourceLabel === 'Simulasi' ? 'is-simulated' : 'is-actual' ?>">
                Data <?= htmlspecialchars($sourceLabel) ?>
            </span>
        </div>
    </header>

    <?php if ($sourceLabel === 'Simulasi'): ?>
        <div class="product-detail-simulation-notice" role="note">
            <i class="fas fa-flask me-2" aria-hidden="true"></i>
            Data halaman ini adalah <strong>simulasi</strong> untuk pengembangan dan pengujian, terpisah dari data aktual perusahaan.
        </div>
    <?php endif; ?>

    <?php if (!empty($bom_mapping_status)): ?>
        <div class="alert alert-warning mt-3 mb-0" role="status">
            <strong><?= htmlspecialchars($bom_mapping_status['title'], ENT_QUOTES, 'UTF-8') ?></strong>
            <div class="mt-1"><?= htmlspecialchars($bom_mapping_status['message'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php if (!empty($bom_mapping_status['details'])): ?>
                <ul class="mb-0 mt-2">
                    <?php foreach ($bom_mapping_status['details'] as $mappingDetail): ?>
                        <li><?= htmlspecialchars((string) $mappingDetail, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="material-detail-summary product-detail-summary">
        <div>
            <span>Stok aktual saat ini</span>
            <strong><?= $formatQuantity((float) $product['finished_good_stock']) ?></strong>
            <small>Saldo persediaan · data <?= htmlspecialchars($sourceLabel) ?></small>
        </div>
        <div>
            <span>Minimum produksi per batch</span>
            <strong>
                <?php if ((float) ($product['standard_batch_size'] ?? 0) > 0): ?>
                    <?= $formatQuantity((float) $product['standard_batch_size']) ?>
                <?php else: ?>
                    Belum ditentukan
                <?php endif; ?>
            </strong>
        </div>
        <div>
            <span>Terakhir diproduksi</span>
            <strong><?= htmlspecialchars($lastProducedAt) ?></strong>
        </div>
        <div>
            <span>Stok terakhir diperbarui</span>
            <strong><?= htmlspecialchars($stockUpdatedAt) ?></strong>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Raw Material yang digunakan</h2>
                <p>Bahan baku yang tercantum pada seluruh versi formula produk ini.</p>
            </div>
            <span><?= count($raw_materials) ?> bahan</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode Raw Material</th>
                            <th>Nama Raw Material</th>
                            <th>Versi Formula</th>
                            <th>Kebutuhan per Batch</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($raw_materials)): ?>
                            <tr><td colspan="4" class="material-storage-empty">Belum ada Raw Material yang tercatat pada formula produk ini.</td></tr>
                        <?php else: ?>
                            <?php foreach ($raw_materials as $material): ?>
                                <tr>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($material['code'] ?? '-') ?></span></td>
                                    <td><strong><?= htmlspecialchars($material['name'] ?? 'Raw Material tidak ditemukan') ?></strong></td>
                                    <td>
                                        <?php foreach ($material['formula_versions'] as $usage): ?>
                                            <div class="product-detail-material-use">
                                                <span class="finish-product-version"><?= htmlspecialchars($usage['version'] ?? 'Tanpa versi') ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td>
                                        <?php foreach ($material['formula_versions'] as $usage): ?>
                                            <div class="product-detail-material-use">
                                                <span class="product-detail-numeric-value">
                                                    <?= $formatQuantity((float) $usage['quantity_per_batch']) ?>
                                                    <?= htmlspecialchars($usage['unit'] ?? $material['unit'] ?? '') ?> / batch
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Riwayat Formula BOM</h2>
                <p>Referensi versi formula dan komposisi bahan; tidak dapat diubah dari halaman detail.</p>
            </div>
            <span><?= count($formulas) ?> versi</span>
        </div>
        <?php if (empty($formulas)): ?>
            <div class="product-detail-empty">Belum ada formula BOM yang tercatat untuk produk ini.</div>
        <?php else: ?>
            <div class="product-detail-formulas">
                <?php foreach ($formulas as $formula): ?>
                    <article class="product-detail-formula">
                        <div class="product-detail-formula-heading">
                            <div>
                                <span class="finish-product-version"><?= htmlspecialchars($formula['version'] ?? 'Tanpa versi') ?></span>
                                <span class="finish-product-active <?= (int) $formula['is_active'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                    <?= (int) $formula['is_active'] === 1 ? 'Aktif' : 'Arsip' ?>
                                </span>
                                <?php if (!empty($formula['source_formula_code'])): ?>
                                    <span class="product-detail-source">Katalog <?= htmlspecialchars($formula['source_formula_code']) ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="product-detail-formula-batch">
                                Basis batch: <?= $formatQuantity((float) $formula['batch_size']) ?>
                            </span>
                        </div>
                        <?php if (!empty($formula['source_formula_product_name'])): ?>
                            <p class="product-detail-source-name">Referensi: <?= htmlspecialchars($formula['source_formula_product_name']) ?></p>
                        <?php endif; ?>
                        <div class="table-responsive product-detail-items-wrap">
                            <table class="table material-storage-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Raw Material</th>
                                        <th>Komposisi per batch (Kg)</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($formula['items'])): ?>
                                        <tr><td colspan="3" class="material-storage-empty">Komposisi bahan belum tercatat untuk versi ini.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($formula['items'] as $item): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= htmlspecialchars($item['material_name'] ?? 'Raw Material tidak ditemukan') ?></strong>
                                                    <div class="material-storage-meta"><?= htmlspecialchars($item['material_code'] ?? '-') ?></div>
                                                </td>
                                                <td class="finish-good-detail-numeric-cell font-monospace">
                                                    <?= $formatQuantity((float) $item['quantity_per_batch']) ?>
                                                </td>
                                                <td><?= htmlspecialchars($item['notes'] ?: '-') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (!empty($formula['notes'])): ?>
                            <p class="product-detail-formula-notes mb-0"><?= htmlspecialchars($formula['notes']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Riwayat Produksi</h2>
                <p>Tanggal produksi, jumlah hasil, dan formula BOM yang digunakan.</p>
            </div>
            <span><?= count($production_history) ?> aktivitas</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Awal Produksi</th>
                            <th>Akhir Produksi</th>
                            <th>No. produksi</th>
                            <th>Jumlah dihasilkan (Kg)</th>
                            <th>Versi formula</th>
                            <th>Aktivitas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($production_history)): ?>
                            <tr><td colspan="6" class="material-storage-empty">Belum ada riwayat produksi yang tercatat.</td></tr>
                        <?php else: ?>
                            <?php foreach ($production_history as $production): ?>
                                <tr>
                                    <?php
                                    $productionStartedAt = $production['production_started_at'] ?? $production['produced_at'] ?? null;
                                    $productionFinishedAt = $production['production_finished_at'] ?? null;
                                    $productionActivityStatus = \App\Services\ProductionActivityStatus::fromRecord($production);
                                    ?>
                                    <td><?= !empty($productionStartedAt) ? htmlspecialchars(date('d-m-Y H:i', strtotime($productionStartedAt))) : '-' ?></td>
                                    <td><?= !empty($productionFinishedAt) ? htmlspecialchars(date('d-m-Y H:i', strtotime($productionFinishedAt))) : '-' ?></td>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($production['production_number'] ?: '-') ?></span></td>
                                    <td class="finish-good-detail-numeric-cell font-monospace">
                                        <strong><?= $formatQuantity((float) $production['quantity']) ?></strong>
                                    </td>
                                    <td><?= htmlspecialchars($production['formula_version'] ?? 'Tidak tercatat') ?></td>
                                    <td>
                                        <?php if ($productionActivityStatus === 'in_progress'): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Produksi Berlangsung</span>
                                        <?php elseif ($productionActivityStatus === 'completed'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Selesai</span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Riwayat Stok</h2>
                <p>Aktivitas barang masuk dan keluar</p>
            </div>
            <span><?= count($stock_movements) ?> transaksi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal transaksi</th>
                            <th>Jenis aktivitas</th>
                            <th>No. referensi</th>
                            <th>Jumlah (Kg)</th>
                            <th>Stok Akhir (Kg)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stock_movements)): ?>
                            <tr><td colspan="5" class="material-storage-empty">Belum ada riwayat stok yang tercatat.</td></tr>
                        <?php else: ?>
                            <?php foreach ($stock_movements as $movement): ?>
                                <?php
                                $incoming = str_starts_with($movement['movement_type'], 'in_');
                                ?>
                                <tr>
                                    <td><?= !empty($movement['movement_at']) ? htmlspecialchars(date('d-m-Y H:i', strtotime($movement['movement_at']))) : '-' ?></td>
                                    <td><?= htmlspecialchars($movementLabels[$movement['movement_type']] ?? $movement['movement_type']) ?></td>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($movement['reference_number'] ?: '-') ?></span></td>
                                    <td class="finish-good-detail-numeric-cell font-monospace">
                                        <strong class="<?= $incoming ? 'text-success' : 'text-danger' ?>">
                                            <?= $incoming ? '+' : '-' ?><?= $formatQuantity((float) $movement['quantity']) ?>
                                        </strong>
                                    </td>
                                    <td class="finish-good-detail-numeric-cell font-monospace">
                                        <?= $formatQuantity((float) $movement['after_stock']) ?>
                                    </td>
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
