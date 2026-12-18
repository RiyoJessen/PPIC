<?php

declare(strict_types=1);
use App\Config\AppConfig;
use App\Database\Database;
use App\Database\Migration;
use App\Database\Seeder;
use App\Http\Controllers\AiForecastingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\SalesForecastController;
use App\Http\Controllers\SalesHistoryController;
use App\Http\Controllers\SettingsController;
use App\Services\AccessControl;
use App\Services\BladeEngine;
use App\Services\EmailNotificationService;
use App\Services\FinishGoodAvailabilityService;
use App\Services\FormulaCatalogService;
use App\Services\FormulaFamilyCatalogService;
use App\Services\NotificationService;
use App\Services\SalesForecastService;
use App\Services\SalesForecastBulkEditImportService;
use App\Services\SalesForecastWorkbookImportService;

// Definisikan helper view custom sebelum Composer dimuat
if (! function_exists('view')) {
    function view(string $view, array $data = []): string
    {
        return BladeEngine::render($view, $data);
    }
}

// Muat Composer autoload
require_once dirname(__DIR__).'/vendor/autoload.php';

session_start();

// Autoload classes
// Autoload classes
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__).DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR;

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir.str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass).'.php';

    if (file_exists($file)) {
        require $file;
    }
});

// Laravel global view() helper function
if (! function_exists('view')) {
    function view(string $view, array $data = []): string
    {
        return BladeEngine::render($view, $data);
    }
}

// Load configuration & environment
AppConfig::loadEnv(dirname(__DIR__).DIRECTORY_SEPARATOR.'.env');

// Auto-migrate & pastikan referensi struktural dasar tersedia
try {
    Migration::run();
    Seeder::ensureBaseSystemReferences();
    FormulaCatalogService::ensureSeeded();
    FormulaCatalogService::ensureAssignedBoms();
} catch (Throwable $e) {
    exit('Inisialisasi Database Error: '.$e->getMessage());
}

// Role switching simulation
if (isset($_GET['switch_role'])) {
    $role = match ($_GET['switch_role']) {
        'RD', 'R&D' => 'RD',
        'SALES_MARKETING' => AccessControl::ROLE_SALES_MARKETING,
        default => 'PPIC'
    };

    $_SESSION['user_division'] = $role;
    $_SESSION['is_super_admin'] = ($role === 'PPIC');
    $_SESSION['user_role'] = match ($role) {
        'RD' => 'R&D (Evaluasi Formula BOM)',
        AccessControl::ROLE_SALES_MARKETING => AccessControl::getDivisionLabel($role),
        default => 'PPIC (Super Admin)'
    };
    $_SESSION['user_name'] = match ($role) {
        'RD' => 'R&D Specialist',
        AccessControl::ROLE_SALES_MARKETING => 'Sales & Marketing Officer',
        default => 'PPIC Officer'
    };
    $_SESSION['user_id'] = match ($role) {
        'RD' => 7,
        AccessControl::ROLE_SALES_MARKETING => 8,
        default => 2 // PPIC
    };

    if ($_SESSION['is_super_admin']) {
        $_SESSION['flash_success'] = 'Anda login sebagai PPIC';
    } else {
        $divName = AccessControl::getDivisionLabel($role);
        $_SESSION['flash_success'] = "🔒 Berhasil beralih role ke: {$divName}.";
    }

    $cleanUri = AccessControl::getDefaultRouteForCurrentRole();
    header("Location: {$cleanUri}");
    exit;
}

if (! isset($_SESSION['user_division'])) {
    $_SESSION['user_division'] = 'PPIC';
    $_SESSION['is_super_admin'] = true;
    $_SESSION['user_id'] = 2;
    $_SESSION['user_name'] = 'PPIC Officer';
    $_SESSION['user_role'] = 'PPIC (Super Admin)';
}
if (! in_array($_SESSION['user_division'], ['PPIC', 'RD', AccessControl::ROLE_SALES_MARKETING], true)) {
    $_SESSION['user_division'] = 'PPIC';
    $_SESSION['is_super_admin'] = true;
    $_SESSION['user_id'] = 2;
    $_SESSION['user_name'] = 'PPIC Officer';
    $_SESSION['user_role'] = 'PPIC (Super Admin)';
}

// Otomatis cek dan kirim notifikasi email jika persediaan bahan baku akan habis dalam 15-30 hari (cooldown 24 jam)
try {
    EmailNotificationService::autoCheckAndSendIfDue();
} catch (Throwable $e) {
    error_log('Auto notification check failed: '.$e->getMessage());
}

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ACCESS CONTROL ENFORCEMENT
if (! AccessControl::checkAccess($uri)) {
    if (str_starts_with($uri, '/master/products/production-history/')) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Hanya PPIC yang berwenang mencatat realisasi produksi.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $targetDiv = AccessControl::getDivisionForUri($uri);
    $targetName = AccessControl::getDivisionLabel($targetDiv);
    $myRoleName = $_SESSION['user_role'] ?? 'Pengguna';
    $_SESSION['flash_error'] = "⛔ Akses Ditolak! Halaman ini merupakan wewenang {$targetName}. Anda saat ini dalam peran {$myRoleName} (hanya berhak melihat, menginput & menghapus data di divisinya sendiri). Hanya PPIC (Super Admin) yang berhak mengakses semua divisi.";
    $fallback = AccessControl::getDefaultRouteForCurrentRole();
    header("Location: {$fallback}");
    exit;
}

