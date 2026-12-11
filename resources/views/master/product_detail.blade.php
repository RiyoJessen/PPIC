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
        Data halaman ini adalah <strong>simulasi</strong> untuk pengembangan dan pengujian, terpisah dari data aktual
        perusahaan.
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

    <?php
    $rawMaxQty = 0.0;
    foreach ($raw_materials as $rmItem) {
        foreach (($rmItem['formula_versions'] ?? []) as $rmUsage) {
            $rawMaxQty = max($rawMaxQty, (float) ($rmUsage['quantity_per_batch'] ?? 0));
        }
    }
    $rawBarScale = $rawMaxQty > 0 ? $rawMaxQty : 1000.0;
    ?>
    <section class="material-detail-section" data-detail-paginated data-unit-label="bahan">
        <div class="material-detail-section-heading">
            <div>
                <h2>Raw Material yang digunakan</h2>
                <p>Bahan baku yang tercantum pada seluruh versi formula produk ini.</p>
            </div>
            <span><?= count($raw_materials) ?> bahan</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table raw-usage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="raw-usage-chevron-col" aria-label="Expand"></th>
                            <th>Kode Raw Material</th>
                            <th>Nama Raw Material</th>
                            <th>Versi Formula</th>
                            <th>Kebutuhan per Batch</th>
                        </tr>
                    </thead>
                    <?php if (empty($raw_materials)): ?>
                    <tbody>
                        <tr>
                            <td colspan="5" class="material-storage-empty">Belum ada Raw Material yang tercatat pada
                                formula produk ini.</td>
                        </tr>
                    </tbody>
                    <?php else: ?>
                    <?php foreach ($raw_materials as $material): ?>
                    <?php
                            $versions = $material['formula_versions'] ?? [];
                            $versionCount = count($versions);
                            $previewVersions = array_slice($versions, 0, 3);
                            $extraPreviewCount = max(0, $versionCount - 3);

                            $qtys = array_map(static fn (array $u): float => (float) ($u['quantity_per_batch'] ?? 0), $versions);
                            $minQty = !empty($qtys) ? min($qtys) : 0.0;
                            $maxQty = !empty($qtys) ? max($qtys) : 0.0;
                            $unitText = trim((string) (($versions[0]['unit'] ?? '') ?: ($material['unit'] ?? 'Kg')));
                            $initialVisibleLimit = 5;
                            $hasMoreVersions = $versionCount > $initialVisibleLimit;
                            $hiddenVersionCount = max(0, $versionCount - $initialVisibleLimit);
                            ?>
                    <tbody class="raw-usage-group" data-paginate-item data-rm-group data-expanded="false"
                        data-show-all="false">
                        <tr class="raw-usage-parent-row" data-rm-toggle tabindex="0" role="button"
                            aria-expanded="false">
                            <td class="raw-usage-chevron-cell">
                                <span class="raw-usage-chevron" aria-hidden="true">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="m9 18 6-6-6-6" />
                                    </svg>
                                </span>
                            </td>
                            <td><span class="material-storage-code"><?= htmlspecialchars($material['code'] ?? '-') ?></span></td>
                            <td><strong class="raw-usage-name"><?= htmlspecialchars($material['name'] ?? 'Raw Material tidak ditemukan') ?></strong></td>
                            <td>
                                <div class="raw-usage-version-pills">
                                    <?php foreach ($previewVersions as $pv): ?>
                                    <span class="bom-version-badge raw-usage-version-pill"><?= htmlspecialchars($pv['version'] ?? 'Tanpa versi') ?></span>
                                    <?php endforeach; ?>
                                    <?php if ($extraPreviewCount > 0): ?>
                                    <span class="raw-usage-more-pill">+<?= $extraPreviewCount ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="raw-usage-qty-cell">
                                <?php if ($versionCount > 0): ?>
                                <span class="raw-usage-qty-range font-monospace">
                                    <?php if (abs($maxQty - $minQty) < 0.0001): ?>
                                    <strong><?= $formatQuantity($minQty) ?></strong>
                                    <?php else: ?>
                                    <strong><?= $formatQuantity($minQty) ?></strong>
                                    <span class="raw-usage-range-sep">&ndash;</span>
                                    <strong><?= $formatQuantity($maxQty) ?></strong>
                                    <?php endif; ?>
                                </span>
                                <span class="raw-usage-unit"><?= htmlspecialchars($unitText) ?> / batch</span>
                                <?php else: ?>
                                <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>

                        <?php foreach ($versions as $vIdx => $usage): ?>
                        <?php
                                    $uQty = (float) ($usage['quantity_per_batch'] ?? 0);
                                    $uUnit = trim((string) (($usage['unit'] ?? '') ?: $unitText));
                                    $barPct = $rawBarScale > 0 ? min(100, max(6, round(($uQty / $rawBarScale) * 100, 1))) : 0;
                                    $isOverflowVersion = $vIdx >= $initialVisibleLimit;
                                    ?>
                        <tr class="raw-usage-child-row<?= $isOverflowVersion ? ' is-overflow-version' : '' ?>" data-rm-child <?= $isOverflowVersion ? 'data-rm-overflow="true"' : '' ?> hidden>
                            <td></td>
                            <td></td>
                            <td colspan="2" class="raw-usage-child-version-cell">
                                <span class="raw-usage-branch-icon" aria-hidden="true">&#8627;</span>
                                <span class="bom-version-badge raw-usage-version-pill"><?= htmlspecialchars($usage['version'] ?? 'Tanpa versi') ?></span>
                            </td>
                            <td class="raw-usage-child-qty-cell">
                                <div class="raw-usage-child-metric">
                                    <span class="raw-usage-bar-track" aria-hidden="true">
                                        <span class="raw-usage-bar-fill" style="width: <?= $barPct ?>%;"></span>
                                    </span>
                                    <span class="raw-usage-child-value font-monospace">
                                        <strong><?= $formatQuantity($uQty) ?></strong>
                                        <span class="raw-usage-unit"><?= htmlspecialchars($uUnit) ?> / batch</span>
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <?php if ($hasMoreVersions): ?>
                        <tr class="raw-usage-more-row" data-rm-more-row hidden>
                            <td></td>
                            <td></td>
                            <td colspan="3">
                                <button type="button" class="raw-usage-more-btn" data-rm-more-btn
                                    data-hidden-count="<?= $hiddenVersionCount ?>">
                                    Lihat <?= $hiddenVersionCount ?> versi lainnya
                                </button>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </table>
            </div>
        </div>
        <div class="finish-product-pagination" data-pagination-bar <?= empty($raw_materials) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="detailRawPageSize">Tampilkan</label>
                <select id="detailRawPageSize" data-pagination-size aria-label="Jumlah bahan per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>bahan</span>
            </div>
            <span class="finish-product-page-status" data-pagination-status aria-live="polite"></span>
            <div class="finish-product-page-controls">
                <button type="button" data-pagination-prev aria-label="Halaman sebelumnya"><i
                        class="fas fa-chevron-left"></i></button>
                <span data-pagination-page></span>
                <button type="button" data-pagination-next aria-label="Halaman berikutnya"><i
                        class="fas fa-chevron-right"></i></button>
            </div>
        </div>
    </section>

    <?php
    $bomColorPalette = ['#2563eb', '#0ea5e9', '#6366f1', '#10b981', '#f59e0b', '#ec4899', '#8b5cf6', '#14b8a6'];
    ?>
    <section class="material-detail-section bom-history-section" id="bomHistorySection" data-detail-paginated
        data-unit-label="versi">
        <div class="material-detail-section-heading bom-history-heading">
            <div>
                <h2>Riwayat Formula BOM</h2>
                <p>Referensi versi formula dan komposisi bahan; tidak dapat diubah dari halaman detail.</p>
            </div>
            <div class="bom-history-actions">
                <?php if (!empty($formulas)): ?>
                <button type="button" class="bom-history-toggle-all" id="bomHistoryToggleAll" data-expanded="false">
                    Buka semua
                </button>
                <?php endif; ?>
                <span class="bom-history-count"><?= count($formulas) ?> versi</span>
            </div>
        </div>
        <?php if (empty($formulas)): ?>
        <div class="product-detail-empty">Belum ada formula BOM yang tercatat untuk produk ini.</div>
        <?php else: ?>
        <div class="bom-accordion-list">
            <?php foreach ($formulas as $formulaIdx => $formula): ?>
            <?php
                    $items = $formula['items'] ?? [];
                    $itemCount = count($items);
                    $isActiveFormula = (int) ($formula['is_active'] ?? 0) === 1;
                    $batchUnitRaw = trim((string) ($formula['batch_unit'] ?? $product['unit'] ?? 'kg'));
                    $batchUnitLabel = $batchUnitRaw !== '' ? strtolower($batchUnitRaw) : 'kg';
                    $totalItemQty = 0.0;
                    foreach ($items as $it) {
                        $totalItemQty += max(0.0, (float) ($it['quantity_per_batch'] ?? 0));
                    }
                    $colorOffset = ($formulaIdx % 2 === 1 && $itemCount > 3) ? 3 : 0;
                    $panelId = 'bom-formula-panel-' . (int) ($formula['id'] ?? $formulaIdx);
                    ?>
            <article class="bom-accordion-card" data-bom-card data-paginate-item>
                <button type="button" class="bom-accordion-trigger" aria-expanded="false" aria-controls="<?= htmlspecialchars($panelId) ?>"
                    data-bom-trigger>
                    <span class="bom-accordion-chevron" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m9 18 6-6-6-6" />
                        </svg>
                    </span>

                    <div class="bom-accordion-main">
                        <div class="bom-accordion-title-row">
                            <span class="bom-version-badge"><?= htmlspecialchars($formula['version'] ?? 'Tanpa versi') ?></span>
                            <?php if ($isActiveFormula): ?>
                            <span class="bom-status-badge is-active">Aktif</span>
                            <?php else: ?>
                            <span class="bom-status-badge is-archive">Arsip</span>
                            <?php endif; ?>
                            <?php if (!empty($formula['source_formula_code'])): ?>
                            <strong class="bom-catalog-title">Katalog <?= htmlspecialchars($formula['source_formula_code']) ?></strong>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($formula['source_formula_product_name'])): ?>
                        <div class="bom-reference-subtitle">Referensi: <?= htmlspecialchars($formula['source_formula_product_name']) ?></div>
                        <?php endif; ?>

                        <?php if ($itemCount > 0): ?>
                        <div class="bom-material-legend">
                            <?php foreach ($items as $iIdx => $item): ?>
                            <?php $dotColor = $bomColorPalette[($iIdx + $colorOffset) % count($bomColorPalette)]; ?>
                            <span class="bom-material-chip">
                                <i class="bom-color-dot" style="background: <?= $dotColor ?>;" aria-hidden="true"></i>
                                <span><?= htmlspecialchars($item['material_name'] ?? 'Raw Material tidak ditemukan') ?></span>
                            </span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="bom-accordion-side">
                        <?php if ($itemCount > 0): ?>
                        <div class="bom-ratio-bar" aria-label="Proporsi komposisi bahan">
                            <?php foreach ($items as $iIdx => $item): ?>
                            <?php
                                            $dotColor = $bomColorPalette[($iIdx + $colorOffset) % count($bomColorPalette)];
                                            $qty = max(0.0, (float) ($item['quantity_per_batch'] ?? 0));
                                            $pct = $totalItemQty > 0 ? round(($qty / $totalItemQty) * 100, 1) : round(100 / $itemCount, 1);
                                            $tip = ($item['material_name'] ?? 'Bahan') . ': ' . $formatQuantity($qty) . ' ' . ($item['unit'] ?? $batchUnitLabel) . ' (' . $pct . '%)';
                                            ?>
                            <span class="bom-ratio-segment"
                                style="flex-grow: <?= max(0.5, $pct) ?>; background: <?= $dotColor ?>;"
                                title="<?= htmlspecialchars($tip) ?>"></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="bom-side-meta">
                            <strong><?= $itemCount ?> bahan</strong>
                            <span class="bom-side-dot">&middot;</span>
                            <span>Basis <?= $formatQuantity((float) $formula['batch_size']) ?> <?= htmlspecialchars($batchUnitLabel) ?></span>
                        </div>
                        <?php else: ?>
                        <div class="bom-side-meta is-basis-only">
                            <strong>Basis <?= $formatQuantity((float) $formula['batch_size']) ?> <?= htmlspecialchars($batchUnitLabel) ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </button>

                <div class="bom-accordion-panel" id="<?= htmlspecialchars($panelId) ?>" hidden>
                    <div class="bom-accordion-panel-inner">
                        <div class="table-responsive product-detail-items-wrap">
                            <table class="table material-storage-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Raw Material</th>
                                        <th>Komposisi per batch (<?= htmlspecialchars(ucfirst($batchUnitLabel)) ?>)</th>
                                        <th>Proporsi (%)</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($itemCount === 0): ?>
                                    <tr>
                                        <td colspan="4" class="material-storage-empty">Komposisi bahan belum tercatat
                                            untuk versi ini.</td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($items as $iIdx => $item): ?>
                                    <?php
                                                    $dotColor = $bomColorPalette[($iIdx + $colorOffset) % count($bomColorPalette)];
                                                    $qty = max(0.0, (float) ($item['quantity_per_batch'] ?? 0));
                                                    $pct = $totalItemQty > 0 ? round(($qty / $totalItemQty) * 100, 1) : 0.0;
                                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="bom-color-dot" style="background: <?= $dotColor ?>;"
                                                    aria-hidden="true"></i>
                                                <div>
                                                    <strong><?= htmlspecialchars($item['material_name'] ?? 'Raw Material tidak ditemukan') ?></strong>
                                                    <div class="material-storage-meta"><?= htmlspecialchars($item['material_code'] ?? '-') ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="finish-good-detail-numeric-cell font-monospace">
                                            <?= $formatQuantity($qty) ?>
                                        </td>
                                        <td class="finish-good-detail-numeric-cell font-monospace text-muted">
                                            <?= number_format($pct, 1, ',', '.') ?>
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
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="finish-product-pagination" data-pagination-bar <?= empty($formulas) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="detailBomPageSize">Tampilkan</label>
                <select id="detailBomPageSize" data-pagination-size aria-label="Jumlah versi formula per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>versi</span>
            </div>
            <span class="finish-product-page-status" data-pagination-status aria-live="polite"></span>
            <div class="finish-product-page-controls">
                <button type="button" data-pagination-prev aria-label="Halaman sebelumnya"><i
                        class="fas fa-chevron-left"></i></button>
                <span data-pagination-page></span>
                <button type="button" data-pagination-next aria-label="Halaman berikutnya"><i
                        class="fas fa-chevron-right"></i></button>
            </div>
        </div>
    </section>

    <section class="material-detail-section" data-detail-paginated data-unit-label="aktivitas">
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
                        <tr>
                            <td colspan="6" class="material-storage-empty">Belum ada riwayat produksi yang tercatat.
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($production_history as $production): ?>
                        <tr data-paginate-item>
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
                                <span
                                    class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Produksi
                                    Berlangsung</span>
                                <?php elseif ($productionActivityStatus === 'completed'): ?>
                                <span
                                    class="badge bg-success-subtle text-success border border-success-subtle">Selesai</span>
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
        <div class="finish-product-pagination" data-pagination-bar <?= empty($production_history) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="detailProductionPageSize">Tampilkan</label>
                <select id="detailProductionPageSize" data-pagination-size
                    aria-label="Jumlah riwayat produksi per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>aktivitas</span>
            </div>
            <span class="finish-product-page-status" data-pagination-status aria-live="polite"></span>
            <div class="finish-product-page-controls">
                <button type="button" data-pagination-prev aria-label="Halaman sebelumnya"><i
                        class="fas fa-chevron-left"></i></button>
                <span data-pagination-page></span>
                <button type="button" data-pagination-next aria-label="Halaman berikutnya"><i
                        class="fas fa-chevron-right"></i></button>
            </div>
        </div>
    </section>

    <section class="material-detail-section" data-detail-paginated data-unit-label="transaksi">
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
                        <tr>
                            <td colspan="5" class="material-storage-empty">Belum ada riwayat stok yang tercatat.</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($stock_movements as $movement): ?>
                        <?php
                                $incoming = str_starts_with($movement['movement_type'], 'in_');
                                ?>
                        <tr data-paginate-item>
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
        <div class="finish-product-pagination" data-pagination-bar <?= empty($stock_movements) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="detailStockPageSize">Tampilkan</label>
                <select id="detailStockPageSize" data-pagination-size aria-label="Jumlah riwayat stok per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>transaksi</span>
            </div>
            <span class="finish-product-page-status" data-pagination-status aria-live="polite"></span>
            <div class="finish-product-page-controls">
                <button type="button" data-pagination-prev aria-label="Halaman sebelumnya"><i
                        class="fas fa-chevron-left"></i></button>
                <span data-pagination-page></span>
                <button type="button" data-pagination-next aria-label="Halaman berikutnya"><i
                        class="fas fa-chevron-right"></i></button>
            </div>
        </div>
    </section>
