<?php
$pageTitle = 'Riwayat Penjualan';
$firstRow = $sales_total > 0 ? (($sales_page - 1) * $sales_per_page) + 1 : 0;
$lastRow = min($sales_page * $sales_per_page, $sales_total);
$pageStart = max(1, $sales_page - 2);
$pageEnd = min($sales_last_page, $sales_page + 2);
?>
@include('layouts.header')

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3 p-md-4">
        <div class="mb-3">
            <h5 class="fw-bold mb-1 text-dark"><i class="fas fa-receipt text-primary me-2"></i>Riwayat Penjualan</h5>
            <p class="text-muted small mb-0">Data aktual dari BigQuery. Periode Penjualan mengikuti DATA_DATE (tanggal awal periode), bukan tanggal transaksi harian.</p>
        </div>

        <form method="GET" action="/sales-history" class="row g-2 align-items-end border-top pt-3">
            <div class="col-12 col-md-4">
                <label for="salesSearch" class="form-label small fw-semibold mb-1">Nomor material atau nama produk</label>
                <input
                    type="search"
                    id="salesSearch"
                    name="search"
                    class="form-control form-control-sm"
                    value="<?= htmlspecialchars($sales_search, ENT_QUOTES, 'UTF-8') ?>"
                    maxlength="100"
                    placeholder="Cari nomor material atau nama produk"
                >
            </div>
            <div class="col-6 col-md-3">
                <label for="salesStartDate" class="form-label small fw-semibold mb-1">Periode mulai</label>
                <input
                    type="date"
                    id="salesStartDate"
                    name="start_date"
                    class="form-control form-control-sm"
                    min="2025-09-01"
                    max="2026-09-30"
                    value="<?= htmlspecialchars($sales_start_date, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >
            </div>
            <div class="col-6 col-md-3">
                <label for="salesEndDate" class="form-label small fw-semibold mb-1">Periode sampai</label>
                <input
                    type="date"
                    id="salesEndDate"
                    name="end_date"
                    class="form-control form-control-sm"
                    min="2025-09-01"
                    max="2026-09-30"
                    value="<?= htmlspecialchars($sales_end_date, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="fas fa-magnifying-glass me-1"></i> Cari
                </button>
                <a href="/sales-history" class="btn btn-outline-secondary btn-sm" title="Reset filter" aria-label="Reset filter">
                    <i class="fas fa-rotate-left"></i>
                </a>
            </div>
        </form>
    </div>

    <div class="px-3 pb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-muted">
            Menampilkan <?= number_format($firstRow, 0, ',', '.') ?>–<?= number_format($lastRow, 0, ',', '.') ?>
            dari <?= number_format($sales_total, 0, ',', '.') ?> baris
        </span>
        <span class="small text-muted">Data diperbarui langsung dari sumber BigQuery saat halaman dimuat.</span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th class="text-center text-nowrap">Nomor</th>
                    <th class="text-nowrap">Nomor Material</th>
                    <th>Nama Produk</th>
                    <th class="text-nowrap">Periode Penjualan</th>
                    <th class="text-nowrap">Kode Pelanggan</th>
                    <th>Nama Pelanggan</th>
                    <th class="text-end text-nowrap">Kuantitas</th>
                    <th class="text-nowrap">Satuan Transaksi</th>
                    <th class="text-end text-nowrap">Kuantitas KG</th>
                    <th class="text-end text-nowrap">Pendapatan Bersih</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales_rows)): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">Tidak ada data penjualan yang sesuai dengan filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales_rows as $rowIndex => $row): ?>
                        <?php
                        $periodTimestamp = strtotime((string) ($row['DATA_DATE'] ?? ''));
                        $periodLabel = $periodTimestamp === false
                            ? (string) ($row['DATA_DATE'] ?? '')
                            : date('m/Y', $periodTimestamp);
                        ?>
                        <tr>
                            <td class="text-center text-muted"><?= $firstRow + $rowIndex ?></td>
                            <td class="font-monospace text-nowrap"><?= htmlspecialchars((string) ($row['PRODUCT_NUMBER'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($row['PRODUCT_NAME'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-nowrap"><?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="font-monospace text-nowrap"><?= htmlspecialchars((string) ($row['CUSTOMER'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($row['CUSTOMER_NAME'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($row['QTY_DELIVERED'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-nowrap"><?= htmlspecialchars((string) ($row['UN_INVOICE_QTY'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($row['QTY_DELIVERED_KG'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-end font-monospace text-nowrap"><?= htmlspecialchars((string) ($row['NET_REVENUE'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($sales_last_page > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <small class="text-muted">Halaman <?= (int) $sales_page ?> dari <?= (int) $sales_last_page ?></small>
            <nav aria-label="Pagination riwayat penjualan">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $pageUrl = static function (int $pageNumber) use ($sales_search, $sales_start_date, $sales_end_date): string {
                        return '/sales-history?' . http_build_query([
                            'search' => $sales_search,
                            'start_date' => $sales_start_date,
                            'end_date' => $sales_end_date,
                            'page' => $pageNumber,
                        ]);
                    };
                    ?>
                    <li class="page-item <?= $sales_page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= htmlspecialchars($pageUrl(max(1, $sales_page - 1)), ENT_QUOTES, 'UTF-8') ?>" aria-label="Halaman sebelumnya">Sebelumnya</a>
                    </li>
                    <?php for ($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++): ?>
                        <li class="page-item <?= $pageNumber === $sales_page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($pageUrl($pageNumber), ENT_QUOTES, 'UTF-8') ?>" aria-current="<?= $pageNumber === $sales_page ? 'page' : 'false' ?>"><?= $pageNumber ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $sales_page >= $sales_last_page ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= htmlspecialchars($pageUrl(min($sales_last_page, $sales_page + 1)), ENT_QUOTES, 'UTF-8') ?>" aria-label="Halaman berikutnya">Berikutnya</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

@include('layouts.footer')
