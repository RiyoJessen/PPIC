@php
$pageTitle = 'Detail Bahan Baku - ' . $material['name'];
$statusClass = strtolower($material['stock_status']);
$formatQuantity = static function (float $quantity): string {
    $formatted = number_format($quantity, 2, ',', '.');

    return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
};
@endphp
@include('layouts.header')

<div class="material-detail-page material-raw-detail-page">
    <a href="/master/materials" class="material-detail-back">
        <i class="fas fa-arrow-left"></i> Kembali ke Data Raw Material
    </a>

    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code"><?= htmlspecialchars($material['code']) ?></span>
            <h1><?= htmlspecialchars($material['name']) ?></h1>
            <p><?= htmlspecialchars($material['category_name'] ?? 'Bahan baku') ?></p>
        </div>
        <span class="material-storage-status status-<?= htmlspecialchars($statusClass) ?>">
            <?= htmlspecialchars($material['stock_status']) ?>
        </span>
    </header>

    <section class="material-detail-summary">
        <div>
            <span>Stok tersedia</span>
            <strong><?= number_format((float) $material['available_stock'], 0, ',', '.') ?></strong>
        </div>
        <div>
            <span>Minimum stok</span>
            <strong><?= !empty($material['minimum_stock_note']) ? htmlspecialchars($material['minimum_stock_note']) : number_format((float) $material['minimum_stock'], 0, ',', '.') ?></strong>
        </div>
    </section>

    <section class="material-detail-section">
        <div class="material-detail-section-heading">
            <div>
                <h2>Material Equivalent</h2>
                <p>Baris Data Raw Material dengan nama dan nomor material yang sama.</p>
            </div>
            <span><?= count($equivalent_materials) ?> baris data</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Jenis Baris</th>
                            <th>Nama Material</th>
                            <th>Kode Material</th>
                            <th>Display SAP</th>
                            <th>Vendor</th>
                            <th>Stok (kg)</th>
                            <th>Posisi Gudang</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($equivalent_materials)): ?>
                            <tr>
                                <td class="material-storage-empty">-</td>
                                <td class="material-storage-empty">-</td>
                                <td class="material-storage-empty">-</td>
                                <td class="material-storage-empty">-</td>
                                <td class="material-storage-empty">-</td>
                                <td class="material-storage-empty">-</td>
                                <td class="material-storage-empty">-</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($equivalent_materials as $equivalent): ?>
                                <tr>
                                    <td><?= htmlspecialchars($equivalent['record_type']) ?></td>
                                    <td><?= htmlspecialchars($equivalent['name']) ?></td>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($equivalent['code']) ?></span></td>
                                    <td><?= htmlspecialchars($equivalent['specification']) ?></td>
                                    <td><?= htmlspecialchars($equivalent['vendor_name']) ?></td>
                                    <td class="material-detail-numeric-cell font-monospace">
                                        <?= $equivalent['available_stock'] === null ? '-' : $formatQuantity((float) $equivalent['available_stock']) ?>
                                    </td>
                                    <td><?= htmlspecialchars($equivalent['warehouse_name'] ?? '-') ?></td>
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
                <h2>Vendor dan Lead Time</h2>
                <p>Setiap vendor ditampilkan sebagai baris terpisah sesuai workbook sumber.</p>
            </div>
            <span><?= count($material['vendor_options'] ?? []) ?> vendor</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Material</th>
                            <th>Vendor</th>
                            <th class="text-center">Lead Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($material['vendor_options'])): ?>
                            <tr><td colspan="3" class="material-storage-empty">Belum ada data vendor untuk material ini.</td></tr>
                        <?php else: ?>
                            <?php foreach ($material['vendor_options'] as $vendor): ?>
                                <tr>
                                    <td><?= htmlspecialchars($vendor['material_specification'] ?: '-') ?></td>
                                    <td><?= htmlspecialchars($vendor['supplier_name'] ?? 'Vendor tidak terdaftar') ?></td>
                                    <td class="material-detail-numeric-cell"><?= (int) $vendor['lead_time_days'] ?> hari</td>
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
                <h2>Riwayat Barang Datang</h2>
                <p>Daftar batch yang pernah dicatat masuk ke persediaan bahan.</p>
            </div>
            <span><?= count($arrivals) ?> batch</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal kedatangan</th>
                            <th>No. batch / lot</th>
                            <th>Jumlah diterima (kg)</th>
                            <th>Gudang</th>
                            <th>Tanggal kedaluwarsa</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($arrivals)): ?>
                            <tr><td colspan="6" class="material-storage-empty">Belum ada riwayat batch kedatangan yang tercatat.</td></tr>
                        <?php else: ?>
                            <?php foreach ($arrivals as $arrival): ?>
                                <tr>
                                    <td>
                                        <?= !empty($arrival['received_date']) ? htmlspecialchars(date('d-m-Y', strtotime($arrival['received_date']))) : 'Tanggal tidak tercatat' ?>
                                    </td>
                                    <td>
                                        <span class="material-storage-code"><?= htmlspecialchars($arrival['batch_number']) ?></span>
                                        <?php if (!empty($arrival['coa_number'])): ?>
                                            <div class="material-storage-meta">COA: <?= htmlspecialchars($arrival['coa_number']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="material-detail-numeric-cell font-monospace">
                                        <strong><?= number_format((float) $arrival['initial_qty'], 0, ',', '.') ?></strong>
                                    </td>
                                    <td><?= htmlspecialchars($arrival['warehouse_name'] ?? '-') ?></td>
                                    <td>
                                        <?= !empty($arrival['expired_date']) ? htmlspecialchars(date('d-m-Y', strtotime($arrival['expired_date']))) : '-' ?>
                                    </td>
                                    <td><?= htmlspecialchars($arrival['movement_notes'] ?: ($arrival['reference_number'] ?? '-')) ?></td>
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
                <h2>Riwayat Barang Keluar</h2>
                <p>Transaksi pengurangan persediaan bahan baku, baik untuk kebutuhan produksi, perpindahan stok, maupun penyesuaian inventaris.</p>
            </div>
            <span><?= count($outgoing_movements ?? []) ?> transaksi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis pengeluaran</th>
                            <th>No. referensi</th>
                            <th>Batch / Lot</th>
                            <th>Jumlah keluar (kg)</th>
                            <th>Gudang</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($outgoing_movements)): ?>
                            <tr><td colspan="7" class="material-storage-empty">Belum ada riwayat pengeluaran barang yang tercatat.</td></tr>
                        <?php else: ?>
                            <?php foreach ($outgoing_movements as $movement): ?>
                                <?php
                                $movementLabels = [
                                    'out_production' => 'Pemakaian produksi',
                                    'out_transfer' => 'Transfer keluar',
                                    'out_adjustment' => 'Penyesuaian stok',
                                ];
                                ?>
                                <tr>
                                    <td><?= !empty($movement['created_at']) ? htmlspecialchars(date('d-m-Y H:i', strtotime($movement['created_at']))) : '-' ?></td>
                                    <td><?= htmlspecialchars($movementLabels[$movement['movement_type']] ?? $movement['movement_type']) ?></td>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($movement['reference_number'] ?: '-') ?></span></td>
                                    <td><?= htmlspecialchars($movement['batch_number'] ?? '-') ?></td>
                                    <td class="material-detail-numeric-cell font-monospace"><strong class="text-danger">−<?= $formatQuantity((float) $movement['quantity']) ?></strong></td>
                                    <td><?= htmlspecialchars($movement['warehouse_name'] ?? '-') ?></td>
                                    <td>
                                        <?= htmlspecialchars($movement['notes'] ?: '-') ?>
                                        <?php if (!empty($movement['user_name'])): ?><div class="material-storage-meta">Oleh <?= htmlspecialchars($movement['user_name']) ?></div><?php endif; ?>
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
                <h2>Daftar Produk dan Formula Pengguna Bahan Baku</h2>
                <p>Menampilkan produk yang menggunakan bahan baku ini beserta komposisi, versi BOM, dan jumlah kebutuhan bahan dalam setiap batch produksi.</p>
            </div>
            <span><?= count($products) ?> formula</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Versi formula</th>
                            <th class="text-center">Status</th>
                            <th>Basis batch produk (kg)</th>
                            <th>Kebutuhan bahan per batch (kg)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                            <tr><td colspan="5" class="material-storage-empty">Bahan ini belum tercantum pada formula BOM produk mana pun.</td></tr>
                        <?php else: ?>
                            <?php foreach ($products as $product): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($product['product_name']) ?></strong>
                                        <div class="material-storage-meta"><?= htmlspecialchars($product['product_code']) ?></div>
                                    </td>
                                    <td><span class="material-storage-code"><?= htmlspecialchars($product['version']) ?></span></td>
                                    <td class="text-center">
                                        <span class="material-storage-status <?= (int) $product['is_active'] === 1 ? 'status-aman' : 'status-waspada' ?>">
                                            <?= (int) $product['is_active'] === 1 ? 'Aktif' : 'Tidak aktif' ?>
                                        </span>
                                    </td>
                                    <td class="material-detail-numeric-cell font-monospace">
                                        <?= number_format((float) $product['batch_size'], 0, ',', '.') ?>
                                    </td>
                                    <td class="material-detail-numeric-cell font-monospace">
                                        <strong><?= $formatQuantity((float) $product['quantity_per_batch']) ?></strong>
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
