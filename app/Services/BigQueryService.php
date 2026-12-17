<?php

namespace App\Services;

use App\Config\AppConfig;
use Google\Cloud\Core\Exception\ServiceException as GoogleServiceException;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use Google\Cloud\BigQuery\BigQueryClient;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\NetworkException as GuzzleNetworkException;
use Throwable;

class BigQueryService
{
    private const SALES_HISTORY_CACHE_TTL_SECONDS = 300;

    public const FINISH_GOOD_STOCK_SNAPSHOT_DATE = '2026-11-30';

    private const QUERY_MAX_ATTEMPTS = 3;

    private bool $bypassQueryCache = false;

    private const QUERY_RETRY_BASE_DELAY_MS = 250;

    private const RETRYABLE_CURL_ERROR_CODES = [5, 6, 7, 35, 52, 55, 56, 92];

    private const SALES_HISTORY_SORT_EXPRESSIONS = [
        'product-asc' => "LOWER(NULLIF(TRIM(CAST(PRODUCT_NAME AS STRING)), '')) ASC NULLS LAST",
        'product-desc' => "LOWER(NULLIF(TRIM(CAST(PRODUCT_NAME AS STRING)), '')) DESC NULLS LAST",
        'customer-asc' => "LOWER(NULLIF(TRIM(CAST(CUSTOMER_NAME AS STRING)), '')) ASC NULLS LAST",
        'customer-desc' => "LOWER(NULLIF(TRIM(CAST(CUSTOMER_NAME AS STRING)), '')) DESC NULLS LAST",
        'quantity-asc' => 'SAFE_CAST(QTY_DELIVERED_KG AS FLOAT64) ASC NULLS LAST',
        'quantity-desc' => 'SAFE_CAST(QTY_DELIVERED_KG AS FLOAT64) DESC NULLS LAST',
        'revenue-asc' => 'SAFE_CAST(NET_REVENUE AS FLOAT64) ASC NULLS LAST',
        'revenue-desc' => 'SAFE_CAST(NET_REVENUE AS FLOAT64) DESC NULLS LAST',
    ];

    protected BigQueryClient $client;

    protected string $projectId;

    protected string $dataset;

    const BQ_TABLE = '`lautan-luas-big-data-project1.shared_view.VW_COPA_DIST_LTL`';

    public function __construct()
    {
        $this->projectId = (string) AppConfig::get('BIGQUERY_PROJECT_ID', '');
        $this->dataset = (string) AppConfig::get('BIGQUERY_DATASET', 'shared_view');

        if ($this->projectId === '') {
            throw new \RuntimeException(
                'BIGQUERY_PROJECT_ID belum dikonfigurasi di file .env.'
            );
        }

        $keyFile = (string) AppConfig::get(
            'GOOGLE_CLOUD_KEY_FILE',
            'storage/app/credentials/bigquery-key.json'
        );

        // Ubah path relatif menjadi path absolut dari root project
        if (! str_starts_with($keyFile, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $keyFile)) {
            $keyFile = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.
                str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $keyFile);
        }

        if (! file_exists($keyFile)) {
            throw new \RuntimeException(
                'File kredensial BigQuery tidak ditemukan: '.$keyFile
            );
        }

        $caBundle = dirname(__DIR__, 2).'/storage/app/certs/cacert.pem';

        if (! is_file($caBundle)) {
            throw new \RuntimeException(
                'File CA Bundle tidak ditemukan: '.$caBundle
            );
        }

        // Membuat Guzzle Client dengan verifikasi SSL aktif.
        $httpClient = new Client([
            'verify' => $caBundle,
            'connect_timeout' => 20,
            'timeout' => 120,
        ]);

        // Membuat HTTP handler menggunakan Guzzle Client.
        $httpHandler = HttpHandlerFactory::build($httpClient);

