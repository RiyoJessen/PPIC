<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\BigQueryService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BigQueryServiceTest extends TestCase
{
    public function test_finish_good_snapshot_uses_only_the_approved_date_and_required_columns(): void
    {
        $resultRows = [[
            'MATERIAL' => '1100000710',
            'MAT_DESC' => 'DEKATROL AXT 22',
            'TOTAL_STOCK' => '400',
            'UOM' => 'L',
            'AS_OF_DATE' => '2026-11-30',
        ]];
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['query'])
            ->getMock();
        $service->expects(self::once())
            ->method('query')
            ->with(
                self::callback(static function (string $sql): bool {
                    self::assertStringContainsString('`lautan-luas-big-data-project1.shared_view.VW_STOCK_AGING`', $sql);
                    self::assertStringContainsString('CAST(VAL_CLASS AS STRING) = @valuation_class', $sql);
                    self::assertStringContainsString('SAFE_CAST(AS_OF_DATE AS DATE) = CAST(@snapshot_date AS DATE)', $sql);
                    self::assertStringContainsString('SUM(SAFE_CAST(TOTAL_STOCK AS FLOAT64))', $sql);
                    self::assertStringContainsString('GROUP BY 1, 2, 4, 5', $sql);
                    self::assertStringNotContainsString('SELECT *', strtoupper($sql));

                    return true;
                }),
                [
                    'valuation_class' => '3800',
                    'snapshot_date' => '2026-11-30',
                ],
                'finish_good_stock_snapshot'
            )
            ->willReturn($resultRows);

        self::assertSame($resultRows, $service->getFinishGoodStockSnapshot());
    }

    public function test_raw_material_snapshot_uses_the_shared_snapshot_and_1100_classification(): void
    {
        $resultRows = [[
            'MATERIAL' => '0000011001',
            'MAT_DESC' => 'RAW MATERIAL A',
            'TOTAL_STOCK' => '125.5',
            'UOM' => 'KG',
            'AS_OF_DATE' => '2026-11-30',
        ]];
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['query'])
            ->getMock();
        $service->expects(self::once())
            ->method('query')
            ->with(
                self::callback(static function (string $sql): bool {
                    self::assertStringContainsString('`lautan-luas-big-data-project1.shared_view.VW_STOCK_AGING`', $sql);
                    self::assertStringContainsString('CAST(VAL_CLASS AS STRING) = @valuation_class', $sql);
                    self::assertStringContainsString('SAFE_CAST(AS_OF_DATE AS DATE) = CAST(@snapshot_date AS DATE)', $sql);
                    self::assertStringContainsString('SUM(SAFE_CAST(TOTAL_STOCK AS FLOAT64))', $sql);
                    self::assertStringContainsString('GROUP BY 1, 2, 4, 5', $sql);
                    self::assertStringNotContainsString('SELECT *', strtoupper($sql));

                    return true;
                }),
                [
                    'valuation_class' => '1100',
                    'snapshot_date' => '2026-11-30',
                ],
                'raw_material_stock_snapshot'
            )
            ->willReturn($resultRows);

        self::assertSame($resultRows, $service->getRawMaterialStockSnapshot());
    }

    public function test_query_retry_returns_results_when_connection_succeeds_first_time(): void
    {
        $service = $this->createRetryTestService();
        $attemptCount = 0;
        $attempts = 0;

        $result = $service->executeRetryForTest(static function () use (&$attemptCount): array {
            $attemptCount++;

            return [['value' => 'ok']];
        }, $attempts);

        self::assertSame([['value' => 'ok']], $result);
        self::assertSame(1, $attemptCount);
        self::assertSame(1, $attempts);
        self::assertSame([], $service->recordedDelays);
    }

    public function test_query_retry_recovers_from_transient_curl_35_failure(): void
    {
        $service = $this->createRetryTestService();
        $attemptCount = 0;
        $attempts = 0;

        $result = $service->executeRetryForTest(function () use (&$attemptCount): array {
            $attemptCount++;
            if ($attemptCount === 1) {
                throw $this->retryableCurlException(35);
            }

            return [['value' => 'recovered']];
        }, $attempts);

        self::assertSame([['value' => 'recovered']], $result);
        self::assertSame(2, $attemptCount);
        self::assertSame(2, $attempts);
        self::assertSame([250], $service->recordedDelays);
    }

    public function test_query_retry_stops_after_three_transient_failures(): void
    {
        $service = $this->createRetryTestService();
        $attemptCount = 0;
        $attempts = 0;

        try {
            $service->executeRetryForTest(function () use (&$attemptCount): array {
                $attemptCount++;
                throw $this->retryableCurlException(56);
            }, $attempts);
            self::fail('The final transient failure should be rethrown.');
        } catch (\Google\Cloud\Core\Exception\ServiceException $exception) {
            self::assertStringContainsString('cURL error 56', $exception->getMessage());
        }

        self::assertSame(3, $attemptCount);
        self::assertSame(3, $attempts);
        self::assertSame([250, 500], $service->recordedDelays);
    }

    public function test_successful_empty_query_result_is_not_retried(): void
    {
        $service = $this->createRetryTestService();
        $attempts = 0;

        $result = $service->executeRetryForTest(static fn (): array => [], $attempts);

        self::assertSame([], $result);
        self::assertSame(1, $attempts);
        self::assertSame([], $service->recordedDelays);
    }

    public function test_query_retry_does_not_retry_non_transient_or_certificate_errors(): void
    {
        $service = $this->createRetryTestService();
        $attemptCount = 0;
        $attempts = 0;

        try {
            $service->executeRetryForTest(function () use (&$attemptCount): array {
                $attemptCount++;
                throw $this->retryableCurlException(60);
            }, $attempts);
            self::fail('Certificate validation errors should not be retried.');
        } catch (\Google\Cloud\Core\Exception\ServiceException $exception) {
            self::assertStringContainsString('cURL error 60', $exception->getMessage());
        }

        self::assertSame(1, $attemptCount);
        self::assertSame(1, $attempts);
        self::assertSame([], $service->recordedDelays);
    }

    public function test_sales_history_uses_trimmed_product_code_and_aggregates_kg_by_month(): void
    {
        $normalizedProductCode = (string) random_int(1000000000, 9999999999);
        $productCode = str_pad($normalizedProductCode, 18, '0', STR_PAD_LEFT);
        $startDate = '2026-05-01';
        $endDateExclusive = '2026-10-01';
        $resultRows = [
            ['product_number' => $normalizedProductCode, 'sales_month' => '2026-09', 'quantity_kg' => '1500.75'],
        ];
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['query'])
            ->getMock();
        $service->expects(self::once())
            ->method('query')
            ->with(
                self::callback(static function (string $sql): bool {
                    self::assertStringContainsString('SUM(QTY_DELIVERED_KG)', $sql);
                    self::assertStringContainsString('FORMAT_DATE("%Y-%m", DATA_DATE)', $sql);
                    self::assertStringContainsString('REGEXP_REPLACE(TRIM(CAST(PRODUCT_NUMBER AS STRING)), r"^0+", "")', $sql);
                    self::assertStringContainsString('DATA_DATE >= CAST(@period_start AS DATE)', $sql);
                    self::assertStringContainsString('DATA_DATE < CAST(@period_end_exclusive AS DATE)', $sql);
                    self::assertStringContainsString('IN UNNEST(@product_codes)', $sql);
                    self::assertStringNotContainsString('SUM(QTY_DELIVERED)', $sql);

                    return true;
                }),
                [
                    'period_start' => $startDate,
                    'period_end_exclusive' => $endDateExclusive,
                    'product_codes' => [$normalizedProductCode],
                ]
            )
            ->willReturn($resultRows);

        try {
            self::assertSame($resultRows, $service->getSalesHistoryByProductAndMonth($productCode, $startDate, $endDateExclusive));
        } finally {
            $this->removeSalesHistoryCacheEntries([$normalizedProductCode], $startDate, $endDateExclusive);
        }
    }

    public function test_sales_history_batches_product_codes_and_reuses_cached_monthly_results(): void
    {
        $productCodes = ['sales-test-'.bin2hex(random_bytes(6)), 'sales-test-'.bin2hex(random_bytes(6))];
        $startDate = '2026-05-01';
        $endDateExclusive = '2026-10-01';
        $resultRows = [
            ['product_number' => $productCodes[0], 'sales_month' => '2026-05', 'quantity_kg' => '10.5'],
            ['product_number' => $productCodes[1], 'sales_month' => '2026-09', 'quantity_kg' => '7'],
        ];
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['query'])
            ->getMock();
        $service->expects(self::once())
            ->method('query')
            ->with(
                self::callback(static function (string $sql): bool {
                    self::assertStringContainsString('SUM(QTY_DELIVERED_KG)', $sql);
                    self::assertStringContainsString('GROUP BY 1, 2', $sql);
                    self::assertStringContainsString('IN UNNEST(@product_codes)', $sql);
                    self::assertStringNotContainsString('QTY_DELIVERED,', $sql);

                    return true;
                }),
                [
                    'period_start' => $startDate,
                    'period_end_exclusive' => $endDateExclusive,
                    'product_codes' => $productCodes,
                ],
                'forecast_realization_aggregate'
            )
            ->willReturn($resultRows);

        try {
            self::assertSame($resultRows, $service->getSalesHistoryByProductsAndMonth($productCodes, $startDate, $endDateExclusive));
            self::assertSame($resultRows, $service->getSalesHistoryByProductsAndMonth($productCodes, $startDate, $endDateExclusive));
        } finally {
            $this->removeSalesHistoryCacheEntries($productCodes, $startDate, $endDateExclusive);
        }
    }

    public function test_sales_history_page_orders_by_allowlisted_columns_before_pagination(): void
    {
        $sortExpressions = [
            'product-asc' => "LOWER(NULLIF(TRIM(CAST(PRODUCT_NAME AS STRING)), '')) ASC NULLS LAST",
            'product-desc' => "LOWER(NULLIF(TRIM(CAST(PRODUCT_NAME AS STRING)), '')) DESC NULLS LAST",
            'customer-asc' => "LOWER(NULLIF(TRIM(CAST(CUSTOMER_NAME AS STRING)), '')) ASC NULLS LAST",
            'customer-desc' => "LOWER(NULLIF(TRIM(CAST(CUSTOMER_NAME AS STRING)), '')) DESC NULLS LAST",
            'quantity-asc' => 'SAFE_CAST(QTY_DELIVERED_KG AS FLOAT64) ASC NULLS LAST',
            'quantity-desc' => 'SAFE_CAST(QTY_DELIVERED_KG AS FLOAT64) DESC NULLS LAST',
            'revenue-asc' => 'SAFE_CAST(NET_REVENUE AS FLOAT64) ASC NULLS LAST',
            'revenue-desc' => 'SAFE_CAST(NET_REVENUE AS FLOAT64) DESC NULLS LAST',
        ];
        $filters = ['start_date' => '2026-01-01', 'end_date' => '2026-09-30'];

        foreach ($sortExpressions as $sort => $sortExpression) {
            $service = $this->getMockBuilder(BigQueryService::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['query'])
                ->getMock();
            $service->expects(self::once())
                ->method('query')
                ->with(
                    self::callback(static function (string $sql) use ($sortExpression): bool {
                        self::assertStringContainsString('ORDER BY '.$sortExpression, $sql);
                        self::assertLessThan(strpos($sql, 'LIMIT'), strpos($sql, 'ORDER BY '.$sortExpression));

                        return true;
                    }),
                    ['period_start' => '2026-01-01', 'period_end' => '2026-09-30'],
                    'sales_history_page'
                )
                ->willReturn([]);

            $service->getSalesHistoryPage($filters, 50, 50, null, $sort);
        }
    }

    public function test_sales_history_queries_exclude_only_rows_with_zero_quantity_and_revenue(): void
    {
        $filters = [
            'start_date' => '2026-01-01',
            'end_date' => '2026-09-30',
            'search' => 'resin',
        ];
        $expectedParams = [
            'period_start' => '2026-01-01',
            'period_end' => '2026-09-30',
            'search' => 'resin',
        ];
        $queryTypes = [
            'page' => ['sales_history_page', []],
            'statistics' => ['sales_history_statistics', []],
            'count' => ['sales_history_count', [['total' => '0']]],
        ];

        foreach ($queryTypes as $queryType => [$operation, $result]) {
            $service = $this->getMockBuilder(BigQueryService::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['query'])
                ->getMock();
            $service->expects(self::once())
                ->method('query')
                ->with(
                    self::callback(static function (string $sql): bool {
                        self::assertStringContainsString('QTY_DELIVERED_KG IS NULL', $sql);
                        self::assertStringContainsString('OR QTY_DELIVERED_KG != 0', $sql);
                        self::assertStringContainsString('OR NET_REVENUE IS NULL', $sql);
                        self::assertStringContainsString('OR NET_REVENUE != 0', $sql);

                        return true;
                    }),
                    $expectedParams,
                    $operation
                )
                ->willReturn($result);

            if ($queryType === 'page') {
                $service->getSalesHistoryPage($filters, 50);
            } elseif ($queryType === 'statistics') {
                $service->getSalesHistoryStatistics($filters);
            } else {
                self::assertSame(0, $service->countSalesHistory($filters));
            }
        }
    }

    public function test_rejects_empty_product_code_or_invalid_period_before_querying(): void
    {
        $service = $this->getMockBuilder(BigQueryService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['query'])
            ->getMock();
        $service->expects(self::never())->method('query');

        try {
            $service->getSalesHistoryByProductAndMonth('  ', '2026-05-01', '2026-10-01');
            self::fail('Empty product codes should be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(
                'Filter kode produk atau rentang tanggal BigQuery tidak valid.',
                $exception->getMessage()
            );
        }

        $this->expectException(InvalidArgumentException::class);
        $service->getSalesHistoryByProductAndMonth('1100023383', '2026-02-31', '2026-10-01');
    }

    private function removeSalesHistoryCacheEntries(array $productCodes, string $startDate, string $endDateExclusive): void
    {
        $cacheDirectory = dirname(__DIR__, 2).DIRECTORY_SEPARATOR
            .'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache'
            .DIRECTORY_SEPARATOR.'sales-history';
        foreach ($productCodes as $productCode) {
            $cacheKey = hash('sha256', $productCode."\0".$startDate."\0".$endDateExclusive);
            $cachePath = $cacheDirectory.DIRECTORY_SEPARATOR.$cacheKey.'.json';
            if (is_file($cachePath)) {
                unlink($cachePath);
            }
        }
    }

    private function createRetryTestService(): BigQueryService
    {
        return new class extends BigQueryService
        {
            public array $recordedDelays = [];

            public function __construct()
            {
            }

            public function executeRetryForTest(callable $attempt, int &$attempts): mixed
            {
                return $this->retryTransientQuery(
                    $attempt,
                    'unit_test',
                    '0123456789abcdef',
                    $attempts
                );
            }

            protected function waitBeforeQueryRetry(int $delayMs): void
            {
                $this->recordedDelays[] = $delayMs;
            }
        };
    }

    private function retryableCurlException(int $curlCode): \Google\Cloud\Core\Exception\ServiceException
    {
        $message = "cURL error {$curlCode}: Recv failure: Connection was reset";
        $transportException = new \GuzzleHttp\Exception\NetworkException(
            $message,
            new \GuzzleHttp\Psr7\Request('GET', 'https://bigquery.googleapis.com/')
        );

        return new \Google\Cloud\Core\Exception\ServiceException($message, 0, $transportException);
    }
}
