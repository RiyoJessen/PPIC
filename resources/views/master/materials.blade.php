@php
$pageTitle = 'Master Data & Stok Bahan Baku (Raw Material)';
$rawLowStockCount = count(array_filter($materials, static fn($material) => in_array($material['stock_status'] ?? '', ['Kritis', 'Waspada'], true)));
$rawMinimumUnsetCount = count(array_filter($materials, static fn($material) => (float) ($material['minimum_stock'] ?? 0) <= 0));
@endphp
@include('layouts.header')

<div class="raw-material-sticky-header">
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1 text-dark">Persediaan Stok Bahan Baku (Raw Material)</h3>
        <p class="text-muted small mb-0">
            Mengelola informasi bahan baku, ketersediaan stok, waktu tunggu pengadaan (lead time).
        </p>
</div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createMaterialModal">
            <i class="fas fa-plus me-1"></i> Tambah Bahan Baku
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#importCsvModal">
            <i class="fas fa-file-csv me-1"></i> Import CSV
        </button>
    </div>
</div>

<div class="finish-product-toolbar">
    <div class="finish-product-search-row">
        <div class="finish-product-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="rawMasterSearch" placeholder="Cari bahan, kode, vendor, atau kategori" aria-label="Cari raw material"></div>
        <div class="finish-product-sort">
            <select id="rawMasterSort" aria-label="Urutkan raw material">
                <option value="all">Semua Data</option>
                <optgroup label="Nama Material">
                    <option value="name-asc">Alfabetis A-Z</option>
                    <option value="name-desc">Alfabetis Z-A</option>
                </optgroup>
                <optgroup label="Stok Tersedia">
                    <option value="stock-asc">Terendah</option>
                    <option value="stock-desc">Tertinggi</option>
                </optgroup>
                <optgroup label="Status Persediaan">
                    <option value="status">Kelompokkan berdasarkan status</option>
                </optgroup>
                <optgroup label="Minimum Stok">
                    <option value="minimum-asc">Terkecil</option>
                    <option value="minimum-desc">Terbesar</option>
                </optgroup>
                <optgroup label="Lead Time">
                    <option value="lead-time-asc">Tercepat</option>
                    <option value="lead-time-desc">Terlama</option>
                </optgroup>
                <optgroup label="Harga Satuan">
                    <option value="price-asc">Termurah</option>
                    <option value="price-desc">Termahal</option>
                </optgroup>
            </select>
        </div>
    </div>
    <div class="finish-product-filters" role="group" aria-label="Filter raw material">
        <button type="button" class="finish-product-filter is-active" data-master-filter="all" aria-pressed="true">Semua <span><?= count($materials) ?></span></button>
        <button type="button" class="finish-product-filter" data-master-filter="low-stock" aria-pressed="false">Stok rendah <span><?= $rawLowStockCount ?></span></button>
        <button type="button" class="finish-product-filter" data-master-filter="minimum-unset" aria-pressed="false">Minimum belum diatur <span><?= $rawMinimumUnsetCount ?></span></button>
        <span class="small text-muted ms-auto align-self-center">
                <span class="me-3"><i class="fas fa-square text-danger me-1"></i> Kritis (kosong / &lt; 50% minimum)</span>
                <span class="me-3"><i class="fas fa-square text-warning me-1"></i> Waspada (&le; minimum stok)</span>
                <span class="me-3"><i class="fas fa-square text-success me-1"></i> Aman</span>
                <span><strong><?= count($materials) ?></strong> Material &bull; <strong><?= (int) $vendor_rows_count ?></strong> Baris Vendor</span>
        </span>
    </div>
</div>
 </div>
