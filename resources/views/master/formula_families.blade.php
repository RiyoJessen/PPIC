@php
$pageTitle = 'Data Formula';
$categoryCount = count($families);
$seriesCount = array_sum(array_column($families, 'group_count'));
$totalVariantCount = array_sum(array_column($families, 'variant_count'));
@endphp
@include('layouts.header')

<div class="material-detail-page formula-family-page">
    <header class="material-detail-heading">
        <div>
            <h1>Persediaan Data Formula</h1>
            <p>Mengelola komposisi bahan baku yang digunakan dalam pembuatan setiap produk Finish Good sebagai acuan perhitungan kebutuhan material dan perencanaan produksi.</p>
        </div>
    </header>

    <section class="formula-category-summary" aria-label="Ringkasan kategori formula">
        <div>
            <span>Kategori produk</span>
            <strong><?= $categoryCount ?></strong>
        </div>
        <div>
            <span>Seri/kelompok</span>
            <strong><?= $seriesCount ?></strong>
        </div>
        <div>
            <span>Total varian</span>
            <strong><?= $totalVariantCount ?></strong>
        </div>
    </section>

    <div class="alert alert-info formula-category-info">
        <i class="fas fa-circle-info me-2" aria-hidden="true"></i>
        Setiap kategori membuka daftar BOM dengan tampilan yang sama, tetapi data dan produk dibatasi ke kategori yang dipilih.
    </div>

    <div class="row g-3 formula-category-grid">
        <?php foreach ($families as $family): ?>
            <?php $variantShare = $totalVariantCount > 0 ? (int) round(((int) $family['variant_count'] / $totalVariantCount) * 100) : 0; ?>
            <div class="col-12 col-md-6">
                <div class="card formula-family-card formula-category-card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="formula-category-heading">
                            <span class="formula-family-icon"><i class="fas fa-flask" aria-hidden="true"></i></span>
                            <div>
                                <span class="formula-family-eyebrow">KATEGORI PRODUK</span>
                                <h2><?= htmlspecialchars($family['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <span class="formula-category-share"><?= $variantShare ?>% dari seluruh varian</span>
                        </div>

                        <div class="formula-category-metrics">
                            <div>
                                <span>Seri/kelompok</span>
                                <strong><?= (int) $family['group_count'] ?></strong>
                            </div>
                            <div>
                                <span>Varian</span>
                                <strong><?= (int) $family['variant_count'] ?></strong>
                            </div>
                        </div>

                        <small class="formula-category-source">
                            <i class="far fa-file-excel me-1" aria-hidden="true"></i>
                            <?= htmlspecialchars($family['source_file'], ENT_QUOTES, 'UTF-8') ?>
                        </small>
                        <a class="btn btn-primary btn-sm formula-category-open mt-auto" href="/master/boms?family=<?= rawurlencode($family['id']) ?>">
                            Buka daftar BOM operasional <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($families === []): ?>
            <div class="col-12">
                <div class="alert alert-secondary mb-0">Belum ada data kategori formula.</div>
            </div>
        <?php endif; ?>
    </div>

</div>

@include('layouts.footer')
