@php
$pageTitle = 'Master Produk Jadi DKJ';
$formatQuantity = static function (float $quantity): string {
    $formatted = number_format($quantity, 2, ',', '.');

    return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
};
@endphp
@include('layouts.header')

<div class="finish-good-sticky-header">
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1 text-dark">Persediaan Finish Good</h3>
        <p class="text-muted small mb-0">
            Stok aktual ditarik dari saldo persediaan. Atur batas minimum per produk; status stok dibandingkan dengan batas tersebut.
        </p>
</div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary btn-sm px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#createProductModal">
            <i class="fas fa-plus-circle me-1"></i> Tambah Produk Baru
        </button>
        <a href="/master/boms" class="btn btn-outline-primary btn-sm">
            <i class="fas fa-sitemap me-1"></i> Kelola Formula BOM
        </a>
    </div>
</div>

<?php
$productCount = count($products);
$withoutFormulaCount = 0;
$lowStockCount = 0;
$unsetMinimumCount = 0;
foreach ($products as $product) {
    if ((int) $product['has_active_bom'] === 0) $withoutFormulaCount++;
    $minimumStock = (float) ($product['min_stock'] ?? 0);
    if ($minimumStock <= 0) $unsetMinimumCount++;
    elseif ((float) $product['finished_good_stock'] < $minimumStock) $lowStockCount++;
}
?>
<div class="finish-product-toolbar">
    <div class="finish-product-search-row">
        <div class="finish-product-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="productSearch" placeholder="Cari produk, kode, atau kategori" aria-label="Cari produk">
        </div>
        <div class="finish-product-sort">
            <select id="productSort" aria-label="Urutkan produk">
                <option value="all">Semua Data</option>
                <option value="name-asc">Nama (A-Z)</option>
                <option value="name-desc">Nama (Z-A)</option>
                <option value="stock-desc">Stok terbanyak</option>
                <option value="batch-asc">Minimum Produksi per Batch Terkecil</option>
            </select>
        </div>
    </div>
    <div class="finish-product-filters" role="group" aria-label="Filter produk">
        <button type="button" class="finish-product-filter is-active" data-product-filter="all" aria-pressed="true">Semua <span><?= $productCount ?></span></button>
        <button type="button" class="finish-product-filter" data-product-filter="no-formula" aria-pressed="false">Tanpa formula <span><?= $withoutFormulaCount ?></span></button>
        <button type="button" class="finish-product-filter" data-product-filter="low-stock" aria-pressed="false">Stok rendah <span><?= $lowStockCount ?></span></button>
        <button type="button" class="finish-product-filter" data-product-filter="minimum-unset" aria-pressed="false">Minimum belum diatur <span><?= $unsetMinimumCount ?></span></button>
    </div>
</div>

 </div>

