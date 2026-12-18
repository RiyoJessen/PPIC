<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Database\Database;
use App\Services\BigQueryService;
use App\Services\ForecastSeriesService;
use App\Services\GeminiService;
use App\Services\SalesForecastService;

class SalesForecastController extends Controller
{

    public static function updateForecastDetail(array $post, int $userId): int
    {
        $id = (int) ($post['id'] ?? 0);
        $oldPeriod = (string) ($post['old_period'] ?? '');
        $productId = (int) ($post['product_id'] ?? 0);
        $period = (string) ($post['period'] ?? '');
        $quantity = filter_var($post['forecast_quantity'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($id < 1 || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $oldPeriod)
            || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) || $productId < 1
            || $quantity === false || $quantity < 0 || $quantity > 999999999) {
            throw new \InvalidArgumentException('Data forecast tidak valid.');
        }
        $updatedByName = $_SESSION['user_name'] ?? null;
        if (! is_string($updatedByName) || trim($updatedByName) === '' || mb_strlen(trim($updatedByName), 'UTF-8') > 120) {
            throw new \RuntimeException('Identitas pengguna tidak tersedia untuk mencatat perubahan Forecast.');
        }

        $year = (int) substr($oldPeriod, 0, 4);
        $newYear = (int) substr($period, 0, 4);
        $newMonth = 'm'.(int) substr($period, 5, 2);
        $record = Database::selectOne('SELECT * FROM sales_forecasts WHERE id = :id AND forecast_year = :year', ['id' => $id, 'year' => $year]);
        if (! Database::selectOne('SELECT id FROM products WHERE id = :id', ['id' => $productId])) {
            throw new \RuntimeException('Produk yang dipilih tidak ditemukan.');
        }

        $target = $record
            && $productId === (int) $record['product_id']
            && $newYear === (int) $record['forecast_year']
            ? $record
            : Database::selectOne(
                'SELECT * FROM sales_forecasts WHERE product_id = :product AND forecast_year = :year ORDER BY id ASC LIMIT 1',
                ['product' => $productId, 'year' => $newYear]
            );
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $column = 'm'.$month;
            $months[$column] = (float) ($target[$column] ?? 0);
        }
        $months[$newMonth] = (float) $quantity;
        $updatedAt = date('Y-m-d H:i:s');
        $payload = array_merge($months, [
            'product_id' => $productId,
            'forecast_year' => $newYear,
            'method' => 'manual',
            'total_12m_qty' => round(array_sum($months), 2),
            'notes' => 'Diperbarui melalui sistem',
            'updated_by_name' => trim($updatedByName),
            'updated_at' => $updatedAt,
        ]);

        if ($target) {
            Database::update('sales_forecasts', $payload, 'id = :id', ['id' => $target['id']]);

            return (int) $target['id'];
        }

