@php
$pageTitle = 'Detail Varian Formula - ' . $variant['label'];
$totalPercentage = (float) $variant['total_fraction'] * 100;
$statusLabels = [
    'catalog' => 'Katalog',
    'existing' => 'Existing (catatan workbook)',
    'alternative' => 'Alternatif workbook',
    'needs_review' => 'Perlu verifikasi',
];
$statusClasses = [
    'catalog' => 'is-catalog',
    'existing' => 'is-source-existing',
    'alternative' => 'is-draft',
    'needs_review' => 'is-unmapped',
];
$hasSourceQuantities = count(array_filter($variant['items'], static fn (array $item): bool => $item['quantity'] !== null)) > 0;
$bomInfo = $bom_info ?? null;
$createdBy = trim((string) ($bomInfo['created_by_name'] ?? '')) ?: 'Tidak tersedia';
$updatedBy = trim((string) ($bomInfo['updated_by_name'] ?? '')) ?: 'Belum ada perubahan';
$lastUpdated = !empty($bomInfo['updated_at'])
    ? date('d-m-Y H:i', strtotime($bomInfo['updated_at']))
    : (!empty($bomInfo['created_at'])
        ? date('d-m-Y H:i', strtotime($bomInfo['created_at']))
        : 'Tidak tersedia');
$changeNote = trim((string) ($bomInfo['change_note'] ?? ''));
if ($changeNote === '' && $bomInfo) {
    $changeNote = trim((string) ($bomInfo['notes'] ?? ''));
}
$changeNote = $changeNote !== '' ? $changeNote : 'Tidak ada catatan.';
@endphp
@include('layouts.header')

