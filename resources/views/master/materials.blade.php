@php
$pageTitle = 'Master Data & Stok Bahan Baku (Raw Material)';
$formatStock = static function (float $quantity): string {
    $formatted = number_format($quantity, 2, ',', '.');

    return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
};
$rawLowStockCount = count(array_filter($materials, static fn($material) => in_array($material['stock_status'] ?? '', ['Kritis', 'Waspada'], true)));
$rawMinimumUnsetCount = count(array_filter($materials, static fn($material) => (float) ($material['minimum_stock'] ?? 0) <= 0));
$maxBbNumber = 0;
foreach ($materials as $materialItem) {
    if (preg_match('/^BB-(\d+)$/i', trim((string) ($materialItem['code'] ?? '')), $codeMatches)) {
        $maxBbNumber = max($maxBbNumber, (int) $codeMatches[1]);
    }
}
$suggestedMaterialCode = 'BB-' . str_pad((string) ($maxBbNumber > 0 ? $maxBbNumber + 1 : count($materials) + 1), 3, '0', STR_PAD_LEFT);
@endphp
@include('layouts.header')

<div class="raw-material-outer-card">
<div class="raw-material-sticky-header raw-header-shell">
    <div class="raw-header-top">
        <h1 class="raw-header-title">Stok Bahan Baku</h1>
        <div class="raw-header-actions">
            <button type="button" class="raw-header-btn is-primary" data-bs-toggle="modal" data-bs-target="#createMaterialModal">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Tambah
            </button>
            <button type="button" class="raw-header-btn is-ghost" data-bs-toggle="modal" data-bs-target="#importCsvModal">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                Import
            </button>
        </div>
    </div>

    <div class="raw-header-search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.35-4.35"/></svg>
        <input type="search" id="rawMasterSearch" placeholder="Cari bahan, kode, vendor, atau kategori" aria-label="Cari raw material">
    </div>

    <div class="raw-header-bar">
        <div class="raw-header-pills" role="group" aria-label="Filter raw material">
            <button type="button" class="raw-filter-pill is-active" data-master-filter="all" aria-pressed="true">Semua <span><?= count($materials) ?></span></button>
            <button type="button" class="raw-filter-pill" data-master-filter="low-stock" aria-pressed="false">Stok rendah <span><?= $rawLowStockCount ?></span></button>
            <button type="button" class="raw-filter-pill" data-master-filter="minimum-unset" aria-pressed="false">Minimum belum diatur <span><?= $rawMinimumUnsetCount ?></span></button>
        </div>
        <div class="raw-header-legend">
            <span class="raw-legend-item"><i class="raw-legend-dot is-kritis" aria-hidden="true"></i>Kritis (kosong / &lt; 50% minimum)</span>
            <span class="raw-legend-item"><i class="raw-legend-dot is-waspada" aria-hidden="true"></i>Waspada (&le; minimum stok)</span>
            <span class="raw-legend-item"><i class="raw-legend-dot is-aman" aria-hidden="true"></i>Aman</span>
            <span class="raw-legend-summary"><strong><?= count($materials) ?></strong> Material &bull; <strong><?= (int) $vendor_rows_count ?></strong> Baris Vendor</span>
        </div>
    </div>
