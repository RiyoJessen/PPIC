@php
$pageTitle = 'Detail Bahan Baku - ' . $material['name'];
$statusClass = strtolower(str_replace(' ', '-', $material['stock_status']));
$stockSnapshotDate = trim((string) ($material['stock_as_of_date'] ?? ''));
$stockSnapshotLabel = 'Tanggal data tidak tersedia';
$stockSnapshotValue = \DateTimeImmutable::createFromFormat('!Y-m-d', $stockSnapshotDate);
if ($stockSnapshotValue && $stockSnapshotValue->format('Y-m-d') === $stockSnapshotDate) {
    $snapshotMonths = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $stockSnapshotLabel = $stockSnapshotValue->format('d') . ' ' . $snapshotMonths[(int) $stockSnapshotValue->format('n')] . ' ' . $stockSnapshotValue->format('Y');
}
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
            <p><?= !empty($material['master_present']) ? htmlspecialchars($material['category_name'] ?? 'Bahan baku') : 'Data BigQuery · master MySQL belum terdaftar' ?></p>
        </div>
        <span class="material-storage-status status-<?= htmlspecialchars($statusClass) ?>">
            <?= htmlspecialchars($material['stock_status']) ?>
        </span>
    </header>

    <section class="material-detail-summary">
        <div>
            <span>Stok tersedia</span>
            <strong><?= $material['stock_available'] ? $formatQuantity((float) $material['available_stock']) . ' ' . htmlspecialchars((string) $material['source_uom']) : 'Tidak tersedia' ?></strong>
        </div>
        <div>
            <span>Minimum stok</span>
            <strong><?= !empty($material['minimum_stock_note']) ? htmlspecialchars($material['minimum_stock_note']) : (is_numeric($material['minimum_stock'] ?? null) ? number_format((float) $material['minimum_stock'], 0, ',', '.') : '-') ?></strong>
        </div>
        <div>
            <span>Stok terakhir diperbarui</span>
            <strong><?= htmlspecialchars($stockSnapshotLabel) ?></strong>
            <small>Tanggal Data Stok (AS_OF_DATE)</small>
        </div>
    </section>

    <section class="material-detail-section" data-detail-paginated data-unit-label="baris data">
        <div class="material-detail-section-heading">
            <div>
                <h2>Material Equivalent</h2>
            </div>
            <span><?= count($equivalent_materials) ?> baris data</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nama Material</th>
                            <th>Kode Material</th>
                            <th>Display SAP</th>
                            <th>Vendor</th>
                            <th class="text-end">Stok (<?= htmlspecialchars((string) ($material['source_uom'] ?? 'UOM')) ?>)</th>
                            <th class="ps-4">Posisi Gudang</th>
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
                        </tr>
                        <?php else: ?>
                        <?php foreach ($equivalent_materials as $equivalent): ?>
                        <tr data-paginate-item>
                            <td><?= htmlspecialchars($equivalent['name']) ?></td>
                            <td><span class="material-storage-code"><?= htmlspecialchars($equivalent['code']) ?></span></td>
                            <td><?= htmlspecialchars($equivalent['specification']) ?></td>
                            <td><?= htmlspecialchars($equivalent['vendor_name']) ?></td>
                            <td class="material-detail-numeric-cell font-monospace">
                                <?= $equivalent['available_stock'] === null ? '-' : $formatQuantity((float) $equivalent['available_stock']) ?>
                            </td>
                            <td class="ps-4"><?= htmlspecialchars($equivalent['warehouse_name'] ?? '-') ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="finish-product-pagination" data-pagination-bar <?= empty($equivalent_materials) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="rawDetailEquivalentPageSize">Tampilkan</label>
                <select id="rawDetailEquivalentPageSize" data-pagination-size
                    aria-label="Jumlah material equivalent per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>baris data</span>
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

    <section class="material-detail-section" data-detail-paginated data-unit-label="vendor">
        <div class="material-detail-section-heading">
            <div>
                <h2>Vendor dan Lead Time</h2>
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
                            <th class="text-center">Lead Time (Hari)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($material['vendor_options'])): ?>
                        <tr>
                            <td colspan="3" class="material-storage-empty">Belum ada data vendor untuk material ini.
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($material['vendor_options'] as $vendor): ?>
                        <tr data-paginate-item>
                            <td><?= htmlspecialchars($vendor['material_specification'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($vendor['supplier_name'] ?? 'Vendor tidak terdaftar') ?></td>
                            <td class="text-center font-monospace"><?= (int) $vendor['lead_time_days'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="finish-product-pagination" data-pagination-bar <?= empty($material['vendor_options']) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="rawDetailVendorPageSize">Tampilkan</label>
                <select id="rawDetailVendorPageSize" data-pagination-size aria-label="Jumlah vendor per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>vendor</span>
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
                <h2>Riwayat Barang Masuk dan Keluar</h2>
            </div>
            <span><?= count($stock_history) ?> transaksi</span>
        </div>
        <div class="material-storage-table-wrap">
            <div class="table-responsive">
                <table class="table material-storage-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis transaksi</th>
                            <th>No. referensi</th>
                            <th>No. batch / lot</th>
                            <th class="text-end">Jumlah (kg)</th>
                            <th class="ps-4">Gudang</th>
                            <th>Tanggal kedaluwarsa</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stock_history)): ?>
                        <tr>
                            <td colspan="8" class="material-storage-empty">Belum ada riwayat barang masuk atau keluar.
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($stock_history as $transaction): ?>
                        <tr data-paginate-item>
                            <td>
                                <?= !empty($transaction['date']) ? htmlspecialchars(date('d-m-Y H:i', strtotime($transaction['date']))) : 'Tanggal tidak tercatat' ?>
                            </td>
                            <td><?= htmlspecialchars($transaction['type']) ?></td>
                            <td><span class="material-storage-code"><?= htmlspecialchars($transaction['reference']) ?></span></td>
                            <td><span class="material-storage-code"><?= htmlspecialchars($transaction['batch_number']) ?></span></td>
                            <td class="material-detail-numeric-cell font-monospace">
                                <strong class="<?= $transaction['quantity'] < 0 ? 'text-danger' : 'text-success' ?>"><?= $transaction['quantity'] < 0 ? '−' : '+' ?><?= $formatQuantity(abs((float) $transaction['quantity'])) ?></strong>
                            </td>
                            <td class="ps-4"><?= htmlspecialchars($transaction['warehouse_name']) ?></td>
                            <td><?= !empty($transaction['expired_date']) ? htmlspecialchars(date('d-m-Y', strtotime($transaction['expired_date']))) : '-' ?></td>
                            <td><?= htmlspecialchars($transaction['notes']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="finish-product-pagination" data-pagination-bar <?= empty($stock_history) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="rawDetailStockPageSize">Tampilkan</label>
                <select id="rawDetailStockPageSize" data-pagination-size aria-label="Jumlah transaksi stok per halaman">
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

    <section class="material-detail-section" data-detail-paginated data-unit-label="formula">
        <div class="material-detail-section-heading">
            <div>
                <h2>Daftar Produk Penggunaan Bahan Baku</h2>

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
                            <th>Status</th>
                            <th class="text-end">Basis batch produk (kg)</th>
                            <th class="text-end">Kebutuhan bahan per batch (kg)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="5" class="material-storage-empty">Bahan ini belum tercantum pada formula BOM
                                produk mana pun.</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($products as $product): ?>
                        <tr data-paginate-item>
                            <td>
                                <strong><?= htmlspecialchars($product['product_name']) ?></strong>
                                <div class="material-storage-meta"><?= htmlspecialchars($product['product_code']) ?></div>
                            </td>
                            <td><span class="material-storage-code"><?= htmlspecialchars($product['version']) ?></span></td>
                            <td>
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
        <div class="finish-product-pagination" data-pagination-bar <?= empty($products) ? 'hidden' : '' ?>>
            <div class="finish-product-page-size">
                <label for="rawDetailProductPageSize">Tampilkan</label>
                <select id="rawDetailProductPageSize" data-pagination-size
                    aria-label="Jumlah formula produk per halaman">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                </select>
                <span>formula</span>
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
