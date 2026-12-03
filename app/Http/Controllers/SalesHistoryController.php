<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BigQueryService;

class SalesHistoryController extends Controller
{
    private const PER_PAGE = 50;

    private const COUNT_FIRST_PAGE_THRESHOLD = 1000;

    private const DEFAULT_START_DATE = '2025-09-01';

    private const DEFAULT_END_DATE = '2026-09-30';

    private const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public static function index(
        ?string $search = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $page = null,
        ?BigQueryService $service = null
    ): array {
        $requestedStartDate = self::validateDate($startDate, 'Tanggal awal');
        $requestedEndDate = self::validateDate($endDate, 'Tanggal akhir');

        if ($requestedStartDate !== null && $requestedEndDate !== null && $requestedStartDate > $requestedEndDate) {
            throw new \InvalidArgumentException('Tanggal awal tidak boleh setelah tanggal akhir.');
        }

        $search = substr(trim((string) $search), 0, 100);
        $page = max(1, $page ?? 1);
        $selectedStartDate = $requestedStartDate ?? '';
        $selectedEndDate = $requestedEndDate ?? '';

        try {
            $service = $service ?? new BigQueryService;
            $availableRange = $service->getSalesHistoryDateRange();
            $availableStartDate = $availableRange['start_date'] ?? null;
            $availableEndDate = $availableRange['end_date'] ?? null;

            if (! $availableStartDate || ! $availableEndDate) {
                return self::emptyResult($search, '', '', true, null);
            }

            $selectedStartDate = max(
                $availableStartDate,
                min($requestedStartDate ?? self::DEFAULT_START_DATE, $availableEndDate)
            );
            $selectedEndDate = max(
                $availableStartDate,
                min($requestedEndDate ?? self::DEFAULT_END_DATE, $availableEndDate)
            );
            $filters = [
                'start_date' => $selectedStartDate,
                'end_date' => $selectedEndDate,
            ];

            $statisticsRows = $service->getSalesHistoryStatistics($filters);
            $summary = null;
            $monthlyTotals = [];
            foreach ($statisticsRows as $statisticsRow) {
                if (($statisticsRow['period'] ?? '') === '__TOTAL__') {
                    $summary = [
                        'total_sales_tons' => (float) ($statisticsRow['total_sales_tons'] ?? 0),
                        'transaction_count' => (int) ($statisticsRow['transaction_count'] ?? 0),
                    ];

                    continue;
                }

                $period = (string) ($statisticsRow['period'] ?? '');
                if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
                    $monthlyTotals[$period] = (float) ($statisticsRow['total_sales_tons'] ?? 0);
                }
            }

            $monthLabels = [];
            $monthlyActualTotals = [];
            $firstMonth = new \DateTimeImmutable(substr($selectedStartDate, 0, 7).'-01');
            $lastMonth = new \DateTimeImmutable(substr($selectedEndDate, 0, 7).'-01');
            for ($month = $firstMonth; $month <= $lastMonth; $month = $month->modify('+1 month')) {
                $period = $month->format('Y-m');
                $monthLabels[] = self::formatMonth($period);
                $monthlyActualTotals[] = $monthlyTotals[$period] ?? 0.0;
            }

            $filters['search'] = $search;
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
                'bq_history_start_date' => $selectedStartDate,
                'bq_history_end_date' => $selectedEndDate,
                'bq_history_min_date' => $availableStartDate,
                'bq_history_max_date' => $availableEndDate,
                'bq_history_period_label' => self::formatPeriod($selectedStartDate, $selectedEndDate),
                'bq_history_search' => $search,
                'bq_history_available' => true,
                'bq_history_has_data' => true,
                'bq_history_statistics_available' => $summary !== null,
                'bq_history_error' => null,
                'history_summary' => $summary,
                'bq_history_month_labels' => $monthLabels,
                'bq_history_month_totals' => $monthlyActualTotals,
            ];
        } catch (\Throwable $e) {
            error_log('Gagal memuat riwayat penjualan BigQuery: '.$e->getMessage());

            return self::emptyResult(
                $search,
                $selectedStartDate,
                $selectedEndDate,
                false,
                'Data BigQuery tidak dapat dimuat saat ini. Silakan coba lagi nanti.'
            );
        }
    }

    private static function validateDate(?string $date, string $label): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        $parts = [];
        if (
            ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw new \InvalidArgumentException($label.' tidak valid.');
        }

        return $date;
    }

    private static function formatMonth(string $period): string
    {
        $month = (int) substr($period, 5, 2);

        return (self::MONTH_NAMES[$month] ?? '').' '.substr($period, 0, 4);
    }

    private static function formatPeriod(string $startDate, string $endDate): string
    {
        if ($startDate === '' || $endDate === '') {
            return 'Belum tersedia';
        }

        $startMonth = self::formatMonth(substr($startDate, 0, 7));
        $endMonth = self::formatMonth(substr($endDate, 0, 7));

        return $startMonth === $endMonth ? $startMonth : $startMonth.' - '.$endMonth;
    }

    private static function emptyResult(
        string $search,
        string $startDate,
        string $endDate,
        bool $available,
        ?string $error
    ): array {
        return [
            'bq_history_rows' => [],
            'bq_history_total' => 0,
            'bq_history_page' => 1,
            'bq_history_per_page' => self::PER_PAGE,
            'bq_history_last_page' => 1,
            'bq_history_start_date' => $startDate,
            'bq_history_end_date' => $endDate,
            'bq_history_min_date' => '',
            'bq_history_max_date' => '',
            'bq_history_period_label' => self::formatPeriod($startDate, $endDate),
            'bq_history_search' => $search,
            'bq_history_available' => $available,
            'bq_history_has_data' => false,
            'bq_history_statistics_available' => false,
            'bq_history_error' => $error,
            'history_summary' => null,
            'bq_history_month_labels' => [],
            'bq_history_month_totals' => [],
        ];
    }
}
