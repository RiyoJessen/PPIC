@php
$displayProductName = (string) $product['name'];
$pageTitle = 'Detail Finish Good - ' . $displayProductName;
$stockSnapshotDate = trim((string) ($product['stock_as_of_date'] ?? ''));
$stockUpdatedAt = 'Tanggal data tidak tersedia';
$snapshotDateValue = \DateTimeImmutable::createFromFormat('!Y-m-d', $stockSnapshotDate);
if ($snapshotDateValue && $snapshotDateValue->format('Y-m-d') === $stockSnapshotDate) {
    $snapshotMonths = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $stockUpdatedAt = $snapshotDateValue->format('d') . ' ' . $snapshotMonths[(int) $snapshotDateValue->format('n')] . ' ' . $snapshotDateValue->format('Y');
}
$stockAvailable = !empty($product['stock_available']) && $product['finished_good_stock'] !== null;
$sourceStock = is_numeric($product['source_stock'] ?? null) ? (float) $product['source_stock'] : null;
$sourceUnit = trim((string) ($product['source_uom'] ?? ''));
$stockUnavailableLabel = match ($product['stock_status'] ?? '') {
    'conversion_unavailable' => 'Belum dapat dikonversi ke KG (UOM L)',
    'unsupported_unit' => 'Satuan stok belum dapat ditampilkan dalam KG',
    'ambiguous' => 'Data stok tidak dapat dipastikan',
    'invalid_stock' => 'Data stok tidak valid',
    'bigquery_unavailable' => 'Data stok tidak tersedia',
    default => 'Stok tidak ditemukan',
};
$lastProducedAt = !empty($last_produced_at)
? date('d M Y, H:i', strtotime($last_produced_at))
: 'Belum tersedia';
$sourceLabel = 'BigQuery';
$formatQuantity = static fn (float $quantity): string => \App\Services\ProductionRealization::formatIndonesianQuantity($quantity);
$todayJakarta = \App\Services\ProductionRealization::today();
$canRealizeProduction = !empty($product['id'])
    && \App\Services\AccessControl::getCurrentRole() === \App\Services\AccessControl::ROLE_PPIC;
if ($canRealizeProduction && empty($_SESSION['production_realization_csrf'])) {
$_SESSION['production_realization_csrf'] = bin2hex(random_bytes(32));
}
$formatProductionDate = static fn (?string $date): string => $date
? \App\Services\ProductionRealization::formatIndonesianDate($date)
: '—';
$movementLabels = [
'in_production' => 'Barang masuk - hasil produksi',
'in_receipt' => 'Barang masuk',
'in_adjustment' => 'Penyesuaian masuk',
'out_sales' => 'Barang keluar - penjualan',
'out_transfer' => 'Barang keluar - transfer',
'out_adjustment' => 'Penyesuaian keluar',
];
$returnToUrl = isset($return_to) && is_string($return_to) && str_starts_with($return_to, '/') && !str_starts_with($return_to, '//')
    ? $return_to
    : '/master/products';
$backLinkLabel = str_contains($returnToUrl, 'section=availability')
    ? 'Kembali ke Ketersediaan Finish Good'
    : 'Kembali ke Finish Good';
$requestedTargetOutput = isset($requested_target_output) && is_numeric($requested_target_output) && (float) $requested_target_output > 0
    ? (float) $requested_target_output
    : null;
$requestedPeriodLabel = trim((string) ($requested_period ?? ''));
$defaultBomBatchSize = 1000.0;
foreach (($formulas ?? []) as $fCandidate) {
    if ((int) ($fCandidate['is_active'] ?? 0) === 1 && (float) ($fCandidate['batch_size'] ?? 0) > 0) {
        $defaultBomBatchSize = (float) $fCandidate['batch_size'];
        break;
    }
}
if ($defaultBomBatchSize <= 0 && !empty($product['standard_batch_size']) && (float) $product['standard_batch_size'] > 0) {
    $defaultBomBatchSize = (float) $product['standard_batch_size'];
}
$initialTargetOutput = $requestedTargetOutput ?? $defaultBomBatchSize;
$rmSnapshotDateRaw = trim((string) ($rm_stock_snapshot_date ?? ''));
$rmSnapshotLabel = '';
if ($rmSnapshotDateRaw !== '') {
    $rmSnapDt = \DateTimeImmutable::createFromFormat('!Y-m-d', $rmSnapshotDateRaw);
    if ($rmSnapDt && $rmSnapDt->format('Y-m-d') === $rmSnapshotDateRaw) {
        $rmMonths = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $rmSnapshotLabel = $rmSnapDt->format('d') . ' ' . $rmMonths[(int) $rmSnapDt->format('n')] . ' ' . $rmSnapDt->format('Y');
    }
}
$rmStockAvailableGlobal = !empty($rm_stock_query_available);
$categoryOptions = is_array($category_options ?? null) ? $category_options : ['Vaslina', 'Whimol', 'Lainnya'];
$currentCategory = (string) ($product['category'] ?? 'Lainnya');
@endphp
@include('layouts.header')

