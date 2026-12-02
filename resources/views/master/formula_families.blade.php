@php
$pageTitle = 'Keluarga Data Formula';
@endphp
@include('layouts.header')

<div class="material-detail-page formula-family-page">
    <header class="material-detail-heading">
        <div>
            <span class="material-detail-code">KATALOG REFERENSI</span>
            <h1>Data Formula</h1>
            <p>Pilih keluarga untuk membuka daftar BOM operasional yang isinya khusus untuk keluarga tersebut.</p>
        </div>
    </header>

    <div class="alert alert-info">
        Setiap keluarga membuka daftar BOM dengan tampilan yang sama, tetapi data dan produk dibatasi ke keluarga yang dipilih.
    </div>

    <div class="row g-3">
        <?php foreach ($families as $family): ?>
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card formula-family-card h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <div>
                                <span class="formula-family-eyebrow">KELUARGA PRODUK</span>
                                <h2 class="h4 fw-bold text-dark mb-2"><?= htmlspecialchars($family['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                            </div>
                            <span class="formula-family-icon"><i class="fas fa-flask" aria-hidden="true"></i></span>
                        </div>
                        <p class="text-secondary mb-3">
                            <?= (int) $family['group_count'] ?> seri/kelompok · <?= (int) $family['variant_count'] ?> varian
                        </p>
                        <small class="text-secondary mb-3"><?= htmlspecialchars($family['source_file'], ENT_QUOTES, 'UTF-8') ?></small>
                        <a class="btn btn-primary btn-sm mt-auto" href="/master/boms?family=<?= rawurlencode($family['id']) ?>">
                            Buka daftar BOM operasional
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($families === []): ?>
            <div class="col-12">
                <div class="alert alert-secondary mb-0">Belum ada data keluarga formula di katalog.</div>
            </div>
        <?php endif; ?>
    </div>

</div>

@include('layouts.footer')