<div class="material-detail-page formula-family-page">
    <a href="<?= !empty($return_to_boms) ? '/master/boms?family='.rawurlencode($variant['family_id']) : '/master/formulas' ?>" class="material-detail-back">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> <?= !empty($return_to_boms) ? 'Kembali ke daftar BOM '.$variant['family_name'] : 'Kembali ke Data Formula' ?>
    </a>

    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code"><?= htmlspecialchars($variant['product_group'], ENT_QUOTES, 'UTF-8') ?></span>
            <h1><?= htmlspecialchars($variant['label'], ENT_QUOTES, 'UTF-8') ?></h1>
            <p><?= htmlspecialchars($variant['family_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($variant['source_file'], ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <span class="formula-status-badge <?= $statusClasses[$variant['status']] ?? 'is-catalog' ?>">
            <?= htmlspecialchars($statusLabels[$variant['status']] ?? 'Katalog', ENT_QUOTES, 'UTF-8') ?>
        </span>
    </header>

    <div class="alert alert-warning">
        Ini adalah rincian katalog sumber, bukan BOM aktif. Verifikasi komposisi dan pemetaan produk sebelum digunakan untuk produksi.
    </div>

    <section class="material-detail-summary">
        <div>
            <span>Total komposisi tercatat</span>
            <strong><?= number_format($totalPercentage, 4, ',', '.') ?>%</strong>
        </div>
        <div>
            <span>Jumlah bahan</span>
            <strong><?= count($variant['items']) ?></strong>
        </div>
        <div>
            <span>Sumber</span>
            <strong><?= htmlspecialchars($variant['source_sheet'] ?: $variant['source_file'], ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div>
            <span>Baris workbook</span>
            <strong><?= $variant['source_row'] !== null ? (int) $variant['source_row'] : 'Tidak tersedia' ?></strong>
        </div>
    </section>

    <section class="material-detail-section formula-information-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Informasi Data</h2>
                <p>Riwayat sumber dan perubahan data formula.</p>
            </div>
        </div>
        <div class="formula-info-panel">
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="fas fa-user"></i></span>
                <div>
                    <div class="formula-info-label">Dibuat oleh</div>
                    <div class="fw-semibold"><?= htmlspecialchars($createdBy) ?></div>
                </div>
            </div>
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="far fa-clock"></i></span>
                <div>
                    <div class="formula-info-label">Update terakhir</div>
                    <div class="fw-semibold"><?= htmlspecialchars($lastUpdated) ?></div>
                </div>
            </div>
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="fas fa-user-pen"></i></span>
                <div>
                    <div class="formula-info-label">Diubah oleh</div>
                    <div class="fw-semibold"><?= htmlspecialchars($updatedBy) ?></div>
                </div>
            </div>
            <div class="formula-info-row">
                <span class="formula-info-icon"><i class="far fa-sticky-note"></i></span>
                <div class="flex-grow-1">
                    <div class="formula-info-label">Catatan</div>
                    <div class="fw-semibold"><?= nl2br(htmlspecialchars($changeNote)) ?></div>
                </div>
            </div>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Komposisi bahan</h2>
                <p>
                    <?php if ($hasSourceQuantities): ?>
                        Nilai bahan asli dipertahankan; persentase menunjukkan proporsi relatif terhadap total nilai sumber.
                    <?php else: ?>
                        Persentase mengikuti nilai sumber dan tidak dinormalisasi.
                    <?php endif; ?>
                </p>
            </div>
            <span><?= count($variant['items']) ?> bahan</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <?php if ($hasSourceQuantities): ?>
                                <th class="text-end">Nilai sumber</th>
                            <?php endif; ?>
                            <th class="text-end">Proporsi (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($variant['items'] as $item): ?>
                            <?php $itemPercentage = (float) $item['fraction'] * 100; ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <?php if ($hasSourceQuantities): ?>
                                    <td class="text-end font-monospace"><?= $item['quantity'] !== null ? number_format((float) $item['quantity'], 4, ',', '.') : '—' ?></td>
                                <?php endif; ?>
                                <td class="text-end font-monospace"><?= number_format($itemPercentage, 4, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>Total</th>
                            <?php if ($hasSourceQuantities): ?>
                                <th class="text-end font-monospace"><?= number_format((float) $variant['source_total'], 4, ',', '.') ?></th>
                            <?php endif; ?>
                            <th class="text-end font-monospace"><?= number_format($totalPercentage, 4, ',', '.') ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </section>

    <?php if ($variant['properties'] !== []): ?>
        <section class="material-detail-section">
            <div class="material-detail-section-heading">
                <div><h2>Parameter kualitas dari workbook</h2></div>
            </div>
            <div class="row g-3">
                <?php foreach ($variant['properties'] as $property): ?>
                    <div class="col-6 col-md-3">
                        <div class="card border-0 bg-light h-100">
                            <div class="card-body">
                                <span class="d-block text-secondary small"><?= htmlspecialchars($property['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <strong><?= number_format((float) $property['value'], 4, ',', '.') ?></strong>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($variant['notes'] !== []): ?>
        <section class="material-detail-section">
            <div class="material-detail-section-heading">
                <div>
                    <h2>Catatan sumber</h2>
                    <p>Catatan ditampilkan sebagai referensi, bukan keputusan sistem.</p>
                </div>
            </div>
            <ul class="mb-0">
                <?php foreach ($variant['notes'] as $note): ?>
                    <li><?= htmlspecialchars($note, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($variant['assignments'] !== []): ?>
        <section class="material-detail-section">
            <div class="material-detail-section-heading">
                <div>
                    <h2>Produk, Nomat, dan pelanggan</h2>
                    <p>Pemetaan yang tercatat pada sumber formula.</p>
                </div>
                <span><?= count($variant['assignments']) ?> relasi</span>
            </div>
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead><tr><th>Nomat</th><th>Produk</th><th>Pelanggan</th></tr></thead>
                    <tbody>
                        <?php foreach ($variant['assignments'] as $assignment): ?>
                            <tr>
                                <td><?= htmlspecialchars($assignment['nomat'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($assignment['product'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($assignment['customer'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php else: ?>
        <div class="alert alert-secondary mb-0">Belum ada pemetaan Nomat atau produk SAP untuk varian ini.</div>
    <?php endif; ?>
</div>

@include('layouts.footer')
