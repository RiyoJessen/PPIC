<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\BigQueryService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BigQueryServiceTest extends TestCase
{
    public function test_sales_history_uses_trimmed_product_code_and_aggregates_kg_by_month(): void
    {
        $resultRows = [
            ['product_number' => '1100023383', 'sales_month' => '2026-09', 'quantity_kg' => '1500.75'],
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
                    self::assertStringNotContainsString('SUM(QTY_DELIVERED)', $sql);

                    return true;
                }),
                [
                    'period_start' => '2026-05-01',
                    'period_end_exclusive' => '2026-10-01',
                    'product_code' => '1100023383',
                ]
            )
            ->willReturn($resultRows);

        self::assertSame(
            $resultRows,
            $service->getSalesHistoryByProductAndMonth(' 000000001100023383 ', '2026-05-01', '2026-10-01')
        );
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
}