</div>
<div class="raw-material-table-card">
    <div class="table-responsive raw-material-table-responsive">
        <table class="table table-hover align-middle mb-0 finish-product-table" id="materialsMasterTable">
            <thead class="table-light small">
                <tr>
                    <th>Nomor Material</th>
                    <th><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="name" aria-label="Pilih urutan Display SAP / Nama Material" aria-sort="none" aria-haspopup="true" aria-expanded="false">Display SAP / Nama Material <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">A-Z</button><button type="button" role="menuitem" data-sort-direction="-1">Z-A</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th>Nama Material</th>
                    <th class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="stock" aria-label="Pilih urutan Stok Tersedia (Kg)" aria-sort="none" aria-haspopup="true" aria-expanded="false">Stok Tersedia (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Terendah &rarr; Tertinggi</button><button type="button" role="menuitem" data-sort-direction="-1">Tertinggi &rarr; Terendah</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th class="text-center"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="status" aria-label="Pilih urutan Status" aria-sort="none" aria-haspopup="true" aria-expanded="false">Status <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-status-first="Kritis">Kritis</button><button type="button" role="menuitem" data-status-first="Waspada">Waspada</button><button type="button" role="menuitem" data-status-first="Aman">Aman</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="minimumStock" aria-label="Pilih urutan Minimum Stok" aria-sort="none" aria-haspopup="true" aria-expanded="false">Minimum Stok (Kg) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Terkecil &rarr; Terbesar</button><button type="button" role="menuitem" data-sort-direction="-1">Terbesar &rarr; Terkecil</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th class="text-center"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="leadTime" aria-label="Pilih urutan Lead Time (Hari)" aria-sort="none" aria-haspopup="true" aria-expanded="false">Lead Time (Hari) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Tercepat &rarr; Terlama</button><button type="button" role="menuitem" data-sort-direction="-1">Terlama &rarr; Tercepat</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th class="text-end"><div class="raw-sort-control"><button type="button" class="raw-sort-header" data-sort-key="unitCost" aria-label="Pilih urutan Harga Satuan" aria-sort="none" aria-haspopup="true" aria-expanded="false">Harga Satuan (Rp) <span class="raw-sort-icon" aria-hidden="true">&#x25BC;</span></button><div class="raw-sort-menu" role="menu" hidden><button type="button" role="menuitem" data-sort-direction="1">Termurah &rarr; Termahal</button><button type="button" role="menuitem" data-sort-direction="-1">Termahal &rarr; Termurah</button><button type="button" role="menuitem" data-sort-reset>Reset urutan</button></div></div></th>
                    <th>Vendor</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($materials)): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">Belum ada master bahan baku terdaftar.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($materials as $m): ?>
                        <?php
                        $vendorRows = $m['vendor_options'] ?? [];
                        if (empty($vendorRows) && !empty($m['supplier_name'])) {
                            $vendorRows = [[
                                'supplier_name' => $m['supplier_name'],
                                'material_specification' => $m['material_name'] ?? '',
                                'lead_time_days' => $m['supplier_lead_time'] ?? $m['lead_time_days'] ?? null,
                            ]];
                        }
                        $vendorSearch = implode(' ', array_map(static fn ($vendor): string =>
                            trim((string) ($vendor['material_specification'] ?? '') . ' ' . (string) ($vendor['supplier_name'] ?? '')),
                            $vendorRows
                        ));
                        $rawSearch = strtolower(($m['code'] ?? '') . ' ' . ($m['bigquery_name'] ?? $m['mysql_name'] ?? $m['name'] ?? '') . ' ' . ($m['mysql_name'] ?? '') . ' ' . $vendorSearch . ' ' . ($m['category_name'] ?? '') . ' ' . ($m['storage_condition'] ?? ''));
                            $rawLow = in_array($m['stock_status'] ?? '', ['Kritis', 'Waspada'], true);
                            $rawMinUnset = (float) ($m['minimum_stock'] ?? 0) <= 0;
                            $stockSortValue = $m['stock_available'] && strtoupper(trim((string) $m['source_uom'])) === 'KG'
                                ? (float) $m['available_stock']
                                : '';
                            $displayName = $m['bigquery_name'] ?? $m['mysql_name'] ?? $m['name'] ?? '';
                            $materialDetailUrl = !empty($m['id'])
                                ? '/master/materials/detail?id=' . (int) $m['id']
                                : '/master/materials/detail?material=' . rawurlencode((string) $m['code']);
                            $leadTimes = array_values(array_unique(array_filter(array_map(static fn ($vendor): string =>
                                is_numeric($vendor['lead_time_days'] ?? null) ? (string) (int) $vendor['lead_time_days'] : '',
                                $vendorRows
                            ))));
                            $leadTimeSort = $m['supplier_lead_time'] ?? $m['lead_time_days'] ?? ($vendorRows[0]['lead_time_days'] ?? null);
                            $vendorNames = array_values(array_unique(array_filter(array_map(static fn ($vendor): string =>
                                trim((string) ($vendor['supplier_name'] ?? '')),
                                $vendorRows
                            ))));
                            $vendorSpecs = array_values(array_unique(array_filter(array_map(static fn ($vendor): string =>
                                trim((string) ($vendor['material_specification'] ?? '')),
                                $vendorRows
                            ))));
                        ?>
                        <tr data-master-row data-low-stock="<?= $rawLow ? '1' : '0' ?>" data-minimum-unset="<?= $rawMinUnset ? '1' : '0' ?>" data-search="<?= htmlspecialchars($rawSearch, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>" data-material-name="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>" data-stock="<?= $stockSortValue ?>" data-minimum-stock="<?= is_numeric($m['minimum_stock'] ?? null) ? (float) $m['minimum_stock'] : '' ?>" data-lead-time="<?= is_numeric($leadTimeSort) ? (float) $leadTimeSort : '' ?>" data-unit-cost="<?= is_numeric($m['unit_cost'] ?? null) ? (float) $m['unit_cost'] : '' ?>" data-stock-status="<?= htmlspecialchars((string) ($m['stock_status'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <td class="font-monospace fw-semibold text-primary"><?= htmlspecialchars($m['code']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($displayName) ?></div>
                                <?php if (empty($m['master_present'])): ?>
                                    <small class="text-muted">Data BigQuery &bull; Master MySQL belum terdaftar</small>
                                <?php else: ?>
                                    <small class="text-muted"><?= htmlspecialchars($m['category_name'] ?? '-') ?> &bull; <?= htmlspecialchars($m['storage_condition'] ?: 'Penyimpanan standar') ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="small text-dark"><?= htmlspecialchars($displayName ?: '-') ?></div>
                            </td>
                            <td class="raw-material-numeric-cell font-monospace fw-bold text-dark">
                                <?php if ($m['stock_available'] && strtoupper(trim((string) $m['source_uom'])) === 'KG'): ?>
                                    <?= $formatStock((float) $m['available_stock']) ?>
                                <?php elseif ($m['stock_available']): ?>
                                    Tidak tersedia dalam KG
                                <?php else: ?>
                                    Tidak tersedia
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if (!empty($m['stock_status'])): ?>
                                    <span class="badge badge-<?= strtolower(str_replace(' ', '-', $m['stock_status'])) ?> px-2 py-1 rounded-pill">
                                        <?= htmlspecialchars($m['stock_status']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="raw-material-numeric-cell font-monospace text-secondary-emphasis"><?= !empty($m['minimum_stock_note']) ? htmlspecialchars($m['minimum_stock_note']) : (is_numeric($m['minimum_stock'] ?? null) ? number_format((float) $m['minimum_stock'], 0, ',', '.') : '-') ?></td>
                            <td class="text-center font-monospace raw-leadtime-plain"><?= empty($leadTimes) ? '<span class="text-muted">-</span>' : htmlspecialchars(implode(' · ', $leadTimes)) ?></td>
                            <td class="raw-material-numeric-cell font-monospace text-secondary-emphasis"><?= is_numeric($m['unit_cost'] ?? null) ? number_format((float) $m['unit_cost'], 0, ',', '.') : '-' ?></td>
                            <td>
                                <?php if (empty($vendorNames)): ?>
                                    <div class="small fw-semibold text-muted">Vendor tidak terdaftar</div>
                                <?php else: ?>
                                    <div class="small fw-semibold text-dark"><?= htmlspecialchars(implode(' · ', $vendorNames)) ?></div>
                                    <?php if (!empty($vendorSpecs)): ?>
                                        <small class="text-muted d-block"><?= htmlspecialchars(implode(' · ', $vendorSpecs)) ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap">
                                <a href="<?= htmlspecialchars($materialDetailUrl, ENT_QUOTES, 'UTF-8') ?>" class="detail-action-button" title="Detail bahan baku">
                                    Detail <i class="fas fa-arrow-right"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr id="rawMasterNoResults" hidden><td colspan="10" class="text-center text-muted py-4">Tidak ada Raw Material yang cocok dengan pencarian atau filter.</td></tr>
            </tbody>
        </table>
    </div>
    <div class="finish-product-pagination px-3" id="rawMasterPagination">
        <div class="finish-product-page-size"><label for="rawMasterPageSize">Tampilkan</label><select id="rawMasterPageSize" aria-label="Jumlah bahan per halaman"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select><span>baris</span></div>
        <span class="finish-product-page-status" id="rawMasterPageStatus" aria-live="polite"></span>
        <div class="finish-product-page-controls"><button type="button" id="rawMasterPrevious" aria-label="Halaman sebelumnya"><i class="fas fa-chevron-left"></i></button><span id="rawMasterPageNumber"></span><button type="button" id="rawMasterNext" aria-label="Halaman berikutnya"><i class="fas fa-chevron-right"></i></button></div>
    </div>
</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const stickyHeader = document.querySelector('.raw-material-sticky-header');
    const updateTableHeaderOffset = () => {
        if (!stickyHeader) return;
        document.documentElement.style.setProperty('--raw-material-table-header-top', `${92 + stickyHeader.offsetHeight}px`);
    };
    updateTableHeaderOffset();
    window.addEventListener('resize', updateTableHeaderOffset);

        const table = document.getElementById('materialsMasterTable');
    const search = document.getElementById('rawMasterSearch');
    const size = document.getElementById('rawMasterPageSize');
    const pagination = document.getElementById('rawMasterPagination');
    const rows = Array.from(table.querySelectorAll('[data-master-row]'));
    const originalOrder = new Map(rows.map((row, index) => [row, index]));
    const noResults = document.getElementById('rawMasterNoResults');
    let filter = 'all', page = 1, activeSort = null;
    const sortHeaders = Array.from(table.querySelectorAll('[data-sort-key]'));
    function update() {
        const query = search.value.trim().toLowerCase();
        const matches = rows.filter(row => {
            const filterMatch = filter === 'all' || (filter === 'low-stock' && row.dataset.lowStock === '1') || (filter === 'minimum-unset' && row.dataset.minimumUnset === '1');
            return filterMatch && (`${row.dataset.search || ''} ${row.textContent}`).toLowerCase().includes(query);
        });
        if (activeSort) {
            const {key, direction} = activeSort;
            matches.sort((a, b) => {
                let order = 0;
                if (key === 'name') {
                    order = (a.dataset.name || '').localeCompare(b.dataset.name || '', 'id', {sensitivity: 'base'})
                        || (a.dataset.materialName || '').localeCompare(b.dataset.materialName || '', 'id', {sensitivity: 'base'});
                } else if (key === 'status') {
                    const statusOrder = {Kritis: 0, Waspada: 1, Aman: 2};
                    const firstStatus = activeSort.firstStatus || 'Kritis';
                    const priority = [firstStatus, ...Object.keys(statusOrder).filter(status => status !== firstStatus)];
                    order = (priority.indexOf(a.dataset.stockStatus) < 0 ? 3 : priority.indexOf(a.dataset.stockStatus)) - (priority.indexOf(b.dataset.stockStatus) < 0 ? 3 : priority.indexOf(b.dataset.stockStatus));
                    if (!order && (statusOrder[a.dataset.stockStatus] ?? 3) === 3) {
                        order = (a.dataset.stockStatus || '').localeCompare(b.dataset.stockStatus || '', 'id', {sensitivity: 'base'});
                    }
                } else {
                    const left = a.dataset[key] === '' ? NaN : Number(a.dataset[key]);
                    const right = b.dataset[key] === '' ? NaN : Number(b.dataset[key]);
                    const leftValid = Number.isFinite(left), rightValid = Number.isFinite(right);
                    if (!leftValid || !rightValid) {
                        if (leftValid !== rightValid) return leftValid ? -1 : 1;
                        return originalOrder.get(a) - originalOrder.get(b);
                    }
                    order = left - right;
                }
                return order * direction || originalOrder.get(a) - originalOrder.get(b);
            });
        } else {
            matches.sort((a, b) => originalOrder.get(a) - originalOrder.get(b));
        }
        const pageSize = Number(size.value), pageCount = Math.max(1, Math.ceil(matches.length / pageSize));
        page = Math.min(page, pageCount);
        const start = (page - 1) * pageSize, shown = new Set(matches.slice(start, start + pageSize));
        rows.forEach(row => { row.hidden = !shown.has(row); });
        matches.forEach(row => table.tBodies[0].appendChild(row));
        table.tBodies[0].appendChild(noResults);
        noResults.hidden = matches.length > 0;
        pagination.hidden = rows.length === 0;
        document.getElementById('rawMasterPageStatus').textContent = matches.length ? `Menampilkan ${start + 1}-${Math.min(start + pageSize, matches.length)} dari ${matches.length} material` : 'Tidak ada bahan yang ditampilkan';
        document.getElementById('rawMasterPageNumber').textContent = `${page} / ${pageCount}`;
        document.getElementById('rawMasterPrevious').disabled = page <= 1 || !matches.length;
        document.getElementById('rawMasterNext').disabled = page >= pageCount || !matches.length;
    }
    search.addEventListener('input', () => { page = 1; update(); });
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
            closeSortMenus(); renderSortState(); page = 1; update();
        }));
        menu.querySelectorAll('[data-status-first]').forEach(option => option.addEventListener('click', () => {
            activeSort = {key: header.dataset.sortKey, direction: 1, firstStatus: option.dataset.statusFirst};
            closeSortMenus(); renderSortState(); page = 1; update();
        }));
        const resetOption = menu.querySelector('[data-sort-reset]');
        if (resetOption) resetOption.addEventListener('click', () => {
            activeSort = null;
            closeSortMenus(); renderSortState(); page = 1; update();
        });
    });
    document.addEventListener('click', event => { if (!event.target.closest('.raw-sort-control')) closeSortMenus(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeSortMenus(); });
    size.addEventListener('change', () => { page = 1; update(); });
    document.querySelectorAll('[data-master-filter]').forEach(button => button.addEventListener('click', () => {
        filter = button.dataset.masterFilter; page = 1;
        document.querySelectorAll('[data-master-filter]').forEach(item => { const active = item === button; item.classList.toggle('is-active', active); item.setAttribute('aria-pressed', String(active)); });
        update();
    }));
    document.getElementById('rawMasterPrevious').addEventListener('click', () => { page--; update(); });
    document.getElementById('rawMasterNext').addEventListener('click', () => { page++; update(); });
    update();
});
</script>