<div class="finish-product-table-wrap finish-good-table-wrap">
    <div class="table-responsive finish-good-table-responsive">
        <table class="table finish-product-table align-middle mb-0" id="finishProductTable">
            <thead>
                <tr>
                    <th>Produk</th>
                    <th class="text-end">Minimum Produksi per Batch (Kg)</th>
                    <th class="text-end">Stok finish good (Kg)</th>
                    <th>Stok minimum (Kg)</th>
                    <th>Formula BOM</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr><td colspan="6" class="finish-product-empty">Belum ada produk jadi yang terdaftar.</td></tr>
                <?php else: ?>
                    <?php foreach ($products as $p):
                        $standardBatch = (float) ($p['standard_batch_size'] ?? 0);
                        $stock = (float) ($p['finished_good_stock'] ?? 0);
                        $minimumStock = (float) ($p['min_stock'] ?? 0);
                        $minimumConfigured = $minimumStock > 0;
                        $belowMinimum = $minimumConfigured && $stock < $minimumStock;
                        $hasFormula = (int) $p['has_active_bom'] > 0;
                        $searchText = strtolower($p['name'] . ' ' . $p['code'] . ' ' . ($p['category'] ?? ''));
                    ?>
                        <tr data-product-row data-has-formula="<?= $hasFormula ? '1' : '0' ?>" data-low-stock="<?= $belowMinimum ? '1' : '0' ?>" data-minimum-unset="<?= $minimumConfigured ? '0' : '1' ?>" data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8') ?>" data-stock="<?= $stock ?>" data-batch="<?= $standardBatch ?>">
                            <td>
                                <div class="finish-product-name">
                                    <strong><?= htmlspecialchars($p['name']) ?></strong>
                                    <span class="finish-product-active <?= (int) ($p['is_active'] ?? 1) === 1 ? 'is-active' : 'is-inactive' ?>">
                                        <?= (int) ($p['is_active'] ?? 1) === 1 ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </div>
                                <div class="finish-product-meta">
                                    <span class="finish-product-code"><?= htmlspecialchars($p['code']) ?></span>
                                    <span><?= htmlspecialchars($p['category'] ?? 'Produk jadi') ?></span>
                                    <span class="formula-product-meta"><?= htmlspecialchars($p['formula_family_name'] ?: 'Belum dikelompokkan ke keluarga formula') ?></span>
                                </div>
                            </td>
                            <td class="text-end font-monospace">
                                <?= number_format($standardBatch, 0, ',', '.') ?>
                            </td>
                            <td class="text-end font-monospace">
                                <strong><?= $formatQuantity($stock) ?></strong>
                            </td>
                            <td>
                                <div class="finish-product-minimum-stock">
                                    <strong><?= $formatQuantity($minimumStock) ?></strong>
                                    <?php if (!$minimumConfigured): ?>
                                        <small class="finish-product-stock-unset">Belum diatur · 0 berarti belum ditetapkan</small>
                                    <?php elseif ($belowMinimum): ?>
                                        <small class="finish-product-stock-low">Stok di bawah minimum</small>
                                    <?php else: ?>
                                        <small class="finish-product-stock-ok">Stok memenuhi minimum</small>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($hasFormula): ?>
                                    <div class="finish-product-formula">
                                        <span class="finish-product-version"><?= htmlspecialchars($p['active_bom_version'] ?? 'Aktif') ?></span>
                                        <span class="finish-product-active is-active">Aktif</span>
                                        <?php if (!empty($p['source_formula_code'])): ?>
                                            <small class="formula-product-meta">Katalog <?= htmlspecialchars($p['source_formula_code']) ?></small>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="finish-product-no-formula"><i class="fas fa-triangle-exclamation"></i> Belum ada</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="finish-product-actions">
                                    <a href="/master/products/detail?id=<?= (int) $p['id'] ?>" class="finish-product-link">Detail <i class="fas fa-arrow-right"></i></a>
                                    <a href="/master/products/delete?id=<?= (int) $p['id'] ?>" class="finish-product-delete" onclick="return confirm('Yakin ingin menghapus produk <?= htmlspecialchars($p['name']) ?> beserta formulanya?')" title="Hapus produk <?= htmlspecialchars($p['name']) ?>" aria-label="Hapus produk <?= htmlspecialchars($p['name']) ?>">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="finishProductNoResults" hidden>
                        <td colspan="6" class="finish-product-empty">Tidak ada produk yang cocok dengan pencarian atau filter.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="finish-product-pagination" id="finishProductPagination">
    <div class="finish-product-page-size">
        <label for="productPageSize">Tampilkan</label>
        <select id="productPageSize" aria-label="Jumlah produk per halaman">
            <option value="10">10</option>
            <option value="25">25</option>
            <option value="50">50</option>
        </select>
        <span>produk</span>
    </div>
    <span class="finish-product-page-status" id="productPageStatus" aria-live="polite"></span>
    <div class="finish-product-page-controls">
        <button type="button" id="productPreviousPage" aria-label="Halaman sebelumnya"><i class="fas fa-chevron-left"></i></button>
        <span id="productPageNumber"></span>
        <button type="button" id="productNextPage" aria-label="Halaman berikutnya"><i class="fas fa-chevron-right"></i></button>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const stickyHeader = document.querySelector('.finish-good-sticky-header');
    const updateTableHeaderOffset = () => {
        if (!stickyHeader) return;
        document.documentElement.style.setProperty('--finish-good-table-header-top', `${92 + stickyHeader.offsetHeight}px`);
    };
    updateTableHeaderOffset();
    window.addEventListener('resize', updateTableHeaderOffset);

    const table = document.getElementById('finishProductTable');
    const searchInput = document.getElementById('productSearch');
    const sortSelect = document.getElementById('productSort');
    const pageSizeSelect = document.getElementById('productPageSize');
    const pagination = document.getElementById('finishProductPagination');
    if (!table || !searchInput || !sortSelect || !pageSizeSelect || !pagination) return;

    const filterButtons = document.querySelectorAll('[data-product-filter]');
    const noResults = document.getElementById('finishProductNoResults');
    const pageStatus = document.getElementById('productPageStatus');
    const pageNumber = document.getElementById('productPageNumber');
    const previousPage = document.getElementById('productPreviousPage');
    const nextPage = document.getElementById('productNextPage');
    const productRows = Array.from(table.querySelectorAll('[data-product-row]'));
    const originalOrder = new Map(productRows.map((row, index) => [row, index]));
    let activeFilter = 'all';
    let currentPage = 1;

    function updateProductList() {
        const query = searchInput.value.trim().toLowerCase();
        const filteredRows = productRows.filter(row => {
            const matchesFilter = activeFilter === 'all'
                || (activeFilter === 'no-formula' && row.dataset.hasFormula === '0')
                || (activeFilter === 'low-stock' && row.dataset.lowStock === '1')
                || (activeFilter === 'minimum-unset' && row.dataset.minimumUnset === '1');
            const matchesSearch = `${row.dataset.search || ''} ${row.textContent}`.toLowerCase().includes(query);
            return matchesFilter && matchesSearch;
        });

        const sortKey = sortSelect.value;
        if (sortKey === 'all') {
            filteredRows.sort((left, right) => originalOrder.get(left) - originalOrder.get(right));
        } else {
            filteredRows.sort((left, right) => {
                if (sortKey === 'stock-desc') return Number(right.dataset.stock) - Number(left.dataset.stock);
                if (sortKey === 'batch-asc') return Number(left.dataset.batch) - Number(right.dataset.batch);
                const nameOrder = (left.dataset.name || '').localeCompare(right.dataset.name || '', 'id', { sensitivity: 'base' });
                return sortKey === 'name-desc' ? -nameOrder : nameOrder;
            });
        }

        const pageSize = Number(pageSizeSelect.value);
        const pageCount = Math.max(1, Math.ceil(filteredRows.length / pageSize));
        currentPage = Math.min(currentPage, pageCount);
        const start = (currentPage - 1) * pageSize;
        const visibleRows = new Set(filteredRows.slice(start, start + pageSize));
        productRows.forEach(row => {
            row.hidden = !visibleRows.has(row);
        });
        filteredRows.forEach(row => {
            table.tBodies[0].appendChild(row);
        });

        if (noResults) {
            noResults.hidden = filteredRows.length > 0;
            table.tBodies[0].appendChild(noResults);
        }
        pagination.hidden = productRows.length === 0;
        pageStatus.textContent = filteredRows.length
            ? `Menampilkan ${start + 1}-${Math.min(start + pageSize, filteredRows.length)} dari ${filteredRows.length} produk`
            : 'Tidak ada produk yang ditampilkan';
        pageNumber.textContent = `${currentPage} / ${pageCount}`;
        previousPage.disabled = currentPage <= 1 || filteredRows.length === 0;
        nextPage.disabled = currentPage >= pageCount || filteredRows.length === 0;
    }

    searchInput.addEventListener('input', () => {
        currentPage = 1;
        updateProductList();
    });
    sortSelect.addEventListener('change', () => {
        currentPage = 1;
        updateProductList();
    });
    pageSizeSelect.addEventListener('change', () => {
        currentPage = 1;
        updateProductList();
    });
    previousPage.addEventListener('click', () => {
        currentPage--;
        updateProductList();
    });
    nextPage.addEventListener('click', () => {
        currentPage++;
        updateProductList();
    });
    filterButtons.forEach(button => {
        button.addEventListener('click', () => {
            activeFilter = button.dataset.productFilter;
            currentPage = 1;
            filterButtons.forEach(filter => {
                const isSelected = filter === button;
                filter.classList.toggle('is-active', isSelected);
                filter.setAttribute('aria-pressed', String(isSelected));
            });
            updateProductList();
        });
    });

    updateProductList();
});
</script>

