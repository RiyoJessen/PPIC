@php
$selectedFamily = $selected_family ?? null;
$familyIsCatalogOnly = $family_is_catalog_only ?? false;
$familyCanManage = $family_can_manage ?? true;
$collapseFamilyVariants = $selectedFamily !== null;
$pageTitle = $selectedFamily
    ? 'Daftar BOM Operasional - ' . $selectedFamily['name']
    : 'Data Formula & BOM';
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
    <div class="formula-sticky-header">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h3 class="fw-bold mb-1"><?= $selectedFamily ? 'Daftar Bill of Materials (BOM) · '.htmlspecialchars($selectedFamily['name'], ENT_QUOTES, 'UTF-8') : 'Data Formula &amp; BOM' ?></h3>
            <p class="formula-subtitle small mb-0">
                <?php if ($familyIsCatalogOnly): ?>
                    Varian workbook masih berupa referensi.
                <?php elseif ($selectedFamily): ?>
                    Daftar BOM dan formula untuk kategori <?= htmlspecialchars($selectedFamily['name'], ENT_QUOTES, 'UTF-8') ?>.
                <?php else: ?>
                    Formula dan varian komposisi dikelompokkan berdasarkan produk jadi. BOM aktif ditandai dan ditampilkan bersama varian lainnya.
                <?php endif; ?>
            </p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($selectedFamily): ?>
                <a href="/master/formulas" class="btn formula-create-button btn-sm px-3 fw-semibold">Pilih kategori</a>
            <?php endif; ?>
            <?php if (! $selectedFamily): ?>
                <a href="/master/boms/ai-advisor" class="btn formula-ai-button btn-sm px-3 fw-semibold">
                    <i class="fas fa-wand-magic-sparkles me-1"></i> Saran formula dari AI
                </a>
            <?php endif; ?>
            <?php if ($familyCanManage): ?>
                <button class="btn formula-create-button btn-sm px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#createBomModal">
                    <i class="fas fa-plus-circle me-1"></i> Buat formula baru
                </button>
            <?php elseif ($selectedFamily): ?>
                <button class="btn formula-create-button btn-sm px-3 fw-semibold" type="button" disabled title="Tambahkan produk target terlebih dahulu">
                    <i class="fas fa-plus-circle me-1"></i> Buat formula baru
                </button>
                <a href="/master/products" class="btn btn-outline-primary btn-sm px-3 fw-semibold">
                    Tambah produk target
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($familyIsCatalogOnly): ?>
        <div class="alert alert-warning mx-3">
            Varian <?= htmlspecialchars($selectedFamily['name'], ENT_QUOTES, 'UTF-8') ?> dari workbook belum menjadi BOM aktif. Pilih produk target pada form untuk membuat BOM operasional; catatan “Existing” atau “Alternatif” tetap merupakan referensi dan perlu validasi R&amp;D.
        </div>
    <?php endif; ?>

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
                <option value="variants-desc">Varian Tertinggi</option>
                <option value="variants-asc">Varian Terendah</option>
            </select>
        </div>
        <div class="formula-filters" role="group" aria-label="Filter status formula">
            <button type="button" class="formula-filter is-active" data-variant-filter="all" aria-pressed="true">Semua <span><?= $formulaStatusCounts['all'] ?></span></button>
            <button type="button" class="formula-filter" data-variant-filter="active" aria-pressed="false">BOM aktif <span><?= $formulaStatusCounts['active'] ?></span></button>
            <button type="button" class="formula-filter" data-variant-filter="draft" aria-pressed="false">Alternatif <span><?= $formulaStatusCounts['draft'] ?></span></button>
            <button type="button" class="formula-filter" data-variant-filter="unmapped" aria-pressed="false">Perlu pemetaan <span><?= $formulaStatusCounts['unmapped'] ?></span></button>
        </div>
        {{-- <span class="formula-count" id="unifiedFormulaCount"><?= array_sum(array_column($formula_groups, 'variant_count')) ?> varian</span> --}}
    </div>
    </div>

    <div id="unifiedFormulaList" class="unified-formula-list" data-collapse-variants="<?= $collapseFamilyVariants ? '1' : '0' ?>">
        <?php foreach ($formula_groups as $group): ?>
            <section class="unified-product-card formula-sticky-card" data-product-search="<?= htmlspecialchars($group['search_name'], ENT_QUOTES, 'UTF-8') ?>" data-variant-count="<?= (int) $group['variant_count'] ?>">
                <header class="unified-product-header">
                    <div>
                        <strong><?= htmlspecialchars($group['product_name']) ?></strong>
                        <?php if ($group['product_code'] !== ''): ?>
                            <span class="formula-product-meta"><?= htmlspecialchars($group['product_code']) ?></span>
                        <?php endif; ?>
                        <div class="formula-product-meta"><?= (int) $group['variant_count'] ?> varian formula</div>
                    </div>
                    <div class="unified-active-summary">
                        <?php if ($collapseFamilyVariants && $group['variant_count'] > 0): ?>
                            <button type="button" class="formula-variants-toggle" data-variant-toggle data-variant-count="<?= (int) $group['variant_count'] ?>" aria-expanded="false">
                                <i class="fas fa-chevron-down" aria-hidden="true"></i>
                                <span>Lihat <?= (int) $group['variant_count'] ?> varian</span>
                            </button>
                        <?php endif; ?>
                        <?php if ($group['active_variant']): ?>
                            <span class="formula-status-badge is-active">BOM aktif · <?= htmlspecialchars($group['active_variant']['version']) ?></span>
                            <?php if ($group['active_variant']['batch_size'] !== null): ?>
                                <small>Basis <?= number_format((float) $group['active_variant']['batch_size'], 0, ',', '.') ?></small>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="formula-status-badge is-draft">Belum ada BOM aktif</span>
                        <?php endif; ?>
                    </div>
                </header>
                <div class="table-responsive formula-sticky-table-responsive unified-variant-content" <?= $collapseFamilyVariants ? 'hidden' : '' ?>>
                    <table class="table formula-table unified-variant-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Varian formula</th>
                                <th>Komposisi</th>
                                <th class="text-end">Basis batch (Kg)</th>
                                <th class="text-center">Status</th>
                                <th class="text-end text-nowrap">Estimasi Produksi (Kg)</th>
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
                                    'catalog' => 'Perlu pemetaan',
                                ];
                                $statusClasses = [
                                    'active' => 'is-active',
                                    'draft' => 'is-draft',
                                    'unmapped' => 'is-unmapped',
                                    'catalog' => 'is-unmapped',
                                ];
                                ?>
                                <tr class="unified-variant-row" data-variant-status="<?= htmlspecialchars($variant['status']) ?>" data-variant-search="<?= htmlspecialchars(strtolower($variant['search_text'] . ' ' . $group['product_name'] . ' ' . $group['product_code']), ENT_QUOTES, 'UTF-8') ?>">
                                    <td><span class="formula-version-badge"><?= htmlspecialchars($variant['version']) ?></span></td>
                                    <td><?= count($variant['items']) ?> bahan</td>
                                    <td class="text-end font-monospace">
                                        <?= $variant['batch_size'] !== null ? number_format((float) $variant['batch_size'], 0, ',', '.') : '—' ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="formula-status-badge <?= $statusClasses[$variant['status']] ?? 'is-unmapped' ?>"><?= $statusLabels[$variant['status']] ?? 'Perlu pemetaan' ?></span>
                                        <?php if (! empty($variant['source_status_label'])): ?>
                                            <small class="d-block text-secondary mt-1"><?= htmlspecialchars($variant['source_status_label'], ENT_QUOTES, 'UTF-8') ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end font-monospace text-nowrap">
                                        <?= isset($variant['production_capacity_kg']) && is_numeric($variant['production_capacity_kg'])
                                            ? number_format((float) $variant['production_capacity_kg'], 2, ',', '.')
                                            : '—' ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if (! empty($variant['catalog_variant_id'])): ?>
                                            <a class="formula-detail-button detail-action-button" href="/master/formulas/catalog-variant?id=<?= rawurlencode($variant['catalog_variant_id']) ?>&amp;from=boms">Detail <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                                        <?php else: ?>
                                            <a class="formula-detail-button detail-action-button" href="/master/formulas/variant-detail?bom_id=<?= (int) $variant['bom_id'] ?>&amp;formula_id=<?= (int) $variant['formula_id'] ?><?= $selectedFamily ? '&amp;family='.rawurlencode($selectedFamily['id']) : '' ?>">Detail <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                                        <?php endif; ?>
                                        <?php if ($variant['bom_id'] > 0): ?>
                                            <div class="dropdown d-inline-block">
                                                <button type="button" class="formula-more-button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Aksi formula <?= htmlspecialchars($variant['version']) ?>">
                                                    <i class="fas fa-ellipsis"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end formula-actions-menu">
                                                    <li><a class="dropdown-item" href="/ai/forecast"><i class="fas fa-chart-line me-2"></i>Analisis kebutuhan</a></li>
                                                    <li><hr class="dropdown-divider"></li>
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
    const stickyHeader = document.querySelector('.formula-sticky-header');
    const updateStickyOffsets = () => {
        if (!stickyHeader) return;
        const productHeaderTop = 92 + stickyHeader.offsetHeight;
        document.documentElement.style.setProperty('--formula-product-header-top', `${productHeaderTop}px`);
        document.querySelectorAll('.formula-sticky-card').forEach(card => {
            const productHeader = card.querySelector('.unified-product-header');
            if (productHeader) {
                card.style.setProperty('--formula-table-header-top', `${productHeaderTop + productHeader.offsetHeight}px`);
            }
        });
    };
    updateStickyOffsets();
    window.addEventListener('resize', updateStickyOffsets);
    if (!list || !search) return;

    const groups = Array.from(list.querySelectorAll('.unified-product-card'));
    const originalOrder = new Map(groups.map((group, index) => [group, index]));
    const collapseVariants = list.dataset.collapseVariants === '1';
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
    const manuallyExpandedGroups = new Set();
    const manuallyCollapsedGroups = new Set();

    function updateVariantVisibility(group, autoExpand) {
        const content = group.querySelector('.unified-variant-content');
        const toggle = group.querySelector('[data-variant-toggle]');
        if (!content || !toggle) return;

        const expanded = manuallyExpandedGroups.has(group)
            || (autoExpand && !manuallyCollapsedGroups.has(group));
        content.hidden = !expanded;
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.querySelector('span').textContent = expanded
            ? 'Sembunyikan varian'
            : `Lihat ${toggle.dataset.variantCount} varian`;
        toggle.querySelector('i').className = expanded
            ? 'fas fa-chevron-up'
            : 'fas fa-chevron-down';
    }

    function updateList() {
        const query = search.value.trim().toLowerCase();
        const hasActiveFilter = query !== '' || activeFilter !== 'all';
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
            if (collapseVariants) {
                updateVariantVisibility(group, hasActiveFilter && visibleInGroup > 0);
            }
            if (visibleInGroup > 0) matchingGroups.push(group);
        });
        const sortKey = sort.value;
        if (sortKey === 'name-asc' || sortKey === 'name-desc') matchingGroups.sort((a, b) => {
            const order = (a.dataset.productSearch || '').localeCompare(b.dataset.productSearch || '', 'id', {sensitivity: 'base'});
            return sortKey === 'name-desc' ? -order : order;
        });
        else if (sortKey === 'variants-asc' || sortKey === 'variants-desc') {
            const direction = sortKey === 'variants-asc' ? 1 : -1;
            matchingGroups.sort((a, b) => {
                const countOrder = (Number(a.dataset.variantCount) - Number(b.dataset.variantCount)) * direction;
                return countOrder || originalOrder.get(a) - originalOrder.get(b);
            });
        }
        const pageSize = Number(pageSizeSelect.value);
        const pageCount = Math.max(1, Math.ceil(matchingGroups.length / pageSize));
        currentPage = Math.min(currentPage, pageCount);
        const start = (currentPage - 1) * pageSize;
        const visibleGroups = new Set(matchingGroups.slice(start, start + pageSize));
        groups.forEach(group => { group.hidden = !visibleGroups.has(group); });
        matchingGroups.forEach(group => list.insertBefore(group, noResults));
        if (noResults) noResults.hidden = visibleCount > 0;
        if (countLabel) countLabel.textContent = `${visibleCount} varian`;
        pagination.hidden = matchingGroups.length === 0;
        pageStatus.textContent = matchingGroups.length ? `Menampilkan ${start + 1}-${Math.min(start + pageSize, matchingGroups.length)} dari ${matchingGroups.length} produk` : 'Tidak ada produk yang ditampilkan';
        pageNumber.textContent = `${currentPage} / ${pageCount}`;
        previous.disabled = currentPage <= 1 || !matchingGroups.length;
        next.disabled = currentPage >= pageCount || !matchingGroups.length;
    }
    groups.forEach(group => {
        const toggle = group.querySelector('[data-variant-toggle]');
        if (!toggle) return;

        toggle.addEventListener('click', () => {
            if (toggle.getAttribute('aria-expanded') === 'true') {
                manuallyExpandedGroups.delete(group);
                manuallyCollapsedGroups.add(group);
            } else {
                manuallyCollapsedGroups.delete(group);
                manuallyExpandedGroups.add(group);
            }
            updateVariantVisibility(
                group,
                (search.value.trim() !== '' || activeFilter !== 'all') && !manuallyCollapsedGroups.has(group)
            );
        });
    });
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
<?php if ($familyCanManage): ?>
<?php
$bomMaterialOptions = array_values(array_map(static function (array $m): array {
    return [
        'id' => (string) ($m['id'] ?? ''),
        'code' => (string) ($m['code'] ?? ''),
        'name' => (string) ($m['name'] ?? ''),
        'unit' => (string) ($m['unit'] ?? 'Kg'),
    ];
}, $materials ?? []));
?>
<div class="modal fade" id="createBomModal" tabindex="-1" aria-labelledby="createBomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered bom-modal-dialog">
        <div class="modal-content bom-modal-content">
            <form action="/master/boms/store" method="POST" id="createBomForm" class="bom-modal-form" novalidate>
                <?php if ($selectedFamily): ?>
                    <input type="hidden" name="family_id" value="<?= htmlspecialchars($selectedFamily['id'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="return_family" value="<?= htmlspecialchars($selectedFamily['id'], ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <div class="bom-modal-header">
                    <span class="bom-modal-icon" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="3" width="6" height="5" rx="1"/><rect x="2.5" y="16" width="6" height="5" rx="1"/><rect x="15.5" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M5.5 16v-4h13v4"/></svg>
                    </span>
                    <div>
                        <h2 class="bom-modal-title" id="createBomModalLabel">Buat formula &amp; BOM baru</h2>
                        <p class="bom-modal-subtitle">Susun komposisi bahan baku per batch untuk produk jadi.</p>
                    </div>
                </div>

                <div class="bom-modal-body">
                    <section class="bom-modal-card">
                        <h3 class="bom-modal-ct">Informasi produk</h3>
                        <div class="bom-modal-grid">
                            <label class="bom-modal-label">
                                <span>Produk jadi target</span>
                                <select name="product_id" id="bomProductId" class="bom-modal-in" required>
                                    <option value="">&mdash; Pilih produk jadi &mdash;</option>
                                    <?php foreach (($family_product_options ?? $products) as $prd): ?>
                                        <option value="<?= (int) $prd['id'] ?>" <?= (int) ($selected_product_id ?? 0) === (int) $prd['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($prd['code']) ?> &ndash; <?= htmlspecialchars($prd['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="bom-modal-label">
                                <span>Versi formula</span>
                                <input type="text" name="version" id="bomVersion" class="bom-modal-in is-mono" value="v1.0" required autocomplete="off">
                            </label>
                            <label class="bom-modal-label">
                                <span>Batch size (basis)</span>
                                <input type="number" name="batch_size" id="bomBatchSize" class="bom-modal-in" min="0" step="0.01" value="5000" required>
                            </label>
                        </div>
                        <p class="bom-modal-fe" id="bomProductError"></p>
                        <?php if ($selectedFamily): ?>
                            <p class="bom-modal-hint">
                                Produk yang belum ditetapkan ke kategori lain otomatis dikaitkan ke <?= htmlspecialchars($selectedFamily['name'], ENT_QUOTES, 'UTF-8') ?> saat BOM disimpan.
                            </p>
                        <?php endif; ?>
                        <label class="bom-modal-label bom-modal-unit-wrap">
                            <span>Satuan hasil</span>
                            <input type="text" name="unit" id="bomUnit" class="bom-modal-in" value="Kg" required autocomplete="off">
                        </label>
                    </section>

                    <section class="bom-modal-card">
                        <h3 class="bom-modal-ct">
                            Komposisi bahan baku per batch
                            <span id="bomIngredientCount"></span>
                        </h3>
                        <div class="bom-modal-ban" id="bomModalBanner" hidden></div>
                        <div class="bom-modal-rh">
                            <span></span>
                            <span>Bahan baku</span>
                            <span>Jumlah per batch</span>
                            <span>Keterangan teknis</span>
                            <span></span>
                        </div>
                        <div id="bomRows"></div>
                        <button type="button" class="bom-modal-add" id="bomAddRowBtn">+ Tambah bahan baku</button>
                        <div class="bom-modal-sum">
                            <div class="bom-modal-st" id="bomSummaryText"></div>
                            <div class="bom-modal-bar" id="bomSummaryBar"></div>
                        </div>
                    </section>

                    <section class="bom-modal-card">
                        <h3 class="bom-modal-ct">Catatan operasional / prosedur reaksi</h3>
                        <textarea name="notes" id="bomNotes" class="bom-modal-in bom-modal-textarea" placeholder="Suhu reaksi 95&deg;C, agitasi 120 RPM..."></textarea>
                    </section>
                </div>

                <div class="bom-modal-footer">
                    <button type="button" class="bom-modal-btn" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="bom-modal-btn is-primary" id="bomSubmitBtn">Simpan formula BOM</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script type="application/json" id="bomMaterialsData"><?= json_encode($bomMaterialOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('createBomForm');
    const modalEl = document.getElementById('createBomModal');
    const dataEl = document.getElementById('bomMaterialsData');
    if (!form || !dataEl) return;

    let materials = [];
    try {
        materials = JSON.parse(dataEl.textContent || '[]');
    } catch (err) {
        materials = [];
    }

    const materialMap = new Map(materials.map((m) => [String(m.id), m]));
    const colors = ['#2563eb', '#0ea5e9', '#7c6cf0', '#10b981', '#f59e0b', '#ec4899', '#14b8a6', '#ef4444'];
    const productSelect = document.getElementById('bomProductId');
    const productError = document.getElementById('bomProductError');
    const versionInput = document.getElementById('bomVersion');
    const batchInput = document.getElementById('bomBatchSize');
    const unitInput = document.getElementById('bomUnit');
    const rowsContainer = document.getElementById('bomRows');
    const addRowBtn = document.getElementById('bomAddRowBtn');
    const countLabel = document.getElementById('bomIngredientCount');
    const summaryText = document.getElementById('bomSummaryText');
    const summaryBar = document.getElementById('bomSummaryBar');
    const banner = document.getElementById('bomModalBanner');
    const defaultProductId = productSelect ? productSelect.value : '';

    const blankRow = () => ({ material_id: '', quantity_per_batch: '', notes: '' });
    let rows = [blankRow(), blankRow(), blankRow()];

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const formatNumber = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });

    const getRowUnit = (row) => {
        const mat = row.material_id ? materialMap.get(String(row.material_id)) : null;
        return (mat && mat.unit) || (unitInput && unitInput.value.trim()) || 'Kg';
    };

    const updateSummary = () => {
        const batchSize = parseFloat(batchInput ? batchInput.value : '0') || 0;
        const unit = (unitInput && unitInput.value.trim()) || 'Kg';
        const total = rows.reduce((acc, row) => acc + (parseFloat(row.quantity_per_batch) || 0), 0);
        const usedCount = rows.filter((row) => (parseFloat(row.quantity_per_batch) || 0) > 0).length;

        if (countLabel) {
            countLabel.textContent = usedCount > 0 ? `${usedCount} bahan` : '';
        }

        const diff = batchSize - total;
        let statusHtml = '<span>Belum ada jumlah</span>';
        if (total > 0) {
            if (Math.abs(diff) < 0.0001) {
                statusHtml = '<span class="is-ok">Pas dengan batch size</span>';
            } else if (diff > 0) {
                statusHtml = `<span>Sisa <b>${formatNumber(diff)} ${escapeHtml(unit)}</b></span>`;
            } else {
                statusHtml = `<span class="is-over">Melebihi batch size ${formatNumber(-diff)} ${escapeHtml(unit)}</span>`;
            }
        }

        if (summaryText) {
            summaryText.innerHTML = `<span>Total bahan <b>${formatNumber(total)} ${escapeHtml(unit)}</b> dari basis <b>${formatNumber(batchSize)} ${escapeHtml(unit)}</b></span>${statusHtml}`;
        }

        if (summaryBar) {
            const base = Math.max(total, batchSize) || 1;
            summaryBar.innerHTML = rows.map((row, idx) => {
                const qty = parseFloat(row.quantity_per_batch) || 0;
                if (qty <= 0) return '';
                const mat = row.material_id ? materialMap.get(String(row.material_id)) : null;
                const matLabel = mat ? `${mat.code} - ${mat.name}` : `Bahan ${idx + 1}`;
                const rowUnit = getRowUnit(row);
                const widthPct = Math.max(0.5, (qty / base) * 100);
                return `<i title="${escapeHtml(matLabel)}: ${formatNumber(qty)} ${escapeHtml(rowUnit)}" style="width:${widthPct}%;background:${colors[idx % colors.length]}"></i>`;
            }).join('');
        }
    };

    const buildMaterialOptionsHtml = (selectedId) => {
        let html = '<option value="">&mdash; Pilih bahan baku &mdash;</option>';
        for (const m of materials) {
            const selected = String(m.id) === String(selectedId) ? ' selected' : '';
            html += `<option value="${escapeHtml(m.id)}"${selected}>${escapeHtml(m.code)} &ndash; ${escapeHtml(m.name)} (${escapeHtml(m.unit)})</option>`;
        }
        return html;
    };

    const renderRows = () => {
        if (!rowsContainer) return;
        rowsContainer.innerHTML = rows.map((row, idx) => {
            const rowUnit = getRowUnit(row);
            const disableRemove = rows.length < 2 ? ' disabled' : '';
            return `
                <div class="bom-modal-rw" data-row-index="${idx}">
                    <span class="bom-modal-no" style="background:${colors[idx % colors.length]}">${idx + 1}</span>
                    <select name="items[${idx}][material_id]" class="bom-modal-in bom-row-material" aria-label="Bahan baku ${idx + 1}">
                        ${buildMaterialOptionsHtml(row.material_id)}
                    </select>
                    <div class="bom-modal-amt">
                        <input type="number" name="items[${idx}][quantity_per_batch]" class="bom-modal-in bom-row-qty" min="0" step="0.01" placeholder="0,00" aria-label="Jumlah bahan ${idx + 1}" value="${escapeHtml(row.quantity_per_batch)}">
                        <em class="bom-row-unit">${escapeHtml(rowUnit)}</em>
                    </div>
                    <input type="text" name="items[${idx}][notes]" class="bom-modal-in bom-row-notes" placeholder="Contoh: Reaktor R-01" aria-label="Keterangan ${idx + 1}" value="${escapeHtml(row.notes)}">
                    <button type="button" class="bom-modal-rm" aria-label="Hapus bahan ${idx + 1}"${disableRemove}>&times;</button>
                </div>
            `;
        }).join('');
        updateSummary();
    };

    const clearValidation = () => {
        if (productError) productError.textContent = '';
        if (productSelect) productSelect.classList.remove('is-bad');
        if (banner) {
            banner.hidden = true;
            banner.innerHTML = '';
        }
    };

    const resetModal = () => {
        rows = [blankRow(), blankRow(), blankRow()];
        if (productSelect) productSelect.value = defaultProductId;
        if (versionInput) versionInput.value = 'v1.0';
        if (batchInput) batchInput.value = '5000';
        if (unitInput) unitInput.value = 'Kg';
        const notesEl = document.getElementById('bomNotes');
        if (notesEl) notesEl.value = '';
        clearValidation();
        renderRows();
    };

    if (rowsContainer) {
        rowsContainer.addEventListener('input', (event) => {
            const rowEl = event.target.closest('.bom-modal-rw');
            if (!rowEl) return;
            const idx = Number(rowEl.dataset.rowIndex);
            if (event.target.classList.contains('bom-row-qty')) {
                rows[idx].quantity_per_batch = event.target.value;
                updateSummary();
            } else if (event.target.classList.contains('bom-row-notes')) {
                rows[idx].notes = event.target.value;
            }
        });

        rowsContainer.addEventListener('change', (event) => {
            const rowEl = event.target.closest('.bom-modal-rw');
            if (!rowEl) return;
            const idx = Number(rowEl.dataset.rowIndex);
            if (event.target.classList.contains('bom-row-material')) {
                rows[idx].material_id = event.target.value;
                const unitBadge = rowEl.querySelector('.bom-row-unit');
                if (unitBadge) unitBadge.textContent = getRowUnit(rows[idx]);
                updateSummary();
            }
        });

        rowsContainer.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('.bom-modal-rm');
            if (!removeBtn || rows.length < 2) return;
            const rowEl = removeBtn.closest('.bom-modal-rw');
            if (!rowEl) return;
            rows.splice(Number(rowEl.dataset.rowIndex), 1);
            renderRows();
        });
    }

    if (addRowBtn) {
        addRowBtn.addEventListener('click', () => {
            rows.push(blankRow());
            renderRows();
            const lastSelect = rowsContainer ? rowsContainer.querySelector('.bom-modal-rw:last-child .bom-row-material') : null;
            if (lastSelect) lastSelect.focus();
        });
    }

    if (batchInput) batchInput.addEventListener('input', updateSummary);
    if (unitInput) {
        unitInput.addEventListener('input', () => {
            if (rowsContainer) {
                rowsContainer.querySelectorAll('.bom-modal-rw').forEach((rowEl) => {
                    const idx = Number(rowEl.dataset.rowIndex);
                    const unitBadge = rowEl.querySelector('.bom-row-unit');
                    if (unitBadge && rows[idx]) unitBadge.textContent = getRowUnit(rows[idx]);
                });
            }
            updateSummary();
        });
    }

    if (productSelect) {
        productSelect.addEventListener('change', () => {
            if (productSelect.value) {
                productSelect.classList.remove('is-bad');
                if (productError) productError.textContent = '';
            }
        });
    }

    form.addEventListener('submit', (event) => {
        clearValidation();
        const errors = [];

        if (!productSelect || !productSelect.value) {
            if (productError) productError.textContent = 'Pilih produk jadi terlebih dahulu.';
            if (productSelect) productSelect.classList.add('is-bad');
            errors.push('Produk jadi target belum dipilih.');
        }

        if (!versionInput || !versionInput.value.trim()) {
            errors.push('Versi formula harus diisi.');
        }

        const batchVal = parseFloat(batchInput ? batchInput.value : '0') || 0;
        if (batchVal <= 0) {
            errors.push('Batch size harus lebih dari 0.');
        }

        const usedRows = rows
            .map((row, idx) => ({ ...row, idx }))
            .filter((row) => row.material_id !== '' || (parseFloat(row.quantity_per_batch) || 0) > 0);

        if (usedRows.length === 0) {
            errors.push('Tambahkan minimal satu bahan baku.');
        }

        usedRows.forEach((row) => {
            if (!row.material_id) {
                errors.push(`Bahan #${row.idx + 1}: pilih bahan baku.`);
            } else if (!((parseFloat(row.quantity_per_batch) || 0) > 0)) {
                errors.push(`Bahan #${row.idx + 1}: isi jumlah lebih dari 0.`);
            }
        });

        const selectedIds = usedRows.map((row) => row.material_id).filter(Boolean);
        if (new Set(selectedIds).size < selectedIds.length) {
            errors.push('Ada bahan baku yang dipilih lebih dari sekali.');
        }

        if (errors.length > 0) {
            event.preventDefault();
            if (banner) {
                banner.innerHTML = 'Periksa kembali:<ul>' + errors.map((msg) => `<li>${escapeHtml(msg)}</li>`).join('') + '</ul>';
                banner.hidden = false;
                banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    });

    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', resetModal);
    }

    renderRows();
});
</script>
<?php endif; ?>

@include('layouts.footer')