<!-- Modal Import Bahan Baku -->
<div class="modal fade" id="importCsvModal" tabindex="-1" aria-labelledby="importCsvModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered raw-modal-dialog is-sm">
        <div class="modal-content raw-modal-content">
            <form action="/master/materials/import-csv" method="POST" enctype="multipart/form-data" id="rawImportCsvForm" class="raw-modal-form">
                <div class="raw-modal-header">
                    <div class="raw-modal-icon is-green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5M9.5 12.5l5 5M14.5 12.5l-5 5"/></svg>
                    </div>
                    <div>
                        <h2 class="raw-modal-title" id="importCsvModalLabel">Impor Data Bahan Baku</h2>
                        <p class="raw-modal-subtitle">Unggah file Excel atau CSV untuk menambah banyak bahan sekaligus.</p>
                    </div>
                </div>
                <div class="raw-modal-body">
                    <input type="file" id="materialCsvFile" name="csv_file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required hidden>
                    <div class="raw-modal-dz" id="rawImportDropzone" tabindex="0" role="button" aria-label="Pilih file Excel atau CSV">
                        <div class="raw-modal-dz-up" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                        </div>
                        <b>Tarik file ke sini atau <u>pilih file</u></b>
                        <small>Format .xlsx atau .csv</small>
                    </div>
                    <div class="raw-modal-fc" id="rawImportFileCard" hidden>
                        <div class="raw-modal-fc-ext" id="rawImportFileExt">XLSX</div>
                        <div class="raw-modal-fc-meta">
                            <div class="raw-modal-fc-name" id="rawImportFileName"></div>
                            <small id="rawImportFileSize"></small>
                        </div>
                        <button type="button" class="raw-modal-fc-remove" id="rawImportFileRemove" aria-label="Hapus file">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </div>
                    <div class="raw-modal-cols">
                        <div class="raw-modal-cr">
                            <span>Kolom wajib</span>
                            <div class="raw-modal-chips">
                                <span class="raw-modal-chip is-req">code</span>
                                <span class="raw-modal-chip is-req">name</span>
                            </div>
                        </div>
                        <div class="raw-modal-cr">
                            <span>Kolom lain</span>
                            <div class="raw-modal-chips">
                                <span class="raw-modal-chip">unit</span>
                                <span class="raw-modal-chip">min_stock</span>
                                <span class="raw-modal-chip">lead_time_days</span>
                                <span class="raw-modal-chip">unit_cost</span>
                            </div>
                        </div>
                    </div>
                    <a href="/master/materials/download-template" class="raw-modal-tpl">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v12M7 11l5 5 5-5M5 20h14"/></svg>
                        Unduh Template CSV
                    </a>
                </div>
                <div class="raw-modal-footer">
                    <button type="button" class="raw-modal-btn is-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="raw-modal-btn is-green" id="rawImportSubmitBtn" disabled>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                        Impor Data
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Update Stok Bahan Baku -->
<div class="modal fade" id="updateStockModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="/master/materials/update-stock" method="POST">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fas fa-boxes-stacked me-2 text-success"></i> Update Stok Bahan Baku (Raw Material)</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pilih Bahan Baku</label>
                        <select name="material_id" id="stockMaterialSelect" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Bahan Baku --</option>
                            <?php foreach ($materials as $m): ?>
                                <option value="<?= (int)$m['id'] ?>">
                                    <?= htmlspecialchars($m['code']) ?> &mdash; <?= htmlspecialchars($m['name']) ?> (Stok: <?= number_format((float)$m['available_stock'], 0, ',', '.') ?> <?= htmlspecialchars($m['unit']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Jenis Update</label>
                            <select name="stock_action" id="stockActionSelect" class="form-select form-select-sm" required>
                                <option value="in">Tambah Stok (+ Masuk)</option>
                                <option value="out">Kurangi Stok (- Pemakaian/Opname)</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Jumlah</label>
                            <input type="number" step="0.01" min="0.01" name="quantity" class="form-control form-control-sm font-monospace" required placeholder="Contoh: 2500">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">No. Batch / Lot (Opsional)</label>
                            <input type="text" name="batch_number" class="form-control form-control-sm font-monospace" placeholder="Otomatis jika kosong">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Tanggal Expired (Opsional)</label>
                            <input type="date" name="expired_date" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold">Catatan / Keterangan</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Penerimaan barang / stock opname bulanan">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm px-4"><i class="fas fa-save me-1"></i> Simpan Update Stok</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Create Material -->
<div class="modal fade" id="createMaterialModal" tabindex="-1" aria-labelledby="createMaterialModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered raw-modal-dialog">
        <div class="modal-content raw-modal-content">
            <form action="/master/materials/store" method="POST" id="createMaterialForm" class="raw-modal-form">
                <div class="raw-modal-header">
                    <div class="raw-modal-icon is-blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/></svg>
                    </div>
                    <div>
                        <h2 class="raw-modal-title" id="createMaterialModalLabel">Tambah Master Bahan Baku Baru</h2>
                        <p class="raw-modal-subtitle">Lengkapi data bahan baku untuk persediaan dan perencanaan.</p>
                    </div>
                </div>
                <div class="raw-modal-body">
                    <div class="raw-modal-sec" data-n="1">Informasi bahan</div>
                    <div class="raw-modal-g2">
                        <div class="raw-modal-field">
                            <label for="rawCreateCode">Kode bahan</label>
                            <div class="raw-modal-in">
                                <input type="text" id="rawCreateCode" name="code" class="raw-modal-input is-mono" value="<?= htmlspecialchars($suggestedMaterialCode) ?>" placeholder="BB-011" required autocomplete="off">
                            </div>
                            <div class="raw-modal-help">Diisi otomatis, bisa diubah.</div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="rawCreateName">Produk</label>
                            <div class="raw-modal-in">
                                <input type="text" id="rawCreateName" name="name" class="raw-modal-input" placeholder="Contoh: Natrium Silikat 48%" required autocomplete="off">
                            </div>
                        </div>
                    </div>
                    <div class="raw-modal-field">
                        <label for="rawCreateMaterialName">Material</label>
                        <div class="raw-modal-in">
                            <input type="text" id="rawCreateMaterialName" name="material_name" class="raw-modal-input" placeholder="Contoh: D80 KIXXOL / D20 ESSOL" autocomplete="off">
                        </div>
                    </div>

                    <div class="raw-modal-sec" data-n="2">Stok &amp; harga</div>
                    <div class="raw-modal-g3">
                        <div class="raw-modal-field">
                            <label for="rawCreateCategory">Kategori</label>
                            <div class="raw-modal-in">
                                <select id="rawCreateCategory" name="category_id" class="raw-modal-select" required>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= (int) $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="rawCreateUnit">Satuan</label>
                            <div class="raw-modal-in">
                                <select id="rawCreateUnit" name="unit" class="raw-modal-select" required>
                                    <option value="Kg">Kg</option>
                                    <option value="Liter">Liter</option>
                                    <option value="Ton">Ton</option>
                                    <option value="Pcs">Pcs</option>
                                </select>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="rawCreateLeadTimeDisplay">Lead time</label>
                            <div class="raw-modal-in">
                                <input type="text" id="rawCreateLeadTimeDisplay" class="raw-modal-input has-sfx" inputmode="numeric" value="5" required autocomplete="off" data-raw-num="lead_time_days" data-raw-decimal="0">
                                <input type="hidden" name="lead_time_days" id="rawCreateLeadTime" value="5">
                                <span class="raw-modal-sfx">Hari</span>
                            </div>
                        </div>
                    </div>
                    <div class="raw-modal-g3">
                        <div class="raw-modal-field">
                            <label for="rawCreateInitialStockDisplay">Stok awal</label>
                            <div class="raw-modal-in">
                                <input type="text" id="rawCreateInitialStockDisplay" class="raw-modal-input has-sfx" inputmode="decimal" value="0" autocomplete="off" data-raw-num="initial_stock" data-raw-decimal="1">
                                <input type="hidden" name="initial_stock" id="rawCreateInitialStock" value="0">
                                <span class="raw-modal-sfx raw-modal-sfx-unit">Kg</span>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="rawCreateMinStockDisplay">Minimum stok</label>
                            <div class="raw-modal-in">
                                <input type="text" id="rawCreateMinStockDisplay" class="raw-modal-input has-sfx" inputmode="decimal" placeholder="Contoh: 40.000" required autocomplete="off" data-raw-num="min_stock" data-raw-decimal="1">
                                <input type="hidden" name="min_stock" id="rawCreateMinStock" value="">
                                <span class="raw-modal-sfx raw-modal-sfx-unit">Kg</span>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="rawCreateUnitCostDisplay">Harga satuan</label>
                            <div class="raw-modal-in">
                                <span class="raw-modal-pfx">Rp</span>
                                <input type="text" id="rawCreateUnitCostDisplay" class="raw-modal-input has-pfx" inputmode="decimal" placeholder="5.000" required autocomplete="off" data-raw-num="unit_cost" data-raw-decimal="1">
                                <input type="hidden" name="unit_cost" id="rawCreateUnitCost" value="">
                            </div>
                        </div>
                    </div>

                    <div class="raw-modal-sec" data-n="3">Pengadaan &amp; penyimpanan</div>
                    <div class="raw-modal-g2">
                        <div class="raw-modal-field">
                            <label for="rawCreateSupplier">Supplier utama rekanan</label>
                            <div class="raw-modal-in">
                                <select id="rawCreateSupplier" name="preferred_supplier_id" class="raw-modal-select">
                                    <option value="">Pilih supplier</option>
                                    <?php foreach ($suppliers as $s): ?>
                                        <option value="<?= (int) $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="raw-modal-field">
                            <label for="rawCreateWarehouse">Lokasi penyimpanan</label>
                            <div class="raw-modal-in">
                                <select id="rawCreateWarehouse" name="warehouse_id" class="raw-modal-select">
                                    <?php foreach ($warehouses as $wh): ?>
                                        <option value="<?= (int) $wh['id'] ?>"><?= htmlspecialchars($wh['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="raw-modal-field mb-0">
                        <label for="rawCreateStorageCondition">Kondisi khusus penyimpanan <i>(opsional)</i></label>
                        <div class="raw-modal-in">
                            <input type="text" id="rawCreateStorageCondition" name="storage_condition" class="raw-modal-input" placeholder="Contoh: Tangki rubber-lined dengan scrubber..." autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="raw-modal-footer">
                    <button type="button" class="raw-modal-btn is-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="raw-modal-btn is-primary" id="rawCreateSubmitBtn" disabled>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>
                        Simpan Bahan Baku
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openUpdateStockModal(materialId, action) {
    const sel = document.getElementById('stockMaterialSelect');
    const act = document.getElementById('stockActionSelect');
    if (sel) sel.value = materialId ? String(materialId) : '';
    if (act && action) act.value = action;
}

document.addEventListener('DOMContentLoaded', () => {
    const createForm = document.getElementById('createMaterialForm');
    if (createForm) {
        const codeInput = document.getElementById('rawCreateCode');
        const nameInput = document.getElementById('rawCreateName');
        const unitSelect = document.getElementById('rawCreateUnit');
        const submitBtn = document.getElementById('rawCreateSubmitBtn');
        const unitSuffixes = createForm.querySelectorAll('.raw-modal-sfx-unit');
        const numericInputs = createForm.querySelectorAll('[data-raw-num]');

        const formatIdNumber = (rawValue, allowDecimal) => {
            const cleaned = String(rawValue || '').replace(allowDecimal ? /[^0-9,]/g : /\D/g, '');
            if (cleaned === '') {
                return { display: '', numeric: '' };
            }
            if (allowDecimal) {
                const commaIdx = cleaned.indexOf(',');
                let intPart = commaIdx >= 0 ? cleaned.slice(0, commaIdx) : cleaned;
                const decPart = commaIdx >= 0 ? cleaned.slice(commaIdx + 1).replace(/,/g, '').slice(0, 2) : null;
                intPart = intPart.replace(/^0+(?=\d)/, '');
                if (intPart === '' && decPart !== null) intPart = '0';
                const formattedInt = intPart !== '' ? parseInt(intPart, 10).toLocaleString('id-ID') : '';
                const display = decPart !== null ? `${formattedInt},${decPart}` : formattedInt;
                const numeric = decPart !== null ? `${intPart}${decPart ? '.' + decPart : ''}` : intPart;
                return { display, numeric };
            }
            const intPart = cleaned.replace(/^0+(?=\d)/, '');
            const display = intPart !== '' ? parseInt(intPart, 10).toLocaleString('id-ID') : '';
            return { display, numeric: intPart };
        };

        const syncNumericField = (displayEl) => {
            const hiddenName = displayEl.dataset.rawNum;
            const allowDecimal = displayEl.dataset.rawDecimal === '1';
            const hiddenEl = createForm.querySelector(`input[type="hidden"][name="${hiddenName}"]`);
            const formatted = formatIdNumber(displayEl.value, allowDecimal);
            displayEl.value = formatted.display;
            if (hiddenEl) {
                hiddenEl.value = formatted.numeric === '' && hiddenName === 'initial_stock' ? '0' : formatted.numeric;
            }
        };

        const syncSubmitState = () => {
            if (!submitBtn || !codeInput || !nameInput) return;
            submitBtn.disabled = !(codeInput.value.trim() && nameInput.value.trim());
        };

        numericInputs.forEach((input) => {
            syncNumericField(input);
            input.addEventListener('input', () => syncNumericField(input));
        });

        if (unitSelect) {
            const syncUnitLabels = () => {
                const label = unitSelect.value || 'Kg';
                unitSuffixes.forEach((el) => { el.textContent = label; });
            };
            unitSelect.addEventListener('change', syncUnitLabels);
            syncUnitLabels();
        }

        [codeInput, nameInput].forEach((input) => {
            if (input) input.addEventListener('input', syncSubmitState);
        });
        syncSubmitState();

        createForm.addEventListener('submit', () => {
            numericInputs.forEach((input) => syncNumericField(input));
        });
    }

    const importForm = document.getElementById('rawImportCsvForm');
    const fileInput = document.getElementById('materialCsvFile');
    const dropzone = document.getElementById('rawImportDropzone');
    const fileCard = document.getElementById('rawImportFileCard');
    const fileExt = document.getElementById('rawImportFileExt');
    const fileName = document.getElementById('rawImportFileName');
    const fileSize = document.getElementById('rawImportFileSize');
    const fileRemove = document.getElementById('rawImportFileRemove');
    const importSubmitBtn = document.getElementById('rawImportSubmitBtn');
    const importModal = document.getElementById('importCsvModal');

    if (importForm && fileInput && dropzone && fileCard && importSubmitBtn) {
        const formatSize = (bytes) => (
            bytes > 1048576
                ? `${(bytes / 1048576).toFixed(1)} MB`
                : `${Math.max(1, Math.round(bytes / 1024))} KB`
        );

        const setSelectedFile = (file) => {
            dropzone.hidden = Boolean(file);
            fileCard.hidden = !file;
            importSubmitBtn.disabled = !file;
            if (file) {
                const ext = (file.name.split('.').pop() || 'FILE').slice(0, 4).toUpperCase();
                if (fileExt) fileExt.textContent = ext;
                if (fileName) fileName.textContent = file.name;
                if (fileSize) fileSize.textContent = formatSize(file.size);
            }
        };

        dropzone.addEventListener('click', () => fileInput.click());
        dropzone.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                fileInput.click();
            }
        });

        fileInput.addEventListener('change', () => {
            setSelectedFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
        });

        if (fileRemove) {
            fileRemove.addEventListener('click', () => {
                fileInput.value = '';
                setSelectedFile(null);
            });
        }

        ['dragenter', 'dragover'].forEach((eventName) => {
            dropzone.addEventListener(eventName, (event) => {
                event.preventDefault();
                dropzone.classList.add('is-drag');
            });
        });

        ['dragleave', 'drop'].forEach((eventName) => {
            dropzone.addEventListener(eventName, (event) => {
                event.preventDefault();
                dropzone.classList.remove('is-drag');
            });
        });

        dropzone.addEventListener('drop', (event) => {
            const droppedFile = event.dataTransfer && event.dataTransfer.files ? event.dataTransfer.files[0] : null;
            if (!droppedFile) return;
            if (!/\.(xlsx|csv)$/i.test(droppedFile.name)) return;
            if (typeof DataTransfer !== 'undefined') {
                const dt = new DataTransfer();
                dt.items.add(droppedFile);
                fileInput.files = dt.files;
            }
            setSelectedFile(droppedFile);
        });

        if (importModal) {
            importModal.addEventListener('hidden.bs.modal', () => {
                fileInput.value = '';
                setSelectedFile(null);
            });
        }
    }
});
</script>

@include('layouts.footer')