<!-- Modal Create Product -->
<div class="modal fade" id="createProductModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="/master/products/store" method="POST">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fas fa-plus-circle me-2 text-primary"></i> Tambah Master Produk Jadi Baru</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Kode Produk</label>
                            <input type="text" name="code" class="form-control form-control-sm font-monospace" placeholder="PRD-005" required>
                        </div>
                        <div class="col-8">
                            <label class="form-label small fw-semibold">Nama Produk Jadi</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="Contoh: DKJ Coagulant Mix C-50" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Kategori Produk</label>
                            <input type="text" name="category" class="form-control form-control-sm" value="Koagulan Cair" required>
                        </div>
                        <div class="col-3">
                            <label class="form-label small fw-semibold">Satuan</label>
                            <input type="text" name="unit" class="form-control form-control-sm" value="Kg" required>
                        </div>
                        <div class="col-3">
                            <label class="form-label small fw-semibold">Std Batch</label>
                            <input type="number" min="0.01" step="0.01" name="standard_batch_size" class="form-control form-control-sm" value="5000" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Stok Minimum</label>
                            <input type="number" min="0" step="0.01" name="min_stock" class="form-control form-control-sm" value="0" required>
                            <small class="text-muted">Isi batas stok minimum dalam satuan produk. Nilai 0 berarti belum ditetapkan.</small>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Deskripsi / Spesifikasi Teknis</label>
                        <textarea name="description" class="form-control form-control-sm" rows="3" placeholder="Contoh: Larutan koagulan kimia tersintesis untuk proses sedimentasi..."></textarea>
                    </div>
                    <div class="alert alert-info small mb-0">
                        Setelah produk disimpan, Anda langsung diarahkan untuk menyusun formula manual atau memilih formula katalog.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">Simpan &amp; lanjut ke formula</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('layouts.footer')
