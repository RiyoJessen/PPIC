<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BigQueryService;

class SalesHistoryController extends Controller
{
    private const PER_PAGE = 50;

    private const COUNT_FIRST_PAGE_THRESHOLD = 1000;

    public static function index(
        ?string $search = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $page = null
    ): array {
        $startDate = self::validateDate(
            $startDate,
            BigQueryService::SALES_HISTORY_START_DATE,
            'Tanggal awal'
        );
        $endDate = self::validateDate(
            $endDate,
            BigQueryService::SALES_HISTORY_END_DATE,
            'Tanggal akhir'
        );

        if ($startDate > $endDate) {
            throw new \InvalidArgumentException('Tanggal awal tidak boleh setelah tanggal akhir.');
        }

        $search = trim((string) $search);
        $search = substr($search, 0, 100);
        $filters = [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'search' => $search,
        ];

        $service = new BigQueryService;
        $page = max(1, $page ?? 1);
        if ($page > self::COUNT_FIRST_PAGE_THRESHOLD) {
            $total = $service->countSalesHistory($filters);
            $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
            $page = min($page, $lastPage);
            $rows = $total > 0
                ? $service->getSalesHistoryPage($filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE)
                : [];
        } else {
            $rows = $service->getSalesHistoryPage(
                $filters,
                self::PER_PAGE,
                ($page - 1) * self::PER_PAGE
            );

            if (! empty($rows)) {
                $total = (int) ($rows[0]['total_count'] ?? 0);
            } elseif ($page === 1) {
                $total = 0;
            } else {
                $total = $service->countSalesHistory($filters);
                $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
                $page = min($page, $lastPage);
                $rows = $total > 0
                    ? $service->getSalesHistoryPage($filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE)
                    : [];
            }
        }

        foreach ($rows as &$row) {
            unset($row['total_count']);
        }
        unset($row);

        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));

        return [
            'bq_history_rows' => $rows,
            'bq_history_total' => $total,
            'bq_history_page' => $page,
            'bq_history_per_page' => self::PER_PAGE,
            'bq_history_last_page' => $lastPage,
            'bq_history_start_date' => $startDate,
            'bq_history_end_date' => $endDate,
            'bq_history_search' => $search,
        ];
    }

    private static function validateDate(?string $date, string $default, string $label): string
    {
        if ($date === null || $date === '') {
            return $default;
        }

        $parts = [];
        if (
            ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw new \InvalidArgumentException($label.' tidak valid.');
        }

        return max(
            BigQueryService::SALES_HISTORY_START_DATE,
            min($date, BigQueryService::SALES_HISTORY_END_DATE)
        );
    }
}
