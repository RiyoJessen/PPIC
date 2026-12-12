@php
$pageTitle = 'Data Formula';
$categoryCount = count($families);
$seriesCount = array_sum(array_column($families, 'group_count'));
$totalVariantCount = array_sum(array_column($families, 'variant_count'));
$maxVariantCount = $families !== [] ? max(array_map(static fn ($f) => (int) ($f['variant_count'] ?? 0), $families)) : 0;

$familyThemes = [
    ['class' => 'is-blue', 'dot' => '#2563eb'],
    ['class' => 'is-indigo', 'dot' => '#4f46e5'],
    ['class' => 'is-emerald', 'dot' => '#16a34a'],
    ['class' => 'is-amber', 'dot' => '#d97706'],
];

$familySummaries = [];
foreach ($families as $idx => $family) {
    $groupCount = (int) ($family['group_count'] ?? 0);
    $variantCount = (int) ($family['variant_count'] ?? 0);
    $exactShare = $totalVariantCount > 0 ? ($variantCount / $totalVariantCount) * 100 : 0.0;
    $displayShare = $totalVariantCount > 0 ? (int) round($exactShare) : 0;
    $avgPerSeries = $groupCount > 0 ? number_format($variantCount / $groupCount, 1, ',', '.') : '0,0';
    $theme = $familyThemes[$idx % count($familyThemes)];

    $familySummaries[] = [
        'id' => (string) ($family['id'] ?? ''),
        'name' => (string) ($family['name'] ?? ''),
        'source_file' => (string) ($family['source_file'] ?? ''),
        'group_count' => $groupCount,
        'variant_count' => $variantCount,
        'exact_share' => round($exactShare, 2),
        'display_share' => $displayShare,
        'avg_per_series' => $avgPerSeries,
        'is_largest' => $categoryCount > 1 && $maxVariantCount > 0 && $variantCount === $maxVariantCount,
        'theme_class' => $theme['class'],
        'dot_color' => $theme['dot'],
    ];
}

$distAriaLabel = implode(', ', array_map(
    static fn ($item) => $item['name'] . ' ' . $item['display_share'] . ' persen',
    $familySummaries
));
@endphp
@include('layouts.header')

<div class="ff-page">
    <section class="ff-hero">
        <h1>Persediaan Data Formula</h1>
        <p>Komposisi bahan baku tiap produk Finish Good.</p>
    </section>

    <section class="ff-kpis" aria-label="Ringkasan kategori formula">
        <div class="ff-kpi is-k1">
            <div class="ff-kic" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5M3 17l9 5 9-5"/></svg>
            </div>
            <div>
                <small>Kategori</small>
                <b data-ff-to="<?= $categoryCount ?>"><?= number_format($categoryCount, 0, ',', '.') ?></b>
            </div>
        </div>
        <div class="ff-kpi is-k2">
            <div class="ff-kic" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            </div>
            <div>
                <small>Seri</small>
                <b data-ff-to="<?= $seriesCount ?>"><?= number_format($seriesCount, 0, ',', '.') ?></b>
            </div>
        </div>
        <div class="ff-kpi is-k3">
            <div class="ff-kic" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3v12M6 15a3 3 0 100 6 3 3 0 000-6zM18 9a3 3 0 100-6 3 3 0 000 6zM18 9c0 6-12 3-12 6"/></svg>
            </div>
            <div>
                <small>Varian</small>
                <b data-ff-to="<?= $totalVariantCount ?>"><?= number_format($totalVariantCount, 0, ',', '.') ?></b>
            </div>
        </div>
    </section>

    <?php if ($familySummaries !== [] && $totalVariantCount > 0): ?>
        <section class="ff-dist" aria-label="Sebaran varian per kategori">
            <div class="ff-dh">
                <b>Sebaran varian</b>
            </div>
            <div class="ff-sb" role="img" aria-label="<?= htmlspecialchars($distAriaLabel, ENT_QUOTES, 'UTF-8') ?>">
                <?php foreach ($familySummaries as $item): ?>
                    <i class="ff-sb-seg <?= $item['theme_class'] ?>" data-ff-w="<?= $item['exact_share'] ?>"></i>
                <?php endforeach; ?>
            </div>
            <div class="ff-lg">
                <?php foreach ($familySummaries as $item): ?>
                    <span>
                        <i style="background:<?= $item['dot_color'] ?>"></i><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                        <b><?= number_format($item['variant_count'], 0, ',', '.') ?> &middot; <?= $item['display_share'] ?>%</b>
                    </span>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($familySummaries !== []): ?>
        <section class="ff-cards" aria-label="Daftar kategori formula">
            <?php foreach ($familySummaries as $item): ?>
                <article class="ff-cat <?= $item['theme_class'] ?>">
                    <div class="ff-ch">
                        <div class="ff-cic" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6M10 3v6L4.5 19a1.5 1.5 0 001.3 2h12.4a1.5 1.5 0 001.3-2L14 9V3M7.5 15h9"/></svg>
                        </div>
                        <h2>
                            <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?><?php if ($item['is_largest']): ?><span class="ff-tag">Terbanyak</span><?php endif; ?>
                        </h2>
                        <div class="ff-pc"><?= $item['display_share'] ?>%</div>
                    </div>

                    <div class="ff-st">
                        <div class="ff-sx">
                            <small>Seri</small>
                            <b><?= number_format($item['group_count'], 0, ',', '.') ?></b>
                        </div>
                        <div class="ff-sx">
                            <small>Varian</small>
                            <b><?= number_format($item['variant_count'], 0, ',', '.') ?></b>
                        </div>
                    </div>

                    <div class="ff-avg">
                        <span class="ff-src">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5zM14 3v5h5"/></svg>
                            <?= htmlspecialchars($item['source_file'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <span><b><?= $item['avg_per_series'] ?></b> varian/seri</span>
                    </div>

                    <a class="ff-go" href="/master/boms?family=<?= rawurlencode($item['id']) ?>">
                        Buka BOM
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </article>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <div class="alert alert-secondary mb-0">Belum ada data kategori formula.</div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const counters = document.querySelectorAll('[data-ff-to]');

    if (!prefersReduced) {
        counters.forEach((el) => {
            const to = Number(el.dataset.ffTo) || 0;
            let start = null;
            el.textContent = '0';
            const step = (ts) => {
                if (start === null) start = ts;
                const progress = Math.min(1, (ts - start) / 700);
                const val = Math.round(to * (1 - Math.pow(1 - progress, 3)));
                el.textContent = val.toLocaleString('id-ID');
                if (progress < 1) {
                    requestAnimationFrame(step);
                }
            };
            requestAnimationFrame(step);
        });
    }

    const segments = document.querySelectorAll('.ff-sb-seg[data-ff-w]');
    const applyWidths = () => {
        segments.forEach((seg) => {
            const width = Number(seg.dataset.ffW) || 0;
            seg.style.width = `${width}%`;
        });
    };

    if (prefersReduced) {
        applyWidths();
    } else {
        setTimeout(applyWidths, 120);
    }
});
</script>

@include('layouts.footer')
