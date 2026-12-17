@php
$pageTitle = 'Master Produk Jadi DKJ';
$formatQuantity = static function (float $quantity): string {
    $formatted = number_format($quantity, 2, ',', '.');

    return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
};
$formulaCategories = [];
foreach ($products as $product) {
    $formulaCategory = trim((string) ($product['formula_family_name'] ?? ''));
    if ($formulaCategory !== '') {
        $formulaCategories[$formulaCategory] = ($formulaCategories[$formulaCategory] ?? 0) + 1;
    }
}
uksort($formulaCategories, 'strnatcasecmp');
@endphp
@include('layouts.header')

<div class="finish-good-outer-card">
<div class="finish-good-sticky-header raw-header-shell">
    <div class="raw-header-top">
        <h1 class="raw-header-title">Persediaan Finish Good</h1>
    </div>

<?php
$productCount = count($products);
$withoutFormulaCount = 0;
$lowStockCount = 0;
$unsetMinimumCount = 0;
foreach ($products as $product) {
    if ((int) $product['has_active_bom'] === 0) $withoutFormulaCount++;
    $minimumStock = is_numeric($product['min_stock'] ?? null) ? (float) $product['min_stock'] : null;
    if ($minimumStock === null || $minimumStock <= 0) $unsetMinimumCount++;
    elseif (!empty($product['stock_available']) && $product['finished_good_stock'] !== null && (float) $product['finished_good_stock'] < $minimumStock) $lowStockCount++;
}
?>
    <div class="fg-header-search-row">
        <div class="raw-header-search fg-header-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.35-4.35"/></svg>
            <input type="search" id="productSearch" placeholder="Cari produk atau kode" aria-label="Cari produk">
        </div>
        <select id="productSort" class="fg-category-select" aria-label="Filter kategori atau urutkan produk">
            <option value="all">Semua Kategori</option>
            <?php if ($formulaCategories !== []): ?>
                <optgroup label="Semua Kategori Produk">
                    <?php foreach ($formulaCategories as $categoryName => $categoryCount): ?>
                        <option value="category:<?= htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8') ?>">
                            Kategori <?= htmlspecialchars($categoryName, ENT_QUOTES, 'UTF-8') ?> (<?= (int) $categoryCount ?>)
                        </option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endif; ?>
        </select>
    </div>

    <div class="raw-header-bar">
        <div class="raw-header-pills" role="group" aria-label="Filter produk">
            <button type="button" class="raw-filter-pill is-active" data-product-filter="all" aria-pressed="true">Semua <span><?= $productCount ?></span></button>
            <button type="button" class="raw-filter-pill" data-product-filter="no-formula" aria-pressed="false">Tanpa formula <span><?= $withoutFormulaCount ?></span></button>
            <button type="button" class="raw-filter-pill" data-product-filter="low-stock" aria-pressed="false">Stok rendah <span><?= $lowStockCount ?></span></button>
            <button type="button" class="raw-filter-pill" data-product-filter="minimum-unset" aria-pressed="false">Minimum belum diatur <span><?= $unsetMinimumCount ?></span></button>
        </div>
    </div>
</div>