<div class="material-detail-page finish-good-detail-page">
    <a href="<?= htmlspecialchars($returnToUrl, ENT_QUOTES, 'UTF-8') ?>" class="material-detail-back">
        <i class="fas fa-arrow-left"></i> <?= htmlspecialchars($backLinkLabel, ENT_QUOTES, 'UTF-8') ?>
    </a>

    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code"><?= htmlspecialchars($product['code']) ?></span>
            <h1><?= htmlspecialchars($displayProductName) ?></h1>
            <div class="fg-category-inline-bar">
                <span class="fg-category-badge">Kategori: <strong><?= htmlspecialchars($currentCategory) ?></strong></span>
                <button type="button" class="fg-category-edit-toggle" id="fgCategoryEditToggle">
                    <i class="fas fa-tag me-1" aria-hidden="true"></i>Ubah kategori
                </button>
                <form action="/master/products/detail/category" method="POST" class="fg-category-edit-form" id="fgCategoryEditForm" hidden>
                    <input type="hidden" name="product_id" value="<?= (int) ($product['id'] ?? 0) ?>">
                    <input type="hidden" name="material_code" value="<?= htmlspecialchars((string) $product['code'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="product_name" value="<?= htmlspecialchars($displayProductName, ENT_QUOTES, 'UTF-8') ?>">
                    <?php if ($requestedTargetOutput !== null): ?>
                    <input type="hidden" name="target_output" value="<?= htmlspecialchars(number_format($requestedTargetOutput, 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <?php if ($requestedPeriodLabel !== ''): ?>
                    <input type="hidden" name="period" value="<?= htmlspecialchars($requestedPeriodLabel, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <?php if ($returnToUrl !== '/master/products'): ?>
                    <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnToUrl, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <select name="category" class="form-select form-select-sm fg-category-inline-select" aria-label="Pilih kategori Finish Good">
                        <?php foreach ($categoryOptions as $catOpt): ?>
                        <option value="<?= htmlspecialchars($catOpt, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp($catOpt, $currentCategory) === 0 ? 'selected' : '' ?>>
                            <?= htmlspecialchars($catOpt, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="fgCategoryEditCancel">Batal</button>
                </form>
            </div>
            <?php if (!empty($product['description'])): ?>
            <p class="product-detail-description"><?= htmlspecialchars($product['description']) ?></p>
            <?php endif; ?>
        </div>
        <div class="product-detail-header-badges">
            <?php if (!empty($product['master_present'])): ?>
            <span class="finish-product-active <?= (int) ($product['is_active'] ?? 1) === 1 ? 'is-active' : 'is-inactive' ?>">
                <?= (int) ($product['is_active'] ?? 1) === 1 ? 'Aktif' : 'Nonaktif' ?>
            </span>
            <?php endif; ?>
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
            <strong><?= $stockAvailable ? $formatQuantity((float) $product['finished_good_stock']) . ' KG' : '—' ?></strong>
            <?php if ($sourceStock !== null && $sourceUnit !== ''): ?>
                <small>Stok asal: <?= $formatQuantity($sourceStock) ?> <?= htmlspecialchars($sourceUnit) ?></small>
            <?php endif; ?>
            <small><?= $stockAvailable ? 'Sumber stok BigQuery' : htmlspecialchars($stockUnavailableLabel) ?></small>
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
            <small>Tanggal Data Stok (AS_OF_DATE)</small>
        </div>
    </section>

    <section class="material-detail-section raw-material-usage-section" data-detail-paginated data-unit-label="bahan">
        <div class="material-detail-section-heading">
            <div>
                <h2>Raw Material yang digunakan</h2>
            </div>
            <span><?= count($raw_materials) ?> bahan</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table raw-usage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode Raw Material</th>
                            <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="name" aria-label="Pilih urutan Nama Raw Material" aria-sort="none" aria-haspopup="true" aria-expanded="false">Nama Raw Material <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">A – Z</button><button type="button" role="menuitem" data-sort-direction="-1">Z – A</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th class="text-center"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="version" aria-label="Pilih urutan Versi Formula" aria-sort="none" aria-haspopup="true" aria-expanded="false">Versi Formula <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbaru</button><button type="button" role="menuitem" data-sort-direction="1">Terlama</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="quantity" aria-label="Pilih urutan Kebutuhan per Batch" aria-sort="none" aria-haspopup="true" aria-expanded="false">Kebutuhan per Batch <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbesar</button><button type="button" role="menuitem" data-sort-direction="1">Terkecil</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                        </tr>
                    </thead>
                    <?php if (empty($raw_materials)): ?>
                    <tbody>
                        <tr>
                            <td colspan="4" class="material-storage-empty">Belum ada Raw Material yang tercatat pada
                                formula produk ini.</td>
                        </tr>
                    </tbody>
                    <?php else: ?>
                    <?php foreach ($raw_materials as $mIdx => $material): ?>
                    <?php
                            $versions = $material['formula_versions'] ?? [];
                            $versionCount = count($versions);
                            $unitText = trim((string) (($versions[0]['unit'] ?? '') ?: ($material['unit'] ?? 'Kg')));
                            $initialVisibleLimit = 5;
                            $hasMoreVersions = $versionCount > $initialVisibleLimit;
                            $hiddenVersionCount = max(0, $versionCount - $initialVisibleLimit);
                            $materialName = (string) ($material['name'] ?? 'Raw Material tidak ditemukan');
                            $sortVersionValues = array_values(array_filter(array_map(
                                static fn (mixed $version): string => trim((string) ($version ?? '')),
                                array_column($versions, 'version')
                            ), static fn (string $version): bool => $version !== ''));
                            $sortQuantityValues = array_values(array_filter(array_map(
                                static fn (array $usage): ?float => is_numeric($usage['quantity_per_batch'] ?? null)
                                    && is_finite((float) $usage['quantity_per_batch'])
                                        ? (float) $usage['quantity_per_batch']
                                        : null,
                                $versions
                            ), static fn (?float $quantity): bool => $quantity !== null));
                            $sortBatchQuantity = $sortQuantityValues === [] ? '' : max($sortQuantityValues);
                            $sortVersionJson = json_encode($sortVersionValues, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG);
                            $initialRowspan = $versionCount === 0
                                ? 1
                                : ($hasMoreVersions ? $initialVisibleLimit + 1 : $versionCount);
                            $expandedRowspan = $hasMoreVersions ? $versionCount + 1 : $initialRowspan;
                            ?>
                    <tbody class="raw-usage-group<?= $mIdx % 2 === 1 ? ' is-striped' : '' ?>" data-paginate-item data-sort-name="<?= htmlspecialchars($materialName, ENT_QUOTES, 'UTF-8') ?>" data-sort-version="<?= htmlspecialchars((string) $sortVersionJson, ENT_QUOTES, 'UTF-8') ?>" data-sort-quantity="<?= htmlspecialchars((string) $sortBatchQuantity, ENT_QUOTES, 'UTF-8') ?>"
                        data-rm-group data-show-all="false"
                        data-collapsed-rowspan="<?= $initialRowspan ?>"
                        data-expanded-rowspan="<?= $expandedRowspan ?>">
                        <?php if ($versionCount === 0): ?>
                        <tr class="raw-usage-version-row">
                            <td class="raw-usage-merged raw-usage-code-cell">
                                <span class="material-storage-code"><?= htmlspecialchars($material['code'] ?? '-') ?></span>
                            </td>
                            <td class="raw-usage-merged raw-usage-name-cell">
                                <strong class="raw-usage-name"><?= htmlspecialchars($materialName) ?></strong>
                            </td>
                            <td class="raw-usage-version-cell text-center"><span class="text-muted">-</span></td>
                            <td class="raw-usage-qty-cell text-center"><span class="text-muted">-</span></td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($versions as $vIdx => $usage): ?>
                        <?php
                                $uQty = (float) ($usage['quantity_per_batch'] ?? 0);
                                $uUnit = trim((string) (($usage['unit'] ?? '') ?: $unitText));
                                $isOverflowVersion = $vIdx >= $initialVisibleLimit;
                                ?>
                        <tr class="raw-usage-version-row<?= $isOverflowVersion ? ' is-overflow-version' : '' ?>"
                            <?= $isOverflowVersion ? 'data-rm-overflow="true" hidden' : '' ?>>
                            <?php if ($vIdx === 0): ?>
                            <td rowspan="<?= $initialRowspan ?>" class="raw-usage-merged raw-usage-code-cell" data-rm-merged>
                                <span class="material-storage-code"><?= htmlspecialchars($material['code'] ?? '-') ?></span>
                            </td>
                            <td rowspan="<?= $initialRowspan ?>" class="raw-usage-merged raw-usage-name-cell" data-rm-merged>
                                <strong class="raw-usage-name"><?= htmlspecialchars($materialName) ?></strong>
                            </td>
                            <?php endif; ?>
                            <td class="raw-usage-version-cell text-center">
                                <span class="raw-usage-version-badge"><?= htmlspecialchars($usage['version'] ?? 'Tanpa versi') ?></span>
                            </td>
                            <td class="raw-usage-qty-cell text-center">
                                <strong class="raw-usage-qty-num font-monospace"><?= $formatQuantity($uQty) ?></strong>
                                <span class="raw-usage-unit"><?= htmlspecialchars($uUnit) ?> / batch</span>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <?php if ($hasMoreVersions): ?>
                        <tr class="raw-usage-more-row" data-rm-more-row>
                            <td colspan="2" class="raw-usage-more-cell text-center">
                                <button type="button" class="raw-usage-more-btn" data-rm-more-btn
                                    data-hidden-count="<?= $hiddenVersionCount ?>">
                                    Lihat <?= $hiddenVersionCount ?> versi lainnya
                                </button>
                            </td>
                        </tr>
                        <?php endif; ?>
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
        data-unit-label="versi" data-rm-stock-available="<?= $rmStockAvailableGlobal ? '1' : '0' ?>">
        <div class="material-detail-section-heading bom-history-heading">
            <div>
                <h2>Riwayat Formula BOM &amp; Ketersediaan Material</h2>
                <p class="mb-0 text-muted small">Bandingkan ketersediaan bahan baku setiap versi formula untuk menentukan BOM aktif produksi bulan depan.</p>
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

        <?php if (!empty($formulas)): ?>
        <div class="bom-target-toolbar">
            <div class="bom-target-input-group">
                <label for="bomTargetOutputInput" class="bom-target-label">
                    <i class="fas fa-calculator text-primary me-1" aria-hidden="true"></i>Target Produksi (Kg)
                </label>
                <div class="bom-target-controls">
                    <input type="number" id="bomTargetOutputInput" class="form-control form-control-sm bom-target-input"
                        min="1" step="any"
                        value="<?= htmlspecialchars(rtrim(rtrim(number_format($initialTargetOutput, 2, '.', ''), '0'), '.'), ENT_QUOTES, 'UTF-8') ?>"
                        data-default-batch="<?= htmlspecialchars(rtrim(rtrim(number_format($defaultBomBatchSize, 2, '.', ''), '0'), '.'), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="button" class="btn btn-sm btn-outline-secondary bom-target-reset-btn" id="bomTargetResetBatchBtn">
                        1 Batch (<?= $formatQuantity($defaultBomBatchSize) ?> Kg)
                    </button>
                </div>
            </div>
            <div class="bom-target-meta">
                <?php if ($requestedTargetOutput !== null): ?>
                <span class="bom-target-source-pill">
                    <i class="fas fa-link me-1" aria-hidden="true"></i>Dari kekurangan Ketersediaan FG<?= $requestedPeriodLabel !== '' ? ' · ' . htmlspecialchars($requestedPeriodLabel, ENT_QUOTES, 'UTF-8') : '' ?>
                </span>
                <?php endif; ?>
                <?php if ($rmStockAvailableGlobal): ?>
                <span class="bom-rm-snapshot-pill">
                    <i class="fas fa-database me-1" aria-hidden="true"></i>Stok Raw Material BigQuery<?= $rmSnapshotLabel !== '' ? ' per ' . htmlspecialchars($rmSnapshotLabel, ENT_QUOTES, 'UTF-8') : '' ?>
                </span>
                <?php else: ?>
                <span class="bom-rm-snapshot-pill is-warning">
                    <i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i>Stok Raw Material BigQuery belum tersedia
                </span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (empty($formulas)): ?>
        <div class="product-detail-empty">Belum ada formula BOM yang tercatat untuk produk ini.</div>
        <?php else: ?>
        <div class="bom-accordion-list">
            <?php foreach ($formulas as $formulaIdx => $formula): ?>
            <?php
                    $items = $formula['items'] ?? [];
                    $itemCount = count($items);
                    $isActiveFormula = (int) ($formula['is_active'] ?? 0) === 1;
                    $batchSizeVal = max(1.0, (float) ($formula['batch_size'] ?? 1000));
                    $batchUnitRaw = trim((string) ($formula['batch_unit'] ?? $product['unit'] ?? 'kg'));
                    $batchUnitLabel = $batchUnitRaw !== '' ? strtolower($batchUnitRaw) : 'kg';
                    $totalItemQty = 0.0;
                    $scaleFactor = $initialTargetOutput / $batchSizeVal;
                    $readyItemCount = 0;
                    $shortItemCount = 0;
                    foreach ($items as $it) {
                        $qBatch = max(0.0, (float) ($it['quantity_per_batch'] ?? 0));
                        $totalItemQty += $qBatch;
                        $reqForTarget = $qBatch * $scaleFactor;
                        $availStock = !empty($it['stock_available']) ? max(0.0, (float) ($it['available_stock'] ?? 0)) : 0.0;
                        if ($availStock + 0.0001 >= $reqForTarget && $qBatch > 0) {
                            $readyItemCount++;
                        } else {
                            $shortItemCount++;
                        }
                    }
                    $allMaterialsReady = $rmStockAvailableGlobal && $itemCount > 0 && $shortItemCount === 0;
                    $colorOffset = ($formulaIdx % 2 === 1 && $itemCount > 3) ? 3 : 0;
                    $panelId = 'bom-formula-panel-' . (int) ($formula['id'] ?? $formulaIdx);
                    ?>
            <article class="bom-accordion-card <?= $isActiveFormula ? 'is-active-bom' : '' ?>"
                data-bom-card
                data-bom-batch-size="<?= htmlspecialchars((string) $batchSizeVal, ENT_QUOTES, 'UTF-8') ?>"
                data-bom-unit="<?= htmlspecialchars($batchUnitLabel, ENT_QUOTES, 'UTF-8') ?>"
                data-paginate-item>
                <div class="bom-accordion-header-row">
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
                            <?php if ($rmStockAvailableGlobal && $itemCount > 0): ?>
                            <span class="bom-readiness-badge <?= $allMaterialsReady ? 'is-ready' : 'is-short' ?>" data-bom-readiness-badge>
                                <?php if ($allMaterialsReady): ?>
                                    <i class="fas fa-check-circle me-1" aria-hidden="true"></i>Material Tersedia (<?= $readyItemCount ?>/<?= $itemCount ?>)
                                <?php else: ?>
                                    <i class="fas fa-exclamation-circle me-1" aria-hidden="true"></i><?= $shortItemCount ?>/<?= $itemCount ?> Bahan Kurang
                                <?php endif; ?>
                            </span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($formula['source_formula_product_name'])): ?>
                        <div class="bom-reference-subtitle">Referensi: <?= htmlspecialchars($formula['source_formula_product_name']) ?></div>
                        <?php endif; ?>

                        <?php if ($itemCount > 0): ?>
                        <div class="bom-material-legend">
                            <?php foreach ($items as $iIdx => $item): ?>
                            <?php
                            $dotColor = $bomColorPalette[($iIdx + $colorOffset) % count($bomColorPalette)];
                            $qBatch = max(0.0, (float) ($item['quantity_per_batch'] ?? 0));
                            $reqForTarget = $qBatch * $scaleFactor;
                            $availStock = !empty($item['stock_available']) ? max(0.0, (float) ($item['available_stock'] ?? 0)) : 0.0;
                            $chipShort = $rmStockAvailableGlobal && ($availStock + 0.0001 < $reqForTarget);
                            ?>
                            <span class="bom-material-chip <?= $chipShort ? 'is-material-short' : '' ?>"
                                data-bom-legend-item
                                data-qty-batch="<?= htmlspecialchars((string) $qBatch, ENT_QUOTES, 'UTF-8') ?>"
                                data-avail-stock="<?= htmlspecialchars((string) $availStock, ENT_QUOTES, 'UTF-8') ?>">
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
                            <span>Basis <?= $formatQuantity($batchSizeVal) ?> <?= htmlspecialchars($batchUnitLabel) ?></span>
                        </div>
                        <?php else: ?>
                        <div class="bom-side-meta is-basis-only">
                            <strong>Basis <?= $formatQuantity($batchSizeVal) ?> <?= htmlspecialchars($batchUnitLabel) ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </button>
                <div class="bom-accordion-header-action">
                    <?php if ($isActiveFormula): ?>
                    <span class="bom-active-indicator">
                        <i class="fas fa-check me-1" aria-hidden="true"></i>Aktif Produksi
                    </span>
                    <?php elseif (!empty($product['id'])): ?>
                    <form action="/master/products/detail/activate-bom" method="POST" class="bom-activate-form"
                        onsubmit="return confirm('Aktifkan formula <?= htmlspecialchars(addslashes((string) ($formula['version'] ?? '')), ENT_QUOTES, 'UTF-8') ?> untuk rencana produksi?');">
                        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                        <input type="hidden" name="bom_id" value="<?= (int) $formula['id'] ?>">
                        <input type="hidden" name="material_code" value="<?= htmlspecialchars((string) $product['code'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="target_output" value="<?= htmlspecialchars(number_format($initialTargetOutput, 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>" data-bom-form-target>
                        <?php if ($requestedPeriodLabel !== ''): ?>
                        <input type="hidden" name="period" value="<?= htmlspecialchars($requestedPeriodLabel, ENT_QUOTES, 'UTF-8') ?>">
                        <?php endif; ?>
                        <?php if ($returnToUrl !== '/master/products'): ?>
                        <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnToUrl, ENT_QUOTES, 'UTF-8') ?>">
                        <?php endif; ?>
                        <button type="submit" class="btn btn-sm bom-activate-btn <?= $allMaterialsReady ? 'is-recommended' : '' ?>" data-bom-activate-btn>
                            Aktifkan Formula
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
                </div>

                <div class="bom-accordion-panel" id="<?= htmlspecialchars($panelId) ?>" hidden>
                    <div class="bom-accordion-panel-inner">
                        <div class="table-responsive product-detail-items-wrap">
                            <table class="table material-storage-table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Raw Material</th>
                                        <th class="text-end">Komposisi / Batch (<?= htmlspecialchars(ucfirst($batchUnitLabel)) ?>)</th>
                                        <th class="text-end">Kebutuhan Target (<?= htmlspecialchars(ucfirst($batchUnitLabel)) ?>)</th>
                                        <th class="text-end">Stok Tersedia (<?= htmlspecialchars(ucfirst($batchUnitLabel)) ?>)</th>
                                        <th class="text-center">Status Bahan</th>
                                        <th class="text-end">Proporsi (%)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($itemCount === 0): ?>
                                    <tr>
                                        <td colspan="6" class="material-storage-empty">Komposisi bahan belum tercatat
                                            untuk versi ini.</td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($items as $iIdx => $item): ?>
                                    <?php
                                                    $dotColor = $bomColorPalette[($iIdx + $colorOffset) % count($bomColorPalette)];
                                                    $qty = max(0.0, (float) ($item['quantity_per_batch'] ?? 0));
                                                    $pct = $totalItemQty > 0 ? round(($qty / $totalItemQty) * 100, 1) : 0.0;
                                                    $reqTarget = $qty * $scaleFactor;
                                                    $availQty = !empty($item['stock_available']) ? max(0.0, (float) ($item['available_stock'] ?? 0)) : 0.0;
                                                    $shortageQty = max(0.0, $reqTarget - $availQty);
                                                    $isEnough = $availQty + 0.0001 >= $reqTarget;
                                                    $isZero = $availQty <= 0.0001;
                                                    ?>
                                    <tr data-bom-material-row
                                        data-qty-batch="<?= htmlspecialchars((string) $qty, ENT_QUOTES, 'UTF-8') ?>"
                                        data-avail-stock="<?= htmlspecialchars((string) $availQty, ENT_QUOTES, 'UTF-8') ?>">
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
                                        <td class="finish-good-detail-numeric-cell font-monospace fw-semibold" data-bom-req-cell>
                                            <?= $formatQuantity($reqTarget) ?>
                                        </td>
                                        <td class="finish-good-detail-numeric-cell font-monospace">
                                            <?= $rmStockAvailableGlobal ? $formatQuantity($availQty) : '—' ?>
                                        </td>
                                        <td class="text-center" data-bom-status-cell>
                                            <?php if (!$rmStockAvailableGlobal): ?>
                                            <span class="bom-mat-status is-unknown">Belum dicek</span>
                                            <?php elseif ($isEnough): ?>
                                            <span class="bom-mat-status is-ready">Tersedia</span>
                                            <?php elseif ($isZero): ?>
                                            <span class="bom-mat-status is-empty">Stok Kosong</span>
                                            <?php else: ?>
                                            <span class="bom-mat-status is-short">Kurang <?= $formatQuantity($shortageQty) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="finish-good-detail-numeric-cell font-monospace text-muted">
                                            <?= number_format($pct, 1, ',', '.') ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="bom-panel-footer">
                            <span class="bom-panel-scale-note" data-bom-scale-note>
                                Target <?= $formatQuantity($initialTargetOutput) ?> <?= htmlspecialchars($batchUnitLabel) ?> &middot; <?= number_format($scaleFactor, 2, ',', '.') ?>&times; basis batch
                            </span>
                            <?php if (!empty($formula['notes'])): ?>
                            <p class="product-detail-formula-notes mb-0"><?= htmlspecialchars($formula['notes']) ?></p>
                            <?php endif; ?>
                        </div>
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

    <section class="material-detail-section finish-production-history" data-detail-paginated data-unit-label="aktivitas" data-product-id="<?= (int) $product['id'] ?>" data-csrf-token="<?= htmlspecialchars($_SESSION['production_realization_csrf'] ?? '', ENT_QUOTES) ?>">
        <div class="material-detail-section-heading">
            <div>
                <h2>Riwayat Produksi</h2>
            </div>
            <span class="finish-production-summary" data-production-summary><?= count($production_history) ?> aktivitas · <?= count(array_filter($production_history, static fn (array $row): bool => ($row['status'] ?? 'rencana') === 'terealisasi')) ?> terealisasi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="start" aria-label="Pilih urutan Awal Produksi" aria-sort="none" aria-haspopup="true" aria-expanded="false">Awal Produksi <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu production-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbaru</button><button type="button" role="menuitem" data-sort-direction="1">Terlama</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th scope="col"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="end" aria-label="Pilih urutan Akhir Produksi" aria-sort="none" aria-haspopup="true" aria-expanded="false">Akhir Produksi <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu production-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbaru</button><button type="button" role="menuitem" data-sort-direction="1">Terlama</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th scope="col">No. produksi</th>
                            <th scope="col" class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="quantity" aria-label="Pilih urutan Jumlah dihasilkan" aria-sort="none" aria-haspopup="true" aria-expanded="false">Jumlah dihasilkan (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu production-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbesar</button><button type="button" role="menuitem" data-sort-direction="1">Terkecil</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th scope="col"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="version" aria-label="Pilih urutan Versi formula" aria-sort="none" aria-haspopup="true" aria-expanded="false">Versi formula <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu production-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbaru</button><button type="button" role="menuitem" data-sort-direction="1">Terlama</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th scope="col"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="activity" aria-label="Pilih urutan Aktivitas" aria-sort="none" aria-haspopup="true" aria-expanded="false">Aktivitas <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu production-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Rencana</button><button type="button" role="menuitem" data-sort-direction="-1">Terealisasi</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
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
                        <?php
                            $plannedStart = (string) ($production['tanggal_awal_rencana'] ?? '');
                            $plannedEnd = (string) ($production['tanggal_akhir_rencana'] ?? '');
                            $actualEnd = (string) ($production['tanggal_akhir_aktual'] ?? '');
                            $realized = ($production['status'] ?? 'rencana') === 'terealisasi' && $actualEnd !== '';
                            $productionNumber = (string) ($production['no_produksi'] ?? '');
                            $formulaVersion = (string) ($production['versi_formula'] ?? $production['formula_version'] ?? '');
                            $quantityKg = (float) ($production['jumlah_dihasilkan_kg'] ?? $production['quantity'] ?? 0);
                            $sortEndDate = $realized ? $actualEnd : $plannedEnd;
                            $sortActivity = $realized ? 'terealisasi' : 'rencana';
                            $scheduleDifference = $realized
                                ? \App\Services\ProductionRealization::scheduleDifference($plannedEnd, $actualEnd)
                                : null;
                        ?>
                        <tr data-paginate-item data-production-row data-production-id="<?= (int) $production['id'] ?>" data-status="<?= htmlspecialchars($sortActivity) ?>" data-sort-start="<?= htmlspecialchars($plannedStart) ?>" data-sort-end="<?= htmlspecialchars($sortEndDate) ?>" data-sort-quantity="<?= htmlspecialchars(number_format($quantityKg, 2, '.', '')) ?>" data-sort-version="<?= htmlspecialchars($formulaVersion) ?>" data-sort-activity="<?= htmlspecialchars($sortActivity) ?>">
                            <td class="production-start-cell" data-date="<?= htmlspecialchars($plannedStart) ?>"><?= htmlspecialchars($formatProductionDate($plannedStart)) ?></td>
                            <td class="production-end-cell">
                                <?php if ($realized): ?>
                                <strong class="production-actual-date"><?= htmlspecialchars($formatProductionDate($actualEnd)) ?></strong>
                                <small class="production-planned-note">Rencana: <?= htmlspecialchars($formatProductionDate($plannedEnd)) ?></small>
                                <span class="badge production-schedule-badge <?= $scheduleDifference['tone'] === 'danger' ? 'production-badge-danger' : 'production-badge-success' ?>"><?= htmlspecialchars($scheduleDifference['label']) ?></span>
                                <?php else: ?>
                                <span class="production-planned-date"><?= htmlspecialchars($formatProductionDate($plannedEnd)) ?></span>
                                <small class="production-planned-note">Rencana</small>
                                <?php if ($plannedEnd !== '' && $plannedEnd < $todayJakarta): ?>
                                <span class="badge production-schedule-badge production-badge-warning">Lewat jadwal</span>
                                <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="material-storage-code production-number"><?= htmlspecialchars($productionNumber) ?></span></td>
                            <td class="finish-good-detail-numeric-cell font-monospace text-end production-quantity"><strong><?= htmlspecialchars($formatQuantity($quantityKg)) ?></strong></td>
                            <td><span class="production-version-chip"><?= htmlspecialchars($formulaVersion !== '' ? (str_starts_with($formulaVersion, 'v') || $formulaVersion === 'Tidak tercatat' ? $formulaVersion : 'v'.$formulaVersion) : '—') ?></span></td>
                            <td class="production-activity-cell">
                                <?php if ($realized): ?>
                                <span class="badge production-badge-success production-status-badge" tabindex="-1">Terealisasi</span>
                                <?php else: ?>
                                <span class="badge production-badge-planned production-status-badge">Rencana</span>
                                <?php if ($canRealizeProduction): ?>
                                <button type="button" class="btn btn-primary btn-sm production-realize-button" data-realize-button data-production-id="<?= (int) $production['id'] ?>" data-production-number="<?= htmlspecialchars($productionNumber, ENT_QUOTES) ?>" data-planned-start="<?= htmlspecialchars($plannedStart, ENT_QUOTES) ?>" data-planned-end="<?= htmlspecialchars($plannedEnd, ENT_QUOTES) ?>" aria-label="Realisasi produksi <?= htmlspecialchars($productionNumber, ENT_QUOTES) ?>">Realisasi</button>
                                <?php endif; ?>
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
        <?php if ($canRealizeProduction): ?>
        <dialog class="production-realization-dialog" data-realization-dialog aria-labelledby="productionRealizationTitle">
            <div class="production-realization-card">
                <h2 id="productionRealizationTitle">Realisasi produksi</h2>
                <p class="production-realization-info" data-realization-info></p>
                <label for="productionRealizationDate">Tanggal realisasi (akhir produksi aktual)</label>
                <input id="productionRealizationDate" type="date" required data-realization-date aria-describedby="productionRealizationError">
                <small id="productionRealizationError" class="production-realization-error" data-realization-error role="alert"></small>
                <div class="production-realization-actions">
                    <button type="button" class="btn btn-outline-secondary" data-realization-cancel>Batal</button>
                    <button type="button" class="btn btn-primary" data-realization-save>Simpan realisasi</button>
                </div>
            </div>
        </dialog>
        <div class="production-realization-toast" role="status" aria-live="polite" data-realization-toast></div>
        <?php endif; ?>
    </section>

    <section class="material-detail-section stock-movement-history-section" data-detail-paginated data-unit-label="transaksi">
        <div class="material-detail-section-heading">
            <div>
                <h2>Riwayat Stok</h2>
            </div>
            <span><?= count($stock_movements) ?> transaksi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="transaction" aria-label="Pilih urutan Tanggal transaksi" aria-sort="none" aria-haspopup="true" aria-expanded="false">Tanggal transaksi <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbaru</button><button type="button" role="menuitem" data-sort-direction="1">Terlama</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="activity" aria-label="Pilih urutan Jenis aktivitas" aria-sort="none" aria-haspopup="true" aria-expanded="false">Jenis aktivitas <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Barang Masuk</button><button type="button" role="menuitem" data-sort-direction="-1">Barang Keluar</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th>No. referensi</th>
                            <th class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="quantity" aria-label="Pilih urutan Jumlah" aria-sort="none" aria-haspopup="true" aria-expanded="false">Jumlah (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbesar</button><button type="button" role="menuitem" data-sort-direction="1">Terkecil</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                            <th class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="stock" aria-label="Pilih urutan Stok Akhir" aria-sort="none" aria-haspopup="true" aria-expanded="false">Stok Akhir (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu detail-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="-1">Terbesar</button><button type="button" role="menuitem" data-sort-direction="1">Terkecil</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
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
                                $movementAt = trim((string) ($movement['movement_at'] ?? ''));
                                $movementQuantity = $movement['quantity'] ?? null;
                                $endingStock = $movement['after_stock'] ?? null;
                                ?>
                        <tr data-paginate-item data-sort-transaction="<?= htmlspecialchars($movementAt) ?>" data-sort-activity="<?= $incoming ? 'in' : 'out' ?>" data-sort-quantity="<?= is_numeric($movementQuantity) && is_finite((float) $movementQuantity) ? htmlspecialchars((string) $movementQuantity) : '' ?>" data-sort-stock="<?= is_numeric($endingStock) && is_finite((float) $endingStock) ? htmlspecialchars((string) $endingStock) : '' ?>">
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
        // Show/hide overflow versions (> 5) inside grouped Raw Material table while updating rowspan
        document.querySelectorAll('[data-rm-group]').forEach((group) => {
            const overflowRows = Array.from(group.querySelectorAll('[data-rm-overflow="true"]'));
            const mergedCells = Array.from(group.querySelectorAll('[data-rm-merged]'));
            const moreBtn = group.querySelector('[data-rm-more-btn]');

            if (!moreBtn || overflowRows.length === 0) return;

            const collapsedRowspan = parseInt(group.dataset.collapsedRowspan || '1', 10);
            const expandedRowspan = parseInt(group.dataset.expandedRowspan || String(collapsedRowspan), 10);

            function syncGroup() {
                const showAll = group.dataset.showAll === 'true';
                overflowRows.forEach((row) => {
                    row.hidden = !showAll;
                });

                const targetSpan = showAll ? expandedRowspan : collapsedRowspan;
                mergedCells.forEach((cell) => {
                    cell.rowSpan = targetSpan;
                });

                const hiddenCount = moreBtn.dataset.hiddenCount || String(overflowRows.length);
                moreBtn.textContent = showAll ? 'Sembunyikan' : `Lihat ${hiddenCount} versi lainnya`;
            }

            moreBtn.addEventListener('click', () => {
                group.dataset.showAll = group.dataset.showAll === 'true' ? 'false' : 'true';
                syncGroup();
            });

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
            let items = Array.from(section.querySelectorAll('[data-paginate-item]'));
            const originalOrder = new Map(items.map((item, index) => [item, index]));
            const sortHeaders = Array.from(section.querySelectorAll('[data-sort-key]'));
            const bar = section.querySelector('[data-pagination-bar]');
            const sizeSelect = section.querySelector('[data-pagination-size]');
            const statusEl = section.querySelector('[data-pagination-status]');
            const pageEl = section.querySelector('[data-pagination-page]');
            const prevBtn = section.querySelector('[data-pagination-prev]');
            const nextBtn = section.querySelector('[data-pagination-next]');
            const unitLabel = section.dataset.unitLabel || 'data';

            if (!bar || !sizeSelect || !statusEl || !pageEl || !prevBtn || !nextBtn) return;

            let currentPage = 1;
            let activeSort = null;

            function compareVersion(leftValue, rightValue) {
                const leftParts = leftValue.match(/\d+/g)?.map(Number) || [];
                const rightParts = rightValue.match(/\d+/g)?.map(Number) || [];
                if (!leftParts.length || !rightParts.length) {
                    if (leftParts.length !== rightParts.length) return leftParts.length ? -1 : 1;
                    return leftValue.localeCompare(rightValue, 'id', { sensitivity: 'base' });
                }
                const partCount = Math.max(leftParts.length, rightParts.length);
                for (let index = 0; index < partCount; index += 1) {
                    const difference = (leftParts[index] || 0) - (rightParts[index] || 0);
                    if (difference !== 0) return difference;
                }
                return 0;
            }

            function versionSortValue(value) {
                let versions = [value];
                if (value.startsWith('[')) {
                    try {
                        versions = JSON.parse(value);
                    } catch (error) {
                        versions = [];
                    }
                }
                versions = versions
                    .map((version) => String(version ?? '').trim())
                    .filter((version) => /\d/.test(version));
                if (!versions.length) return '';
                return versions.reduce((latest, version) => (
                    !latest || compareVersion(version, latest) > 0 ? version : latest
                ), '');
            }

            function sortItems() {
                if (!activeSort) {
                    items.sort((left, right) => originalOrder.get(left) - originalOrder.get(right));
                } else {
                    const { key, direction } = activeSort;
                    items.sort((left, right) => {
                        let leftValue = left.dataset[`sort${key[0].toUpperCase()}${key.slice(1)}`] || '';
                        let rightValue = right.dataset[`sort${key[0].toUpperCase()}${key.slice(1)}`] || '';
                        if (key === 'version') {
                            leftValue = versionSortValue(leftValue);
                            rightValue = versionSortValue(rightValue);
                        }
                        if (!leftValue || !rightValue) {
                            if (leftValue !== rightValue) return leftValue ? -1 : 1;
                            return originalOrder.get(left) - originalOrder.get(right);
                        }
                        let difference = 0;
                        if (key === 'quantity' || key === 'stock') {
                            const leftNumber = Number(leftValue);
                            const rightNumber = Number(rightValue);
                            const leftValid = Number.isFinite(leftNumber);
                            const rightValid = Number.isFinite(rightNumber);
                            if (leftValid !== rightValid) return leftValid ? -1 : 1;
                            if (!leftValid) return originalOrder.get(left) - originalOrder.get(right);
                            difference = leftNumber - rightNumber;
                        } else if (key === 'activity') {
                            const priority = { rencana: 0, in: 0, terealisasi: 1, out: 1 };
                            difference = (priority[leftValue] ?? 2) - (priority[rightValue] ?? 2);
                        } else if (key === 'version') {
                            difference = compareVersion(leftValue, rightValue);
                        } else {
                            difference = leftValue.localeCompare(rightValue, 'id', { sensitivity: 'base' });
                        }
                        return difference * direction || originalOrder.get(left) - originalOrder.get(right);
                    });
                }
                const itemParent = items[0]?.parentElement;
                if (itemParent) items.forEach((item) => itemParent.appendChild(item));
            }

            function closeSortMenus() {
                sortHeaders.forEach((header) => {
                    header.setAttribute('aria-expanded', 'false');
                    const menu = header.parentElement.querySelector('.raw-sort-menu');
                    menu.hidden = true;
                    menu.style.removeProperty('position');
                    menu.style.removeProperty('left');
                    menu.style.removeProperty('top');
                    menu.style.removeProperty('z-index');
                });
            }

            function renderSortState() {
                sortHeaders.forEach((header) => {
                    const isActive = activeSort?.key === header.dataset.sortKey;
                    header.classList.toggle('is-active', isActive);
                    header.setAttribute('aria-sort', isActive
                        ? (activeSort.direction === 1 ? 'ascending' : 'descending')
                        : 'none');
                    const icon = header.querySelector('.raw-sort-icon');
                    icon.textContent = isActive
                        ? (activeSort.direction === 1 ? '\u25B2' : '\u25BC')
                        : '\u25BC';
                });
            }

            sortHeaders.forEach((header) => {
                const menu = header.parentElement.querySelector('.raw-sort-menu');
                header.addEventListener('click', () => {
                    const open = menu.hidden;
                    closeSortMenus();
                    if (!open) return;
                    menu.hidden = false;
                    menu.style.position = 'fixed';
                    menu.style.left = '0px';
                    menu.style.top = '0px';
                    menu.style.zIndex = '1200';
                    const headerRect = header.getBoundingClientRect();
                    const menuRect = menu.getBoundingClientRect();
                    const top = headerRect.bottom + menuRect.height + 8 <= window.innerHeight
                        ? headerRect.bottom + 4
                        : Math.max(8, headerRect.top - menuRect.height - 4);
                    const left = Math.max(8, Math.min(headerRect.left, window.innerWidth - menuRect.width - 8));
                    menu.style.left = `${left}px`;
                    menu.style.top = `${top}px`;
                    header.setAttribute('aria-expanded', 'true');
                });
                menu.querySelectorAll('[data-sort-direction]').forEach((option) => {
                    option.addEventListener('click', () => {
                        activeSort = { key: header.dataset.sortKey, direction: Number(option.dataset.sortDirection) };
                        closeSortMenus();
                        renderSortState();
                        currentPage = 1;
                        sortItems();
                        renderPage();
                    });
                });
                menu.querySelector('[data-sort-reset]').addEventListener('click', () => {
                    activeSort = null;
                    closeSortMenus();
                    renderSortState();
                    currentPage = 1;
                    sortItems();
                    renderPage();
                });
            });
            if (sortHeaders.length) {
                document.addEventListener('click', (event) => {
                    if (!section.contains(event.target) || !event.target.closest('.raw-sort-control')) closeSortMenus();
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape') closeSortMenus();
                });
                window.addEventListener('scroll', closeSortMenus, true);
                window.addEventListener('resize', closeSortMenus);
                section.addEventListener('production-row-updated', () => {
                    if (activeSort) sortItems();
                    renderPage();
                });
            }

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

                let visibleIdx = 0;
                items.forEach((item, index) => {
                    const isHidden = index < start || index >= end;
                    item.hidden = isHidden;
                    if (item.classList.contains('raw-usage-group')) {
                        item.classList.toggle('is-striped', !isHidden && visibleIdx % 2 === 1);
                    }
                    if (!isHidden) {
                        visibleIdx += 1;
                    }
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

        const dialog = document.querySelector('[data-realization-dialog]');
        if (dialog) {
            const section = dialog.closest('[data-product-id]');
            const input = dialog.querySelector('[data-realization-date]');
            const info = dialog.querySelector('[data-realization-info]');
            const error = dialog.querySelector('[data-realization-error]');
            const save = dialog.querySelector('[data-realization-save]');
            const toast = document.querySelector('[data-realization-toast]');
            let activeButton = null;
            let activeRow = null;
            let toastTimer = null;

            const todayJakarta = () => {
                const parts = new Intl.DateTimeFormat('en', {
                    timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit'
                }).formatToParts(new Date());
                const values = Object.fromEntries(parts.map((part) => [part.type, part.value]));
                return `${values.year}-${values.month}-${values.day}`;
            };
            const formatDate = (value) => {
                const [year, month, day] = value.split('-');
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                return `${day} ${months[Number(month) - 1]} ${year}`;
            };
            const closeDialog = () => {
                if (dialog.open) dialog.close();
            };
            const setError = (message) => {
                error.textContent = message || '';
                input.setAttribute('aria-invalid', message ? 'true' : 'false');
            };
            const updateSummary = () => {
                const rows = Array.from(section.querySelectorAll('[data-production-row]'));
                const realizedCount = rows.filter((row) => row.dataset.status === 'terealisasi').length;
                section.querySelector('[data-production-summary]').textContent = `${rows.length} aktivitas · ${realizedCount} terealisasi`;
            };
            const append = (parent, tag, className, text) => {
                const element = document.createElement(tag);
                if (className) element.className = className;
                if (text !== undefined) element.textContent = text;
                parent.append(element);
                return element;
            };
            const patchRow = (row, production) => {
                const plannedEnd = production.tanggal_akhir_rencana;
                const actualEnd = production.tanggal_akhir_aktual;
                const endCell = row.querySelector('.production-end-cell');
                endCell.replaceChildren();
                append(endCell, 'strong', 'production-actual-date', formatDate(actualEnd));
                append(endCell, 'small', 'production-planned-note', `Rencana: ${formatDate(plannedEnd)}`);
                const planned = new Date(`${plannedEnd}T12:00:00+07:00`);
                const actual = new Date(`${actualEnd}T12:00:00+07:00`);
                const days = Math.round(Math.abs(actual - planned) / 86400000);
                const schedule = actualEnd > plannedEnd
                    ? { label: `Terlambat ${days} hari`, tone: 'danger' }
                    : (actualEnd < plannedEnd ? { label: `Lebih cepat ${days} hari`, tone: 'success' } : { label: 'Tepat waktu', tone: 'success' });
                append(endCell, 'span', `badge production-schedule-badge production-badge-${schedule.tone}`, schedule.label);
                row.dataset.status = 'terealisasi';
                row.dataset.sortEnd = actualEnd;
                row.dataset.sortActivity = 'terealisasi';
                const activity = row.querySelector('.production-activity-cell');
                activity.replaceChildren();
                append(activity, 'span', 'badge production-badge-success production-status-badge', 'Terealisasi').tabIndex = -1;
                updateSummary();
                section.dispatchEvent(new Event('production-row-updated'));
            };

            section.querySelectorAll('[data-realize-button]').forEach((button) => {
                button.addEventListener('click', () => {
                    activeButton = button;
                    activeRow = button.closest('[data-production-row]');
                    input.min = button.dataset.plannedStart;
                    input.max = todayJakarta();
                    input.value = input.min > input.max ? input.min : input.max;
                    info.textContent = `${button.dataset.productionNumber} · Rencana ${formatDate(button.dataset.plannedStart)}–${formatDate(button.dataset.plannedEnd)}`;
                    setError(input.min > input.max ? 'Tanggal awal rencana belum tiba, sehingga produksi belum dapat direalisasi.' : '');
                    save.disabled = input.min > input.max;
                    dialog.showModal();
                    requestAnimationFrame(() => input.focus());
                });
            });
            input.addEventListener('input', () => setError(''));
            dialog.querySelector('[data-realization-cancel]').addEventListener('click', closeDialog);
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) closeDialog();
            });
            dialog.addEventListener('close', () => {
                if (activeButton?.isConnected) activeButton.focus();
                activeButton = null;
            });
            save.addEventListener('click', async () => {
                const today = todayJakarta();
                if (!input.value) return setError('Tanggal realisasi wajib diisi.');
                if (input.value < input.min) return setError('Tanggal realisasi tidak boleh sebelum tanggal awal rencana.');
                if (input.value > today) return setError('Tanggal realisasi tidak boleh menggunakan tanggal di masa depan.');
                if (!input.checkValidity()) return setError('Masukkan tanggal realisasi yang valid.');

                setError('');
                save.disabled = true;
                save.textContent = 'Menyimpan…';
                try {
                    const response = await fetch(`/master/products/production-history/${section.dataset.productId}/${activeRow.dataset.productionId}/realize`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-Token': section.dataset.csrfToken
                        },
                        body: JSON.stringify({ tanggal_realisasi: input.value })
                    });
                    const result = await response.json();
                    if (!response.ok) throw new Error(result.error || 'Realisasi gagal disimpan. Coba kembali.');
                    closeDialog();
                    patchRow(activeRow, result.production);
                    activeRow.querySelector('.production-status-badge')?.focus();
                    toast.textContent = 'Realisasi dicatat. Akhir produksi kini memakai tanggal aktual.';
                    toast.classList.add('is-visible');
                    window.clearTimeout(toastTimer);
                    toastTimer = window.setTimeout(() => toast.classList.remove('is-visible'), 5000);
                } catch (requestError) {
                    setError(requestError.message || 'Realisasi gagal disimpan. Coba kembali.');
                } finally {
                    save.disabled = false;
                    save.textContent = 'Simpan realisasi';
                }
            });
        }

        // Category inline toggle
        const catToggle = document.getElementById('fgCategoryEditToggle');
        const catForm = document.getElementById('fgCategoryEditForm');
        const catCancel = document.getElementById('fgCategoryEditCancel');
        if (catToggle && catForm) {
            catToggle.addEventListener('click', () => {
                catForm.hidden = false;
                catToggle.hidden = true;
            });
            if (catCancel) {
                catCancel.addEventListener('click', () => {
                    catForm.hidden = true;
                    catToggle.hidden = false;
                });
            }
        }

        // Live target production recalculation across all BOM versions
        const targetInput = document.getElementById('bomTargetOutputInput');
        const resetBatchBtn = document.getElementById('bomTargetResetBatchBtn');
        if (bomSection && targetInput) {
            const rmStockReady = bomSection.dataset.rmStockAvailable === '1';
            const formatIdQty = (val) => {
                const rounded = Math.round(val * 100) / 100;
                const isInt = Math.abs(rounded - Math.round(rounded)) < 0.0001;
                return rounded.toLocaleString('id-ID', {
                    minimumFractionDigits: isInt ? 0 : 2,
                    maximumFractionDigits: 2,
                });
            };
            const recalcBomReadiness = () => {
                const rawTarget = parseFloat(targetInput.value);
                const defaultBatch = parseFloat(targetInput.dataset.defaultBatch || '1000') || 1000;
                const targetQty = Number.isFinite(rawTarget) && rawTarget > 0 ? rawTarget : defaultBatch;

                bomSection.querySelectorAll('[data-bom-form-target]').forEach((hiddenInput) => {
                    hiddenInput.value = targetQty.toFixed(2);
                });

                bomSection.querySelectorAll('[data-bom-card]').forEach((card) => {
                    const batchSize = Math.max(1, parseFloat(card.dataset.bomBatchSize || '1000') || 1000);
                    const unit = card.dataset.bomUnit || 'kg';
                    const scale = targetQty / batchSize;

                    const rows = Array.from(card.querySelectorAll('[data-bom-material-row]'));
                    let readyCount = 0;
                    let shortCount = 0;

                    rows.forEach((row) => {
                        const qtyBatch = Math.max(0, parseFloat(row.dataset.qtyBatch || '0') || 0);
                        const availStock = Math.max(0, parseFloat(row.dataset.availStock || '0') || 0);
                        const reqQty = qtyBatch * scale;
                        const reqCell = row.querySelector('[data-bom-req-cell]');
                        if (reqCell) {
                            reqCell.textContent = formatIdQty(reqQty);
                        }

                        const statusCell = row.querySelector('[data-bom-status-cell]');
                        const enough = availStock + 0.0001 >= reqQty;
                        const isZero = availStock <= 0.0001;
                        if (enough && qtyBatch > 0) {
                            readyCount += 1;
                        } else {
                            shortCount += 1;
                        }

                        if (statusCell && rmStockReady) {
                            const span = document.createElement('span');
                            if (enough) {
                                span.className = 'bom-mat-status is-ready';
                                span.textContent = 'Tersedia';
                            } else if (isZero) {
                                span.className = 'bom-mat-status is-empty';
                                span.textContent = 'Stok Kosong';
                            } else {
                                span.className = 'bom-mat-status is-short';
                                span.textContent = `Kurang ${formatIdQty(reqQty - availStock)}`;
                            }
                            statusCell.replaceChildren(span);
                        }
                    });

                    card.querySelectorAll('[data-bom-legend-item]').forEach((chip) => {
                        const qtyBatch = Math.max(0, parseFloat(chip.dataset.qtyBatch || '0') || 0);
                        const availStock = Math.max(0, parseFloat(chip.dataset.availStock || '0') || 0);
                        const reqQty = qtyBatch * scale;
                        chip.classList.toggle('is-material-short', rmStockReady && (availStock + 0.0001 < reqQty));
                    });

                    const badge = card.querySelector('[data-bom-readiness-badge]');
                    const allReady = rmStockReady && rows.length > 0 && shortCount === 0;
                    if (badge && rmStockReady && rows.length > 0) {
                        badge.classList.toggle('is-ready', allReady);
                        badge.classList.toggle('is-short', !allReady);
                        badge.innerHTML = allReady
                            ? `<i class="fas fa-check-circle me-1" aria-hidden="true"></i>Material Tersedia (${readyCount}/${rows.length})`
                            : `<i class="fas fa-exclamation-circle me-1" aria-hidden="true"></i>${shortCount}/${rows.length} Bahan Kurang`;
                    }

                    const activateBtn = card.querySelector('[data-bom-activate-btn]');
                    if (activateBtn) {
                        activateBtn.classList.toggle('is-recommended', allReady);
                    }

                    const scaleNote = card.querySelector('[data-bom-scale-note]');
                    if (scaleNote) {
                        scaleNote.textContent = `Target ${formatIdQty(targetQty)} ${unit} · ${scale.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}× basis batch`;
                    }
                });
            };

            targetInput.addEventListener('input', recalcBomReadiness);
            if (resetBatchBtn) {
                resetBatchBtn.addEventListener('click', () => {
                    targetInput.value = targetInput.dataset.defaultBatch || '1000';
                    recalcBomReadiness();
                });
            }
        }
    })();

</script>

@include('layouts.footer')
