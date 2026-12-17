<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BigQueryService;

class SalesHistoryController extends Controller
{
    private const PER_PAGE = 50;

    private const COUNT_FIRST_PAGE_THRESHOLD = 1000;

    private const SORT_OPTIONS = [
        'default',
        'product-asc',
        'product-desc',
        'customer-asc',
        'customer-desc',
        'quantity-asc',
        'quantity-desc',
        'revenue-asc',
        'revenue-desc',
    ];

    public const MIN_START_DATE = '2025-09-01';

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
        ?BigQueryService $service = null,
        ?string $diagnosticId = null,
        ?string $sort = null,
        ?int $requestedPerPage = null,
        bool $rowsOnly = false,
        bool $includeStats = false
    ): array {
        $diagnosticId = $diagnosticId !== null && preg_match('/^[a-f0-9]{16}$/i', $diagnosticId)
            ? $diagnosticId
            : null;
        $sort = in_array($sort, self::SORT_OPTIONS, true) ? $sort : 'default';
        $requestedStartDate = self::validatePeriodBound($startDate, 'Periode mulai', false);
        $requestedEndDate = self::validatePeriodBound($endDate, 'Periode sampai', true);

        $search = substr(trim((string) $search), 0, 100);
        $page = max(1, $page ?? 1);
        $perPage = in_array($requestedPerPage, [50, 100, 150, 500, 1000], true) ? $requestedPerPage : self::PER_PAGE;

        // Jangan tarik data BigQuery sebelum user memilih periode bulan.
        if ($requestedStartDate === null && $requestedEndDate === null) {
            return self::emptyResult($search, '', '', true, null, $diagnosticId, $sort, $perPage, false);
        }

        if ($requestedStartDate !== null && $requestedEndDate === null) {
            $requestedEndDate = self::monthEndDate(substr($requestedStartDate, 0, 7));
        } elseif ($requestedStartDate === null && $requestedEndDate !== null) {
            $requestedStartDate = substr($requestedEndDate, 0, 7).'-01';
        }

        if ($requestedStartDate > $requestedEndDate) {
            return self::emptyResult(
                $search,
                $requestedStartDate,
                $requestedEndDate,
                true,
                'Periode bulan mulai tidak boleh setelah bulan sampai.',
                $diagnosticId,
                $sort,
                $perPage,
                true
            );
        }

        $selectedStartDate = $requestedStartDate;
        $selectedEndDate = $requestedEndDate;

        $stage = 'initializing';
        try {
            $service = $service ?? new BigQueryService;
            $availableStartDate = $selectedStartDate;
            $availableEndDate = $selectedEndDate;
            $filters = [
                'start_date' => $selectedStartDate,
                'end_date' => $selectedEndDate,
            ];

            $summary = null;
            $monthLabels = [];
            $monthlyActualTotals = [];
            if (! $rowsOnly || $includeStats) {
            $stage = 'statistics';
            $statisticsRows = $service->getSalesHistoryStatistics($filters, $diagnosticId);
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
            error_log(sprintf(
                'Sales history controller request_id=%s stage=statistics_received rows=%d monthly_periods=%d total_row=%s start_date=%s end_date=%s',
                $diagnosticId ?? 'untracked',
                count($statisticsRows),
                count($monthlyTotals),
                $summary === null ? 'no' : 'yes',
                $selectedStartDate,
                $selectedEndDate
            ));

            $monthLabels = [];
            $monthlyActualTotals = [];
            $zeroFilledMonths = 0;
            $lastMonthlyKey = $monthlyTotals !== [] ? (string) array_key_last($monthlyTotals) : null;
            $effectiveEndDate = $selectedEndDate !== ''
                ? $selectedEndDate
                : ($lastMonthlyKey !== null ? $lastMonthlyKey.'-01' : $selectedStartDate);
            if ($selectedEndDate === '' && $effectiveEndDate !== '') {
                $selectedEndDate = $effectiveEndDate;
            }
            $firstMonth = new \DateTimeImmutable(substr($selectedStartDate, 0, 7).'-01');
            $lastMonth = new \DateTimeImmutable(substr($effectiveEndDate, 0, 7).'-01');
            if ($lastMonth < $firstMonth) {
                $lastMonth = $firstMonth;
            }
            for ($month = $firstMonth; $month <= $lastMonth; $month = $month->modify('+1 month')) {
                $period = $month->format('Y-m');
                $monthLabels[] = self::formatMonth($period);
                if (array_key_exists($period, $monthlyTotals)) {
                    $monthlyActualTotals[] = $monthlyTotals[$period];
                } else {
                    $monthlyActualTotals[] = 0.0;
                    $zeroFilledMonths++;
                }
            }
            $monthsWithSales = count(array_filter(
                $monthlyActualTotals,
                static fn (float $total): bool => $total !== 0.0
            ));
            error_log(sprintf(
                'Sales history controller request_id=%s stage=chart_payload_before_view labels=%d dataset_values=%d months_with_sales=%d zero_filled_months=%d',
                $diagnosticId ?? 'untracked',
                count($monthLabels),
                count($monthlyActualTotals),
                $monthsWithSales,
                $zeroFilledMonths
            ));
            }

            $filters['search'] = $search;
            $stage = 'page';
            if ($page > self::COUNT_FIRST_PAGE_THRESHOLD) {
                $total = $service->countSalesHistory($filters, $diagnosticId);
                $lastPage = max(1, (int) ceil($total / $perPage));
                $page = min($page, $lastPage);
                $rows = $total > 0
                    ? $service->getSalesHistoryPage($filters, $perPage, ($page - 1) * $perPage, $diagnosticId, $sort)
                    : [];
            } else {
                $rows = $service->getSalesHistoryPage(
                    $filters,
                    $perPage,
                    ($page - 1) * $perPage,
                    $diagnosticId,
                    $sort
                );

                if (! empty($rows)) {
                    $total = (int) ($rows[0]['total_count'] ?? 0);
                } elseif ($page === 1) {
                    $total = 0;
                } else {
                    $total = $service->countSalesHistory($filters, $diagnosticId);
                    $lastPage = max(1, (int) ceil($total / $perPage));
                    $page = min($page, $lastPage);
                    $rows = $total > 0
                        ? $service->getSalesHistoryPage($filters, $perPage, ($page - 1) * $perPage, $diagnosticId, $sort)
                        : [];
                }
            }

            error_log(sprintf(
                'Sales history controller request_id=%s stage=received_from_bigquery page=%d start_date=%s end_date=%s search_present=%s search_length=%d rows=%d total=%d',
                $diagnosticId ?? 'untracked',
                $page,
                $selectedStartDate,
                $selectedEndDate,
                $search === '' ? 'no' : 'yes',
                strlen($search),
                count($rows),
                $total
            ));

            foreach ($rows as &$row) {
                unset($row['total_count']);
            }
            unset($row);

            $lastPage = max(1, (int) ceil($total / $perPage));
            error_log(sprintf(
                'Sales history controller request_id=%s stage=before_view rows=%d page=%d total=%d last_page=%d fields=%s',
                $diagnosticId ?? 'untracked',
                count($rows),
                $page,
                $total,
                $lastPage,
                implode(',', array_keys($rows[0] ?? []))
            ));

            $hasData = ($summary !== null && (int) ($summary['transaction_count'] ?? 0) > 0) || $total > 0;

            return [
                'bq_history_rows' => $rows,
                'bq_history_diagnostic_id' => $diagnosticId,
                'bq_history_total' => $total,
                'bq_history_page' => $page,
                'bq_history_per_page' => $perPage,
                'bq_history_last_page' => $lastPage,
                'bq_history_start_date' => $selectedStartDate,
                'bq_history_end_date' => $selectedEndDate,
                'bq_history_start_month' => substr($selectedStartDate, 0, 7),
                'bq_history_end_month' => substr($selectedEndDate, 0, 7),
                'bq_history_period_selected' => true,
                'bq_history_min_date' => $availableStartDate,
                'bq_history_max_date' => $availableEndDate,
                'bq_history_period_label' => self::formatPeriod($selectedStartDate, $selectedEndDate),
                'bq_history_search' => $search,
                'bq_history_sort' => $sort,
                'bq_history_available' => true,
                'bq_history_has_data' => $hasData,
                'bq_history_statistics_available' => $summary !== null,
                'bq_history_error' => null,
                'history_summary' => $summary,
                'bq_history_month_labels' => $monthLabels,
                'bq_history_month_totals' => $monthlyActualTotals,
            ];
        } catch (\Throwable $e) {
            error_log(sprintf(
                'Sales history controller request_id=%s stage=%s failed error=%s',
                $diagnosticId ?? 'untracked',
                $stage,
                $e->getMessage()
            ));

            return self::emptyResult(
                $search,
                $selectedStartDate,
                $selectedEndDate,
                false,
                'Data Riwayat Penjualan tidak berhasil dimuat dari BigQuery. Periksa koneksi ke sumber data atau coba lagi nanti.',
                $diagnosticId,
                $sort,
                $perPage,
                true
            );
        }
    }

    public static function sync(
        ?BigQueryService $service = null,
        int $userId = 0,
        ?string $requestedStart = null,
        ?string $requestedEnd = null
    ): array {
        $service = $service ?? new BigQueryService;
        $clearedCacheFiles = $service->clearSalesHistoryAggregateCache();
        $service->setBypassQueryCache(true);

        $startDate = self::validatePeriodBound($requestedStart, 'Periode mulai', false);
        $endDate = self::validatePeriodBound($requestedEnd, 'Periode sampai', true);
        if ($startDate !== null && $endDate === null) {
            $endDate = self::monthEndDate(substr($startDate, 0, 7));
        } elseif ($startDate === null && $endDate !== null) {
            $startDate = substr($endDate, 0, 7).'-01';
        }

        $totalTons = 0.0;
        $transactionCount = 0;

        if ($startDate !== null && $endDate !== null && $startDate <= $endDate) {
            $statisticsRows = $service->getSalesHistoryStatistics([
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            foreach ($statisticsRows as $row) {
                if (($row['period'] ?? '') === '__TOTAL__') {
                    $totalTons = (float) ($row['total_sales_tons'] ?? 0);
                    $transactionCount = (int) ($row['transaction_count'] ?? 0);
                    break;
                }
            }
        } else {
            $availableRange = $service->getSalesHistoryDateRange(null, null);
            $startDate = (string) ($availableRange['start_date'] ?? '');
            $endDate = (string) ($availableRange['end_date'] ?? '');
        }

        $syncedAt = date('d M Y, H:i');
        if ($userId > 0) {
            try {
                \App\Database\Database::insert('audit_logs', [
                    'user_id' => $userId,
                    'action' => 'SYNC_BIGQUERY_SALES_HISTORY',
                    'module' => 'Forecast Sales',
                    'description' => sprintf(
                        'Sinkronisasi BigQuery selesai (%s s/d %s, %d cache dibersihkan).',
                        $startDate !== '' ? $startDate : '-',
                        $endDate !== '' ? $endDate : '-',
                        $clearedCacheFiles
                    ),
                    'ip_address' => '127.0.0.1',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (\Throwable $e) {
                error_log('Gagal mencatat audit log sinkronisasi BigQuery: '.$e->getMessage());
            }
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_sales_tons' => $totalTons,
            'transaction_count' => $transactionCount,
            'cleared_cache_files' => $clearedCacheFiles,
            'synced_at' => $syncedAt,
        ];
    }

    private static function validatePeriodBound(?string $input, string $label, bool $isEnd): ?string
    {
        if ($input === null) {
            return null;
        }
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $trimmed, $m)) {
            $ym = $m[1].'-'.$m[2];

            return $isEnd ? self::monthEndDate($ym) : $ym.'-01';
        }

        return self::validateDate($trimmed, $label);
    }

    private static function monthEndDate(string $ym): string
    {
        $year = (int) substr($ym, 0, 4);
        $month = (int) substr($ym, 5, 2);
        $lastDay = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        return sprintf('%04d-%02d-%02d', $year, $month, $lastDay);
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
        ?string $error,
        ?string $diagnosticId = null,
        string $sort = 'default',
        int $perPage = self::PER_PAGE,
        bool $periodSelected = false
    ): array {
        return [
            'bq_history_rows' => [],
            'bq_history_diagnostic_id' => $diagnosticId,
            'bq_history_total' => 0,
            'bq_history_page' => 1,
            'bq_history_per_page' => $perPage,
            'bq_history_last_page' => 1,
            'bq_history_start_date' => $startDate,
            'bq_history_end_date' => $endDate,
            'bq_history_start_month' => $startDate !== '' ? substr($startDate, 0, 7) : '',
            'bq_history_end_month' => $endDate !== '' ? substr($endDate, 0, 7) : '',
            'bq_history_period_selected' => $periodSelected,
            'bq_history_min_date' => '',
            'bq_history_max_date' => '',
            'bq_history_period_label' => $periodSelected ? self::formatPeriod($startDate, $endDate) : 'Pilih periode bulan',
            'bq_history_search' => $search,
            'bq_history_sort' => $sort,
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