try {
    // ROUTING
    if (preg_match('#^/master/products/production-history/(\d+)/(\d+)/realize$#', $uri, $realizeMatch) && $method === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        $body = json_decode(file_get_contents('php://input') ?: '', true);
        if (! is_array($body)) {
            http_response_code(400);
            echo json_encode(['error' => 'Permintaan tidak valid.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (empty($_SESSION['production_realization_csrf']) || ! hash_equals($_SESSION['production_realization_csrf'], $csrfToken)) {
            http_response_code(419);
            echo json_encode(['error' => 'Sesi formulir berakhir. Muat ulang halaman lalu coba kembali.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $result = MasterController::realizeProduction(
                (int) $realizeMatch[1],
                (int) $realizeMatch[2],
                $body['tanggal_realisasi'] ?? null,
                (int) ($_SESSION['user_id'] ?? 0)
            );
        } catch (Throwable $e) {
            error_log('Gagal mencatat realisasi produksi: '.$e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Realisasi produksi gagal disimpan. Silakan coba kembali.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        http_response_code($result['status']);
        echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($uri === '/' || $uri === '/dashboard') {
        $data = DashboardController::index();
        echo view('dashboard.index', $data);
        exit;
    }

    if ($uri === '/sales-history' && $method === 'GET') {
        $historyQuery = ['section' => 'history'];
        $legacyFilters = [
            'search' => 'bq_search',
            'start_date' => 'bq_start_date',
            'end_date' => 'bq_end_date',
            'page' => 'bq_page',
        ];
        foreach ($legacyFilters as $legacyKey => $historyKey) {
            if (isset($_GET[$legacyKey]) && is_scalar($_GET[$legacyKey])) {
                $historyQuery[$historyKey] = (string) $_GET[$legacyKey];
            }
        }
        header('Location: /forecast-sales?'.http_build_query($historyQuery));
        exit;
    }

    // DATA SALES, QUOTATION/SO & FORECAST SALES 12 BULAN
    if ($uri === '/forecast-sales') {
        $year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
        $rawSection = $_GET['section'] ?? 'needs';
        $section = in_array($rawSection, ['needs', 'availability', 'history'], true) ? $rawSection : 'needs';
        $historyDiagnosticId = $section === 'history' ? bin2hex(random_bytes(8)) : null;
        $pid = isset($_GET['product_id']) ? (int) $_GET['product_id'] : null;
        $sourceFilter = isset($_GET['source']) && is_string($_GET['source']) ? $_GET['source'] : null;
        $periodStart = isset($_GET['period_start']) && is_string($_GET['period_start']) ? $_GET['period_start'] : null;
        $periodEnd = isset($_GET['period_end']) && is_string($_GET['period_end']) ? $_GET['period_end'] : null;
        $search = isset($_GET['search']) && is_string($_GET['search']) ? $_GET['search'] : null;
        $page = isset($_GET['page']) && is_scalar($_GET['page']) ? (int) $_GET['page'] : null;
        if ($section === 'history' && ($_GET['ajax'] ?? '') === 'history-reset') {
            unset($_SESSION['bq_history_filter']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
            exit;
        }
        if ($section === 'history' && ($_GET['ajax'] ?? '') === 'history-data') {
            $includeStats = ($_GET['include_stats'] ?? '') === '1';
            $bqStartParam = isset($_GET['bq_start_month']) && is_string($_GET['bq_start_month']) && trim($_GET['bq_start_month']) !== ''
                ? $_GET['bq_start_month']
                : (isset($_GET['bq_start_date']) && is_string($_GET['bq_start_date']) ? $_GET['bq_start_date'] : null);
            $bqEndParam = isset($_GET['bq_end_month']) && is_string($_GET['bq_end_month']) && trim($_GET['bq_end_month']) !== ''
                ? $_GET['bq_end_month']
                : (isset($_GET['bq_end_date']) && is_string($_GET['bq_end_date']) ? $_GET['bq_end_date'] : null);
            $historyData = SalesHistoryController::index(
                isset($_GET['bq_search']) && is_string($_GET['bq_search']) ? $_GET['bq_search'] : null,
                $bqStartParam,
                $bqEndParam,
                isset($_GET['bq_page']) && is_scalar($_GET['bq_page']) ? (int) $_GET['bq_page'] : null,
                null,
                bin2hex(random_bytes(8)),
                isset($_GET['bq_sort']) && is_string($_GET['bq_sort']) ? $_GET['bq_sort'] : null,
                isset($_GET['bq_per_page']) && is_scalar($_GET['bq_per_page']) ? (int) $_GET['bq_per_page'] : null,
                true,
                $includeStats
            );
            if (! empty($historyData['bq_history_period_selected']) && ($historyData['bq_history_error'] ?? null) === null) {
                $_SESSION['bq_history_filter'] = [
                    'start_month' => (string) ($historyData['bq_history_start_month'] ?? ''),
                    'end_month' => (string) ($historyData['bq_history_end_month'] ?? ''),
                    'search' => (string) ($historyData['bq_history_search'] ?? ''),
                    'sort' => (string) ($historyData['bq_history_sort'] ?? 'default'),
                    'per_page' => (int) ($historyData['bq_history_per_page'] ?? 50),
                    'page' => (int) ($historyData['bq_history_page'] ?? 1),
                ];
            }
            $payload = [
                'rows' => $historyData['bq_history_rows'],
                'total' => $historyData['bq_history_total'],
                'page' => $historyData['bq_history_page'],
                'per_page' => $historyData['bq_history_per_page'],
                'last_page' => $historyData['bq_history_last_page'],
                'error' => $historyData['bq_history_error'],
                'period_selected' => ! empty($historyData['bq_history_period_selected']),
                'start_month' => $historyData['bq_history_start_month'] ?? '',
                'end_month' => $historyData['bq_history_end_month'] ?? '',
                'stats_included' => $includeStats,
            ];
            if ($includeStats) {
                $payload['summary'] = $historyData['history_summary'] ?? null;
                $payload['period_label'] = $historyData['bq_history_period_label'] ?? '';
                $payload['month_labels'] = $historyData['bq_history_month_labels'] ?? [];
                $payload['month_totals'] = $historyData['bq_history_month_totals'] ?? [];
                $payload['statistics_available'] = ! empty($historyData['bq_history_statistics_available']);
                $payload['has_data'] = ! empty($historyData['bq_history_has_data']);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        if ($section === 'availability') {
            $fgStartMonth = isset($_GET['fg_start_month']) && $_GET['fg_start_month'] !== ''
                ? (int) $_GET['fg_start_month']
                : null;
            $fgHorizon = isset($_GET['fg_horizon']) ? (int) $_GET['fg_horizon'] : 3;
            $fgSource = isset($_GET['fg_source']) && is_string($_GET['fg_source']) ? $_GET['fg_source'] : 'forecast';
            $fgStatus = isset($_GET['fg_status']) && is_string($_GET['fg_status']) ? $_GET['fg_status'] : 'all';

            $yearRows = Database::select('SELECT DISTINCT forecast_year FROM sales_forecasts ORDER BY forecast_year ASC');
            $availableYears = array_map(static fn (array $r): int => (int) $r['forecast_year'], $yearRows);
            $currentYr = (int) date('Y');
            foreach ([$currentYr - 1, $currentYr, $currentYr + 1, $year] as $candidateYr) {
                if (! in_array($candidateYr, $availableYears, true)) {
                    $availableYears[] = $candidateYr;
                }
            }
            sort($availableYears);

            $data = [
                'year' => $year,
                'available_years' => $availableYears,
                'fg_availability' => FinishGoodAvailabilityService::analyze(
                    $year,
                    $fgStartMonth,
                    $fgHorizon,
                    $fgSource,
                    $fgStatus
                ),
            ];
            echo view('sales.forecast', $data);
            exit;
        }
        if ($section === 'history') {
            if (($_GET['bq_reset'] ?? '') === '1') {
                unset($_SESSION['bq_history_filter']);
            }
            $savedFilter = is_array($_SESSION['bq_history_filter'] ?? null) ? $_SESSION['bq_history_filter'] : [];

            $bqStartParam = isset($_GET['bq_start_month']) && is_string($_GET['bq_start_month']) && trim($_GET['bq_start_month']) !== ''
                ? $_GET['bq_start_month']
                : (isset($_GET['bq_start_date']) && is_string($_GET['bq_start_date']) && trim($_GET['bq_start_date']) !== ''
                    ? $_GET['bq_start_date']
                    : (isset($savedFilter['start_month']) && $savedFilter['start_month'] !== '' ? (string) $savedFilter['start_month'] : null));
            $bqEndParam = isset($_GET['bq_end_month']) && is_string($_GET['bq_end_month']) && trim($_GET['bq_end_month']) !== ''
                ? $_GET['bq_end_month']
                : (isset($_GET['bq_end_date']) && is_string($_GET['bq_end_date']) && trim($_GET['bq_end_date']) !== ''
                    ? $_GET['bq_end_date']
                    : (isset($savedFilter['end_month']) && $savedFilter['end_month'] !== '' ? (string) $savedFilter['end_month'] : null));

            $bqSearchParam = isset($_GET['bq_search']) && is_string($_GET['bq_search'])
                ? $_GET['bq_search']
                : (isset($savedFilter['search']) ? (string) $savedFilter['search'] : null);
            $bqPageParam = isset($_GET['bq_page']) && is_scalar($_GET['bq_page'])
                ? (int) $_GET['bq_page']
                : (isset($savedFilter['page']) ? (int) $savedFilter['page'] : null);
            $bqSortParam = isset($_GET['bq_sort']) && is_string($_GET['bq_sort'])
                ? $_GET['bq_sort']
                : (isset($savedFilter['sort']) ? (string) $savedFilter['sort'] : null);
            $bqPerPageParam = isset($_GET['bq_per_page']) && is_scalar($_GET['bq_per_page'])
                ? (int) $_GET['bq_per_page']
                : (isset($savedFilter['per_page']) ? (int) $savedFilter['per_page'] : null);

            $historyData = SalesHistoryController::index(
                $bqSearchParam,
                $bqStartParam,
                $bqEndParam,
                $bqPageParam,
                null,
                $historyDiagnosticId,
                $bqSortParam,
                $bqPerPageParam
            );
            if (! empty($historyData['bq_history_period_selected']) && ($historyData['bq_history_error'] ?? null) === null) {
                $_SESSION['bq_history_filter'] = [
                    'start_month' => (string) ($historyData['bq_history_start_month'] ?? ''),
                    'end_month' => (string) ($historyData['bq_history_end_month'] ?? ''),
                    'search' => (string) ($historyData['bq_history_search'] ?? ''),
                    'sort' => (string) ($historyData['bq_history_sort'] ?? 'default'),
                    'per_page' => (int) ($historyData['bq_history_per_page'] ?? 50),
                    'page' => (int) ($historyData['bq_history_page'] ?? 1),
                ];
            }
            $data = array_merge(['year' => $year], $historyData);
            echo view('sales.forecast', $data);
            exit;
        }
        $data = SalesForecastController::index(
            $year,
            $pid,
            $sourceFilter,
            $periodStart,
            $periodEnd,
            $search,
            $page
        );
        echo view('sales.forecast', $data);
        exit;
    }

    if ($uri === '/forecast-sales/sync-bigquery' && $method === 'POST') {
        $yr = (int) ($_POST['year'] ?? date('Y'));
        $syncStartMonth = isset($_POST['bq_start_month']) && is_string($_POST['bq_start_month']) ? trim($_POST['bq_start_month']) : '';
        $syncEndMonth = isset($_POST['bq_end_month']) && is_string($_POST['bq_end_month']) ? trim($_POST['bq_end_month']) : '';
        try {
            $syncResult = SalesHistoryController::sync(
                null,
                (int) ($_SESSION['user_id'] ?? 0),
                $syncStartMonth !== '' ? $syncStartMonth : null,
                $syncEndMonth !== '' ? $syncEndMonth : null
            );
            $_SESSION['bq_last_synced_at'] = $syncResult['synced_at'];
            $redirectQuery = [
                'section' => 'history',
                'year' => $yr,
            ];
            if ($syncStartMonth !== '' && $syncEndMonth !== '') {
                $txFormatted = number_format((int) $syncResult['transaction_count'], 0, ',', '.');
                $_SESSION['flash_success'] = "Sinkronisasi BigQuery berhasil untuk periode yang dipilih ({$txFormatted} transaksi terbaru dimuat).";
                $redirectQuery['bq_start_month'] = $syncStartMonth;
                $redirectQuery['bq_end_month'] = $syncEndMonth;
            } else {
                $endFormatted = ! empty($syncResult['end_date']) ? date('d M Y', strtotime($syncResult['end_date'])) : 'terbaru';
                $_SESSION['flash_success'] = "Cache BigQuery berhasil disegarkan (data terbaru tersedia s/d {$endFormatted}). Silakan pilih periode bulan untuk melihat data.";
            }
            header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        } catch (Throwable $e) {
            error_log('Sinkronisasi BigQuery gagal: '.$e->getMessage());
            $_SESSION['flash_error'] = 'Sinkronisasi BigQuery gagal: '.$e->getMessage();
            $redirectQuery = ['section' => 'history', 'year' => $yr];
            if ($syncStartMonth !== '') {
                $redirectQuery['bq_start_month'] = $syncStartMonth;
            }
            if ($syncEndMonth !== '') {
                $redirectQuery['bq_end_month'] = $syncEndMonth;
            }
            header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        }
        exit;
    }

    if ($uri === '/forecast-sales/detail') {
        $source = isset($_GET['source']) && is_string($_GET['source']) ? $_GET['source'] : '';
        $id = isset($_GET['id']) && is_scalar($_GET['id']) ? (int) $_GET['id'] : 0;
        $period = isset($_GET['period']) && is_string($_GET['period']) ? $_GET['period'] : '';
        $returnTo = isset($_GET['return_to']) && is_string($_GET['return_to']) ? $_GET['return_to'] : null;
        $data = SalesForecastController::detail($source, $id, $period, null, $returnTo);
        echo view('sales.detail', $data);
        exit;
    }

    if ($uri === '/forecast-sales/update-detail' && $method === 'POST') {
        $id = SalesForecastController::updateForecastDetail($_POST, (int) $_SESSION['user_id']);
        $period = (string) ($_POST['period'] ?? '');
        $_SESSION['flash_success'] = 'Data forecast berhasil ditambahkan atau diperbarui.';
        $detailUrl = '/forecast-sales/detail?source=forecast&id='.$id.'&period='.urlencode($period);
        $returnTo = $_POST['return_to'] ?? null;
        if (is_string($returnTo) && $returnTo !== '') {
            $detailUrl .= '&return_to='.rawurlencode($returnTo);
        }
        header('Location: '.$detailUrl);
        exit;
    }

    if ($uri === '/forecast-sales/update-bulk' && $method === 'POST') {
        $changedCells = SalesForecastController::updateForecastBulk($_POST, (int) $_SESSION['user_id']);
        $year = (int) ($_POST['forecast_year'] ?? date('Y'));
        $_SESSION['flash_success'] = "Edit Forecast berhasil disimpan ({$changedCells} bulan diperbarui).";
        $redirectQuery = ['section' => 'needs', 'year' => $year];
        if (($_POST['redirect_chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/preview-bulk-upload' && $method === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $upload = $_FILES['forecast_bulk_file'] ?? null;
            if (! is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Pilih file CSV atau Excel .xlsx yang valid.');
            }
            if ((int) ($upload['size'] ?? 0) > 10 * 1024 * 1024) {
                throw new InvalidArgumentException('Ukuran file maksimal 10 MB.');
            }
            $forecastYear = (int) ($_POST['forecast_year'] ?? 0);
            if ($forecastYear < 2000 || $forecastYear > 2100) throw new InvalidArgumentException('Tahun forecast harus antara 2000 dan 2100.');
            $extension = strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION));
            $parsedRows = SalesForecastBulkEditImportService::parse((string) $upload['tmp_name'], $extension);
            $currentForecasts = [];
            foreach (Database::select('SELECT * FROM sales_forecasts WHERE forecast_year = :year ORDER BY id ASC', ['year' => $forecastYear]) as $forecast) {
                $currentForecasts[(int) $forecast['product_id']] ??= $forecast;
            }
            $productsByCode = [];
            foreach (Database::select('SELECT id, code, name FROM products') as $product) {
                $productsByCode[trim((string) $product['code'])] = $product;
            }
            $changes = [];
            $unknownCodes = [];
            foreach ($parsedRows as $row) {
                $code = trim((string) $row['code']);
                if (! isset($productsByCode[$code])) {
                    $unknownCodes[] = $code;
                    continue;
                }
                foreach ($row['months'] as $month => $value) {
                    $changes[] = [
                        'product_id' => (int) $productsByCode[$code]['id'],
                        'code' => $code,
                        'name' => (string) $productsByCode[$code]['name'],
                        'month' => (string) $month,
                        'value' => (float) $value,
                        'current' => (float) ($currentForecasts[(int) $productsByCode[$code]['id']][$month] ?? 0),
                    ];
                }
            }
            if ($unknownCodes !== []) {
                throw new InvalidArgumentException('Kode produk tidak ditemukan di master: '.implode(', ', array_slice($unknownCodes, 0, 20)).(count($unknownCodes) > 20 ? ', dan lainnya.' : '.'));
            }
            if ($changes === []) throw new InvalidArgumentException('Tidak ditemukan perubahan forecast yang dapat diterapkan.');
            echo json_encode(['changes' => $changes, 'products' => count($parsedRows), 'cells' => count($changes)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $exception) {
            error_log('Gagal membaca file edit Forecast massal: '.$exception->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'File Forecast gagal diproses. Periksa format file dan coba lagi.'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }

    if ($uri === '/forecast-sales/store-sales' && $method === 'POST') {
        SalesForecastController::storeSalesHistory($_POST, (int) $_SESSION['user_id']);
        $submittedMonth = trim((string) ($_POST['sale_month'] ?? ''));
        $hasValidSubmittedMonth = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $submittedMonth) === 1;
        $yr = $hasValidSubmittedMonth
            ? (int) substr($submittedMonth, 0, 4)
            : (int) ($_POST['redirect_year'] ?? date('Y'));
        $redirectQuery = [
            'year' => $yr,
            'section' => 'needs',
            'chart_tab' => 'sales',
            'source' => 'sales',
        ];
        $redirectPeriod = trim((string) ($_POST['redirect_period'] ?? ''));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $redirectPeriod) === 1) {
            $targetPeriod = $hasValidSubmittedMonth ? $submittedMonth : $redirectPeriod;
            $redirectQuery['period_start'] = $targetPeriod;
            $redirectQuery['period_end'] = $targetPeriod;
        }
        $_SESSION['flash_success'] = 'Data penjualan / Quotation / SO berhasil dicatat!';
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/status') {
        $id = (int) ($_GET['id'] ?? 0);
        $status = (string) ($_GET['status'] ?? 'confirmed_so');
        $yr = (int) ($_GET['year'] ?? date('Y'));
        $section = in_array($_GET['section'] ?? '', ['needs', 'history'], true) ? $_GET['section'] : 'needs';
        SalesForecastController::updateSalesStatus($id, $status, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Status dokumen sales berhasil diperbarui!';
        $redirectQuery = ['year' => $yr, 'section' => $section];
        if (($_GET['chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        if (in_array($_GET['source'] ?? '', ['sales', 'forecast'], true)) {
            $redirectQuery['source'] = (string) $_GET['source'];
        }
        $redirectPeriod = trim((string) ($_GET['period'] ?? ''));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $redirectPeriod) === 1) {
            $redirectQuery['period_start'] = $redirectPeriod;
            $redirectQuery['period_end'] = $redirectPeriod;
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/delete-sales') {
        $id = (int) ($_GET['id'] ?? 0);
        $yr = (int) ($_GET['year'] ?? date('Y'));
        $section = in_array($_GET['section'] ?? '', ['needs', 'history'], true) ? $_GET['section'] : 'needs';
        SalesForecastController::deleteSalesHistory($id, (int) $_SESSION['user_id']);
        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'type' => 'sales', 'id' => $id]);
            exit;
        }
        $_SESSION['flash_success'] = 'Data penjualan berhasil dihapus.';
        $redirectQuery = ['year' => $yr, 'section' => $section];
        if (($_GET['chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        if (in_array($_GET['source'] ?? '', ['sales', 'forecast'], true)) {
            $redirectQuery['source'] = (string) $_GET['source'];
        }
        $redirectPeriod = trim((string) ($_GET['period'] ?? ''));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $redirectPeriod) === 1) {
            $redirectQuery['period_start'] = $redirectPeriod;
            $redirectQuery['period_end'] = $redirectPeriod;
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/delete-period' && $method === 'POST') {
        $yr = (int) ($_POST['delete_year'] ?? $_POST['year'] ?? date('Y'));
        try {
            $deleted = SalesForecastController::deleteSalesForecastByPeriod($_POST, (int) $_SESSION['user_id']);
            $summaryParts = [];
            if ($deleted['target'] === 'both' || $deleted['target'] === 'forecast') {
                $summaryParts[] = "{$deleted['forecasts']} data forecast";
            }
            if ($deleted['target'] === 'both' || $deleted['target'] === 'sales') {
                $summaryParts[] = "{$deleted['sales']} data kebutuhan sales";
            }
            $_SESSION['flash_success'] = 'Berhasil menghapus '.implode(' dan ', $summaryParts)." untuk {$deleted['period_label']}.";
        } catch (Throwable $e) {
            error_log('Gagal menghapus data forecast/sales per periode: '.$e->getMessage());
            $_SESSION['flash_error'] = $e->getMessage();
        }
        $redirectQuery = ['year' => $yr, 'section' => 'needs'];
        if (($_POST['redirect_chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/delete-all' && $method === 'POST') {
        $yr = (int) ($_POST['year'] ?? date('Y'));
        $deleted = SalesForecastController::deleteAllSalesForecastData((int) $_SESSION['user_id']);
        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'deleted' => $deleted]);
            exit;
        }
        $_SESSION['flash_success'] = "Berhasil menghapus {$deleted['sales']} data kebutuhan/penjualan dan {$deleted['forecasts']} data forecast.";
        $redirectQuery = ['year' => $yr, 'section' => 'needs'];
        if (($_POST['redirect_chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/import-xlsx' && $method === 'POST') {
        $yr = (int) ($_POST['forecast_year'] ?? 0);
        $upload = $_FILES['forecast_file'] ?? null;
        try {
            if (! is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Pilih file Excel forecast yang valid untuk diunggah.');
            }
            if (strtolower(pathinfo((string) ($upload['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new InvalidArgumentException('Format file tidak didukung. Unggah file Excel .xlsx.');
            }
            if ((int) ($upload['size'] ?? 0) > 10 * 1024 * 1024) {
                throw new InvalidArgumentException('Ukuran file maksimal 10 MB.');
            }

            $result = SalesForecastWorkbookImportService::import(
                (string) $upload['tmp_name'],
                $yr,
                (int) $_SESSION['user_id'],
                (string) ($_SESSION['user_name'] ?? '')
            );
            $newProducts = (int) ($result['created_products'] ?? 0);
            $_SESSION['flash_success'] = "Berhasil mengimpor forecast {$yr} untuk {$result['products']} produk pada bulan "
                .implode(', ', $result['months']).'. '
                .($newProducts > 0 ? "{$newProducts} produk baru juga dibuat dari data Excel." : '');
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Gagal mengimpor workbook forecast: '.$e->getMessage());
            $_SESSION['flash_error'] = 'Impor forecast gagal karena terjadi kesalahan. Pastikan workbook Excel sesuai format dan coba lagi.';
        }
        $redirectQuery = ['year' => $yr, 'section' => 'needs'];
        if (($_POST['redirect_chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/override/save' && $method === 'POST') {
        $role = AccessControl::getCurrentRole();
        $returnTo = trim((string) ($_POST['return_to'] ?? ''));
        $redirectUrl = ($returnTo !== '' && str_starts_with($returnTo, '/') && ! str_starts_with($returnTo, '//'))
            ? $returnTo
            : '/forecast-sales';
        if (! in_array($role, [AccessControl::ROLE_PPIC, AccessControl::ROLE_SALES_MARKETING], true)) {
            $_SESSION['flash_error'] = 'Hanya peran Sales & Marketing atau PPIC yang berwenang mengubah status override produk.';
            header('Location: '.$redirectUrl);
            exit;
        }
        try {
            $modeAction = trim((string) ($_POST['override_action'] ?? 'save'));
            $kodeProduk = trim((string) ($_POST['kode_produk'] ?? ''));
            $actor = trim((string) ($_SESSION['user_name'] ?? AccessControl::getDivisionLabel($role)));
            if ($modeAction === 'deactivate') {
                ForecastSeriesService::deactivateOverride(
                    $kodeProduk,
                    $actor,
                    trim((string) ($_POST['alasan'] ?? 'Dikembalikan ke klasifikasi otomatis'))
                );
                $_SESSION['flash_success'] = 'Override manual dinonaktifkan. Produk kembali mengikuti klasifikasi otomatis.';
            } else {
                ForecastSeriesService::createOverrideAuditEntry([
                    'kode_produk' => $kodeProduk,
                    'status_manual' => $_POST['status_manual'] ?? '',
                    'baseline_kg' => $_POST['baseline_kg'] ?? null,
                    'kode_produk_pengganti' => $_POST['kode_produk_pengganti'] ?? null,
                    'alasan' => $_POST['alasan'] ?? '',
                    'berlaku_mulai' => $_POST['berlaku_mulai'] ?? '',
                    'berlaku_sampai' => $_POST['berlaku_sampai'] ?? null,
                    'diubah_oleh' => $actor,
                ]);
                $_SESSION['flash_success'] = 'Override status produk berhasil disimpan (riwayat perubahan tercatat).';
            }
        } catch (Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
        header('Location: '.$redirectUrl);
        exit;
    }

    if ($uri === '/forecast-sales/generate' && $method === 'POST') {
        @set_time_limit(120);
        $yr = (int) ($_POST['forecast_year'] ?? date('Y'));
        try {
            $gen = SalesForecastController::generateForecast($_POST, (int) $_SESSION['user_id']);
            $horizon = (int) ($gen['horizon_months'] ?? 12);
            $targetRange = (string) ($gen['target_range_label'] ?? (string) $yr);
            $_SESSION['flash_success'] = "Berhasil menghitung Forecast Sales {$horizon} bulan ({$targetRange}).";
        } catch (Throwable $e) {
            error_log('Gagal generate forecast otomatis: '.$e->getMessage());
            $_SESSION['flash_error'] = $e->getMessage();
        }
        $redirectQuery = ['year' => $yr, 'section' => 'needs'];
        if (($_POST['redirect_chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/store-forecast' && $method === 'POST') {
        $yr = (int) ($_POST['forecast_year'] ?? date('Y'));
        SalesForecastController::storeForecastManual($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = "Forecast Sales 12 Bulan ({$yr}) berhasil disimpan!";
        $redirectQuery = ['year' => $yr, 'section' => 'needs'];
        if (($_POST['redirect_chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    if ($uri === '/forecast-sales/delete-forecast') {
        $id = (int) ($_GET['id'] ?? 0);
        $yr = (int) ($_GET['year'] ?? date('Y'));
        SalesForecastController::deleteForecast($id, (int) $_SESSION['user_id']);
        $isAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'type' => 'forecast', 'id' => $id]);
            exit;
        }
        $_SESSION['flash_success'] = 'Data Forecast Sales berhasil dihapus.';
        $redirectQuery = ['year' => $yr, 'section' => 'needs'];
        if (($_GET['chart_tab'] ?? '') === 'sales') {
            $redirectQuery['chart_tab'] = 'sales';
        }
        if (in_array($_GET['source'] ?? '', ['sales', 'forecast'], true)) {
            $redirectQuery['source'] = (string) $_GET['source'];
        }
        $redirectPeriod = trim((string) ($_GET['period'] ?? ''));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $redirectPeriod) === 1) {
            $redirectQuery['period_start'] = $redirectPeriod;
            $redirectQuery['period_end'] = $redirectPeriod;
        }
        header('Location: /forecast-sales?'.http_build_query($redirectQuery));
        exit;
    }

    // EMAIL & DIVISION NOTIFICATIONS
    if ($uri === '/notifications/mark-read-ajax') {
        $activeDiv = AccessControl::getCurrentRole();
        NotificationService::markAllAsRead($activeDiv);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'unread' => 0, 'division' => $activeDiv]);
        exit;
    }

    if ($uri === '/notifications/mark-read') {
        $activeDiv = AccessControl::getCurrentRole();
        NotificationService::markAllAsRead($activeDiv);
        $_SESSION['flash_success'] = "Semua notifikasi untuk Divisi {$activeDiv} telah ditandai sebagai sudah dibaca.";
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';
        header("Location: {$referer}");
        exit;
    }

    if ($uri === '/notifications/send-stock-alert') {
        $result = EmailNotificationService::sendCriticalStockAlert();
        if ($result['success']) {
            $_SESSION['flash_success'] = $result['message'];
        } else {
            $_SESSION['flash_error'] = 'Gagal mengirim email: '.($result['error'] ?? 'Terjadi kesalahan sistem.');
        }
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';
        header("Location: {$referer}");
        exit;
    }

    if ($uri === '/notifications/test-email' && $method === 'POST') {
        $recipient = trim($_POST['test_email'] ?? '');
        $result = EmailNotificationService::sendCriticalStockAlert($recipient ?: null);
        if ($result['success']) {
            $_SESSION['flash_success'] = $result['message'];
        } else {
            $_SESSION['flash_error'] = 'Gagal kirim email uji coba: '.($result['error'] ?? 'Periksa kredensial SMTP Anda.');
        }
        header('Location: /settings');
        exit;
    }

    // AI FORECASTING
    if ($uri === '/ai/forecast') {
        $selectedMid = isset($_GET['material_id']) ? (int) $_GET['material_id'] : null;
        $lookback = isset($_GET['lookback']) ? (int) $_GET['lookback'] : 90;
        $data = AiForecastingController::index($selectedMid, $lookback);
        echo view('ai.forecast', $data);
        exit;
    }

    if ($uri === '/ai/price-history/store' && $method === 'POST') {
        AiForecastingController::storeMarketPrice($_POST, (int) $_SESSION['user_id']);
        $matId = (int) ($_POST['material_id'] ?? 1);
        $_SESSION['flash_success'] = 'Data harga pasar bahan baku berhasil dicatat! Ramalan harga bulan depan telah diperbarui secara otomatis.';
        header("Location: /ai/forecast?material_id={$matId}#price-forecast-section");
        exit;
    }

    if ($uri === '/api/ai/price-forecast') {
        header('Content-Type: application/json');
        $matId = (int) ($_GET['material_id'] ?? 0);
        try {
            $forecast = AiForecastingController::forecastPrice($matId);
            echo json_encode(['success' => true, 'price_forecast' => $forecast]);
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    if ($uri === '/api/ai/analyze') {
        header('Content-Type: application/json');
        $matId = (int) ($_GET['material_id'] ?? 0);
        try {
            $analysis = AiForecastingController::analyze($matId);
            echo json_encode(['success' => true, 'analysis' => $analysis]);
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // MASTER DATA
    if ($uri === '/master/overview') {
        $data = MasterController::materialOverview();
        echo view('master.overview', $data);
        exit;
    }

    if ($uri === '/master/storage/raw-materials') {
        $data = MasterController::materials();
        $data['storageType'] = 'raw';
        echo view('master.storage', $data);
        exit;
    }

    if ($uri === '/master/storage/finish-goods') {
        $data = MasterController::products();
        $data['storageType'] = 'finish';
        echo view('master.storage', $data);
        exit;
    }

    if ($uri === '/master/storage/formulas') {
        $data = MasterController::boms();
        $data['storageType'] = 'formula';
        echo view('master.storage', $data);
        exit;
    }

    if ($uri === '/master/storage/forecast') {
        $data = MasterController::materialOverview();
        $data['storageType'] = 'forecast';
        echo view('master.storage', $data);
        exit;
    }

    if ($uri === '/master/storage/sales') {
        $data = MasterController::materialOverview();
        $data['storageType'] = 'sales';
        echo view('master.storage', $data);
        exit;
    }

    if ($uri === '/master/materials') {
        $data = MasterController::materials();
        echo view('master.materials', $data);
        exit;
    }

    if ($uri === '/master/materials/detail') {
        $data = MasterController::materialDetail(
            (int) ($_GET['id'] ?? 0),
            trim((string) ($_GET['material'] ?? ''))
        );
        echo view('master.material_detail', $data);
        exit;
    }

    if ($uri === '/master/materials/store' && $method === 'POST') {
        MasterController::storeMaterial($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Master bahan baku baru berhasil ditambahkan.';
        header('Location: /master/materials');
        exit;
    }

    if ($uri === '/master/materials/update-stock' && $method === 'POST') {
        MasterController::updateMaterialStock($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Saldo stok bahan baku berhasil diperbarui!';
        header('Location: /master/materials');
        exit;
    }

    if ($uri === '/master/materials/delete') {
        $id = (int) ($_GET['id'] ?? 0);
        MasterController::deleteMaterial($id, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Master bahan baku berhasil dihapus.';
        header('Location: /master/materials');
        exit;
    }

    if ($uri === '/master/products') {
        $data = MasterController::products();
        echo view('master.products', $data);
        exit;
    }

    if ($uri === '/master/products/detail') {
        $data = MasterController::productDetail(
            (int) ($_GET['id'] ?? 0),
            null,
            trim((string) ($_GET['material'] ?? ''))
        );
        $data['requested_target_output'] = isset($_GET['target_output']) && is_numeric($_GET['target_output']) && (float) $_GET['target_output'] > 0
            ? (float) $_GET['target_output']
            : null;
        $data['requested_period'] = trim((string) ($_GET['period'] ?? ''));
        $rawReturnTo = trim((string) ($_GET['return_to'] ?? ''));
        $data['return_to'] = ($rawReturnTo !== '' && str_starts_with($rawReturnTo, '/') && ! str_starts_with($rawReturnTo, '//'))
            ? $rawReturnTo
            : '/master/products';
        echo view('master.product_detail', $data);
        exit;
    }

    if ($uri === '/master/products/detail/activate-bom' && $method === 'POST') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $bomId = (int) ($_POST['bom_id'] ?? 0);
        $materialCode = trim((string) ($_POST['material_code'] ?? ''));
        $redirectParams = [];
        if ($materialCode !== '') {
            $redirectParams['material'] = $materialCode;
        } elseif ($productId > 0) {
            $redirectParams['id'] = $productId;
        }
        if (isset($_POST['target_output']) && is_numeric($_POST['target_output']) && (float) $_POST['target_output'] > 0) {
            $redirectParams['target_output'] = (string) $_POST['target_output'];
        }
        $periodParam = trim((string) ($_POST['period'] ?? ''));
        if ($periodParam !== '') {
            $redirectParams['period'] = $periodParam;
        }
        $returnToParam = trim((string) ($_POST['return_to'] ?? ''));
        if ($returnToParam !== '' && str_starts_with($returnToParam, '/') && ! str_starts_with($returnToParam, '//')) {
            $redirectParams['return_to'] = $returnToParam;
        }
        $redirectUrl = '/master/products/detail'.($redirectParams !== [] ? '?'.http_build_query($redirectParams) : '').'#bomHistorySection';

        try {
            $activated = MasterController::activateProductBom($productId, $bomId, (int) ($_SESSION['user_id'] ?? 1));
            $_SESSION['flash_success'] = "Formula BOM {$activated['version']} berhasil diaktifkan untuk produksi {$activated['product_name']}.";
        } catch (Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
        header('Location: '.$redirectUrl);
        exit;
    }

    if ($uri === '/master/products/detail/category' && $method === 'POST') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $materialCode = trim((string) ($_POST['material_code'] ?? ''));
        $productName = trim((string) ($_POST['product_name'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? ''));
        $redirectParams = [];
        if ($materialCode !== '') {
            $redirectParams['material'] = $materialCode;
        } elseif ($productId > 0) {
            $redirectParams['id'] = $productId;
        }
        if (isset($_POST['target_output']) && is_numeric($_POST['target_output']) && (float) $_POST['target_output'] > 0) {
            $redirectParams['target_output'] = (string) $_POST['target_output'];
        }
        $periodParam = trim((string) ($_POST['period'] ?? ''));
        if ($periodParam !== '') {
            $redirectParams['period'] = $periodParam;
        }
        $returnToParam = trim((string) ($_POST['return_to'] ?? ''));
        if ($returnToParam !== '' && str_starts_with($returnToParam, '/') && ! str_starts_with($returnToParam, '//')) {
            $redirectParams['return_to'] = $returnToParam;
        }
        $redirectUrl = '/master/products/detail'.($redirectParams !== [] ? '?'.http_build_query($redirectParams) : '');

        try {
            $updated = MasterController::updateProductCategory(
                $productId,
                $materialCode,
                $productName,
                $category,
                (int) ($_SESSION['user_id'] ?? 1)
            );
            $_SESSION['flash_success'] = "Kategori produk berhasil diperbarui menjadi {$updated['category']}.";
        } catch (Throwable $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }
        header('Location: '.$redirectUrl);
        exit;
    }

    if ($uri === '/master/products/store' && $method === 'POST') {
        try {
            $productId = MasterController::storeProduct($_POST, (int) $_SESSION['user_id']);
            $_SESSION['flash_success'] = 'Master produk jadi baru berhasil ditambahkan.';
            header('Location: /master/products/detail?id='.$productId);
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            header('Location: /master/products');
        } catch (Throwable $e) {
            error_log('Gagal menambahkan produk jadi: '.$e->getMessage());
            $_SESSION['flash_error'] = 'Produk jadi gagal ditambahkan. Periksa kembali kode dan data produk.';
            header('Location: /master/products');
        }
        exit;
    }

    if ($uri === '/master/products/delete') {
        $id = (int) ($_GET['id'] ?? 0);
        MasterController::deleteProduct($id, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Master produk jadi berhasil dihapus.';
        header('Location: /master/products');
        exit;
    }

    if ($uri === '/master/formulas/detail') {
        $data = MasterController::formulaCatalogDetail(
            (int) ($_GET['id'] ?? 0),
            (int) ($_GET['product_id'] ?? 0)
        );
        echo view('master.formula_detail', $data);
        exit;
    }

    if ($uri === '/master/formulas') {
        echo view('master.formula_families', MasterController::formulaFamilies());
        exit;
    }

    if ($uri === '/master/formulas/catalog-variant') {
        $variantId = (string) ($_GET['id'] ?? '');
        try {
            $data = MasterController::formulaFamilyVariant($variantId, ($_GET['from'] ?? '') === 'boms');
        } catch (InvalidArgumentException $e) {
            http_response_code(404);
            echo "<h1>404 Varian Formula Tidak Ditemukan</h1><p><a href='/master/formulas'>Kembali ke Data Formula</a></p>";
            exit;
        }
        echo view('master.formula_catalog_variant', $data);
        exit;
    }

    if ($uri === '/master/formulas/variant-detail') {
        $data = MasterController::formulaVariantDetail(
            (int) ($_GET['bom_id'] ?? 0),
            (int) ($_GET['formula_id'] ?? 0)
        );
        $returnFamily = (string) ($_GET['family'] ?? '');
        $data['return_family'] = FormulaFamilyCatalogService::getFamily($returnFamily) ? $returnFamily : '';
        echo view('master.formula_variant_detail', $data);
        exit;
    }

    if ($uri === '/master/formulas/variant-detail') {
        $data = MasterController::formulaVariantDetail(
            (int) ($_GET['bom_id'] ?? 0),
            (int) ($_GET['formula_id'] ?? 0)
        );
        echo view('master.formula_variant_detail', $data);
        exit;
    }

    if ($uri === '/master/formulas/link-to-finished-good' && $method === 'POST') {
        $formulaId = (int) ($_POST['formula_id'] ?? 0);
        $productId = (int) ($_POST['product_id'] ?? 0);
        $errorLocation = $formulaId > 0
            ? '/master/formulas/detail?id='.$formulaId.($productId > 0 ? '&product_id='.$productId : '')
            : '/master/boms';
        try {
            $productId = MasterController::linkFormulaToProduct(
                $_POST,
                (int) $_SESSION['user_id']
            );
            $_SESSION['flash_success'] = 'Formula katalog berhasil dihubungkan ke Produk Jadi.';
            header('Location: /master/products/detail?id='.$productId);
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            header('Location: '.$errorLocation);
        } catch (Throwable $e) {
            error_log('Gagal menghubungkan formula katalog ke Produk Jadi: '.$e->getMessage());
            $_SESSION['flash_error'] = 'Formula gagal dihubungkan. Periksa pemetaan material dan satuannya.';
            header('Location: '.$errorLocation);
        }
        exit;
    }

    if ($uri === '/master/boms') {
        try {
            $data = MasterController::boms(
                (int) ($_GET['product_id'] ?? 0),
                (string) ($_GET['family'] ?? '')
            );
        } catch (InvalidArgumentException $e) {
            http_response_code(404);
            echo "<h1>404 Kategori Formula Tidak Ditemukan</h1><p><a href='/master/formulas'>Kembali ke daftar kategori</a></p>";
            exit;
        }
        echo view('master.boms', $data);
        exit;
    }

    if ($uri === '/master/boms/ai-advisor') {
        $data = MasterController::aiFormulationAdvisor((int) ($_GET['product_id'] ?? 0));
        echo view('master.bom_advisor', $data);
        exit;
    }

    if ($uri === '/master/boms/apply-ai-formulation' && $method === 'POST') {
        MasterController::applyAiFormulation($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Formula BOM tersimpan berhasil diaktifkan kembali setelah validasi R&D.';
        header('Location: /master/boms');
        exit;
    }

    if ($uri === '/master/boms/store' && $method === 'POST') {
        $returnFamily = trim((string) ($_POST['return_family'] ?? ''));
        $returnLocation = '/master/boms';
        if ($returnFamily !== '' && FormulaFamilyCatalogService::getFamily($returnFamily)) {
            $returnLocation .= '?family='.rawurlencode($returnFamily);
        }
        try {
            MasterController::storeBom($_POST, (int) $_SESSION['user_id']);
            $_SESSION['flash_success'] = 'Formula BOM baru berhasil disimpan.';
            header('Location: '.$returnLocation);
        } catch (InvalidArgumentException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
            header('Location: '.$returnLocation);
        } catch (Throwable $e) {
            error_log('Gagal menyimpan formula BOM: '.$e->getMessage());
            $_SESSION['flash_error'] = 'Formula gagal disimpan. Periksa kembali data bahan dan jumlah per batch.';
            header('Location: '.$returnLocation);
        }
        exit;
    }

    if ($uri === '/master/boms/delete') {
        $id = (int) ($_GET['id'] ?? 0);
        $returnFamily = trim((string) ($_GET['family'] ?? ''));
        $returnLocation = '/master/boms';
        if ($returnFamily !== '' && FormulaFamilyCatalogService::getFamily($returnFamily)) {
            $returnLocation .= '?family='.rawurlencode($returnFamily);
        }
        MasterController::deleteBom($id, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Formula BOM berhasil dihapus.';
        header('Location: '.$returnLocation);
        exit;
    }

    if ($uri === '/master/suppliers') {
        $data = MasterController::suppliers();
        echo view('master.suppliers', $data);
        exit;
    }

    if ($uri === '/master/suppliers/store' && $method === 'POST') {
        MasterController::storeSupplier($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Supplier rekanan baru berhasil ditambahkan.';
        header('Location: /master/suppliers');
        exit;
    }

    if ($uri === '/master/suppliers/delete') {
        $id = (int) ($_GET['id'] ?? 0);
        MasterController::deleteSupplier($id, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Supplier rekanan berhasil dihapus.';
        header('Location: /master/suppliers');
        exit;
    }

    // SETTINGS & DATA MANAGEMENT
    if ($uri === '/settings') {
        $data = SettingsController::index();
        echo view('settings.index', $data);
        exit;
    }

    if ($uri === '/settings/save' && $method === 'POST') {
        SettingsController::saveSettings($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Pengaturan Google Gemini berhasil disimpan.';
        header('Location: /settings');
        exit;
    }

    if ($uri === '/settings/save-mail' && $method === 'POST') {
        SettingsController::saveMailSettings($_POST, (int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Pengaturan SMTP Email & Notifikasi Stok berhasil disimpan.';
        header('Location: /settings');
        exit;
    }

    if ($uri === '/settings/wipe-data' && $method === 'POST') {
        SettingsController::wipeAllData((int) $_SESSION['user_id']);
        $_SESSION['flash_success'] = 'Seluruh data transaksi dan master telah dikosongkan. Sistem siap menerima data aktual.';
        header('Location: /settings');
        exit;
    }

    if (($uri === '/master/materials/import-csv' || $uri === '/settings/import-csv') && $method === 'POST') {
        if (! empty($_FILES['csv_file']['tmp_name'])) {
            try {
                $uploadPath = (string) $_FILES['csv_file']['tmp_name'];
                $extension = strtolower(pathinfo((string) ($_FILES['csv_file']['name'] ?? ''), PATHINFO_EXTENSION));
                if ($extension === 'xlsx') {
                    $count = SettingsController::importMaterialsXlsx($uploadPath, (int) $_SESSION['user_id']);
                } elseif ($extension === 'csv') {
                    $content = file_get_contents($uploadPath);
                    if ($content === false) {
                        throw new RuntimeException('File CSV gagal dibaca.');
                    }
                    $count = SettingsController::importMaterialsCsv($content, (int) $_SESSION['user_id']);
                } else {
                    throw new InvalidArgumentException('Format file tidak didukung. Pilih file Excel .xlsx atau CSV.');
                }
                $_SESSION['flash_success'] = "Berhasil mengimpor {$count} data bahan baku.";
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Impor data bahan baku gagal: '.$e->getMessage();
            }
        } else {
            $_SESSION['flash_error'] = 'File Excel/CSV tidak ditemukan atau gagal diunggah.';
        }
        header('Location: /master/materials');
        exit;
    }

    if ($uri === '/settings/import-rm-workbooks' && $method === 'POST') {
        $leadTimePath = $_FILES['lead_time_file']['tmp_name'] ?? '';
        $usagePath = $_FILES['usage_file']['tmp_name'] ?? '';
        if ($leadTimePath === '') {
            $_SESSION['flash_error'] = 'File lead time dan minimum stok wajib dipilih.';
        } else {
            try {
                $result = SettingsController::importRawMaterialWorkbooks(
                    $leadTimePath,
                    $usagePath !== '' ? $usagePath : null,
                    (int) $_SESSION['user_id']
                );
                $_SESSION['flash_success'] = "Berhasil menyesuaikan {$result['materials']} master bahan baku, {$result['vendor_rows']} data vendor per material, {$result['suppliers']} supplier, dan {$result['usage_rows']} transaksi pemakaian dari workbook.";
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Impor workbook gagal: '.$e->getMessage();
            }
        }
        header('Location: /settings');
        exit;
    }

    if ($uri === '/master/materials/download-template' || $uri === '/settings/download-template') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="template_bahan_baku_dkj.csv"');
        echo "code,name,unit,min_stock,lead_time_days,unit_cost\n";
        echo "BB-101,Bauksit Halus Teknis,Kg,25000,5,4500\n";
        echo "BB-102,Asam Klorida 32% Bulk,Kg,20000,3,1800\n";
        echo "BB-103,Kostik Cair 48%,Kg,16000,4,6300\n";
        exit;
    }

    // 404
    http_response_code(404);
    echo "<h1>404 Halaman Tidak Ditemukan</h1><p><a href='/'>Kembali ke Dashboard</a></p>";

} catch (Throwable $e) {
    http_response_code(500);
    echo '<h1>Terjadi Kesalahan Sistem</h1>';
    echo '<p>'.htmlspecialchars($e->getMessage()).'</p>';
    echo '<pre>'.htmlspecialchars($e->getTraceAsString()).'</pre>';
}