        // Menggunakan handler yang sama untuk BigQuery REST dan autentikasi.
        $this->client = new BigQueryClient([
            'projectId' => $this->projectId,
            'keyFilePath' => $keyFile,
            'httpHandler' => $httpHandler,
            'authHttpHandler' => $httpHandler,
        ]);

    }

    public function setBypassQueryCache(bool $bypass): void
    {
        $this->bypassQueryCache = $bypass;
    }

    public function clearSalesHistoryAggregateCache(): int
    {
        $cacheDirectory = dirname(__DIR__, 2).DIRECTORY_SEPARATOR
            .'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache'
            .DIRECTORY_SEPARATOR.'sales-history';
        if (! is_dir($cacheDirectory)) {
            return 0;
        }
        $deleted = 0;
        foreach (glob($cacheDirectory.DIRECTORY_SEPARATOR.'*.json') ?: [] as $filePath) {
            if (is_file($filePath) && @unlink($filePath)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Load only the approved Finished Good stock snapshot. This query is kept
     * separate from the Sales History query methods and uses the same client.
     *
     * @return array<int, array{MATERIAL:string|null,MAT_DESC:string|null,TOTAL_STOCK:string|null,UOM:string|null,AS_OF_DATE:string|null}>
     */
    public function getFinishGoodStockSnapshot(): array
    {
        $sql = <<<'SQL'
            SELECT
                CAST(MATERIAL AS STRING) AS MATERIAL,
                CAST(MAT_DESC AS STRING) AS MAT_DESC,
                SUM(SAFE_CAST(TOTAL_STOCK AS FLOAT64)) AS TOTAL_STOCK,
                CAST(UOM AS STRING) AS UOM,
                FORMAT_DATE('%F', SAFE_CAST(AS_OF_DATE AS DATE)) AS AS_OF_DATE
            FROM `lautan-luas-big-data-project1.shared_view.VW_STOCK_AGING`
            WHERE CAST(VAL_CLASS AS STRING) = @valuation_class
              AND SAFE_CAST(AS_OF_DATE AS DATE) = CAST(@snapshot_date AS DATE)
            GROUP BY 1, 2, 4, 5
            ORDER BY MATERIAL
        SQL;

        return $this->query($sql, [
            'valuation_class' => '3800',
            'snapshot_date' => self::FINISH_GOOD_STOCK_SNAPSHOT_DATE,
        ], 'finish_good_stock_snapshot');
    }

    /**
     * Load the Raw Material stock for the same approved snapshot used by
     * Finished Goods. Keep this query separate from both existing query paths.
     *
     * @return array<int, array{MATERIAL:string|null,MAT_DESC:string|null,TOTAL_STOCK:string|null,UOM:string|null,AS_OF_DATE:string|null}>
     */
    public function getRawMaterialStockSnapshot(): array
    {
        $sql = <<<'SQL'
            SELECT
                CAST(MATERIAL AS STRING) AS MATERIAL,
                CAST(MAT_DESC AS STRING) AS MAT_DESC,
                SUM(SAFE_CAST(TOTAL_STOCK AS FLOAT64)) AS TOTAL_STOCK,
                CAST(UOM AS STRING) AS UOM,
                FORMAT_DATE('%F', SAFE_CAST(AS_OF_DATE AS DATE)) AS AS_OF_DATE
            FROM `lautan-luas-big-data-project1.shared_view.VW_STOCK_AGING`
            WHERE CAST(VAL_CLASS AS STRING) = @valuation_class
              AND SAFE_CAST(AS_OF_DATE AS DATE) = CAST(@snapshot_date AS DATE)
            GROUP BY 1, 2, 4, 5
            ORDER BY MATERIAL
        SQL;

        return $this->query($sql, [
            'valuation_class' => '1100',
            'snapshot_date' => self::FINISH_GOOD_STOCK_SNAPSHOT_DATE,
        ], 'raw_material_stock_snapshot');
    }

    // =========================================================
    // RAW QUERY HELPER
    // =========================================================
    public function query(string $sql, array $params = [], string $operation = 'query'): array
    {
        $startedAt = microtime(true);
        $operation = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $operation) ?: 'query';
        $diagnosticId = 'untracked';
        if (preg_match('/\.([a-f0-9]{16})$/i', $operation, $matches)) {
            $diagnosticId = $matches[1];
            $operation = substr($operation, 0, -strlen($matches[0]));
        }

        $attempts = 0;
        try {
            // Reuse the generated BigQuery request ID for every retry attempt.
            $queryJobConfig = $this->client->query($sql);
            $queryJobConfig->useLegacySql(false);
            $queryJobConfig->useQueryCache(! $this->bypassQueryCache);

            if (! empty($params)) {
                $queryJobConfig->parameters($params);
            }

            [$rows, $skipped] = $this->retryTransientQuery(
                function () use ($queryJobConfig): array {
                    $queryResults = $this->client->runQuery($queryJobConfig, [
                        'maxResults' => 10000,
                        'timeoutMs' => 7000,
                        'maxRetries' => 1,
                    ]);

                    $rows = [];
                    $skipped = 0;
                    foreach ($queryResults as $row) {
                        try {
                            $safeRow = [];
                            foreach ($row as $key => $value) {
                                try {
                                    if ($value === null) {
                                        $safeRow[$key] = null;
                                    } elseif (is_object($value) && method_exists($value, 'get')) {
                                        $safeRow[$key] = (string) $value->get();
                                    } elseif (is_object($value)) {
                                        $safeRow[$key] = (string) $value;
                                    } else {
                                        $safeRow[$key] = (string) $value;
                                    }
                                } catch (Throwable $cellErr) {
                                    $safeRow[$key] = null;
                                    error_log("BigQuery cell parse error [{$key}]: ".$cellErr->getMessage());
                                }
                            }
                            $rows[] = $safeRow;
                        } catch (Throwable $e) {
                            $skipped++;
                            error_log('BigQuery row skipped: '.$e->getMessage());
                        }
                    }

                    return [$rows, $skipped];
                },
                $operation,
                $diagnosticId,
                $attempts
            );

            $durationMs = (microtime(true) - $startedAt) * 1000;
            error_log(sprintf(
                'BigQuery request_id=%s operation=%s duration_ms=%.1f attempts=%d returned_rows=%d skipped_rows=%d',
                $diagnosticId,
                $operation,
                $durationMs,
                $attempts,
                count($rows),
                $skipped
            ));

            return $rows;
        } catch (\Throwable $e) {
            $durationMs = (microtime(true) - $startedAt) * 1000;
            error_log(sprintf(
                'BigQuery request_id=%s operation=%s failed duration_ms=%.1f attempts=%d error=%s',
                $diagnosticId,
                $operation,
                $durationMs,
                $attempts,
                $e->getMessage()
            ));

            throw $e;
        }
    }

    protected function retryTransientQuery(
        callable $queryAttempt,
        string $operation,
        string $diagnosticId,
        int &$attempts
    ): mixed {
        for ($attempt = 1; $attempt <= self::QUERY_MAX_ATTEMPTS; $attempt++) {
            $attempts = $attempt;
            $attemptStartedAt = microtime(true);

            try {
                return $queryAttempt();
            } catch (Throwable $e) {
                $attemptDurationMs = (microtime(true) - $attemptStartedAt) * 1000;
                $retryable = self::isRetryableTransportFailure($e);
                $hasRetry = $retryable && $attempt < self::QUERY_MAX_ATTEMPTS;
                $delayMs = $hasRetry
                    ? self::QUERY_RETRY_BASE_DELAY_MS * (2 ** ($attempt - 1))
                    : 0;
                $reason = substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 240);

                error_log(sprintf(
                    'BigQuery request_id=%s operation=%s attempt=%d/%d duration_ms=%.1f retry=%s delay_ms=%d cause=%s',
                    $diagnosticId,
                    $operation,
                    $attempt,
                    self::QUERY_MAX_ATTEMPTS,
                    $attemptDurationMs,
                    $hasRetry ? 'yes' : 'no',
                    $delayMs,
                    $reason
                ));

                if (! $hasRetry) {
                    throw $e;
                }

                $this->waitBeforeQueryRetry($delayMs);
            }
        }

        throw new \LogicException('BigQuery retry loop ended unexpectedly.');
    }

    protected function waitBeforeQueryRetry(int $delayMs): void
    {
        usleep($delayMs * 1000);
    }

    private static function isRetryableTransportFailure(Throwable $exception): bool
    {
        $pending = [$exception];
        while ($pending !== []) {
            $current = array_pop($pending);
            if ($current instanceof GoogleServiceException && $current->getServiceException() !== null) {
                $pending[] = $current->getServiceException();
            }

            if ($current instanceof GuzzleNetworkException
                && preg_match('/cURL error\s+(\d+)\b/i', $current->getMessage(), $matches) === 1) {
                return in_array((int) $matches[1], self::RETRYABLE_CURL_ERROR_CODES, true);
            }

            if ($current->getPrevious() !== null) {
                $pending[] = $current->getPrevious();
            }
        }

        return false;
    }

    public function getSalesHistoryDateRange(?string $diagnosticId = null, ?string $minStartDate = null): array
    {
        $whereClause = '';
        $params = [];
        if ($minStartDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $minStartDate) === 1) {
            $whereClause = ' WHERE DATA_DATE >= CAST(@min_start_date AS DATE)';
            $params['min_start_date'] = $minStartDate;
        }

        $rows = $this->query('
            SELECT
                CAST(MIN(DATA_DATE) AS STRING) AS start_date,
                CAST(MAX(DATA_DATE) AS STRING) AS end_date
            FROM '.self::BQ_TABLE.$whereClause, $params, self::diagnosticOperation('sales_history_date_range', $diagnosticId));

        return [
            'start_date' => $rows[0]['start_date'] ?? null,
            'end_date' => $rows[0]['end_date'] ?? null,
        ];
    }

    public function getSalesHistoryStatistics(array $filters, ?string $diagnosticId = null): array
    {
        [$whereClause, $params] = $this->buildSalesHistoryConditions($filters);

        return $this->query('
            WITH filtered_sales AS (
                SELECT
                    DATE_TRUNC(DATA_DATE, MONTH) AS sales_month,
                    QTY_DELIVERED_KG,
                    SALES_ORDER_NUMBER
                FROM '.self::BQ_TABLE."
                {$whereClause}
            )
            SELECT
                IF(
                    GROUPING(sales_month) = 1,
                    \"__TOTAL__\",
                    FORMAT_DATE(\"%Y-%m\", sales_month)
                ) AS period,
                CAST(SUM(QTY_DELIVERED_KG) / 1000 AS STRING) AS total_sales_tons,
                CAST(COUNT(DISTINCT NULLIF(TRIM(SALES_ORDER_NUMBER), \"\")) AS STRING) AS transaction_count
            FROM filtered_sales
            GROUP BY GROUPING SETS ((sales_month), ())
            ORDER BY period
        ", $params, self::diagnosticOperation('sales_history_statistics', $diagnosticId));
    }

    public function getSalesHistoryByProductAndMonth(
        string $productCode,
        string $startDate,
        string $endDateExclusive
    ): array {
        return $this->getSalesHistoryByProductsAndMonth([$productCode], $startDate, $endDateExclusive);
    }

    public function getSalesHistoryByProductsAndMonth(
        array $productCodes,
        string $startDate,
        string $endDateExclusive
    ): array {
        $normalizedCodes = [];
        foreach ($productCodes as $productCode) {
            $productCode = self::normalizeSalesProductCode((string) $productCode);
            if ($productCode !== '') {
                $normalizedCodes[$productCode] = $productCode;
            }
        }

        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $endDateExclusive);
        if ($normalizedCodes === [] || ! $start || $start->format('Y-m-d') !== $startDate
            || ! $end || $end->format('Y-m-d') !== $endDateExclusive || $start >= $end) {
            throw new \InvalidArgumentException('Filter kode produk atau rentang tanggal BigQuery tidak valid.');
        }

        $rows = [];
        $missingCodes = [];
        foreach (array_values($normalizedCodes) as $productCode) {
            $cachedRows = $this->readSalesHistoryAggregateCache($productCode, $startDate, $endDateExclusive);
            if ($cachedRows === null) {
                $missingCodes[] = $productCode;

                continue;
            }

            $rows = array_merge($rows, $cachedRows);
        }

        if ($missingCodes === []) {
            error_log(sprintf(
                'BigQuery sales history aggregate cache hit products=%d returned_rows=%d',
                count($normalizedCodes),
                count($rows)
            ));

            return $rows;
        }

        $productNumberExpression = 'COALESCE(
            NULLIF(REGEXP_REPLACE(TRIM(CAST(PRODUCT_NUMBER AS STRING)), r"^0+", ""), ""),
            "0"
        )';
        $fetchedRows = $this->query('
            SELECT
                '.$productNumberExpression.' AS product_number,
                FORMAT_DATE("%Y-%m", DATA_DATE) AS sales_month,
                CAST(COALESCE(SUM(QTY_DELIVERED_KG), 0) AS STRING) AS quantity_kg
            FROM '.self::BQ_TABLE.'
            WHERE DATA_DATE >= CAST(@period_start AS DATE)
                AND DATA_DATE < CAST(@period_end_exclusive AS DATE)
                AND PRODUCT_NUMBER IS NOT NULL
                AND TRIM(CAST(PRODUCT_NUMBER AS STRING)) <> ""
                AND '.$productNumberExpression.' IN UNNEST(@product_codes)
            GROUP BY 1, 2
            ORDER BY product_number, sales_month
        ', [
            'period_start' => $startDate,
            'period_end_exclusive' => $endDateExclusive,
            'product_codes' => $missingCodes,
        ], 'forecast_realization_aggregate');

        $fetchedRowsByProduct = array_fill_keys($missingCodes, []);
        foreach ($fetchedRows as $row) {
            $productCode = self::normalizeSalesProductCode((string) ($row['product_number'] ?? ''));
            if (! array_key_exists($productCode, $fetchedRowsByProduct)) {
                continue;
            }
            $fetchedRowsByProduct[$productCode][] = $row;
        }

        foreach ($fetchedRowsByProduct as $productCode => $productRows) {
            $this->writeSalesHistoryAggregateCache(
                (string) $productCode,
                $startDate,
                $endDateExclusive,
                $productRows
            );
            $rows = array_merge($rows, $productRows);
        }

        return $rows;
    }

    public static function normalizeSalesProductCode(string $productCode): string
    {
        $productCode = trim($productCode);
        if (preg_match('/^\d+$/', $productCode) === 1) {
            $productCode = ltrim($productCode, '0');

            return $productCode === '' ? '0' : $productCode;
        }

        return $productCode;
    }

    private function readSalesHistoryAggregateCache(
        string $productCode,
        string $startDate,
        string $endDateExclusive
    ): ?array {
        $cachePath = $this->salesHistoryAggregateCachePath($productCode, $startDate, $endDateExclusive);
        if (! is_file($cachePath) || (filesize($cachePath) ?: 0) > 1048576) {
            return null;
        }

        $cacheFile = @fopen($cachePath, 'rb');
        if ($cacheFile === false) {
            return null;
        }

        $locked = false;
        try {
            $locked = flock($cacheFile, LOCK_SH);
            if (! $locked) {
                return null;
            }
            $contents = stream_get_contents($cacheFile);
        } finally {
            if ($locked) {
                flock($cacheFile, LOCK_UN);
            }
            fclose($cacheFile);
        }

        try {
            $cache = json_decode((string) $contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            error_log('BigQuery sales history aggregate cache is invalid: '.$e->getMessage());

            return null;
        }

        if (! is_array($cache) || (int) ($cache['expires_at'] ?? 0) <= time()
            || ! is_array($cache['rows'] ?? null)) {
            return null;
        }

        foreach ($cache['rows'] as $row) {
            if (! is_array($row)
                || self::normalizeSalesProductCode((string) ($row['product_number'] ?? '')) !== $productCode
                || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($row['sales_month'] ?? ''))
                || ! is_numeric($row['quantity_kg'] ?? null)) {
                error_log('BigQuery sales history aggregate cache entry failed validation.');

                return null;
            }
        }

        return $cache['rows'];
    }

    private function writeSalesHistoryAggregateCache(
        string $productCode,
        string $startDate,
        string $endDateExclusive,
        array $rows
    ): void {
        $cachePath = $this->salesHistoryAggregateCachePath($productCode, $startDate, $endDateExclusive);
        $cacheDirectory = dirname($cachePath);
        if (! is_dir($cacheDirectory) && ! @mkdir($cacheDirectory, 0775, true) && ! is_dir($cacheDirectory)) {
            error_log('Unable to create BigQuery sales history aggregate cache directory.');

            return;
        }

        try {
            $contents = json_encode([
                'expires_at' => time() + self::SALES_HISTORY_CACHE_TTL_SECONDS,
                'rows' => $rows,
            ], JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            error_log('Unable to encode BigQuery sales history aggregate cache: '.$e->getMessage());

            return;
        }

        $cacheFile = @fopen($cachePath, 'c+b');
        if ($cacheFile === false) {
            error_log('Unable to open BigQuery sales history aggregate cache file.');

            return;
        }

        $locked = false;
        try {
            $locked = flock($cacheFile, LOCK_EX);
            if (! $locked || ! ftruncate($cacheFile, 0) || fseek($cacheFile, 0) !== 0) {
                error_log('Unable to lock or reset BigQuery sales history aggregate cache file.');

                return;
            }

            $bytesWritten = fwrite($cacheFile, $contents);
            if ($bytesWritten !== strlen($contents) || ! fflush($cacheFile)) {
                error_log('Unable to write the complete BigQuery sales history aggregate cache entry.');
            }
        } finally {
            if ($locked) {
                flock($cacheFile, LOCK_UN);
            }
            fclose($cacheFile);
        }
    }

    private function salesHistoryAggregateCachePath(
        string $productCode,
        string $startDate,
        string $endDateExclusive
    ): string {
        $key = hash('sha256', $productCode."\0".$startDate."\0".$endDateExclusive);
        $cacheDirectory = dirname(__DIR__, 2).DIRECTORY_SEPARATOR
            .'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache'
            .DIRECTORY_SEPARATOR.'sales-history';

        return $cacheDirectory.DIRECTORY_SEPARATOR.$key.'.json';
    }

    public function getSalesHistoryPage(
        array $filters,
        int $limit,
        int $offset = 0,
        ?string $diagnosticId = null,
        ?string $sort = null
    ): array
    {
        [$whereClause, $params] = $this->buildSalesHistoryConditions($filters);
        $limit = max(1, min($limit, 1000));
        $offset = max(0, $offset);
        $defaultOrder = '
                DATA_DATE DESC,
                PRODUCT_NUMBER,
                PRODUCT_NAME,
                CUSTOMER,
                CUSTOMER_NAME,
                QTY_DELIVERED,
                UN_INVOICE_QTY,
                QTY_DELIVERED_KG,
                NET_REVENUE';
        $orderBy = isset(self::SALES_HISTORY_SORT_EXPRESSIONS[$sort ?? ''])
            ? self::SALES_HISTORY_SORT_EXPRESSIONS[$sort].','.$defaultOrder
            : $defaultOrder;

        $sql = '
            SELECT
                CAST(PRODUCT_NUMBER AS STRING) AS PRODUCT_NUMBER,
                CAST(PRODUCT_NAME AS STRING) AS PRODUCT_NAME,
                CAST(DATA_DATE AS STRING) AS DATA_DATE,
                CAST(CUSTOMER AS STRING) AS CUSTOMER,
                CAST(CUSTOMER_NAME AS STRING) AS CUSTOMER_NAME,
                CAST(QTY_DELIVERED AS STRING) AS QTY_DELIVERED,
                CAST(UN_INVOICE_QTY AS STRING) AS UN_INVOICE_QTY,
                CAST(QTY_DELIVERED_KG AS STRING) AS QTY_DELIVERED_KG,
                CAST(NET_REVENUE AS STRING) AS NET_REVENUE,
                COUNT(*) OVER() AS total_count
            FROM '.self::BQ_TABLE."
            {$whereClause}
            ORDER BY {$orderBy}
            LIMIT {$limit}
            OFFSET {$offset}
        ";

        $rows = $this->query($sql, $params, self::diagnosticOperation('sales_history_page', $diagnosticId));
        $rowFields = array_keys($rows[0] ?? []);
        $totalCount = $rows[0]['total_count'] ?? 'unavailable';
        error_log(sprintf(
            'Sales history query request_id=%s page=%d offset=%d start_date=%s end_date=%s search_present=%s search_length=%d returned_rows=%d total_count=%s fields=%s',
            $diagnosticId ?? 'untracked',
            (int) floor($offset / $limit) + 1,
            $offset,
            (string) ($filters['start_date'] ?? ''),
            (string) ($filters['end_date'] ?? ''),
            empty($filters['search']) ? 'no' : 'yes',
            strlen((string) ($filters['search'] ?? '')),
            count($rows),
            (string) $totalCount,
            implode(',', $rowFields)
        ));

        return $rows;
    }

    public function countSalesHistory(array $filters, ?string $diagnosticId = null): int
    {
        [$whereClause, $params] = $this->buildSalesHistoryConditions($filters);
        $rows = $this->query(
            'SELECT COUNT(*) AS total FROM '.self::BQ_TABLE.' '.$whereClause,
            $params,
            self::diagnosticOperation('sales_history_count', $diagnosticId)
        );

        return (int) ($rows[0]['total'] ?? 0);
    }

    private static function diagnosticOperation(string $operation, ?string $diagnosticId): string
    {
        return $diagnosticId !== null && $diagnosticId !== ''
            ? $operation.'.'.$diagnosticId
            : $operation;
    }

    private function buildSalesHistoryConditions(array $filters): array
    {
        $conditions = ['DATA_DATE BETWEEN CAST(@period_start AS DATE) AND CAST(@period_end AS DATE)'];
        $conditions[] = '(
            QTY_DELIVERED_KG IS NULL
            OR QTY_DELIVERED_KG != 0
            OR NET_REVENUE IS NULL
            OR NET_REVENUE != 0
        )';
        $params = [
            'period_start' => $filters['start_date'],
            'period_end' => $filters['end_date'],
        ];

        if (! empty($filters['search'])) {
            $conditions[] = '(
                STRPOS(LOWER(CAST(PRODUCT_NUMBER AS STRING)), LOWER(@search)) > 0
                OR STRPOS(LOWER(CAST(PRODUCT_NAME AS STRING)), LOWER(@search)) > 0
            )';
            $params['search'] = $filters['search'];
        }

        return ['WHERE '.implode(' AND ', $conditions), $params];
    }

    private function buildPeriodClause(array &$params): string
    {
        $startYear = $_SESSION['period_start_year'] ?? null;
        $startMonth = $_SESSION['period_start_month'] ?? null;
        $endYear = $_SESSION['period_end_year'] ?? null;
        $endMonth = $_SESSION['period_end_month'] ?? null;

        if (! $startYear || ! $startMonth || ! $endYear || ! $endMonth) {
            return '';
        }

        // PERIOD_YM is stored as STRING '202502' — compare directly as strings.
        // Lexicographic order works correctly for YYYYMM format.
        $startYM = sprintf('%04d%02d', $startYear, $startMonth);
        $endYM = sprintf('%04d%02d', $endYear, $endMonth);

        // Use literal values in the query — NOT named parameters with type structs.
        // Named parameters with ['value'=>..., 'type'=>...] cause the STRUCT cast error.
        return "PERIOD_YM >= '{$startYM}' AND PERIOD_YM <= '{$endYM}'";
    }

    // =========================================================
    // GET SALES DATA
    // ─────────────────────────────────────────────────────────
    // All filters including period range from session are applied here.
    // The caller (SalesController) can also pass explicit year/month
    // filters to further narrow the result (e.g. for sync operations).
    // =========================================================
    public function getSalesData(array $filters = [], int $limit = 0, int $offset = 0): array
    {
        $where = [];
        $params = [];

        // ── Session-based period range (primary filter) ──
        $periodClause = $this->buildPeriodClause($params);
        if ($periodClause !== '') {
            $where[] = $periodClause;
        }

        // ── Optional explicit filters (can further narrow period range) ──
        if (! empty($filters['year'])) {
            $where[] = 'FISCAL_YEAR = @year';
            $params['year'] = ['value' => (string) $filters['year'], 'type' => 'STRING'];
        }
        if (! empty($filters['month'])) {
            $where[] = 'PERIOD_MONTH = @month';
            $params['month'] = ['value' => str_pad((string) $filters['month'], 2, '0', STR_PAD_LEFT), 'type' => 'STRING'];
        }
        if (! empty($filters['dc_id'])) {
            $where[] = 'DIST_CHAN_CODE = @dc_id';
            $params['dc_id'] = ['value' => (string) $filters['dc_id'], 'type' => 'STRING'];
        }
        if (! empty($filters['company_code'])) {
            $where[] = 'COMPANY_CODE = @company_code';
            $params['company_code'] = ['value' => (string) $filters['company_code'], 'type' => 'STRING'];
        }
        if (! empty($filters['customer_id'])) {
            $where[] = 'CUSTOMER = @customer_id';
            $params['customer_id'] = ['value' => (string) $filters['customer_id'], 'type' => 'STRING'];
        }
        if (! empty($filters['supplier_id'])) {
            $where[] = 'SUPPLIER = @supplier_id';
            $params['supplier_id'] = ['value' => (string) $filters['supplier_id'], 'type' => 'STRING'];
        }
        if (empty($filters['all_value_types'])) {
            $where[] = 'VALUE_TYPE = 10';
        }

        $whereClause = ! empty($where) ? 'WHERE '.implode(' AND ', $where) : '';

        // ── Dynamic LIMIT: derived from period span if no explicit limit ──
        // This prevents accidentally pulling millions of rows if no session is set
        $dynamicLimit = $this->calculateDynamicLimit();
        $effectiveLimit = ($limit > 0) ? $limit : $dynamicLimit;

        $offsetClause = $offset > 0 ? "OFFSET {$offset}" : '';

        $sql = "
            SELECT
                -- String columns
                IFNULL(CAST(PRODUCT_HIERARCHY  AS STRING), '')  AS prod_hierarchy_id,
                IFNULL(CAST(PH_DESC            AS STRING), '')  AS prod_hierarchy,
                IFNULL(CAST(DIST_CHAN_CODE      AS STRING), '')  AS dc_id,
                IFNULL(CAST(DIST_CHAN_NAME      AS STRING), '')  AS dc,
                IFNULL(CAST(DIVISION_CODE       AS STRING), '')  AS division_id,
                IFNULL(CAST(DIVISION_NAME       AS STRING), '')  AS division,
                IFNULL(CAST(FISCAL_YEAR        AS STRING), '')  AS fiscal_year,
                IFNULL(CAST(PERIOD_MONTH       AS STRING), '')  AS month_num,
                IFNULL(CAST(PERIOD_YM          AS STRING), '')  AS period_ym,
                IFNULL(CAST(COMPANY_CODE       AS STRING), '')  AS company_code,
                IFNULL(CAST(PLANT              AS STRING), '')  AS plant,
                IFNULL(CAST(PROFIT_CENTER_CODE AS STRING), '')  AS profit_center,
                IFNULL(CAST(SALES_OFFICE       AS STRING), '')  AS sales_office,
                IFNULL(CAST(SALES_GROUP        AS STRING), '')  AS sales_group,
                IFNULL(CAST(SALES_EMPLOYEE     AS STRING), '')  AS salesman_id,
                IFNULL(CAST(SALESMAN_NAME      AS STRING), '')  AS salesman,
                IFNULL(CAST(CUSTOMER           AS STRING), '')  AS customer_id,
                IFNULL(CAST(CUSTOMER_NAME      AS STRING), '')  AS customer,
                IFNULL(CAST(PRODUCT_NUMBER     AS STRING), '')  AS material_id,
                IFNULL(CAST(PRODUCT_NAME       AS STRING), '')  AS material,
                IFNULL(CAST(WGBEZ              AS STRING), '')  AS mapping_material,
                IFNULL(CAST(FORM_CODE          AS STRING), '')  AS form_code,
                IFNULL(CAST(FORM_DESC          AS STRING), '')  AS form_desc,
                IFNULL(CAST(FUNCTION_CODE      AS STRING), '')  AS function_code,
                IFNULL(CAST(FUNCTION_DESC      AS STRING), '')  AS function_desc,
                IFNULL(CAST(SPECIAL_COMO_CODE  AS STRING), '')  AS special_como_code,
                IFNULL(CAST(SPECIAL_COMO_DESC  AS STRING), '')  AS special_como_desc,
                IFNULL(CAST(SUPPLIER           AS STRING), '')  AS supplier_id,
                IFNULL(CAST(SUPPLIER_NAME      AS STRING), '')  AS supplier_name,
                IFNULL(CAST(USER_ID            AS STRING), '')  AS user_id,

                -- Numeric columns
                IFNULL(FORMAT('%.0f', SAFE_CAST(QTY_PA_KG           AS FLOAT64)), '0') AS qty,
                IFNULL(FORMAT('%.4f', SAFE_CAST(GROSS_REVENUE        AS FLOAT64)), '0') AS gross_revenue,
                IFNULL(FORMAT('%.4f', SAFE_CAST(LOGISTIC_EXP         AS FLOAT64)), '0') AS logistic_expense,
                IFNULL(FORMAT('%.4f', SAFE_CAST(NET_REVENUE          AS FLOAT64)), '0') AS net_revenue,
                IFNULL(FORMAT('%.4f', SAFE_CAST(COGS                 AS FLOAT64)), '0') AS cogs,
                IFNULL(FORMAT('%.4f', SAFE_CAST(NET_GP               AS FLOAT64)), '0') AS net_gp,
                IFNULL(FORMAT('%.4f', SAFE_CAST(GROSS_PROFIT         AS FLOAT64)), '0') AS gross_gp,
                IFNULL(FORMAT('%.4f', SAFE_CAST(LTL_FLOOR_PRICE      AS FLOAT64)), '0') AS floor_price,
                IFNULL(FORMAT('%.4f', SAFE_CAST(LTL_GP_MARGIN_2      AS FLOAT64)), '0') AS net_gp_fp,
                IFNULL(FORMAT('%.4f', SAFE_CAST(LTL_INTERNAL_PRICE_2 AS FLOAT64)), '0') AS internal_price_2,
                IFNULL(FORMAT('%.4f', SAFE_CAST(LTL_REC_SELL_PRICE   AS FLOAT64)), '0') AS rsp,
                IFNULL(FORMAT('%.4f', SAFE_CAST(REPRESENTATION_SP    AS FLOAT64)), '0') AS representation_sp,
                IFNULL(FORMAT('%.4f', SAFE_CAST(SALES_PROMOTION_EXP  AS FLOAT64)), '0') AS sales_promotion_exp

            FROM ".self::BQ_TABLE."
            {$whereClause}
            ORDER BY CAST(FISCAL_YEAR AS INT64) DESC, CAST(PERIOD_MONTH AS INT64) DESC, CUSTOMER
            LIMIT {$effectiveLimit}
            {$offsetClause}
        ";

        return $this->query($sql, $params);
    }

    // =========================================================
    // DYNAMIC LIMIT — based on period span in session
    // ─────────────────────────────────────────────────────────
    // Prevents runaway queries if the period session is set to a
    // wide range. Adds 20% headroom over the row estimate.
    // Hard-capped at 500,000 rows.
    // =========================================================
    private function calculateDynamicLimit(): int
    {
        $startYear = $_SESSION['period_start_year'];
        $startMonth = $_SESSION['period_start_month'];
        $endYear = $_SESSION['period_end_year'];
        $endMonth = $_SESSION['period_end_month'];

        if (! $startYear || ! $startMonth || ! $endYear || ! $endMonth) {
            return 10000; // Default safe limit when no period is set
        }

        $spanMonths = ($endYear - $startYear) * 12 + ($endMonth - $startMonth) + 1;
        $rowsPerMonth = 7656;
        $estimated = $spanMonths * $rowsPerMonth;
        $withHeadroom = (int) round($estimated * 1.20); // 20% buffer

        return min($withHeadroom, 500000);
    }

    // =========================================================
    // GET ALL SALES DATA — batched fetch across full period
    // =========================================================
    public function getAllSalesData(array $filters = []): array
    {
        $BATCH_SIZE = 2000;
        $offset = 0;
        $allRows = [];
        $maxRows = $this->calculateDynamicLimit();

        do {
            try {
                $batch = $this->getSalesData($filters, $BATCH_SIZE, $offset);
            } catch (\Throwable $e) {
                error_log("BigQuery batch error at offset {$offset}: ".$e->getMessage());
                break; // <-- was: $offset += $BATCH_SIZE; continue; — $batch never set, causes crash
            }

            if (empty($batch)) {
                break;
            }

            $allRows = array_merge($allRows, $batch);
            $offset += $BATCH_SIZE;

            if (count($allRows) >= $maxRows) {
                error_log("BigQuery: reached dynamic limit of {$maxRows} rows at offset {$offset}");
                break;
            }

        } while (count($batch) === $BATCH_SIZE);

        return $allRows;
    }

    // =========================================================
    // COUNT — for pagination / progress
    // =========================================================
    public function countSalesData(array $filters = []): int
    {
        $where = [];
        $params = [];

        // Include period clause in count too
        $periodClause = $this->buildPeriodClause($params);
        if ($periodClause !== '') {
            $where[] = $periodClause;
        }

        if (! empty($filters['year'])) {
            $where[] = 'FISCAL_YEAR = @year';
            $params['year'] = ['value' => (string) $filters['year'], 'type' => 'STRING'];
        }
        if (! empty($filters['month'])) {
            $where[] = 'PERIOD_MONTH = @month';
            $params['month'] = ['value' => str_pad((string) $filters['month'], 2, '0', STR_PAD_LEFT), 'type' => 'STRING'];
        }
        if (! empty($filters['dc_id'])) {
            $where[] = 'DIST_CHAN_CODE = @dc_id';
            $params['dc_id'] = ['value' => (string) $filters['dc_id'], 'type' => 'STRING'];
        }
        if (! empty($filters['company_code'])) {
            $where[] = 'COMPANY_CODE = @company_code';
            $params['company_code'] = ['value' => (string) $filters['company_code'], 'type' => 'STRING'];
        }
        if (empty($filters['all_value_types'])) {
            $where[] = 'VALUE_TYPE = 10';
        }

        $whereClause = ! empty($where) ? 'WHERE '.implode(' AND ', $where) : '';
        $sql = 'SELECT COUNT(*) as total FROM '.self::BQ_TABLE." {$whereClause}";
        $rows = $this->query($sql, $params);

        return (int) ($rows[0]['total'] ?? 0);
    }

    // =========================================================
    // AVAILABLE YEARS — for dropdown filters in frontend
    // =========================================================
    public function getAvailableYears(): array
    {
        $where = [];
        $params = [];

        $periodClause = $this->buildPeriodClause($params);
        if ($periodClause !== '') {
            $where[] = $periodClause;
        }
        $where[] = 'FISCAL_YEAR IS NOT NULL';
        $where[] = 'VALUE_TYPE = 10';

        $whereClause = 'WHERE '.implode(' AND ', $where);

        $sql = '
            SELECT DISTINCT CAST(FISCAL_YEAR AS STRING) AS year
            FROM '.self::BQ_TABLE."
            {$whereClause}
            ORDER BY year DESC
        ";

        $rows = $this->query($sql, $params);

        return array_column($rows, 'year');
    }

    // =========================================================
    // AVAILABLE MONTHS for a given year (within period)
    // =========================================================
    public function getAvailableMonths(string $year): array
    {
        $where = ['FISCAL_YEAR = @year', 'VALUE_TYPE = 10'];
        $params = ['year' => ['value' => $year, 'type' => 'STRING']];

        $periodClause = $this->buildPeriodClause($params);
        if ($periodClause !== '') {
            $where[] = $periodClause;
        }

        $whereClause = 'WHERE '.implode(' AND ', $where);

        $sql = '
            SELECT DISTINCT CAST(PERIOD_MONTH AS STRING) AS month_num
            FROM '.self::BQ_TABLE."
            {$whereClause}
            ORDER BY month_num
        ";

        $rows = $this->query($sql, $params);

        return array_column($rows, 'month_num');
    }

    // =========================================================
    // MEMORY ESTIMATE — utility for controllers/API
    // ─────────────────────────────────────────────────────────
    // Returns estimated memory usage based on the active session period.
    // Controllers can include this in API responses so the frontend
    // can display a loading indicator with realistic expectations.
    // =========================================================
    public function estimateMemoryUsage(): array
    {
        $startYear = $_SESSION['period_start_year'];
        $startMonth = $_SESSION['period_start_month'];
        $endYear = $_SESSION['period_end_year'];
        $endMonth = $_SESSION['period_end_month'];

        if (! $startYear || ! $startMonth || ! $endYear || ! $endMonth) {
            return [
                'span_months' => 0,
                'estimated_rows' => 0,
                'estimated_mb' => 0,
                'php_limit_mb' => 1024,
                'pct_of_limit' => 0,
            ];
        }

        $spanMonths = ($endYear - $startYear) * 12 + ($endMonth - $startMonth) + 1;
        $rowsPerMonth = 7656;
        $bytesPerRow = 1400;  // average after PHP transform
        $estimatedRows = $spanMonths * $rowsPerMonth;
        $estimatedMB = ($estimatedRows * $bytesPerRow) / (1024 * 1024);
        $phpLimitMB = (int) ini_get('memory_limit'); // will be overridden by ini_set in controller
        $phpLimitMB = $phpLimitMB > 0 ? $phpLimitMB : 1024;

        return [
            'period_start' => sprintf('%04d-%02d', $startYear, $startMonth),
            'period_end' => sprintf('%04d-%02d', $endYear, $endMonth),
            'span_months' => $spanMonths,
            'estimated_rows' => $estimatedRows,
            'dynamic_limit' => $this->calculateDynamicLimit(),
            'estimated_mb' => round($estimatedMB, 1),
            'php_limit_mb' => $phpLimitMB,
            'pct_of_limit' => $phpLimitMB > 0 ? round(($estimatedMB / $phpLimitMB) * 100, 1) : 0,
        ];
    }

    // =========================================================
    // LEGACY: getFbl5nGl — kept for backward compatibility
    // =========================================================
    public function getFbl5nGl(array $filters = [], int $limit = 100, int $offset = 0): array
    {
        $where = [];
        $params = [];

        $periodClause = $this->buildPeriodClause($params);
        if ($periodClause !== '') {
            $where[] = $periodClause;
        }

        if (! empty($filters['year'])) {
            $where[] = 'FISCAL_YEAR = @year';
            $params['year'] = ['value' => (string) $filters['year'], 'type' => 'STRING'];
        }
        if (! empty($filters['month'])) {
            $where[] = 'PERIOD_MONTH = @month';
            $params['month'] = ['value' => str_pad((string) $filters['month'], 2, '0', STR_PAD_LEFT), 'type' => 'STRING'];
        }
        if (! empty($filters['comp_code'])) {
            $where[] = 'COMPANY_CODE = @comp_code';
            $params['comp_code'] = ['value' => (string) $filters['comp_code'], 'type' => 'STRING'];
        }
        if (! empty($filters['customer_id'])) {
            $where[] = 'CUSTOMER = @customer_id';
            $params['customer_id'] = ['value' => (string) $filters['customer_id'], 'type' => 'STRING'];
        }

        $whereClause = ! empty($where) ? 'WHERE '.implode(' AND ', $where) : '';
        $limitClause = "LIMIT {$limit}";
        $offsetClause = $offset > 0 ? "OFFSET {$offset}" : '';

        $sql = "
            SELECT
                IFNULL(CAST(FISCAL_YEAR    AS STRING), '') AS Year,
                IFNULL(CAST(PERIOD_MONTH   AS STRING), '') AS Month,
                IFNULL(CAST(DATA_DATE      AS STRING), '') AS As_Of_Date,
                IFNULL(CAST(COMPANY_CODE   AS STRING), '') AS CompCode,
                IFNULL(CAST(BUSINESS_AREA  AS STRING), '') AS BA,
                IFNULL(CAST(DIST_CHAN_CODE  AS STRING), '') AS DistChannel,
                IFNULL(CAST(DIVISION_CODE  AS STRING), '') AS Division,
                IFNULL(CAST(CUSTOMER_NAME  AS STRING), '') AS CustomerName,
                IFNULL(CAST(CUSTOMER       AS STRING), '') AS CustomerID,
                IFNULL(CAST(DIST_CHAN_NAME  AS STRING), '') AS Reference,
                IFNULL(CAST(PRODUCT_NUMBER AS STRING), '') AS DocNo,
                IFNULL(CAST(DATA_DATE      AS STRING), '') AS DocDate,
                IFNULL(CAST(DATA_DATE      AS STRING), '') AS PostingDate,
                IFNULL(CAST(DATA_DATE      AS STRING), '') AS DueDateReal,
                IFNULL(CAST(DATA_DATE      AS STRING), '') AS BaselineDate,
                IFNULL(CAST(VALUE_TYPE     AS STRING), '') AS DT
            FROM ".self::BQ_TABLE."
            {$whereClause}
            ORDER BY DATA_DATE DESC
            {$limitClause}
            {$offsetClause}
        ";

        return $this->query($sql, $params);
    }

    public function countFbl5nGl(array $filters = []): int
    {
        return $this->countSalesData($filters);
    }
}
