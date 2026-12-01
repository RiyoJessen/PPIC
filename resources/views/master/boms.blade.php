@php
$pageTitle = 'Data Formula & BOM';
@endphp
@include('layouts.header')

@php
$formulaStatusCounts = ['all' => 0, 'active' => 0, 'draft' => 0, 'unmapped' => 0];
foreach ($formula_groups as $formulaGroup) {
    foreach ($formulaGroup['variants'] as $formulaVariant) {
        $formulaStatusCounts['all']++;
        if (isset($formulaStatusCounts[$formulaVariant['status']])) $formulaStatusCounts[$formulaVariant['status']]++;
        if ($formulaVariant['status'] === 'catalog') $formulaStatusCounts['unmapped']++;
    }
}
@endphp

<div class="formula-page">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h3 class="fw-bold mb-1">Data Formula &amp; BOM</h3>
            <p class="formula-subtitle small mb-0">Formula dan varian komposisi dikelompokkan berdasarkan produk jadi. BOM aktif ditandai dan ditampilkan bersama varian lainnya.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/master/boms/ai-advisor" class="btn formula-ai-button btn-sm px-3 fw-semibold">
                <i class="fas fa-wand-magic-sparkles me-1"></i> Saran formula dari AI
            </a>
            <button class="btn formula-create-button btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#createBomModal">
                <i class="fas fa-plus-circle me-1"></i> Buat formula baru
            </button>
        </div>
    </div>

    <div class="formula-toolbar unified-formula-toolbar mb-3">
        <div class="formula-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="unifiedFormulaSearch" class="form-control" placeholder="Cari produk, Nomat, varian, bahan, atau pelanggan" aria-label="Cari formula dan BOM">
        </div>
        <div class="finish-product-sort">
            <select id="formulaSort" aria-label="Urutkan produk formula">
                <option value="all">Semua Data</option>
                <option value="name-asc">Nama produk (A-Z)</option>
                <option value="name-desc">Nama produk (Z-A)</option>
                <option value="variants-desc">Varian terbanyak</option>
            </select>
        </div>
        <div class="formula-filters" role="group" aria-label="Filter status formula">
            <button type="button" class="formula-filter is-active" data-variant-filter="all" aria-pressed="true">Semua <span><?= $formulaStatusCounts['all'] ?></span></button>
            <button type="button" class="formula-filter" data-variant-filter="active" aria-pressed="false">BOM aktif <span><?= $formulaStatusCounts['active'] ?></span></button>
            <button type="button" class="formula-filter" data-variant-filter="draft" aria-pressed="false">Alternatif <span><?= $formulaStatusCounts['draft'] ?></span></button>
            <button type="button" class="formula-filter" data-variant-filter="unmapped" aria-pressed="false">Perlu pemetaan <span><?= $formulaStatusCounts['unmapped'] ?></span></button>
        </div>
        <span class="formula-count" id="unifiedFormulaCount"><?= array_sum(array_column($formula_groups, 'variant_count')) ?> varian</span>
    </div>

    <div id="unifiedFormulaList" class="unified-formula-list">
        <?php foreach ($formula_groups as $group): ?>
            <section class="unified-product-card" data-product-search="<?= htmlspecialchars($group['search_name'], ENT_QUOTES, 'UTF-8') ?>">
                <header class="unified-product-header">
                    <div>
                        <strong><?= htmlspecialchars($group['product_name']) ?></strong>
                        <?php if ($group['product_code'] !== ''): ?>
                            <span class="formula-product-meta"><?= htmlspecialchars($group['product_code']) ?></span>
                        <?php endif; ?>
                        <div class="formula-product-meta"><?= (int) $group['variant_count'] ?> varian formula</div>
                    </div>
                    <div class="unified-active-summary">
                        <?php if ($group['active_variant']): ?>
                            <span class="formula-status-badge is-active">BOM aktif · <?= htmlspecialchars($group['active_variant']['version']) ?></span>
                            <?php if ($group['active_variant']['batch_size'] !== null): ?>
                                <small>Basis <?= number_format((float) $group['active_variant']['batch_size'], 0, ',', '.') ?> <?= htmlspecialchars($group['active_variant']['unit']) ?></small>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="formula-status-badge is-draft">Belum ada BOM aktif</span>
                        <?php endif; ?>
                    </div>
                </header>
                <div class="table-responsive">
                    <table class="table formula-table unified-variant-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Varian formula</th>
                                <th>Komposisi</th>
                                <th class="text-end">Basis batch</th>
                                <th class="text-center">Yield / Scrap</th>
                                <th class="text-center">Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($group['variants'] as $variant): ?>
                                <?php
                                $statusLabels = [
                                    'active' => 'BOM aktif',
                                    'draft' => 'Alternatif',
                                    'unmapped' => 'Perlu pemetaan',
                                    'catalog' => 'Katalog',
                                ];
                                $statusClasses = [
                                    'active' => 'is-active',
                                    'draft' => 'is-draft',
                                    'unmapped' => 'is-unmapped',
                                    'catalog' => 'is-catalog',
                                ];
                                $totalPct = $variant['total_fraction'] !== null ? (float) $variant['total_fraction'] * 100 : null;
                                $compositionTotal = $variant['total_quantity'] ?? array_sum(array_map(
                                    static fn(array $item): float => (float) ($item['quantity_per_batch'] ?? 0),
                                    $variant['items']
                                ));
                                ?>
                                <tr class="unified-variant-row" data-variant-status="<?= htmlspecialchars($variant['status']) ?>" data-variant-search="<?= htmlspecialchars(strtolower($variant['search_text'] . ' ' . $group['product_name'] . ' ' . $group['product_code']), ENT_QUOTES, 'UTF-8') ?>">
                                    <td><span class="formula-version-badge"><?= htmlspecialchars($variant['version']) ?></span></td>
                                    <td>
                                        <?php if ($totalPct !== null): ?>
                                            <?= count($variant['items']) ?> bahan · <?= number_format($totalPct, 4, ',', '.') ?>%
                                        <?php else: ?>
                                            <?= count($variant['items']) ?> bahan · <?= number_format((float) $compositionTotal, 2, ',', '.') ?> <?= htmlspecialchars($variant['unit']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end font-monospace">
                                        <?= $variant['batch_size'] !== null ? number_format((float) $variant['batch_size'], 0, ',', '.') . ' ' . htmlspecialchars($variant['unit']) : '—' ?>
                                    </td>
                                    <td class="text-center">
                                        <?= $variant['yield_pct'] !== null ? number_format((float) $variant['yield_pct'], 0, ',', '.') . '% / ' . number_format((float) $variant['scrap_pct'], 0, ',', '.') . '%' : '—' ?>
                                    </td>
                                    <td class="text-center"><span class="formula-status-badge <?= $statusClasses[$variant['status']] ?? 'is-draft' ?>"><?= $statusLabels[$variant['status']] ?? 'Katalog' ?></span></td>
                                    <td class="text-end">
                                        <a class="formula-detail-button" href="/master/formulas/variant-detail?bom_id=<?= (int) $variant['bom_id'] ?>&amp;formula_id=<?= (int) $variant['formula_id'] ?>">Detail</a>
                                        <?php if ($variant['bom_id'] > 0): ?>
                                            <div class="dropdown d-inline-block">
                                                <button type="button" class="formula-more-button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Aksi formula <?= htmlspecialchars($variant['version']) ?>">
                                                    <i class="fas fa-ellipsis"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end formula-actions-menu">
                                                    <li><a class="dropdown-item" href="/ai/forecast"><i class="fas fa-chart-line me-2"></i>Analisis kebutuhan</a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item text-danger" href="/master/boms/delete?id=<?= (int) $variant['bom_id'] ?>" onclick="return confirm('Yakin ingin menghapus formula BOM <?= htmlspecialchars($variant['version']) ?> ini?')"><i class="fas fa-trash-alt me-2"></i>Hapus BOM</a></li>
                                                </ul>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endforeach; ?>
        <div id="unifiedFormulaNoResults" class="formula-empty-state" hidden>Tidak ada formula atau BOM yang cocok dengan pencarian/filter.</div>
    </div>
    <div class="finish-product-pagination" id="formulaPagination">
        <div class="finish-product-page-size"><label for="formulaPageSize">Tampilkan</label><select id="formulaPageSize" aria-label="Jumlah produk per halaman"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select><span>produk</span></div>
        <span class="finish-product-page-status" id="formulaPageStatus" aria-live="polite"></span>
        <div class="finish-product-page-controls"><button type="button" id="formulaPrevious" aria-label="Halaman sebelumnya"><i class="fas fa-chevron-left"></i></button><span id="formulaPageNumber"></span><button type="button" id="formulaNext" aria-label="Halaman berikutnya"><i class="fas fa-chevron-right"></i></button></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const list = document.getElementById('unifiedFormulaList');
    const search = document.getElementById('unifiedFormulaSearch');
    if (!list || !search) return;

    const groups = Array.from(list.querySelectorAll('.unified-product-card'));
    const filterButtons = Array.from(document.querySelectorAll('[data-variant-filter]'));
    const countLabel = document.getElementById('unifiedFormulaCount');
    const noResults = document.getElementById('unifiedFormulaNoResults');
    const sort = document.getElementById('formulaSort');
    const pageSizeSelect = document.getElementById('formulaPageSize');
    const pagination = document.getElementById('formulaPagination');
    const pageStatus = document.getElementById('formulaPageStatus');
    const pageNumber = document.getElementById('formulaPageNumber');
    const previous = document.getElementById('formulaPrevious');
    const next = document.getElementById('formulaNext');
    let activeFilter = 'all';
    let currentPage = 1;

    function updateList() {
        const query = search.value.trim().toLowerCase();
        let visibleCount = 0;
        const matchingGroups = [];
        groups.forEach(group => {
            const groupMatches = (group.dataset.productSearch || '').includes(query);
            const rows = Array.from(group.querySelectorAll('.unified-variant-row'));
            let visibleInGroup = 0;
            rows.forEach(row => {
                const matchesStatus = activeFilter === 'all'
                    || row.dataset.variantStatus === activeFilter
                    || (activeFilter === 'unmapped' && row.dataset.variantStatus === 'catalog');
                const matchesSearch = query === '' || groupMatches || (row.dataset.variantSearch || '').includes(query);
                row.hidden = !matchesStatus || !matchesSearch;
                if (!row.hidden) {
                    visibleInGroup++;
                    visibleCount++;
                }
            });
            group.hidden = visibleInGroup === 0;
            if (visibleInGroup > 0) matchingGroups.push(group);
        });
        const sortKey = sort.value;
        if (sortKey === 'name-asc' || sortKey === 'name-desc') matchingGroups.sort((a, b) => {
            const order = (a.dataset.productSearch || '').localeCompare(b.dataset.productSearch || '', 'id', {sensitivity: 'base'});
            return sortKey === 'name-desc' ? -order : order;
        });
        else if (sortKey === 'variants-desc') matchingGroups.sort((a, b) => Number(b.querySelectorAll('.unified-variant-row:not([hidden])').length) - Number(a.querySelectorAll('.unified-variant-row:not([hidden])').length));
        const pageSize = Number(pageSizeSelect.value);
        const pageCount = Math.max(1, Math.ceil(matchingGroups.length / pageSize));
        currentPage = Math.min(currentPage, pageCount);
        const start = (currentPage - 1) * pageSize;
        const visibleGroups = new Set(matchingGroups.slice(start, start + pageSize));
        groups.forEach(group => { group.hidden = !visibleGroups.has(group); });
        matchingGroups.forEach(group => list.insertBefore(group, noResults));
        if (noResults) noResults.hidden = visibleCount > 0;
        if (countLabel) countLabel.textContent = `${visibleCount} varian`;
        pagination.hidden = groups.length === 0;
        pageStatus.textContent = matchingGroups.length ? `Menampilkan ${start + 1}-${Math.min(start + pageSize, matchingGroups.length)} dari ${matchingGroups.length} produk` : 'Tidak ada produk yang ditampilkan';
        pageNumber.textContent = `${currentPage} / ${pageCount}`;
        previous.disabled = currentPage <= 1 || !matchingGroups.length;
        next.disabled = currentPage >= pageCount || !matchingGroups.length;
    }
    search.addEventListener('input', () => { currentPage = 1; updateList(); });
    sort.addEventListener('change', () => { currentPage = 1; updateList(); });
    pageSizeSelect.addEventListener('change', () => { currentPage = 1; updateList(); });
    previous.addEventListener('click', () => { currentPage--; updateList(); });
    next.addEventListener('click', () => { currentPage++; updateList(); });
    filterButtons.forEach(button => {
        button.addEventListener('click', () => {
            activeFilter = button.dataset.variantFilter;
            currentPage = 1;
            filterButtons.forEach(filter => {
                const selected = filter === button;
                filter.classList.toggle('is-active', selected);
                filter.setAttribute('aria-pressed', String(selected));
            });
            updateList();
        });
    });
    updateList();
});
</script>
<!-- Modal Create BOM -->
<div class="modal fade" id="createBomModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="/master/boms/store" method="POST">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fas fa-sitemap me-2 text-primary"></i> Buat Formula &amp; Bill of Materials (BOM) Baru</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Produk Jadi Target</label>
                            <select name="product_id" class="form-select form-select-sm" required>
                                <option value="">-- Pilih Produk Jadi --</option>
                                <?php foreach ($products as $prd): ?>
                                    <option value="<?= $prd['id'] ?>" <?= (int) ($selected_product_id ?? 0) === (int) $prd['id'] ? 'selected' : '' ?>><?= htmlspecialchars($prd['code']) ?> - <?= htmlspecialchars($prd['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-3">
                            <label class="form-label small fw-semibold">Versi Formula</label>
                            <input type="text" name="version" class="form-control form-control-sm font-monospace" value="v1.0" required>
                        </div>
                        <div class="col-3">
                            <label class="form-label small fw-semibold">Batch Size (Basis)</label>
                            <input type="number" step="0.01" name="batch_size" class="form-control form-control-sm" value="5000" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Satuan Hasil</label>
                            <input type="text" name="unit" class="form-control form-control-sm" value="Kg" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Target Yield (%)</label>
                            <input type="number" step="0.1" name="yield_pct" class="form-control form-control-sm" value="98.0" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Toleransi Scrap / Susut (%)</label>
                            <input type="number" step="0.1" name="scrap_pct" class="form-control form-control-sm" value="2.0" required>
                        </div>
                    </div>

                    <h6 class="small fw-bold text-uppercase text-dark mt-4 mb-2">Komposisi Bahan Baku Per Batch:</h6>
                    <div class="p-3 bg-light rounded border mb-3">
                        <?php for ($i = 0; $i < 3; $i++): ?>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-muted">Bahan Baku #<?= $i+1 ?></label>
                                    <select name="items[<?= $i ?>][material_id]" class="form-select form-select-sm">
                                        <option value="">-- Pilih Bahan Baku --</option>
                                        <?php foreach ($materials as $m): ?>
                                            <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['code']) ?> - <?= htmlspecialchars($m['name']) ?> (<?= $m['unit'] ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-3">
                                    <label class="form-label small text-muted">Jumlah Per Batch</label>
                                    <input type="number" step="0.01" name="items[<?= $i ?>][quantity_per_batch]" class="form-control form-control-sm" placeholder="0.00">
                                </div>
                                <div class="col-3">
                                    <label class="form-label small text-muted">Keterangan Teknis</label>
                                    <input type="text" name="items[<?= $i ?>][notes]" class="form-control form-control-sm" placeholder="Contoh: Reaktor R-01">
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Catatan Operasional / Prosedur Reaksi</label>
                        <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Suhu reaksi 95Â°C, agitasi 120 RPM..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">Simpan Formula BOM</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('layouts.footer')