<div class="finish-product-table-wrap finish-good-table-wrap">
    <div class="table-responsive finish-good-table-responsive">
        <table class="table finish-product-table align-middle mb-0" id="finishProductTable">
            <thead>
                <tr>
                    <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="name" aria-label="Pilih urutan Produk" aria-sort="none" aria-haspopup="true" aria-expanded="false">Produk <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">A-Z</button><button type="button" role="menuitem" data-sort-direction="-1">Z-A</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="batch" aria-label="Pilih urutan Minimum Produksi per Batch" aria-sort="none" aria-haspopup="true" aria-expanded="false">Minimum Produksi per Batch (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Terkecil</button><button type="button" role="menuitem" data-sort-direction="-1">Terbesar</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="stock" aria-label="Pilih urutan Stok finish good dalam KG" aria-sort="none" aria-haspopup="true" aria-expanded="false">Stok Finish Good (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Terendah</button><button type="button" role="menuitem" data-sort-direction="-1">Tertinggi</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="minimumStock" aria-label="Pilih urutan Stok minimum" aria-sort="none" aria-haspopup="true" aria-expanded="false">Stok minimum (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Terkecil</button><button type="button" role="menuitem" data-sort-direction="-1">Terbesar</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th>Formula BOM</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr><td colspan="6" class="finish-product-empty"><?= ($stock_source_available ?? false) ? 'Tidak ada material pada snapshot BigQuery.' : 'Data Finish Good BigQuery sedang tidak tersedia.' ?></td></tr>
                <?php else: ?>
                    <?php foreach ($products as $p):
                        $standardBatch = is_numeric($p['standard_batch_size'] ?? null) ? (float) $p['standard_batch_size'] : null;
                        $stockAvailable = !empty($p['stock_available']) && $p['finished_good_stock'] !== null;
                        $stock = $stockAvailable ? (float) $p['finished_good_stock'] : null;
                        $sourceStock = is_numeric($p['source_stock'] ?? null) ? (float) $p['source_stock'] : null;
                        $minimumStock = is_numeric($p['min_stock'] ?? null) ? (float) $p['min_stock'] : null;
                        $minimumConfigured = $minimumStock !== null && $minimumStock > 0;
                        $belowMinimum = $stockAvailable && $minimumConfigured && $stock < $minimumStock;
                        $hasFormula = (int) $p['has_active_bom'] > 0;
                        $displayName = (string) $p['name'];
                        $searchText = strtolower($displayName . ' ' . $p['code']);
                        $detailQuery = http_build_query(['material' => $p['code']]);
                    ?>
                        <tr data-product-row data-has-formula="<?= $hasFormula ? '1' : '0' ?>" data-low-stock="<?= $belowMinimum ? '1' : '0' ?>" data-minimum-unset="<?= $minimumConfigured ? '0' : '1' ?>" data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>" data-formula-category="<?= htmlspecialchars($p['formula_family_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" data-stock="<?= $stockAvailable ? $stock : '' ?>" data-batch="<?= $standardBatch ?? '' ?>" data-minimum-stock="<?= $minimumStock ?? '' ?>">
                            <td>
                                <div class="finish-product-name">
                                    <strong><?= htmlspecialchars($displayName) ?></strong>
                                    <?php if (!empty($p['master_present'])): ?>
                                        <span class="finish-product-active <?= (int) ($p['is_active'] ?? 1) === 1 ? 'is-active' : 'is-inactive' ?>">
                                            <?= (int) ($p['is_active'] ?? 1) === 1 ? 'Aktif' : 'Nonaktif' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="finish-product-meta">
                                    <span class="finish-product-code"><?= htmlspecialchars($p['code']) ?></span>
                                    <span><?= htmlspecialchars($p['category'] ?? '—') ?></span>
                                    <?php if (!empty($p['formula_family_name']) && strcasecmp(trim((string) $p['formula_family_name']), trim((string) ($p['category'] ?? ''))) !== 0): ?>
                                        <span class="formula-product-meta"><?= htmlspecialchars($p['formula_family_name']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="product-numeric-cell font-monospace">
                                <?= $standardBatch === null ? '—' : number_format($standardBatch, 0, ',', '.') ?>
                            </td>
                            <td class="product-numeric-cell font-monospace">
                                <?php if ($stockAvailable): ?>
                                    <strong><?= $formatQuantity($stock) ?></strong>
                                <?php elseif (($p['stock_status'] ?? '') === 'conversion_unavailable'): ?>
                                    <strong>—</strong>
                                    <?php if ($sourceStock !== null && !empty($p['source_uom'])): ?>
                                        <small class="d-block text-muted">Stok asal: <?= $formatQuantity($sourceStock) ?> <?= htmlspecialchars((string) $p['source_uom']) ?></small>
                                    <?php endif; ?>
                                    <small class="d-block text-muted" title="Menunggu densitas resmi material">Menunggu densitas resmi</small>
                                <?php elseif (($p['stock_status'] ?? '') === 'unsupported_unit'): ?>
                                    <strong>—</strong>
                                    <?php if ($sourceStock !== null && !empty($p['source_uom'])): ?>
                                        <small class="d-block text-muted">Stok asal: <?= $formatQuantity($sourceStock) ?> <?= htmlspecialchars((string) $p['source_uom']) ?></small>
                                    <?php endif; ?>
                                    <small class="d-block text-muted">UOM <?= htmlspecialchars((string) ($p['source_uom'] ?? 'tidak dikenal')) ?> belum didukung</small>
                                <?php elseif (($p['stock_status'] ?? '') === 'ambiguous'): ?>
                                    <strong>—</strong><small class="d-block text-muted">Data material ambigu</small>
                                <?php elseif (($p['stock_status'] ?? '') === 'invalid_stock'): ?>
                                    <strong>—</strong><small class="d-block text-muted">Data stok tidak valid</small>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="finish-product-minimum-stock">
                                    <?php if ($minimumStock !== null): ?>
                                        <strong class="product-minimum-value"><?= $formatQuantity($minimumStock) ?></strong>
                                    <?php else: ?>
                                        <strong class="product-minimum-value">—</strong>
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
                                    <span class="finish-product-no-formula"><i class="fas fa-triangle-exclamation"></i> <?= !empty($p['master_present']) ? 'Belum ada' : 'Belum tersedia' ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="finish-product-actions">
                                    <a href="/master/products/detail?<?= htmlspecialchars($detailQuery, ENT_QUOTES, 'UTF-8') ?>" class="finish-product-link detail-action-button">Detail <i class="fas fa-arrow-right"></i></a>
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
    <div class="finish-product-pagination px-3" id="finishProductPagination">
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
    const sortHeaders = Array.from(table.querySelectorAll('[data-sort-key]'));
    let activeFilter = 'all';
    let currentPage = 1;
    let activeSort = null;

    function updateProductList() {
        const query = searchInput.value.trim().toLowerCase();
        const selectedCategory = sortSelect.value.startsWith('category:')
            ? sortSelect.value.slice('category:'.length)
            : '';
        const filteredRows = productRows.filter(row => {
            const matchesFilter = activeFilter === 'all'
                || (activeFilter === 'no-formula' && row.dataset.hasFormula === '0')
                || (activeFilter === 'low-stock' && row.dataset.lowStock === '1')
                || (activeFilter === 'minimum-unset' && row.dataset.minimumUnset === '1');
            const matchesCategory = !selectedCategory
                || (row.dataset.formulaCategory || '').localeCompare(selectedCategory, 'id', { sensitivity: 'base' }) === 0;
            const matchesSearch = `${row.dataset.search || ''} ${row.textContent}`.toLowerCase().includes(query);
            return matchesFilter && matchesCategory && matchesSearch;
        });

        if (!activeSort) {
            filteredRows.sort((left, right) => originalOrder.get(left) - originalOrder.get(right));
        } else {
            filteredRows.sort((left, right) => {
                const key = activeSort.key;
                const direction = activeSort.direction;
                if (key === 'name') {
                    return (left.dataset.name || '').localeCompare(right.dataset.name || '', 'id', {sensitivity: 'base'}) * direction
                        || originalOrder.get(left) - originalOrder.get(right);
                }
                const valueKey = key === 'minimumStock' ? 'minimumStock' : key;
                return (Number(left.dataset[valueKey]) - Number(right.dataset[valueKey])) * direction
                    || originalOrder.get(left) - originalOrder.get(right);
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
    function closeSortMenus() {
        sortHeaders.forEach(header => {
            header.setAttribute('aria-expanded', 'false');
            header.parentElement.querySelector('.raw-sort-menu').hidden = true;
        });
    }
    function renderSortState() {
        sortHeaders.forEach(header => {
            const isActive = activeSort?.key === header.dataset.sortKey;
            header.classList.toggle('is-active', isActive);
            header.setAttribute('aria-sort', isActive ? (activeSort.direction === 1 ? 'ascending' : 'descending') : 'none');
            header.querySelector('.raw-sort-icon').textContent = isActive ? (activeSort.direction === 1 ? '\u25B2' : '\u25BC') : '\u25BC';
        });
    }
    sortHeaders.forEach(header => {
        header.addEventListener('click', () => {
            const menu = header.parentElement.querySelector('.raw-sort-menu');
            const open = menu.hidden;
            closeSortMenus();
            menu.hidden = !open;
            header.setAttribute('aria-expanded', String(open));
        });
        const menu = header.parentElement.querySelector('.raw-sort-menu');
        menu.querySelectorAll('[data-sort-direction]').forEach(option => option.addEventListener('click', () => {
            activeSort = {key: header.dataset.sortKey, direction: Number(option.dataset.sortDirection)};
            closeSortMenus(); renderSortState(); currentPage = 1; updateProductList();
        }));
        menu.querySelector('[data-sort-reset]').addEventListener('click', () => {
            activeSort = null;
            closeSortMenus(); renderSortState(); currentPage = 1; updateProductList();
        });
    });
    document.addEventListener('click', event => { if (!event.target.closest('.raw-sort-control')) closeSortMenus(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeSortMenus(); });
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

@include('layouts.footer')