</div>

<script>
    (function() {
        // Expandable Raw Material rows with "Lihat N versi lainnya" / "Sembunyikan"
        document.querySelectorAll('[data-rm-group]').forEach((group) => {
            const toggleRow = group.querySelector('[data-rm-toggle]');
            const children = Array.from(group.querySelectorAll('[data-rm-child]'));
            const moreRow = group.querySelector('[data-rm-more-row]');
            const moreBtn = group.querySelector('[data-rm-more-btn]');

            function syncGroup() {
                const expanded = group.dataset.expanded === 'true';
                const showAll = group.dataset.showAll === 'true';
                group.classList.toggle('is-expanded', expanded);
                if (toggleRow) {
                    toggleRow.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                }

                children.forEach((row) => {
                    const isOverflow = row.dataset.rmOverflow === 'true';
                    row.hidden = !expanded || (isOverflow && !showAll);
                });

                if (moreRow && moreBtn) {
                    moreRow.hidden = !expanded;
                    const hiddenCount = moreBtn.dataset.hiddenCount || '';
                    moreBtn.textContent = showAll ? 'Sembunyikan' : `Lihat ${hiddenCount} versi lainnya`;
                }
            }

            if (toggleRow) {
                const handleToggle = () => {
                    const willExpand = group.dataset.expanded !== 'true';
                    group.dataset.expanded = willExpand ? 'true' : 'false';
                    if (!willExpand) {
                        group.dataset.showAll = 'false';
                    }
                    syncGroup();
                };

                toggleRow.addEventListener('click', handleToggle);
                toggleRow.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        handleToggle();
                    }
                });
            }

            if (moreBtn) {
                moreBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    group.dataset.showAll = group.dataset.showAll === 'true' ? 'false' : 'true';
                    syncGroup();
                });
            }

            syncGroup();
        });

        const bomSection = document.getElementById('bomHistorySection');
        const bomCards = bomSection ? Array.from(bomSection.querySelectorAll('[data-bom-card]')) : [];
        const toggleAllBtn = document.getElementById('bomHistoryToggleAll');

        function setCardOpen(card, open) {
            const trigger = card.querySelector('[data-bom-trigger]');
            const panel = card.querySelector('.bom-accordion-panel');
            if (!trigger || !panel) return;
            card.classList.toggle('is-open', open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            panel.hidden = !open;
        }

        function getVisibleBomCards() {
            return bomCards.filter((c) => !c.hidden);
        }

        function syncToggleAllLabel() {
            if (!toggleAllBtn) return;
            const visible = getVisibleBomCards();
            const allOpen = visible.length > 0 && visible.every((c) => c.classList.contains('is-open'));
            toggleAllBtn.dataset.expanded = allOpen ? 'true' : 'false';
            toggleAllBtn.textContent = allOpen ? 'Tutup semua' : 'Buka semua';
        }

        bomCards.forEach((card) => {
            const trigger = card.querySelector('[data-bom-trigger]');
            if (!trigger) return;
            trigger.addEventListener('click', () => {
                setCardOpen(card, !card.classList.contains('is-open'));
                syncToggleAllLabel();
            });
        });

        if (toggleAllBtn) {
            toggleAllBtn.addEventListener('click', () => {
                const shouldOpen = toggleAllBtn.dataset.expanded !== 'true';
                getVisibleBomCards().forEach((card) => setCardOpen(card, shouldOpen));
                syncToggleAllLabel();
            });
        }

        // Reusable client-side pagination for every section on Detail Finish Good (5 or 10 items per page)
        document.querySelectorAll('[data-detail-paginated]').forEach((section) => {
            const items = Array.from(section.querySelectorAll('[data-paginate-item]'));
            const bar = section.querySelector('[data-pagination-bar]');
            const sizeSelect = section.querySelector('[data-pagination-size]');
            const statusEl = section.querySelector('[data-pagination-status]');
            const pageEl = section.querySelector('[data-pagination-page]');
            const prevBtn = section.querySelector('[data-pagination-prev]');
            const nextBtn = section.querySelector('[data-pagination-next]');
            const unitLabel = section.dataset.unitLabel || 'data';

            if (!bar || !sizeSelect || !statusEl || !pageEl || !prevBtn || !nextBtn) return;

            let currentPage = 1;

            function renderPage() {
                const total = items.length;
                if (total === 0) {
                    bar.hidden = true;
                    return;
                }

                const pageSize = Math.min(10, Math.max(5, parseInt(sizeSelect.value, 10) || 5));
                const pageCount = Math.max(1, Math.ceil(total / pageSize));
                currentPage = Math.min(Math.max(1, currentPage), pageCount);

                const start = (currentPage - 1) * pageSize;
                const end = Math.min(start + pageSize, total);

                items.forEach((item, index) => {
                    item.hidden = index < start || index >= end;
                });

                bar.hidden = false;
                statusEl.textContent = `Menampilkan ${start + 1}–${end} dari ${total} ${unitLabel}`;
                pageEl.textContent = `${currentPage} / ${pageCount}`;
                prevBtn.disabled = currentPage <= 1;
                nextBtn.disabled = currentPage >= pageCount;

                if (section === bomSection) {
                    syncToggleAllLabel();
                }
            }

            sizeSelect.addEventListener('change', () => {
                currentPage = 1;
                renderPage();
            });

            prevBtn.addEventListener('click', () => {
                if (currentPage > 1) {
                    currentPage -= 1;
                    renderPage();
                }
            });

            nextBtn.addEventListener('click', () => {
                const pageSize = Math.min(10, Math.max(5, parseInt(sizeSelect.value, 10) || 5));
                const pageCount = Math.max(1, Math.ceil(items.length / pageSize));
                if (currentPage < pageCount) {
                    currentPage += 1;
                    renderPage();
                }
            });

            renderPage();
        });
    })();

</script>

@include('layouts.footer')