        return Database::insert('sales_forecasts', array_merge($payload, [
            'uploader_name' => $record['uploader_name'] ?? null,
            'created_by' => $record['created_by'] ?? $userId,
            'created_at' => $updatedAt,
        ]));
    }

    public static function detail(
        string $source,
        int $id,
        string $period,
        ?BigQueryService $bigQueryService = null,
        ?string $returnTo = null
    ): array
    {
        if ($id < 1 || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new \RuntimeException('Data detail tidak valid.');
        }

        $backUrl = self::resolveDetailBackUrl($returnTo, $source, $period);

        if ($source === 'forecast') {
            $monthColumn = 'm'.(int) substr($period, 5, 2);
            $record = Database::selectOne(
                "SELECT sf.method, sf.forecast_status, sf.confidence, sf.warning, sf.notes, sf.uploader_name, sf.updated_by_name, sf.updated_at, sf.{$monthColumn} AS forecast_quantity,
                        p.id AS product_id, p.code AS product_code, p.name AS product_name, p.unit AS product_unit
                 FROM sales_forecasts sf
                 JOIN products p ON p.id = sf.product_id
                 WHERE sf.id = :id AND sf.forecast_year = :year",
                ['id' => $id, 'year' => (int) substr($period, 0, 4)]
            );
            if (! $record) {
                throw new \RuntimeException('Data forecast tidak ditemukan.');
            }
            $updatedAt = '';
            if (! empty($record['updated_at'])) {
                $updatedAt = (new \DateTimeImmutable((string) $record['updated_at'], new \DateTimeZone('UTC')))
                    ->setTimezone(new \DateTimeZone('Asia/Jakarta'))
                    ->format('d-m-Y H:i');
            }
            $forecastQuantity = (float) ($record['forecast_quantity'] ?? 0);
            $forecastMonthData = [];
            $forecastMonths = [];
            $forecastRows = Database::select(
                'SELECT forecast_year, m1, m2, m3, m4, m5, m6, m7, m8, m9, m10, m11, m12
                 FROM sales_forecasts
                 WHERE product_id = :product_id',
                ['product_id' => (int) $record['product_id']]
            );
            foreach ($forecastRows as $forecastRow) {
                for ($month = 1; $month <= 12; $month++) {
                    $monthPeriod = sprintf('%04d-%02d', (int) $forecastRow['forecast_year'], $month);
                    $monthQuantity = (float) ($forecastRow['m'.$month] ?? 0);
                    $forecastMonthData[$monthPeriod] = $monthQuantity;
                    if ($monthQuantity > 0) {
                        $forecastMonths[] = $monthPeriod;
                    }
                }
            }

            $realizationMonthData = [];
            $fullHistoryByMonth = [];
            $realizationAvailable = false;
            $realizationStatusMessage = 'Belum ada data realisasi penjualan di BigQuery untuk periode ini.';
            $productCode = trim((string) $record['product_code']);
            if ($productCode === '') {
                $realizationStatusMessage = 'Kode produk Forecast tidak tersedia untuk pencocokan BigQuery.';
            } else {
                try {
                    $periodYear = (int) substr($period, 0, 4);
                    $minYear = $periodYear;
                    $maxYear = $periodYear;
                    foreach ($forecastRows as $fr) {
                        $fy = (int) ($fr['forecast_year'] ?? $periodYear);
                        if ($fy > 0) {
                            $minYear = min($minYear, $fy);
                            $maxYear = max($maxYear, $fy);
                        }
                    }

                    $historyStartYear = min(2014, $minYear);
                    $realizationRows = ($bigQueryService ?? new BigQueryService())->getSalesHistoryByProductAndMonth(
                        $productCode,
                        sprintf('%04d-01-01', $historyStartYear),
                        sprintf('%04d-01-01', $maxYear + 1)
                    );

                    $maxReturnedPeriod = '';
                    foreach ($realizationRows as $rRow) {
                        $rMonth = trim((string) ($rRow['sales_month'] ?? ''));
                        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $rMonth)) {
                            continue;
                        }
                        if (! is_numeric($rRow['quantity_kg'] ?? null)) {
                            throw new \RuntimeException('BigQuery mengembalikan kuantitas realisasi yang tidak valid.');
                        }
                        $rQty = (float) $rRow['quantity_kg'];
                        if ($rQty > 0) {
                            $fullHistoryByMonth[$rMonth] = ($fullHistoryByMonth[$rMonth] ?? 0.0) + $rQty;
                        }
                        $rYear = (int) substr($rMonth, 0, 4);
                        if ($rYear >= $minYear && $rYear <= $maxYear) {
                            $realizationMonthData[$rMonth] = ($realizationMonthData[$rMonth] ?? 0.0) + $rQty;
                        }
                        if ($rMonth > $maxReturnedPeriod) {
                            $maxReturnedPeriod = $rMonth;
                        }
                    }
                    ksort($fullHistoryByMonth);

                    // Untuk bulan yang sudah berjalan/tersedia (<= bulan sekarang atau <= bulan terbaru BigQuery),
                    // isi 0 jika produk memang belum mencatat penjualan pada bulan tersebut.
                    $cutoffPeriod = max(date('Y-m'), $maxReturnedPeriod);
                    for ($yr = $minYear; $yr <= $maxYear; $yr++) {
                        for ($m = 1; $m <= 12; $m++) {
                            $ym = sprintf('%04d-%02d', $yr, $m);
                            if ($ym <= $cutoffPeriod && ! array_key_exists($ym, $realizationMonthData)) {
                                $realizationMonthData[$ym] = 0.0;
                            }
                        }
                    }

                    if (array_key_exists($period, $realizationMonthData)) {
                        $realizationAvailable = true;
                        $realizationStatusMessage = '';
                    }
                } catch (\Throwable $e) {
                    error_log(
                        'BigQuery forecast realization unavailable for product '.$productCode
                        .' period '.$period.': '.$e->getMessage()
                    );
                    $realizationMonthData = [];
                    $fullHistoryByMonth = [];
                    $realizationStatusMessage = 'Data realisasi BigQuery tidak tersedia. Coba muat ulang halaman.';
                }
            }
            $realizationQuantity = $realizationAvailable ? ($realizationMonthData[$period] ?? 0.0) : null;
            $evaluation = self::buildForecastEvaluation(
                $forecastQuantity,
                $realizationQuantity,
                (string) $record['product_unit'],
                $realizationStatusMessage
            );
            $recordMethodLower = strtolower(trim((string) ($record['method'] ?? '')));
            $recordNotesRaw = trim((string) ($record['notes'] ?? ''));
            $isUserEditedOrImported = str_starts_with($recordNotesRaw, 'Diperbarui melalui')
                || str_starts_with($recordNotesRaw, 'Diimpor dari')
                || \in_array($recordMethodLower, ['excel_import', 'manual'], true);
            $isAiGenerated = ! $isUserEditedOrImported
                && \in_array($recordMethodLower, ['gemini_ai', 'auto_trend', 'auto_average', 'auto_intermittent', 'auto_new', 'dormant', 'discontinued', 'insufficient'], true);

            $cutoffMonth = ForecastSeriesService::lastCompleteMonth();
            $calendarSeries = ForecastSeriesService::buildSeries($fullHistoryByMonth, $cutoffMonth);
            $seriesStats = ForecastSeriesService::recentStats($calendarSeries);
            $activeOverrides = ForecastSeriesService::loadActiveOverrides($period);
            $normDetailCode = ForecastSeriesService::normalizeProductCode($productCode);
            $productOverride = $normDetailCode !== '' ? ($activeOverrides[$normDetailCode] ?? null) : null;
            $productClassification = ForecastSeriesService::classify($calendarSeries, $productOverride, $period);
            $overrideHistory = ForecastSeriesService::listOverrideHistory($normDetailCode);
            $anchors = ForecastSeriesService::computeAnchors($calendarSeries, [$period], $productClassification);

            $forecastExplanation = $forecastQuantity > 0
                ? self::buildForecastExplanation(
                    $forecastQuantity,
                    $period,
                    (string) ($record['product_unit'] ?? 'Kg'),
                    $calendarSeries,
                    $seriesStats,
                    $productClassification,
                    $forecastMonthData,
                    (string) ($record['method'] ?? ''),
                    $recordNotesRaw,
                    $isAiGenerated
                )
                : null;

            return [
                'source' => 'forecast',
                'back_url' => $backUrl,
                'forecast_months' => array_values(array_unique($forecastMonths)),
                'forecast_month_data' => $forecastMonthData,
                'realization_month_data' => $realizationMonthData,
                'realization_available' => $realizationAvailable,
                'realization_status_message' => $realizationStatusMessage,
                'evaluation' => $evaluation,
                'is_ai_generated' => $isAiGenerated,
                'cutoff_month' => $cutoffMonth,
                'series_stats' => $seriesStats,
                'product_classification' => $productClassification,
                'sales_pattern' => $productClassification['sales_pattern'] ?? null,
                'anchors' => $anchors,
                'override_history' => $overrideHistory,
                'all_products' => Database::select('SELECT id, code, name FROM products ORDER BY name ASC'),
                'forecast_explanation' => $forecastExplanation,
                'record' => [
                    'product_id' => (int) $record['product_id'],
                    'product_code' => $record['product_code'],
                    'product_name' => $record['product_name'],
                    'period' => $period,
                    'method' => $record['method'],
                    'uploader_name' => $record['uploader_name'] ?? '',
                    'updated_by_name' => $record['updated_by_name'] ?? '',
                    'updated_at' => $updatedAt,
                    'notes' => $record['notes'] ?? '',
                ],
            ];
        }

        if ($source === 'sales') {
            $record = Database::selectOne(
                'SELECT sh.id, sh.product_id, sh.doc_number, sh.doc_type, sh.sale_month,
                        sh.customer_name, sh.quantity, sh.total_amount, sh.status, sh.notes,
                        p.code AS product_code, p.name AS product_name, p.unit AS product_unit
                 FROM sales_histories sh
                 JOIN products p ON p.id = sh.product_id
                 WHERE sh.id = :id AND sh.sale_month = :period',
                ['id' => $id, 'period' => $period]
            );
            if (! $record) {
                throw new \RuntimeException('Data dokumen sales tidak ditemukan.');
            }

            $documents = Database::select("
                SELECT sh.id, sh.doc_number, sh.doc_type, sh.customer_name,
                       sh.quantity, sh.total_amount, sh.status
                FROM sales_histories sh
                WHERE sh.product_id = :product_id
                  AND sh.sale_month = :period
                  AND (sh.doc_type IN ('quotation', 'sales_order') OR sh.status IN ('quotation', 'confirmed_so'))
                ORDER BY sh.sale_month DESC, sh.id DESC
            ", [
                'product_id' => (int) $record['product_id'],
                'period' => $period,
            ]);
            $salesSummaryQuantity = 0.0;
            $salesSummaryTotal = 0.0;
            $documentTypes = [];
            foreach ($documents as $document) {
                $salesSummaryQuantity += (float) $document['quantity'];
                $salesSummaryTotal += (float) $document['total_amount'];
                $documentType = $document['doc_type'] === 'sales_order' || $document['status'] === 'confirmed_so'
                    ? 'sales_order'
                    : 'quotation';
                $documentTypes[$documentType] = true;
            }

            return [
                'source' => 'sales',
                'back_url' => $backUrl,
                'record' => $record,
                'sales_documents' => $documents,
                'sales_summary_quantity' => $salesSummaryQuantity,
                'sales_summary_total' => $salesSummaryTotal,
                'sales_document_types' => array_keys($documentTypes),
            ];
        }

        throw new \RuntimeException('Jenis data tidak valid.');
    }

    public static function resolveDetailBackUrl(?string $returnTo, string $source, string $period): string
    {
        if ($returnTo !== null) {
            $parts = parse_url($returnTo);
            if (
                is_array($parts)
                && ($parts['path'] ?? null) === '/forecast-sales'
                && ! isset($parts['scheme'])
                && ! isset($parts['host'])
                && ! isset($parts['user'])
                && ! isset($parts['pass'])
                && ! isset($parts['port'])
                && isset($parts['query'])
            ) {
                parse_str($parts['query'], $query);
                $section = $query['section'] ?? null;
                $year = $query['year'] ?? null;
                if (
                    is_string($section)
                    && in_array($section, ['needs', 'history'], true)
                    && is_string($year)
                    && preg_match('/^\d{4}$/', $year)
                    && (int) $year >= 2000
                    && (int) $year <= 2100
                ) {
                    $backQuery = ['section' => $section, 'year' => (int) $year];

                    foreach (['product_id', 'source', 'period_start', 'period_end', 'search', 'page', 'per_page', 'chart_tab'] as $key) {
                        if (! isset($query[$key]) || ! is_string($query[$key])) {
                            continue;
                        }

                        $value = $query[$key];
                        if ($key === 'product_id' && ctype_digit($value) && (int) $value > 0) {
                            $backQuery[$key] = (int) $value;
                        } elseif ($key === 'source' && in_array($value, ['all', 'sales', 'forecast'], true)) {
                            $backQuery[$key] = $value;
                        } elseif (in_array($key, ['period_start', 'period_end'], true)
                            && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
                            $backQuery[$key] = $value;
                        } elseif ($key === 'search') {
                            $backQuery[$key] = substr($value, 0, 100);
                        } elseif ($key === 'page' && ctype_digit($value) && (int) $value > 0) {
                            $backQuery[$key] = (int) $value;
                        } elseif ($key === 'per_page' && in_array((int) $value, [10, 25, 50], true)) {
                            $backQuery[$key] = (int) $value;
                        } elseif ($key === 'chart_tab' && in_array($value, ['comparison', 'sales'], true)) {
                            $backQuery[$key] = $value;
                        }
                    }

                    return '/forecast-sales?'.http_build_query($backQuery);
                }
            }
        }

        $backQuery = [
            'section' => 'needs',
            'year' => (int) substr($period, 0, 4),
            'period_start' => $period,
            'period_end' => $period,
            'source' => $source === 'sales' ? 'all' : 'forecast',
        ];

        return '/forecast-sales?'.http_build_query($backQuery);
    }

    public static function index(
        ?int $year = null,
        ?int $selectedProductId = null,
        ?string $sourceFilter = null,
        ?string $periodStart = null,
        ?string $periodEnd = null,
        ?string $search = null,
        ?int $page = null,
        ?BigQueryService $bigQueryService = null
    ): array {
        $year = $year ?: (int) date('Y');
        $periodStart = self::validateDateFilter($periodStart);
        $periodEnd = self::validateDateFilter($periodEnd);
        if ($periodStart !== null && $periodEnd !== null && $periodStart > $periodEnd) {
            [$periodStart, $periodEnd] = [$periodEnd, $periodStart];
        }
        $selectedProductId = $selectedProductId !== null && $selectedProductId > 0 ? $selectedProductId : null;
        $sourceFilter = in_array($sourceFilter, ['all', 'sales', 'forecast'], true) ? $sourceFilter : 'all';
        if ($periodStart === null && $periodEnd === null) {
            $periodStart = sprintf('%04d-01', $year);
            $periodEnd = sprintf('%04d-12', $year);
        }
        $search = trim((string) $search);
        $search = $search !== '' ? substr($search, 0, 100) : '';
        $page = max(1, $page ?? (isset($_GET['page']) ? (int) $_GET['page'] : 1));
        $requestedPerPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 10;
        $perPage = in_array($requestedPerPage, [10, 25, 50], true) ? $requestedPerPage : 10;
        $products = Database::select('SELECT * FROM products ORDER BY id ASC');

        $salesSummary = Database::selectOne("
            SELECT
                COUNT(*) as total_sales_records,
                COALESCE(SUM(quantity), 0) as total_sales_qty,
                COALESCE(SUM(CASE WHEN status IN ('quotation', 'confirmed_so') THEN 1 ELSE 0 END), 0) as open_quotation_so
            FROM sales_histories
        ") ?? [];

        $combinedRows = [];
        $salesConditions = ["(sh.doc_type IN ('quotation', 'sales_order') OR sh.status IN ('quotation', 'confirmed_so'))"];
        $salesParams = [];
        if ($periodStart !== null) {
            $salesConditions[] = 'sh.sale_month >= :combined_period_start';
            $salesParams['combined_period_start'] = $periodStart;
        }
        if ($periodEnd !== null) {
            $salesConditions[] = 'sh.sale_month <= :combined_period_end';
            $salesParams['combined_period_end'] = $periodEnd;
        }
        if ($selectedProductId !== null) {
            $salesConditions[] = 'sh.product_id = :combined_product_id';
            $salesParams['combined_product_id'] = $selectedProductId;
        }
        $salesRows = Database::select('
                SELECT sh.*, p.code as product_code, p.name as product_name, p.unit as product_unit
                FROM sales_histories sh
                JOIN products p ON p.id = sh.product_id
                WHERE '.implode(' AND ', $salesConditions).'
                ORDER BY sh.sale_month DESC, sh.id DESC
        ', $salesParams);
        foreach ($salesRows as $row) {
            $combinedRows[] = [
                    'source' => 'sales',
                    'id' => (int) $row['id'],
                    'display_id' => $row['doc_number'],
                    'product_id' => (int) $row['product_id'],
                    'product_code' => $row['product_code'],
                    'product_name' => $row['product_name'],
                    'product_unit' => $row['product_unit'],
                    'quantity' => (float) $row['quantity'],
                    'period' => $row['sale_month'],
                    'date' => $row['sale_date'],
                    'customer_name' => $row['customer_name'],
                    'doc_type' => $row['doc_type'],
                    'status' => $row['status'],
                    'total_amount' => (float) $row['total_amount'],
                    'notes' => $row['notes'] ?? '',
            ];
        }

        $allForecasts = Database::select('
            SELECT sf.*, p.code as product_code, p.name as product_name, p.unit as product_unit
            FROM sales_forecasts sf
            JOIN products p ON p.id = sf.product_id
            ORDER BY sf.forecast_year DESC, sf.id DESC
        ');
        $bulkForecastByProduct = [];
        foreach ($allForecasts as $forecast) {
            if ((int) $forecast['forecast_year'] === $year) {
                $bulkForecastByProduct[(int) $forecast['product_id']] = $forecast;
            }
        }
        $bulkForecastRows = [];
        foreach ($products as $product) {
            $existingForecast = $bulkForecastByProduct[(int) $product['id']] ?? [];
            $months = [];
            for ($month = 1; $month <= 12; $month++) {
                $months['m'.$month] = (float) ($existingForecast['m'.$month] ?? 0);
            }
            $bulkForecastRows[] = [
                'product_id' => (int) $product['id'],
                'code' => (string) ($product['code'] ?? ''),
                'name' => (string) ($product['name'] ?? ''),
                'unit' => (string) ($product['unit'] ?? ''),
                'forecast_id' => (int) ($existingForecast['id'] ?? 0),
                'method' => (string) ($existingForecast['method'] ?? 'manual'),
                'months' => $months,
            ];
        }
        $availableForecastMonths = [];
        if ($sourceFilter !== 'sales') {
            foreach ($allForecasts as $forecast) {
                if ((int) $forecast['forecast_year'] !== $year) {
                    continue;
                }
                for ($month = 1; $month <= 12; $month++) {
                    if ((float) ($forecast['m'.$month] ?? 0) > 0) {
                        $availableForecastMonths[sprintf('%04d-%02d', $year, $month)] = true;
                    }
                }
            }
        }
        if ($sourceFilter !== 'forecast') {
            $availableSalesMonths = Database::select("
                SELECT DISTINCT sh.sale_month
                FROM sales_histories sh
                WHERE (sh.doc_type IN ('quotation', 'sales_order') OR sh.status IN ('quotation', 'confirmed_so'))
                  AND sh.sale_month >= :year_start
                  AND sh.sale_month <= :year_end
            ", ['year_start' => sprintf('%04d-01', $year), 'year_end' => sprintf('%04d-12', $year)]);
            foreach ($availableSalesMonths as $availableSalesMonth) {
                $period = (string) $availableSalesMonth['sale_month'];
                if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
                    $availableForecastMonths[$period] = true;
                }
            }
        }
        ksort($availableForecastMonths);
        $comparisonChart = self::buildForecastComparisonChart(
            $allForecasts,
            $selectedProductId,
            $bigQueryService,
            $year,
            $products,
            $periodStart,
            $periodEnd
        );
        $salesNeedsChart = self::buildSalesNeedsChart($salesRows, $year, $periodStart, $periodEnd);
        $selectedComparisonPeriod = $periodStart !== null && $periodStart === $periodEnd
            ? $periodStart
            : null;
        $comparisonPeriodTotals = self::selectForecastComparisonTotals($comparisonChart, $selectedComparisonPeriod);
        foreach ($allForecasts as $forecast) {
            if ($selectedProductId !== null && (int) $forecast['product_id'] !== $selectedProductId) {
                continue;
            }
            if ($periodStart !== null && (int) $forecast['forecast_year'] < (int) substr($periodStart, 0, 4)) {
                continue;
            }
            if ($periodEnd !== null && (int) $forecast['forecast_year'] > (int) substr($periodEnd, 0, 4)) {
                continue;
            }
            for ($month = 1; $month <= 12; $month++) {
                $period = sprintf('%04d-%02d', (int) $forecast['forecast_year'], $month);
                if (($periodStart !== null && $period < $periodStart) || ($periodEnd !== null && $period > $periodEnd)) {
                    continue;
                }
                $forecastRow = [
                    'forecast_id' => (int) $forecast['id'],
                    'product_id' => (int) $forecast['product_id'],
                    'product_code' => $forecast['product_code'],
                    'product_name' => $forecast['product_name'],
                    'product_unit' => $forecast['product_unit'],
                    'period' => $period,
                    'quantity' => (float) ($forecast['m'.$month] ?? 0),
                    'method' => $forecast['method'],
                    'notes' => $forecast['notes'] ?? '',
                ];
                if ($forecastRow['quantity'] > 0) {
                    $combinedRows[] = [
                        'source' => 'forecast',
                        'id' => $forecastRow['forecast_id'],
                        'display_id' => 'FC-'.$forecastRow['forecast_id'].'-'.$period,
                        'product_id' => $forecastRow['product_id'],
                        'product_code' => $forecastRow['product_code'],
                        'product_name' => $forecastRow['product_name'],
                        'product_unit' => $forecastRow['product_unit'],
                        'quantity' => $forecastRow['quantity'],
                        'period' => $period,
                        'date' => null,
                        'customer_name' => null,
                        'doc_type' => null,
                        'status' => 'forecast',
                        'total_amount' => null,
                        'method' => $forecastRow['method'],
                        'notes' => $forecastRow['notes'],
                    ];
                }
            }
        }

        usort($combinedRows, static function (array $left, array $right): int {
            $periodOrder = strcmp($right['period'], $left['period']);
            if ($periodOrder !== 0) {
                return $periodOrder;
            }

            return strcmp($left['source'], $right['source']);
        });
        $combinedTotal = count($combinedRows);
        $combinedLastPage = max(1, (int) ceil($combinedTotal / $perPage));
        $page = min($page, $combinedLastPage);
        $paginatedCombinedRows = $combinedRows;

        $salesMonthlyAll = [];
        for ($month = 1; $month <= 12; $month++) {
            $salesMonthlyAll[sprintf('%04d-%02d', $year, $month)] = 0.0;
        }
        foreach ($salesRows as $row) {
            $rowPeriod = trim((string) ($row['sale_month'] ?? ''));
            if (array_key_exists($rowPeriod, $salesMonthlyAll) && is_numeric($row['quantity'] ?? null)) {
                $salesMonthlyAll[$rowPeriod] += (float) $row['quantity'];
            }
        }
        $isFullYearLoaded = ($periodStart === sprintf('%04d-01', $year) && $periodEnd === sprintf('%04d-12', $year));

        return [
            'year' => $year,
            'selected_product_id' => $selectedProductId,
            'products' => $products,
            'bulk_forecast_rows' => $bulkForecastRows,
            'total_sales_records' => (int) ($salesSummary['total_sales_records'] ?? 0),
            'total_sales_qty' => (float) ($salesSummary['total_sales_qty'] ?? 0),
            'open_quotation_so' => (int) ($salesSummary['open_quotation_so'] ?? 0),
            'combined_rows' => $paginatedCombinedRows,
            'combined_total' => $combinedTotal,
            'combined_page' => $page,
            'combined_per_page' => $perPage,
            'combined_last_page' => $combinedLastPage,
            'available_forecast_months' => array_keys($availableForecastMonths),
            'source_filter' => $sourceFilter,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'search' => $search,
            'comparison_chart_labels' => $comparisonChart['comparison_labels'],
            'comparison_chart_forecast' => $comparisonChart['comparison_forecast'],
            'comparison_chart_realization' => $comparisonChart['comparison_realization'],
            'sales_chart_labels' => $salesNeedsChart['labels'],
            'sales_chart_values' => $salesNeedsChart['values'],
            'comparison_chart_forecast_total' => $comparisonChart['forecast_total'],
            'comparison_chart_realization_total' => $comparisonChart['realization_total'],
            'forecast_period_total' => $comparisonPeriodTotals['forecast'],
            'realization_period_total' => $comparisonPeriodTotals['realization'],
            'comparison_chart_realization_available' => $comparisonChart['realization_available'],
            'comparison_chart_realization_status_message' => $comparisonChart['realization_status_message'],
            'full_year_month_state' => [
                'year' => $year,
                'full_year_loaded' => $isFullYearLoaded,
                'periods' => array_keys($salesMonthlyAll),
                'labels' => $comparisonChart['labels'] ?? [],
                'forecast' => $comparisonChart['forecast'] ?? [],
                'realization' => $comparisonChart['realization'] ?? [],
                'realization_periods' => $comparisonChart['realization_periods'] ?? [],
                'forecast_all' => $comparisonChart['forecast_all'] ?? ($comparisonChart['forecast'] ?? []),
                'realization_all' => $comparisonChart['realization_all'] ?? ($comparisonChart['realization'] ?? []),
                'forecast_total' => (float) ($comparisonChart['forecast_total'] ?? 0),
                'realization_total' => $comparisonChart['realization_total'] ?? null,
                'realization_available' => ! empty($comparisonChart['realization_available']),
                'sales_monthly' => array_values($salesMonthlyAll),
            ],
        ];
    }

    public static function buildForecastComparisonChart(
        array $forecasts,
        ?int $selectedProductId = null,
        ?BigQueryService $bigQueryService = null,
        int $year = 2026,
        array $products = [],
        ?string $periodStart = null,
        ?string $periodEnd = null
    ): array {
        $monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $periods = [];
        for ($month = 1; $month <= 12; $month++) {
            $periods[] = sprintf('%04d-%02d', $year, $month);
        }
        $monthLabels = array_map(
            static fn (int $month): string => $monthNames[$month - 1].' '.$year,
            range(1, 12)
        );
        $forecastTotals = array_fill_keys($periods, 0.0);
        $allForecastTotals = array_fill_keys($periods, 0.0);
        $realizationTotals = array_fill_keys($periods, 0.0);
        $realizationPeriods = [];
        $allProductCodes = [];
        $selectedProductCodes = [];
        $forecastsByProduct = [];

        foreach ($forecasts as $forecast) {
            if ((int) ($forecast['forecast_year'] ?? 0) !== $year) {
                continue;
            }

            $productId = (int) ($forecast['product_id'] ?? 0);
            if (! isset($forecastsByProduct[$productId])
                || (int) ($forecast['id'] ?? 0) > (int) ($forecastsByProduct[$productId]['id'] ?? 0)) {
                $forecastsByProduct[$productId] = $forecast;
            }
        }

        foreach ($forecastsByProduct as $forecast) {
            $productId = (int) ($forecast['product_id'] ?? 0);
            for ($month = 1; $month <= 12; $month++) {
                $period = sprintf('%04d-%02d', $year, $month);
                $quantity = (float) ($forecast['m'.$month] ?? 0);
                $allForecastTotals[$period] += $quantity;
                if ($selectedProductId === null || $productId === $selectedProductId) {
                    $forecastTotals[$period] += $quantity;
                }
            }

            $productCode = self::normalizeForecastProductCode((string) ($forecast['product_code'] ?? ''));
            if ($productCode !== '') {
                $allProductCodes[$productCode] = true;
                if ($selectedProductId === null || $productId === $selectedProductId) {
                    $selectedProductCodes[$productCode] = true;
                }
            }
        }

        foreach ($products as $product) {
            $productCode = self::normalizeForecastProductCode((string) ($product['code'] ?? ''));
            if ($productCode === '') {
                continue;
            }

            $allProductCodes[$productCode] = true;
            if ($selectedProductId === null || (int) ($product['id'] ?? 0) === $selectedProductId) {
                $selectedProductCodes[$productCode] = true;
            }
        }

        if ($allProductCodes === []) {
            return [
                'labels' => $monthLabels,
                'forecast' => array_values($forecastTotals),
                'realization' => [],
                'comparison_labels' => [],
                'comparison_forecast' => [],
                'comparison_realization' => [],
                'forecast_all' => array_values($allForecastTotals),
                'realization_all' => [],
                'year' => $year,
                'forecast_total' => array_sum($allForecastTotals),
                'realization_total' => null,
                'realization_available' => false,
                'realization_status_message' => 'Kode produk tidak tersedia untuk pencocokan Realisasi BigQuery.',
            ];
        }

        try {
            $bigQueryService = $bigQueryService ?? new BigQueryService();
            $rows = $bigQueryService->getSalesHistoryByProductsAndMonth(
                array_map('strval', array_keys($allProductCodes)),
                sprintf('%04d-01-01', $year),
                sprintf('%04d-01-01', $year + 1)
            );
            $allRealizationTotals = self::mapForecastRealizationRows($rows, $year);
            $selectedRows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => isset(
                    $selectedProductCodes[self::normalizeForecastProductCode((string) ($row['product_number'] ?? ''))]
                )
            ));
            foreach ($selectedRows as $row) {
                $period = trim((string) ($row['sales_month'] ?? ''));
                if (array_key_exists($period, $realizationTotals)) {
                    $realizationPeriods[$period] = true;
                }
            }
            foreach (self::mapForecastRealizationRows($selectedRows, $year) as $period => $quantity) {
                $realizationTotals[$period] = $quantity;
            }
        } catch (\Throwable $e) {
            error_log('BigQuery forecast chart realization unavailable: '.$e->getMessage());

            return [
                'labels' => $monthLabels,
                'forecast' => array_values($forecastTotals),
                'realization' => [],
                'comparison_labels' => [],
                'comparison_forecast' => [],
                'comparison_realization' => [],
                'forecast_all' => array_values($allForecastTotals),
                'realization_all' => [],
                'year' => $year,
                'forecast_total' => array_sum($allForecastTotals),
                'realization_total' => null,
                'realization_available' => false,
                'realization_status_message' => 'Data realisasi BigQuery tidak tersedia. Coba muat ulang halaman.',
            ];
        }

        $comparisonPeriods = [];
        foreach ($periods as $period) {
            if (($periodStart !== null && $period < $periodStart)
                || ($periodEnd !== null && $period > $periodEnd)
                || $forecastTotals[$period] <= 0
                || ! isset($realizationPeriods[$period])) {
                continue;
            }

            $comparisonPeriods[] = $period;
        }

        return [
            'labels' => $monthLabels,
            'forecast' => array_values($forecastTotals),
            'realization' => array_values($realizationTotals),
            'comparison_labels' => array_map(
                static fn (string $period): string => $monthNames[(int) substr($period, 5, 2) - 1].' '.substr($period, 0, 4),
                $comparisonPeriods
            ),
            'comparison_forecast' => array_map(
                static fn (string $period): float => $forecastTotals[$period],
                $comparisonPeriods
            ),
            'comparison_realization' => array_map(
                static fn (string $period): float => $realizationTotals[$period],
                $comparisonPeriods
            ),
            'forecast_all' => array_values($allForecastTotals),
            'realization_all' => array_values($allRealizationTotals),
            'realization_periods' => array_keys($realizationPeriods),
            'year' => $year,
            'forecast_total' => array_sum($allForecastTotals),
            'realization_total' => array_sum($allRealizationTotals),
            'realization_available' => true,
            'realization_status_message' => '',
        ];
    }

    public static function buildSalesNeedsChart(
        array $salesRows,
        int $year,
        ?string $periodStart = null,
        ?string $periodEnd = null
    ): array {
        $recordedTotals = [];
        foreach ($salesRows as $row) {
            $period = trim((string) ($row['sale_month'] ?? ''));
            if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $parts) !== 1
                || (int) $parts[1] !== $year
                || ($periodStart !== null && $period < $periodStart)
                || ($periodEnd !== null && $period > $periodEnd)) {
                continue;
            }
            if (! is_numeric($row['quantity'] ?? null)) {
                throw new \RuntimeException('Data Kebutuhan Sales memiliki kuantitas bulanan yang tidak valid.');
            }

            $recordedTotals[$period] = ($recordedTotals[$period] ?? 0.0) + (float) $row['quantity'];
        }

        if ($recordedTotals === []) {
            return [
                'labels' => [],
                'values' => [],
            ];
        }

        $monthlyTotals = [];
        for ($month = 1; $month <= 12; $month++) {
            $period = sprintf('%04d-%02d', $year, $month);
            if (($periodStart !== null && $period < $periodStart)
                || ($periodEnd !== null && $period > $periodEnd)) {
                continue;
            }

            $monthlyTotals[$period] = $recordedTotals[$period] ?? 0.0;
        }

        $monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return [
            'labels' => array_map(
                static fn (string $period): string => $monthNames[(int) substr($period, 5, 2) - 1].' '.substr($period, 0, 4),
                array_keys($monthlyTotals)
            ),
            'values' => array_values($monthlyTotals),
        ];
    }

    private static function normalizeForecastProductCode(string $productCode): string
    {
        $productCode = trim($productCode);
        if (preg_match('/^\d+$/', $productCode) === 1) {
            $productCode = ltrim($productCode, '0');

            return $productCode === '' ? '0' : $productCode;
        }

        return $productCode;
    }

    public static function calculateEvaluationMetrics(float $forecast, float $realization): array
    {
        $difference = round($forecast - $realization, 2);
        $denominator = max($forecast, $realization);
        $errorPercentage = $denominator > 0 ? round(abs($difference) / $denominator * 100, 2) : 0.0;

        if ($difference > 0) {
            $evaluation = 'Overforecast';
            $insight = 'Prediksi lebih tinggi daripada realisasi. Tinjau kembali pola tren dan asumsi musiman.';
        } elseif ($difference < 0) {
            $evaluation = 'Underforecast';
            $insight = 'Realisasi melampaui prediksi. Tinjau kapasitas dan perbarui proyeksi periode berikutnya.';
        } else {
            $evaluation = 'Sesuai';
            $insight = 'Prediksi sesuai dengan realisasi. Pertahankan pemantauan pola permintaan.';
        }

        return [
            'difference' => $difference,
            'error_percentage' => $errorPercentage,
            'evaluation' => $evaluation,
            'insight' => $insight,
        ];
    }

    /**
     * Penjelasan lengkap & berbukti kenapa angka forecast sebuah bulan bernilai segini:
     * - perbandingan (naik/turun) terhadap bulan sebelumnya, bulan yang sama tahun lalu & rata-rata 12 bulan
     * - langkah hitung statistik sesuai jalur produk, lalu penyesuaian AI / edit manual
     * - alasan perbedaan dengan bulan sebelumnya
     * - tabel histori bulanan (bukti asal persentase peluang laku per bulan)
     *
     * @param  array<string, float>  $calendarSeries
     * @param  array<string, mixed>  $seriesStats
     * @param  array<string, mixed>  $classification
     * @param  array<string, float>  $forecastMonthData
     * @return array<string, mixed>|null
     */
    private static function buildForecastExplanation(
        float $forecastQty,
        string $period,
        string $unit,
        array $calendarSeries,
        array $seriesStats,
        array $classification,
        array $forecastMonthData,
        string $method,
        string $notes,
        bool $isAiGenerated
    ): ?array {
        if ($calendarSeries === []) {
            return null;
        }

        $fmt = static fn (float $v): string => number_format($v, 0, ',', '.');
        $fmtIdx = static fn (float $v): string => number_format($v, 2, ',', '.').'×';
        $pct = static fn (float $v): string => number_format($v * 100, 0, ',', '.').'%';
        $label = static fn (string $ym, bool $full = false): string => ForecastSeriesService::formatMonthLabel($ym, $full);
        $shift = static fn (string $ym, int $delta): string => (new \DateTimeImmutable($ym.'-01'))
            ->modify(sprintf('%+d months', $delta))
            ->format('Y-m');
        $monthName = static fn (string $ym): string => explode(' ', ForecastSeriesService::formatMonthLabel($ym, true))[0];

        $cutoff = (string) ($seriesStats['cutoff'] ?? array_key_last($calendarSeries));
        $prev = $shift($period, -1);
        $sameLastYear = $shift($period, -12);
        $mm = substr($period, 5, 2);
        $mmPrev = substr($prev, 5, 2);
        $targetName = $monthName($period);
        $prevName = $monthName($prev);

        $pattern = is_array($classification['sales_pattern'] ?? null)
            ? $classification['sales_pattern']
            : ForecastSeriesService::monthlyProfile($calendarSeries);
        $anchors = ForecastSeriesService::computeAnchors($calendarSeries, [$prev, $period], $classification);
        $pathway = (string) ($anchors['pathway'] ?? '');
        $statNow = (float) ($anchors['stat_ref'][$period] ?? 0.0);
        $statPrev = (float) ($anchors['stat_ref'][$prev] ?? 0.0);
        $usesWeights = ! empty($pattern['uses_weights'])
            && \in_array($pathway, ['intermittent_seasonal', 'intermittent_monthly', 'smooth_ols_seasonal'], true);

        $monthInfo = static fn (string $m): array => is_array($pattern['months'][$m] ?? null) ? $pattern['months'][$m] : [];
        $meanExpected = 0.0;
        foreach (($pattern['months'] ?? []) as $info) {
            $meanExpected += (float) ($info['expected'] ?? 0.0);
        }
        $meanExpected /= 12.0;

        // ===== 1. Perbandingan naik / turun =====
        $compare = static function (string $title, ?float $ref, string $note) use ($forecastQty, $fmt): ?array {
            if ($ref === null) {
                return null;
            }
            $diff = $forecastQty - $ref;
            $pctDiff = $ref > 0 ? ($diff / $ref) * 100 : null;
            $direction = abs($diff) < 0.5 || ($pctDiff !== null && abs($pctDiff) < 3.0)
                ? 'flat'
                : ($diff > 0 ? 'up' : 'down');

            return [
                'title' => $title,
                'value' => $ref,
                'diff' => $diff,
                'pct' => $pctDiff,
                'direction' => $direction,
                'note' => $note,
                'diff_text' => match ($direction) {
                    'flat' => 'Relatif sama',
                    'up' => 'Naik +'.$fmt(abs($diff)).($pctDiff !== null ? ' (+'.number_format(abs($pctDiff), 1, ',', '.').'%)' : ''),
                    default => 'Turun -'.$fmt(abs($diff)).($pctDiff !== null ? ' (-'.number_format(abs($pctDiff), 1, ',', '.').'%)' : ''),
                },
            ];
        };

        $prevIsForecast = $prev > $cutoff;
        $prevValue = $prevIsForecast
            ? (isset($forecastMonthData[$prev]) ? (float) $forecastMonthData[$prev] : null)
            : (float) ($calendarSeries[$prev] ?? 0.0);
        $lastYearValue = $sameLastYear <= $cutoff && array_key_exists($sameLastYear, $calendarSeries)
            ? (float) $calendarSeries[$sameLastYear]
            : null;
        $avg12 = (float) ($seriesStats['avg_12m'] ?? 0.0);

        $comparisons = array_values(array_filter([
            $compare(
                ($prevIsForecast ? 'Forecast ' : 'Realisasi ').$label($prev),
                $prevValue,
                $prevIsForecast ? 'Bulan sebelumnya (forecast)' : 'Bulan sebelumnya (penjualan aktual)'
            ),
            $compare('Realisasi '.$label($sameLastYear), $lastYearValue, 'Bulan yang sama tahun lalu (aktual)'),
            $compare('Rata-rata 12 bulan terakhir', $avg12, 'Bulan tanpa penjualan ikut dihitung 0'),
        ]));

        // ===== 2. Langkah hitung =====
        $steps = [];
        if (str_starts_with($pathway, 'intermittent')) {
            $last12 = array_slice($calendarSeries, -12, 12, true);
            $activeParts = [];
            $zeroParts = [];
            foreach ($last12 as $ym => $qty) {
                if ((float) $qty > 0) {
                    $activeParts[] = $label((string) $ym).': '.$fmt((float) $qty);
                } else {
                    $zeroParts[] = $label((string) $ym);
                }
            }
            $last12Keys = array_keys($last12);
            $rangeText = $label((string) reset($last12Keys)).' – '.$label((string) end($last12Keys));
            $activeAvg = (float) ($seriesStats['active_avg_12m'] ?? 0.0);
            $orderProb = (float) ($seriesStats['order_prob_12m'] ?? 0.0);
            $base = round($activeAvg * $orderProb, 2);

            $steps[] = [
                'title' => 'Ukuran order tipikal',
                'formula' => "Rata-rata qty pada bulan yang ada order, 12 bulan terakhir ({$rangeText})",
                'evidence' => $activeParts !== [] ? implode(' · ', $activeParts) : 'Tidak ada order',
                'result' => $fmt($activeAvg).' '.$unit,
            ];
            $steps[] = [
                'title' => 'Peluang ada order per bulan',
                'formula' => count($activeParts).' dari '.count($last12).' bulan terakhir ada order',
                'evidence' => $zeroParts !== [] ? 'Bulan tanpa order: '.implode(', ', $zeroParts) : 'Setiap bulan ada order',
                'result' => $pct($orderProb),
            ];
            $steps[] = [
                'title' => 'Rata-rata kebutuhan per bulan',
                'formula' => $fmt($activeAvg).' '.$unit.' × '.$pct($orderProb),
                'evidence' => 'Inilah angka jika semua bulan dianggap sama',
                'result' => $fmt($base).' '.$unit,
            ];
            if ($usesWeights) {
                $info = $monthInfo($mm);
                $expected = (float) ($info['expected'] ?? 0.0);
                $shape = $meanExpected > 0 ? $expected / $meanExpected : 1.0;
                $steps[] = [
                    'title' => "Bobot bulan {$targetName}",
                    'formula' => sprintf(
                        'Peluang laku %s %s (laku %d dari %d tahun) × rata-rata saat laku %s = %s; dibagi rata-rata semua bulan %s = %s; bobot = 0,9 × %s + 0,1',
                        $targetName,
                        $pct((float) ($info['prob'] ?? 0)),
                        (int) ($info['sold'] ?? 0),
                        (int) ($info['obs'] ?? 0),
                        $fmt((float) ($info['avg_when_sold'] ?? 0)),
                        $fmt($expected),
                        $fmt($meanExpected),
                        number_format($shape, 2, ',', '.'),
                        number_format($shape, 2, ',', '.')
                    ),
                    'evidence' => 'Lihat "bukti histori bulanan" di panel Pola Penjualan, kolom '.$targetName.'. Bobot di atas 1 = bulan lebih ramai dari rata-rata, di bawah 1 = lebih sepi.',
                    'result' => $fmtIdx((float) ($info['weight'] ?? 1.0)),
                ];
                $steps[] = [
                    'title' => 'Estimasi statistik',
                    'formula' => $fmt($base).' '.$unit.' × bobot '.$fmtIdx((float) ($info['weight'] ?? 1.0)),
                    'evidence' => 'Total setahun tetap sama, hanya dibagi ke bulan sesuai polanya',
                    'result' => $fmt($statNow).' '.$unit,
                ];
            }
        } elseif (str_starts_with($pathway, 'smooth')) {
            $seasonIdx = (float) ($anchors['season_idx'][$mm] ?? 1.0);
            $trendStep = $seasonIdx > 0 ? $statNow / $seasonIdx : $statNow;
            $steps[] = [
                'title' => 'Level tren penjualan',
                'formula' => 'Garis tren (regresi OLS) dari '.(int) ($anchors['ols_window_months'] ?? 0).' bulan terakhir; level ini dipakai sama untuk semua bulan ke depan',
                'evidence' => ! empty($anchors['slope_guard_triggered'])
                    ? 'Tren jangka panjang berlawanan dengan rata-rata setahun terakhir, jadi level memakai rata-rata 6–12 bulan terakhir'
                    : 'Rata-rata 6 bln terakhir '.$fmt((float) ($seriesStats['avg_6m'] ?? 0)).' '.$unit.', 12 bln terakhir '.$fmt($avg12).' '.$unit,
                'result' => $fmt($trendStep).' '.$unit,
            ];
            $seasonMeta = $anchors['season_confidence'][$mm] ?? [];
            $steps[] = [
                'title' => "Faktor musiman bulan {$targetName}",
                'formula' => $usesWeights
                    ? 'Bobot dari peluang laku & rata-rata saat laku bulan '.$targetName
                    : 'Rata-rata perbandingan penjualan '.$targetName.' terhadap rata-rata 12 bulan berjalan, dari '.(int) ($seasonMeta['obs'] ?? 0).' tahun data',
                'evidence' => ! empty($seasonMeta['reason']) ? (string) $seasonMeta['reason'] : 'Di atas 1 = bulan lebih ramai dari rata-rata, di bawah 1 = lebih sepi',
                'result' => $fmtIdx($seasonIdx),
            ];
            $steps[] = [
                'title' => 'Estimasi statistik',
                'formula' => $fmt($trendStep).' '.$unit.' × '.$fmtIdx($seasonIdx),
                'evidence' => '',
                'result' => $fmt($statNow).' '.$unit,
            ];
        } elseif ($pathway === 'new_avg_3m') {
            $last3 = array_slice($calendarSeries, -3, 3, true);
            $parts = [];
            foreach ($last3 as $ym => $qty) {
                $parts[] = $label((string) $ym).': '.$fmt((float) $qty);
            }
            $steps[] = [
                'title' => 'Rata-rata 3 bulan terakhir (produk baru)',
                'formula' => 'Histori baru '.(int) ($seriesStats['total_months'] ?? 0).' bulan, belum cukup untuk membaca tren & pola bulan',
                'evidence' => implode(' · ', $parts),
                'result' => $fmt($statNow).' '.$unit,
            ];
        } elseif ($pathway === 'override_baseline') {
            $steps[] = [
                'title' => 'Baseline manual',
                'formula' => 'Memakai baseline yang diisi manual oleh Sales/PPIC',
                'evidence' => '',
                'result' => $fmt($statNow).' '.$unit,
            ];
        }

        // Langkah akhir: dari estimasi statistik ke angka forecast
        $methodLower = strtolower(trim($method));
        $aiReason = '';
        if (preg_match('/AI Gemini(?:\s*\([^)]*\))?:\s*(.+?)(?:\s*·|\s*$)/u', $notes, $m)) {
            $aiReason = trim($m[1]);
        }
        $finalDiff = $forecastQty - $statNow;
        $finalPct = $statNow > 0 ? ($finalDiff / $statNow) * 100 : null;
        $finalPctText = $finalPct !== null ? ' ('.($finalDiff >= 0 ? '+' : '-').number_format(abs($finalPct), 1, ',', '.').'%)' : '';
        if (! $isAiGenerated) {
            $finalFormula = 'Angka ini diinput / diubah manual, estimasi statistik hanya sebagai pembanding';
            $finalEvidence = 'Selisih dari estimasi statistik: '.($finalDiff >= 0 ? '+' : '-').$fmt(abs($finalDiff)).' '.$unit.$finalPctText;
        } elseif ($methodLower === 'gemini_ai') {
            $finalFormula = $finalPct !== null && abs($finalPct) < 3.0
                ? 'AI Gemini mengikuti estimasi statistik'
                : 'AI Gemini menyesuaikan estimasi statistik '.($finalDiff >= 0 ? '+' : '-').$fmt(abs($finalDiff)).' '.$unit.$finalPctText.' setelah membaca seluruh histori';
            $finalEvidence = $aiReason !== '' ? 'Alasan AI: "'.$aiReason.'"' : 'Alasan AI tidak tersimpan (forecast dibuat sebelum fitur ini). Generate ulang untuk melihat alasannya.';
        } else {
            $finalFormula = 'Memakai estimasi statistik (tanpa AI)';
            $finalEvidence = '';
        }
        $steps[] = [
            'title' => 'Hasil forecast '.$label($period, true),
            'formula' => $finalFormula,
            'evidence' => $finalEvidence,
            'result' => $fmt($forecastQty).' '.$unit,
            'is_final' => true,
        ];

        // ===== 3. Kenapa berbeda dengan bulan sebelumnya =====
        $reasons = [];
        if ($prevValue !== null) {
            $prevDiff = $forecastQty - $prevValue;
            $dirWord = abs($prevDiff) < 0.5 ? 'sama' : ($prevDiff > 0 ? 'naik' : 'turun');
            if ($usesWeights) {
                $cur = $monthInfo($mm);
                $old = $monthInfo($mmPrev);
                $reasons[] = sprintf(
                    'Peluang laku %s %s (laku %d dari %d tahun), sedangkan %s %s (%d dari %d tahun).',
                    $targetName, $pct((float) ($cur['prob'] ?? 0)), (int) ($cur['sold'] ?? 0), (int) ($cur['obs'] ?? 0),
                    $prevName, $pct((float) ($old['prob'] ?? 0)), (int) ($old['sold'] ?? 0), (int) ($old['obs'] ?? 0)
                );
                $reasons[] = sprintf(
                    'Saat laku, rata-rata %s %s %s, sedangkan %s %s %s.',
                    $targetName, $fmt((float) ($cur['avg_when_sold'] ?? 0)), $unit,
                    $prevName, $fmt((float) ($old['avg_when_sold'] ?? 0)), $unit
                );
                $reasons[] = sprintf(
                    'Akibatnya bobot %s %s vs %s %s, sehingga estimasi statistik %s %s vs %s %s.',
                    $targetName, $fmtIdx((float) ($cur['weight'] ?? 1)), $prevName, $fmtIdx((float) ($old['weight'] ?? 1)),
                    $targetName, $fmt($statNow), $prevName, $fmt($statPrev)
                );
            } elseif (str_starts_with($pathway, 'smooth')) {
                $reasons[] = sprintf(
                    'Faktor musiman %s %s vs %s %s; level tren sama untuk kedua bulan, jadi bedanya hanya dari faktor musiman.',
                    $targetName, $fmtIdx((float) ($anchors['season_idx'][$mm] ?? 1)),
                    $prevName, $fmtIdx((float) ($anchors['season_idx'][$mmPrev] ?? 1))
                );
            } else {
                $reasons[] = 'Cara hitung produk ini memberi angka dasar yang sama setiap bulan; perbedaan berasal dari penyesuaian AI atau edit manual.';
            }
            if (! $prevIsForecast) {
                $reasons[] = "{$label($prev)} adalah penjualan aktual, sedangkan {$label($period)} adalah perkiraan, jadi selisihnya wajar.";
            }
            $headlineCompare = "{$dirWord} ".($prevValue > 0 && $dirWord !== 'sama' ? number_format(abs($prevDiff) / $prevValue * 100, 1, ',', '.').'% ' : '')
                .'dibanding '.($prevIsForecast ? 'forecast ' : 'realisasi ').$label($prev).' ('.$fmt($prevValue).' '.$unit.')';
        } else {
            $headlineCompare = 'belum ada pembanding bulan sebelumnya';
        }
        if ($lastYearValue !== null) {
            $reasons[] = sprintf(
                'Sebagai pembanding, bulan yang sama tahun lalu (%s) terjual %s %s%s.',
                $label($sameLastYear),
                $fmt($lastYearValue),
                $unit,
                $lastYearValue <= 0 ? ' (tidak ada penjualan)' : ''
            );
        }

        $headline = sprintf('Forecast %s = %s %s, %s.', $label($period, true), $fmt($forecastQty), $unit, $headlineCompare);

        // ===== 4. Bukti: tabel histori bulanan (tahun × bulan) =====
        $keys = array_keys($calendarSeries);
        $windowKeys = array_flip(array_slice($keys, -36));
        $firstWindowKey = (string) array_key_first($windowKeys);
        $startYear = (int) substr($firstWindowKey, 0, 4);
        $endYear = (int) substr($cutoff, 0, 4);
        $historyRows = [];
        for ($yr = $startYear; $yr <= $endYear; $yr++) {
            $cells = [];
            $yearTotal = 0.0;
            for ($mo = 1; $mo <= 12; $mo++) {
                $ym = sprintf('%04d-%02d', $yr, $mo);
                if (! array_key_exists($ym, $calendarSeries)) {
                    $cells[sprintf('%02d', $mo)] = null;
                    continue;
                }
                $qty = (float) $calendarSeries[$ym];
                $yearTotal += $qty;
                $cells[sprintf('%02d', $mo)] = [
                    'qty' => $qty,
                    'in_window' => isset($windowKeys[$ym]),
                ];
            }
            $historyRows[] = ['year' => $yr, 'cells' => $cells, 'total' => $yearTotal];
        }

        return [
            'headline' => $headline,
            'comparisons' => $comparisons,
            'steps' => $steps,
            'reasons' => $reasons,
            'target_month' => $mm,
            'target_month_name' => $targetName,
            'history_rows' => $historyRows,
            'window_label' => $label($firstWindowKey).' – '.$label($cutoff),
            'pattern_months' => $pattern['months'] ?? [],
        ];
    }

    public static function mapForecastRealizationRows(array $rows, int $year = 2026): array
    {
        $periods = [];
        for ($month = 1; $month <= 12; $month++) {
            $periods[] = sprintf('%04d-%02d', $year, $month);
        }
        $monthData = array_fill_keys($periods, 0.0);
        foreach ($rows as $row) {
            $month = trim((string) ($row['sales_month'] ?? ''));
            if (! array_key_exists($month, $monthData)) {
                continue;
            }
            if (! is_numeric($row['quantity_kg'] ?? null)) {
                throw new \RuntimeException('BigQuery mengembalikan kuantitas realisasi yang tidak valid.');
            }
            $monthData[$month] += (float) $row['quantity_kg'];
        }

        return $monthData;
    }

    public static function selectForecastComparisonTotals(array $comparisonChart, ?string $period): array
    {
        $forecastValues = $comparisonChart['forecast_all'] ?? $comparisonChart['forecast'] ?? [];
        $realizationValues = $comparisonChart['realization_all'] ?? $comparisonChart['realization'] ?? [];
        $realizationAvailable = ! empty($comparisonChart['realization_available']);

        if ($period !== null
            && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $parts)
            && (int) $parts[1] === (int) ($comparisonChart['year'] ?? 0)) {
            $monthIndex = (int) $parts[2] - 1;

            return [
                'forecast' => (float) ($forecastValues[$monthIndex] ?? 0),
                'realization' => $realizationAvailable
                    ? (float) ($realizationValues[$monthIndex] ?? 0)
                    : null,
            ];
        }

        return [
            'forecast' => (float) ($comparisonChart['forecast_total'] ?? array_sum($forecastValues)),
            'realization' => $realizationAvailable
                ? (float) ($comparisonChart['realization_total'] ?? array_sum($realizationValues))
                : null,
        ];
    }

    public static function buildForecastEvaluation(
        float $forecastQuantity,
        ?float $realizationQuantity,
        string $productUnit,
        string $unavailableMessage
    ): array {
        $evaluation = [
            'forecast_quantity' => $forecastQuantity,
            'realization_quantity' => $realizationQuantity,
            'product_unit' => $productUnit,
        ];
        if ($realizationQuantity === null) {
            return array_merge($evaluation, [
                'difference' => null,
                'error_percentage' => null,
                'evaluation' => 'Tidak tersedia',
                'insight' => $unavailableMessage,
            ]);
        }

        return array_merge(
            $evaluation,
            self::calculateEvaluationMetrics($forecastQuantity, $realizationQuantity)
        );
    }

    private static function validateDateFilter(?string $date): ?string
    {
        if ($date === null || ! preg_match('/^(\d{4})-(\d{2})$/', $date, $parts)) {
            return null;
        }

        return (int) $parts[2] >= 1 && (int) $parts[2] <= 12 ? $date : null;
    }

    public static function storeSalesHistory(array $post, int $userId): int
    {
        $productId = (int) ($post['product_id'] ?? 0);
        $customer = trim((string) ($post['customer_name'] ?? '')) ?: 'Pelanggan Umum';
        $saleMonth = trim((string) ($post['sale_month'] ?? date('Y-m')));
        if (! preg_match('/^\d{4}-\d{2}$/', $saleMonth)) {
            $saleMonth = date('Y-m');
        }
        $qty = max(0.0, (float) ($post['quantity'] ?? 0));
        $unitPrice = max(0.0, (float) ($post['unit_price'] ?? 0));
        $docType = in_array($post['doc_type'] ?? 'history', ['history', 'quotation', 'sales_order'], true)
            ? (string) $post['doc_type']
            : 'history';
        $notes = trim((string) ($post['notes'] ?? ''));

        if ($productId <= 0 || $qty <= 0) {
            throw new \InvalidArgumentException('Produk dan kuantitas penjualan harus diisi (> 0).');
        }

        $prefix = match ($docType) {
            'quotation' => 'QT',
            'sales_order' => 'SO',
            default => 'SLS',
        };
        $status = match ($docType) {
            'quotation' => 'quotation',
            'sales_order' => 'confirmed_so',
            default => 'fulfilled',
        };
        $seq = (int) (Database::selectOne('SELECT COUNT(*) as c FROM sales_histories')['c'] ?? 0) + 1;
        $docNumber = $prefix.'-'.str_replace('-', '', $saleMonth).'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        $id = Database::insert('sales_histories', [
            'doc_number' => $docNumber,
            'doc_type' => $docType,
            'customer_name' => $customer,
            'product_id' => $productId,
            'sale_month' => $saleMonth,
            'sale_date' => $saleMonth.'-15',
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'total_amount' => round($qty * $unitPrice, 2),
            'status' => $status,
            'notes' => $notes,
            'created_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        Database::insert('audit_logs', [
            'user_id' => $userId,
            'action' => 'CREATE_SALES_DATA',
            'module' => 'Forecast Sales',
            'description' => "Mencatat {$docNumber} ({$customer}) periode {$saleMonth} sebesar {$qty}.",
            'ip_address' => '127.0.0.1',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $id;
    }

    public static function updateSalesStatus(int $id, string $newStatus, int $userId): void
    {
        if (! in_array($newStatus, ['quotation', 'confirmed_so', 'fulfilled'], true)) {
            throw new \InvalidArgumentException('Status tidak valid.');
        }
        Database::update('sales_histories', ['status' => $newStatus], 'id = :id', ['id' => $id]);
    }

    public static function deleteSalesHistory(int $id, int $userId): void
    {
        Database::statement('DELETE FROM sales_histories WHERE id = :id', ['id' => $id]);
    }

    public static function generateForecast(array $post, int $userId, ?BigQueryService $bigQueryService = null): array
    {
        $year = (int) ($post['forecast_year'] ?? date('Y'));
        $productId = (int) ($post['product_id'] ?? 0);
        $startMonth = max(1, min(12, (int) ($post['start_month'] ?? 1)));
        $horizonMonths = max(1, min(12, (int) ($post['horizon_months'] ?? 12)));
        $keepOtherMonths = ! isset($post['keep_other_months']) || (string) $post['keep_other_months'] !== '0';

        $shortMonths = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $endAbsMonth = ($year * 12) + ($startMonth - 1) + ($horizonMonths - 1);
        $endYear = (int) floor($endAbsMonth / 12);
        $endMonth = ($endAbsMonth % 12) + 1;
        $targetRangeLabel = $horizonMonths === 1
            ? $shortMonths[$startMonth].' '.$year
            : ($endYear === $year
                ? $shortMonths[$startMonth].' – '.$shortMonths[$endMonth].' '.$year
                : $shortMonths[$startMonth].' '.$year.' – '.$shortMonths[$endMonth].' '.$endYear);

        if ($productId > 0) {
            SalesForecastService::generateForecast12Months(
                $productId,
                $year,
                $userId,
                null,
                null,
                true,
                $startMonth,
                $horizonMonths,
                $keepOtherMonths
            );

            return [
                'count' => 1,
                'bq_count' => 0,
                'local_count' => 1,
                'period_label' => null,
                'horizon_months' => $horizonMonths,
                'target_range_label' => $targetRangeLabel,
            ];
        }

        // 1. Ambil seluruh produk jadi dari master
        $products = Database::select('SELECT id, code, name FROM products ORDER BY id ASC');
        $productIdsByNormalizedCode = [];
        $allCodes = [];
        foreach ($products as $prod) {
            $normCode = BigQueryService::normalizeSalesProductCode((string) ($prod['code'] ?? ''));
            if ($normCode !== '') {
                $productIdsByNormalizedCode[$normCode][] = (int) $prod['id'];
                $allCodes[$normCode] = $normCode;
            }
        }

        // 2. Ambil agregasi seluruh penjualan aktual per produk per bulan dari BigQuery hingga cutoff bulan selesai terakhir
        $cutoffMonth = ForecastSeriesService::lastCompleteMonth();
        $cutoffEndExclusive = ForecastSeriesService::cutoffEndDateExclusive($cutoffMonth);
        $bqMonthlyByProductId = [];
        $bqPeriodLabel = null;
        if ($allCodes !== []) {
            try {
                $bq = $bigQueryService ?? new BigQueryService;
                $range = $bq->getSalesHistoryDateRange(null, null);
                $bqStart = (string) ($range['start_date'] ?? '');
                if ($bqStart !== '' && $bqStart < $cutoffEndExclusive) {
                    $bqPeriodLabel = date('d M Y', strtotime($bqStart)).' – '.ForecastSeriesService::formatMonthLabel($cutoffMonth);
                    $bqRows = $bq->getSalesHistoryByProductsAndMonth(array_values($allCodes), $bqStart, $cutoffEndExclusive);
                    foreach ($bqRows as $row) {
                        $normCode = BigQueryService::normalizeSalesProductCode((string) ($row['product_number'] ?? ''));
                        $monthKey = (string) ($row['sales_month'] ?? '');
                        $qty = max(0.0, (float) ($row['quantity_kg'] ?? 0));
                        if ($normCode === '' || $monthKey === '' || $monthKey > $cutoffMonth || $qty <= 0 || ! isset($productIdsByNormalizedCode[$normCode])) {
                            continue;
                        }
                        foreach ($productIdsByNormalizedCode[$normCode] as $pid) {
                            $bqMonthlyByProductId[$pid][$monthKey] = ($bqMonthlyByProductId[$pid][$monthKey] ?? 0.0) + $qty;
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log('BigQuery tidak tersedia saat generateForecast batch, fallback ke data lokal: '.$e->getMessage());
            }
        }

        // 3. Gabungkan dengan produk yang punya data penjualan / SO lokal (dibatasi <= cutoffMonth)
        $localAggRows = Database::select("
            SELECT product_id, sale_month, status, SUM(quantity) as qty
            FROM sales_histories
            WHERE status IN ('fulfilled', 'confirmed_so')
              AND sale_month <= :cutoff
            GROUP BY product_id, sale_month, status
            ORDER BY sale_month ASC
        ", ['cutoff' => $cutoffMonth]);
        $localFulfilledByPid = [];
        $localSoByPid = [];
        foreach ($localAggRows as $lr) {
            $pid = (int) ($lr['product_id'] ?? 0);
            $mKey = (string) ($lr['sale_month'] ?? '');
            $qty = max(0.0, (float) ($lr['qty'] ?? 0));
            if ($pid <= 0 || $mKey === '' || $qty <= 0) {
                continue;
            }
            if (($lr['status'] ?? '') === 'confirmed_so') {
                $localSoByPid[$pid][$mKey] = ($localSoByPid[$pid][$mKey] ?? 0.0) + $qty;
            } else {
                $localFulfilledByPid[$pid][$mKey] = ($localFulfilledByPid[$pid][$mKey] ?? 0.0) + $qty;
            }
        }

        $productsById = [];
        foreach ($products as $prod) {
            $productsById[(int) $prod['id']] = $prod;
        }

        $targetProductIds = [];
        foreach (array_keys($bqMonthlyByProductId) as $pid) {
            $targetProductIds[(int) $pid] = true;
        }
        foreach (array_keys($localFulfilledByPid) as $pid) {
            $targetProductIds[(int) $pid] = true;
        }
        foreach (array_keys($localSoByPid) as $pid) {
            $targetProductIds[(int) $pid] = true;
        }

        if ($targetProductIds === []) {
            throw new \RuntimeException('Belum ada data riwayat penjualan aktual BigQuery maupun SO lokal untuk di-forecast.');
        }

        // 4. Susun daftar bulan target & panggil AI Gemini secara batch (hemat token: 20-35 produk/request)
        $targetMonthKeys = [];
        for ($step = 0; $step < $horizonMonths; $step++) {
            $absMonth = ($year * 12) + ($startMonth - 1) + $step;
            $yr = (int) floor($absMonth / 12);
            $m = ($absMonth % 12) + 1;
            $targetMonthKeys[] = sprintf('%04d-%02d', $yr, $m);
        }

        $firstTargetMonth = $targetMonthKeys[0] ?? sprintf('%04d-%02d', $year, $startMonth);
        $overridesByCode = ForecastSeriesService::loadActiveOverrides($firstTargetMonth);

        $geminiInputProducts = [];
        $overrideByPid = [];
        foreach (array_keys($targetProductIds) as $pid) {
            $bqMap = $bqMonthlyByProductId[$pid] ?? [];
            $soMap = $localSoByPid[$pid] ?? [];
            $fulMap = $localFulfilledByPid[$pid] ?? [];
            $monthKeys = array_unique(array_merge(array_keys($bqMap), array_keys($soMap), array_keys($fulMap)));
            sort($monthKeys);
            $combinedHistory = [];
            foreach ($monthKeys as $mk) {
                if ($mk > $cutoffMonth) {
                    continue;
                }
                $bqQ = (float) ($bqMap[$mk] ?? 0);
                $soQ = (float) ($soMap[$mk] ?? 0);
                $fulQ = (float) ($fulMap[$mk] ?? 0);
                $val = $bqQ > 0 ? ($bqQ + $soQ) : ($fulQ + $soQ);
                if ($val > 0) {
                    $combinedHistory[$mk] = $val;
                }
            }
            if ($combinedHistory === []) {
                continue;
            }
            $prodInfo = $productsById[$pid] ?? ['code' => '', 'name' => 'Produk #'.$pid, 'unit' => 'Kg'];
            $normCode = BigQueryService::normalizeSalesProductCode((string) ($prodInfo['code'] ?? ''));
            $prodOverride = $normCode !== '' ? ($overridesByCode[$normCode] ?? null) : null;
            $overrideByPid[$pid] = $prodOverride;

            // FASE 2: Klasifikasikan dulu; hanya smooth, new, dan intermittent yang dikirim ke Gemini
            $series = ForecastSeriesService::buildSeries($combinedHistory, $cutoffMonth);
            $cls = ForecastSeriesService::classify($series, $prodOverride, $firstTargetMonth);
            if (! $cls['send_to_gemini']) {
                continue;
            }

            $geminiInputProducts[] = [
                'id' => $pid,
                'code' => (string) ($prodInfo['code'] ?? ''),
                'name' => (string) ($prodInfo['name'] ?? ''),
                'unit' => (string) ($prodInfo['unit'] ?? 'Kg'),
                'history' => $combinedHistory,
            ];
        }

        $geminiBatch = GeminiService::forecastSalesBatch(
            $geminiInputProducts,
            $targetMonthKeys,
            null,
            null,
            $cutoffMonth,
            $overridesByCode
        );
        $geminiForecastsByPid = $geminiBatch['forecasts'] ?? [];
        $geminiModel = (string) ($geminiBatch['model'] ?? '');
        $geminiQuotaLimited = ! empty($geminiBatch['quota_limited']);
        $geminiError = $geminiBatch['error'] ?? null;

        $count = 0;
        $bqCount = 0;
        $localOnlyCount = 0;
        $geminiCount = 0;
        $fallbackCount = 0;
        $statusCounts = [
            ForecastSeriesService::STATUS_SMOOTH => 0,
            ForecastSeriesService::STATUS_INTERMITTENT => 0,
            ForecastSeriesService::STATUS_NEW => 0,
            ForecastSeriesService::STATUS_DORMANT => 0,
            ForecastSeriesService::STATUS_INSUFFICIENT => 0,
        ];
        Database::beginTransaction();
        try {
            foreach (array_keys($targetProductIds) as $pid) {
                $bqSeries = $bqMonthlyByProductId[$pid] ?? [];
                $geminiOverride = isset($geminiForecastsByPid[$pid])
                    ? [
                        'months' => $geminiForecastsByPid[$pid]['months'],
                        'reason' => $geminiForecastsByPid[$pid]['reason'] ?? '',
                        'model' => $geminiModel,
                    ]
                    : ['months' => []];
                $genResult = SalesForecastService::generateForecast12Months(
                    $pid,
                    $year,
                    $userId,
                    $bqSeries,
                    $bqPeriodLabel,
                    false,
                    $startMonth,
                    $horizonMonths,
                    $keepOtherMonths,
                    $geminiOverride,
                    $cutoffMonth,
                    $overrideByPid[$pid] ?? null
                );
                $genStatus = (string) ($genResult['status'] ?? ForecastSeriesService::STATUS_SMOOTH);
                if (isset($statusCounts[$genStatus])) {
                    $statusCounts[$genStatus]++;
                }
                if (! empty($genResult['skipped'])) {
                    continue;
                }
                $count++;
                if ($bqSeries !== []) {
                    $bqCount++;
                } else {
                    $localOnlyCount++;
                }
                if (! empty($genResult['used_gemini'])) {
                    $geminiCount++;
                } else {
                    $fallbackCount++;
                }
            }

            $engineSummary = $geminiCount > 0
                ? "AI Gemini ({$geminiModel}: {$geminiCount} produk".($fallbackCount > 0 ? ", fallback {$fallbackCount} produk" : '').')'
                : "fallback statistik ({$fallbackCount} produk)";
            $sourceSummary = $bqCount > 0
                ? sprintf(
                    'BigQuery (%s, %d produk)%s',
                    $bqPeriodLabel ?? 'seluruh histori',
                    $bqCount,
                    $localOnlyCount > 0 ? " & {$localOnlyCount} produk dari SO/penjualan lokal" : ''
                )
                : "{$localOnlyCount} produk dari SO/penjualan lokal";

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'GENERATE_SALES_FORECAST',
                'module' => 'Forecast Sales',
                'description' => "Generate Forecast Sales {$horizonMonths} bulan ({$targetRangeLabel}) via {$engineSummary} untuk {$count} produk dari {$sourceSummary}.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        return [
            'count' => $count,
            'bq_count' => $bqCount,
            'local_count' => $localOnlyCount,
            'gemini_count' => $geminiCount,
            'fallback_count' => $fallbackCount,
            'gemini_model' => $geminiModel,
            'gemini_quota_limited' => $geminiQuotaLimited,
            'gemini_error' => $geminiError,
            'cutoff_month' => $cutoffMonth,
            'status_counts' => $statusCounts,
            'period_label' => $bqPeriodLabel,
            'horizon_months' => $horizonMonths,
            'target_range_label' => $targetRangeLabel,
        ];
    }

    public static function storeForecastManual(array $post, int $userId): int
    {
        $productId = (int) ($post['product_id'] ?? 0);
        $year = (int) ($post['forecast_year'] ?? date('Y'));
        if ($productId <= 0) {
            throw new \InvalidArgumentException('Silakan pilih produk terlebih dahulu.');
        }

        $months = [];
        $total = 0.0;
        for ($m = 1; $m <= 12; $m++) {
            $val = max(0.0, (float) ($post['m'.$m] ?? 0));
            $months['m'.$m] = $val;
            $total += $val;
        }

        $notes = trim((string) ($post['notes'] ?? 'Input Forecast Sales 12 Bulan manual'));
        $existing = Database::selectOne(
            'SELECT id FROM sales_forecasts WHERE product_id = :pid AND forecast_year = :yr',
            ['pid' => $productId, 'yr' => $year]
        );

        $payload = array_merge($months, [
            'product_id' => $productId,
            'forecast_year' => $year,
            'method' => 'manual',
            'total_12m_qty' => round($total, 2),
            'notes' => $notes,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        if ($existing) {
            Database::update('sales_forecasts', $payload, 'id = :id', ['id' => $existing['id']]);

            return (int) $existing['id'];
        }

        $payload['created_by'] = $userId;
        $payload['created_at'] = date('Y-m-d H:i:s');

        return Database::insert('sales_forecasts', $payload);
    }

    public static function updateForecastBulk(array $post, int $userId): int
    {
        $year = (int) ($post['forecast_year'] ?? 0);
        $mode = (string) ($post['mode'] ?? 'replace');
        $changes = $post['changes'] ?? [];
        if ($year < 2000 || $year > 2100 || ! in_array($mode, ['replace', 'add', 'subtract'], true) || ! is_array($changes)) {
            throw new \InvalidArgumentException('Pengaturan edit massal tidak valid.');
        }
        $userName = trim((string) ($_SESSION['user_name'] ?? ''));
        if ($userName === '' || mb_strlen($userName, 'UTF-8') > 120) {
            throw new \RuntimeException('Identitas pengguna tidak tersedia untuk mencatat perubahan Forecast.');
        }

        $validProducts = [];
        foreach (Database::select('SELECT id FROM products') as $product) {
            $validProducts[(int) $product['id']] = true;
        }
        $updates = [];
        foreach ($changes as $productId => $monthChanges) {
            $productId = (int) $productId;
            if (! isset($validProducts[$productId]) || ! is_array($monthChanges)) {
                throw new \InvalidArgumentException('Produk pada perubahan Forecast tidak valid.');
            }
            $normalized = [];
            foreach ($monthChanges as $monthKey => $rawValue) {
                if (! preg_match('/^m(?:[1-9]|1[0-2])$/', (string) $monthKey) || ! is_scalar($rawValue)) {
                    throw new \InvalidArgumentException('Bulan pada perubahan Forecast tidak valid.');
                }
                $rawValue = trim((string) $rawValue);
                if ($rawValue === '') continue;
                if (! is_numeric($rawValue) || (float) $rawValue < 0 || (float) $rawValue > 999999999) {
                    throw new \InvalidArgumentException('Nilai Forecast harus berupa angka dari 0 hingga 999.999.999.');
                }
                $normalized[$monthKey] = (float) $rawValue;
            }
            if ($normalized !== []) $updates[$productId] = $normalized;
        }
        if ($updates === []) {
            throw new \InvalidArgumentException('Masukkan setidaknya satu nilai perubahan Forecast.');
        }

        Database::beginTransaction();
        try {
            $changedCells = 0;
            foreach ($updates as $productId => $monthChanges) {
                $existing = Database::selectOne(
                    'SELECT * FROM sales_forecasts WHERE product_id = :product AND forecast_year = :year ORDER BY id ASC LIMIT 1',
                    ['product' => $productId, 'year' => $year]
                );
                $months = [];
                for ($month = 1; $month <= 12; $month++) {
                    $monthKey = 'm'.$month;
                    $months[$monthKey] = (float) ($existing[$monthKey] ?? 0);
                    if (! array_key_exists($monthKey, $monthChanges)) continue;
                    $value = $monthChanges[$monthKey];
                    if ($mode === 'add') $value = $months[$monthKey] + $value;
                    if ($mode === 'subtract') $value = $months[$monthKey] - $value;
                    if ($value < 0 || $value > 999999999) {
                        throw new \InvalidArgumentException('Hasil perubahan Forecast harus berada di antara 0 hingga 999.999.999. Periksa nilai produk ID '.$productId.', bulan '.$month.'.');
                    }
                    $months[$monthKey] = round($value, 2);
                    $changedCells++;
                }
                $payload = array_merge($months, [
                    'product_id' => $productId,
                    'forecast_year' => $year,
                    'method' => 'manual',
                    'total_12m_qty' => round(array_sum($months), 2),
                    'notes' => 'Diperbarui melalui edit Forecast',
                    'updated_by_name' => $userName,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if ($existing) {
                    Database::update('sales_forecasts', $payload, 'id = :id', ['id' => $existing['id']]);
                } else {
                    $payload['created_by'] = $userId;
                    $payload['created_at'] = date('Y-m-d H:i:s');
                    Database::insert('sales_forecasts', $payload);
                }
            }
            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'BULK_UPDATE_FORECAST',
                'module' => 'Forecast Sales',
                'description' => "Edit massal Forecast tahun {$year}: {$changedCells} nilai bulan pada ".count($updates).' produk (mode '.$mode.').',
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Database::commit();
            return $changedCells;
        } catch (\Throwable $exception) {
            Database::rollBack();
            throw $exception;
        }
    }

    public static function deleteForecast(int $id, int $userId): void
    {
        Database::statement('DELETE FROM sales_forecasts WHERE id = :id', ['id' => $id]);
    }

    public static function deleteAllSalesForecastData(int $userId): array
    {
        Database::beginTransaction();
        try {
            $deletedSales = Database::delete('sales_histories', '1 = 1');
            $deletedForecasts = Database::delete('sales_forecasts', '1 = 1');

            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'DELETE_ALL_SALES_FORECAST_DATA',
                'module' => 'Forecast Sales',
                'description' => "Menghapus {$deletedSales} data kebutuhan/penjualan dan {$deletedForecasts} data forecast.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();

            return ['sales' => $deletedSales, 'forecasts' => $deletedForecasts];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function deleteSalesForecastByPeriod(array $post, int $userId): array
    {
        $year = (int) ($post['delete_year'] ?? $post['year'] ?? 0);
        if ($year < 2000 || $year > 2100) {
            throw new \InvalidArgumentException('Tahun yang dipilih tidak valid.');
        }

        $scope = ($post['delete_scope'] ?? 'months') === 'year' ? 'year' : 'months';
        $target = in_array($post['delete_target'] ?? 'both', ['both', 'forecast', 'sales'], true)
            ? (string) $post['delete_target']
            : 'both';

        $selectedMonths = [];
        if ($scope === 'year') {
            $selectedMonths = range(1, 12);
        } else {
            $rawMonths = $post['delete_months'] ?? [];
            if (! is_array($rawMonths)) {
                $rawMonths = [$rawMonths];
            }
            foreach ($rawMonths as $rawMonth) {
                $m = (int) $rawMonth;
                if ($m >= 1 && $m <= 12) {
                    $selectedMonths[$m] = $m;
                }
            }
            ksort($selectedMonths);
            $selectedMonths = array_values($selectedMonths);
            if ($selectedMonths === []) {
                throw new \InvalidArgumentException('Pilih minimal satu bulan yang ingin dihapus.');
            }
        }

        $shortMonths = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $periodLabel = $scope === 'year'
            ? "seluruh tahun {$year} (Jan–Des)"
            : implode(', ', array_map(static fn (int $m): string => $shortMonths[$m], $selectedMonths))." {$year}";

        $deletedForecasts = 0;
        $deletedSales = 0;

        Database::beginTransaction();
        try {
            if ($target === 'both' || $target === 'forecast') {
                if ($scope === 'year') {
                    $deletedForecasts = Database::delete(
                        'sales_forecasts',
                        'forecast_year = :year',
                        ['year' => $year]
                    );
                } else {
                    $forecastRows = Database::select(
                        'SELECT * FROM sales_forecasts WHERE forecast_year = :year',
                        ['year' => $year]
                    );
                    $now = date('Y-m-d H:i:s');
                    foreach ($forecastRows as $row) {
                        $hadSelectedValue = false;
                        $updatePayload = [];
                        foreach ($selectedMonths as $m) {
                            $col = 'm'.$m;
                            if ((float) ($row[$col] ?? 0) > 0) {
                                $hadSelectedValue = true;
                                $deletedForecasts++;
                            }
                            $updatePayload[$col] = 0.0;
                        }
                        if (! $hadSelectedValue) {
                            continue;
                        }
                        $remainingTotal = 0.0;
                        for ($m = 1; $m <= 12; $m++) {
                            $col = 'm'.$m;
                            $val = array_key_exists($col, $updatePayload)
                                ? 0.0
                                : max(0.0, (float) ($row[$col] ?? 0));
                            $remainingTotal += $val;
                        }
                        if ($remainingTotal <= 0.0) {
                            Database::delete('sales_forecasts', 'id = :id', ['id' => (int) $row['id']]);
                        } else {
                            $updatePayload['total_12m_qty'] = round($remainingTotal, 2);
                            $updatePayload['updated_at'] = $now;
                            Database::update('sales_forecasts', $updatePayload, 'id = :id', ['id' => (int) $row['id']]);
                        }
                    }
                }
            }

            if ($target === 'both' || $target === 'sales') {
                $placeholders = [];
                $params = [];
                foreach ($selectedMonths as $idx => $m) {
                    $key = 'p'.$idx;
                    $placeholders[] = ':'.$key;
                    $params[$key] = sprintf('%04d-%02d', $year, $m);
                }
                $deletedSales = Database::delete(
                    'sales_histories',
                    'sale_month IN ('.implode(', ', $placeholders).')',
                    $params
                );
            }

            $targetLabel = match ($target) {
                'forecast' => 'Forecast',
                'sales' => 'Kebutuhan Sales',
                default => 'Forecast & Kebutuhan Sales',
            };
            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'DELETE_SALES_FORECAST_PERIOD',
                'module' => 'Forecast Sales',
                'description' => "Menghapus {$targetLabel} untuk {$periodLabel} ({$deletedForecasts} data forecast, {$deletedSales} data kebutuhan sales).",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            Database::commit();

            return [
                'year' => $year,
                'scope' => $scope,
                'target' => $target,
                'period_label' => $periodLabel,
                'forecasts' => $deletedForecasts,
                'sales' => $deletedSales,
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }
}