<div class="card border-0 shadow-sm">
    <div class="table-responsive raw-material-table-responsive">
        <table class="table table-hover align-middle mb-0 finish-product-table" id="materialsMasterTable">
            <thead class="table-light small">
                <tr>
                    <th>Nomor Material</th>
                    <th>Display SAP</th>
                    <th>Nama Material</th>
                    <th class="text-end">Stok Tersedia (Kg)</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Minimum Stok (Kg)</th>
                    <th class="text-center">Lead Time</th>
                    <th class="text-end">Harga Satuan (Rp)</th>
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
                        if (empty($vendorRows)) {
                            $vendorRows = [[
                                'supplier_name' => $m['supplier_name'] ?? '-',
                                'material_specification' => $m['material_name'] ?? '',
                                'lead_time_days' => $m['lead_time_days'],
                            ]];
                        }
                        ?>
                        <?php foreach ($vendorRows as $vendor):
                            $rawSearch = strtolower(($m['code'] ?? '') . ' ' . ($m['name'] ?? '') . ' ' . ($vendor['material_specification'] ?? '') . ' ' . ($vendor['supplier_name'] ?? '') . ' ' . ($m['category_name'] ?? '') . ' ' . ($m['storage_condition'] ?? ''));
                            $rawLow = in_array($m['stock_status'] ?? '', ['Kritis', 'Waspada'], true);
                            $rawMinUnset = (float) ($m['minimum_stock'] ?? 0) <= 0;
                        ?>
                        <tr data-master-row data-low-stock="<?= $rawLow ? '1' : '0' ?>" data-minimum-unset="<?= $rawMinUnset ? '1' : '0' ?>" data-search="<?= htmlspecialchars($rawSearch, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8') ?>" data-stock="<?= is_numeric($m['available_stock'] ?? null) ? (float) $m['available_stock'] : '' ?>" data-minimum-stock="<?= is_numeric($m['minimum_stock'] ?? null) ? (float) $m['minimum_stock'] : '' ?>" data-lead-time="<?= is_numeric($vendor['lead_time_days'] ?? null) ? (float) $vendor['lead_time_days'] : '' ?>" data-unit-cost="<?= is_numeric($m['unit_cost'] ?? null) ? (float) $m['unit_cost'] : '' ?>" data-stock-status="<?= htmlspecialchars((string) ($m['stock_status'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <td class="font-monospace fw-semibold text-primary"><?= htmlspecialchars($m['code']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($m['name']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($m['category_name'] ?? '-') ?> &bull; <?= htmlspecialchars($m['storage_condition'] ?: 'Penyimpanan standar') ?></small>
                            </td>
                            <td>
                                <div class="small fw-semibold text-dark"><?= htmlspecialchars($vendor['material_specification'] ?: '-') ?></div>
                            </td>
                            <td class="raw-material-numeric-cell font-monospace fw-bold <?= $m['stock_status'] === 'Kritis' ? 'text-danger' : ($m['stock_status'] === 'Waspada' ? 'text-warning-emphasis' : 'text-success') ?>">
                                <?= number_format((float)$m['available_stock'], 0, ',', '.') ?>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-<?= strtolower($m['stock_status']) ?> px-2 py-1 rounded-pill">
                                    <?= htmlspecialchars($m['stock_status']) ?>
                                </span>
                            </td>
                            <td class="raw-material-numeric-cell font-monospace text-warning-emphasis"><?= !empty($m['minimum_stock_note']) ? htmlspecialchars($m['minimum_stock_note']) : number_format((float)$m['minimum_stock'], 0, ',', '.') ?></td>
                            <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$vendor['lead_time_days'] ?> Hari</span></td>
                            <td class="raw-material-numeric-cell font-monospace fw-bold text-dark"><?= number_format((float)$m['unit_cost'], 0, ',', '.') ?></td>
                            <td>
                                <div class="small fw-semibold"><?= htmlspecialchars($vendor['supplier_name'] ?? 'Vendor tidak terdaftar') ?></div>
                            </td>
                            <td class="text-center text-nowrap">
                                <a href="/master/materials/detail?id=<?= (int)$m['id'] ?>" class="detail-action-button" title="Detail bahan baku">
                                    Detail <i class="fas fa-arrow-right"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr id="rawMasterNoResults" hidden><td colspan="10" class="text-center text-muted py-4">Tidak ada Raw Material yang cocok dengan pencarian atau filter.</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="finish-product-pagination" id="rawMasterPagination">
    <div class="finish-product-page-size"><label for="rawMasterPageSize">Tampilkan</label><select id="rawMasterPageSize" aria-label="Jumlah bahan per halaman"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select><span>baris</span></div>
    <span class="finish-product-page-status" id="rawMasterPageStatus" aria-live="polite"></span>
    <div class="finish-product-page-controls"><button type="button" id="rawMasterPrevious" aria-label="Halaman sebelumnya"><i class="fas fa-chevron-left"></i></button><span id="rawMasterPageNumber"></span><button type="button" id="rawMasterNext" aria-label="Halaman berikutnya"><i class="fas fa-chevron-right"></i></button></div>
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
    const sort = document.getElementById('rawMasterSort');
    const size = document.getElementById('rawMasterPageSize');
    const pagination = document.getElementById('rawMasterPagination');
    const rows = Array.from(table.querySelectorAll('[data-master-row]'));
    const originalOrder = new Map(rows.map((row, index) => [row, index]));
    const noResults = document.getElementById('rawMasterNoResults');
    let filter = 'all', page = 1;
    const numericSorts = {
        'stock-asc': ['stock', 1],
        'stock-desc': ['stock', -1],
        'minimum-asc': ['minimumStock', 1],
        'minimum-desc': ['minimumStock', -1],
        'lead-time-asc': ['leadTime', 1],
        'lead-time-desc': ['leadTime', -1],
        'price-asc': ['unitCost', 1],
        'price-desc': ['unitCost', -1],
    };
    function update() {
        const query = search.value.trim().toLowerCase();
        const matches = rows.filter(row => {
            const filterMatch = filter === 'all' || (filter === 'low-stock' && row.dataset.lowStock === '1') || (filter === 'minimum-unset' && row.dataset.minimumUnset === '1');
            return filterMatch && (`${row.dataset.search || ''} ${row.textContent}`).toLowerCase().includes(query);
        });
        if (numericSorts[sort.value]) {
            const [key, direction] = numericSorts[sort.value];
            matches.sort((a, b) => {
                const left = a.dataset[key] === '' ? NaN : Number(a.dataset[key]);
                const right = b.dataset[key] === '' ? NaN : Number(b.dataset[key]);
                const leftValid = Number.isFinite(left), rightValid = Number.isFinite(right);
                if (!leftValid || !rightValid) {
                    if (leftValid !== rightValid) return leftValid ? -1 : 1;
                    return originalOrder.get(a) - originalOrder.get(b);
                }
                return (left - right) * direction || originalOrder.get(a) - originalOrder.get(b);
            });
        } else if (sort.value === 'status') {
            const statusOrder = {Kritis: 0, Waspada: 1, Aman: 2};
            matches.sort((a, b) => {
                const left = statusOrder[a.dataset.stockStatus] ?? 3;
                const right = statusOrder[b.dataset.stockStatus] ?? 3;
                if (left !== right) return left - right;
                if (left === 3 && a.dataset.stockStatus !== b.dataset.stockStatus) {
                    return (a.dataset.stockStatus || '').localeCompare(b.dataset.stockStatus || '', 'id', {sensitivity: 'base'});
                }
                return originalOrder.get(a) - originalOrder.get(b);
            });
        } else if (sort.value === 'name-asc' || sort.value === 'name-desc') {
            matches.sort((a, b) => {
                const order = (a.dataset.name || '').localeCompare(b.dataset.name || '', 'id', {sensitivity: 'base'});
                return (sort.value === 'name-desc' ? -order : order) || originalOrder.get(a) - originalOrder.get(b);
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
        document.getElementById('rawMasterPageStatus').textContent = matches.length ? `Menampilkan ${start + 1}-${Math.min(start + pageSize, matches.length)} dari ${matches.length} baris vendor` : 'Tidak ada bahan yang ditampilkan';
        document.getElementById('rawMasterPageNumber').textContent = `${page} / ${pageCount}`;
        document.getElementById('rawMasterPrevious').disabled = page <= 1 || !matches.length;
        document.getElementById('rawMasterNext').disabled = page >= pageCount || !matches.length;
    }
    search.addEventListener('input', () => { page = 1; update(); });
    sort.addEventListener('change', () => { page = 1; update(); });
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
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="/master/materials/import-csv" method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold" id="importCsvModalLabel">
                        <i class="fas fa-file-excel me-2 text-success"></i> Impor Data Bahan Baku
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="materialCsvFile" class="form-label small fw-semibold">Pilih File Excel (.xlsx) atau CSV</label>
                    <input type="file" id="materialCsvFile" name="csv_file" class="form-control form-control-sm" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                        <small class="text-muted">Kolom wajib: <code>code, name</code>. Kolom lain: <code>unit, min_stock, lead_time_days, unit_cost</code></small>
                        <a href="/master/materials/download-template" class="small text-decoration-none fw-semibold">
                            <i class="fas fa-download me-1"></i> Unduh Template CSV
                        </a>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm px-4">
                        <i class="fas fa-upload me-1"></i> Impor Data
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
<div class="modal fade" id="createMaterialModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="/master/materials/store" method="POST">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fas fa-plus-circle me-2 text-primary"></i> Tambah Master Bahan Baku Baru</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Kode Bahan</label>
                            <input type="text" name="code" class="form-control form-control-sm font-monospace" placeholder="BB-011" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Produk</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="Contoh: Natrium Silikat 48%" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Material</label>
                        <input type="text" name="material_name" class="form-control form-control-sm" placeholder="Contoh: D80 KIXXOL / D20 ESSOL">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Kategori</label>
                            <select name="category_id" class="form-select form-select-sm" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Satuan</label>
                            <input type="text" name="unit" class="form-control form-control-sm" value="Kg" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Stok Awal</label>
                            <input type="number" step="0.01" min="0" name="initial_stock" class="form-control form-control-sm font-monospace" value="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Harga Satuan (Rp)</label>
                            <input type="number" step="0.01" name="unit_cost" class="form-control form-control-sm" placeholder="5000" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Minimum Stok</label>
                            <input type="number" step="0.01" min="0" name="min_stock" class="form-control form-control-sm" placeholder="Contoh: 40000" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Lead Time (Hari)</label>
                            <input type="number" name="lead_time_days" class="form-control form-control-sm" value="5" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Supplier Utama Rekanan</label>
                            <select name="preferred_supplier_id" class="form-select form-select-sm">
                                <option value="">-- Pilih Supplier --</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Lokasi Penyimpanan</label>
                            <select name="warehouse_id" class="form-select form-select-sm">
                                <?php foreach ($warehouses as $wh): ?>
                                    <option value="<?= $wh['id'] ?>"><?= htmlspecialchars($wh['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Kondisi Khusus Penyimpanan</label>
                        <input type="text" name="storage_condition" class="form-control form-control-sm" placeholder="Contoh: Tangki Rubber-lined dengan scrubber...">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">Simpan Bahan Baku</button>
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
</script>

@include('layouts.footer')
