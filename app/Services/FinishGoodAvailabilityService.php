<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Http\Controllers\MasterController;

class FinishGoodAvailabilityService
{
    private const MONTH_LABELS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private const MONTH_NAMES = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public static function analyze(
        int $year,
        ?int $startMonth = null,
        int $horizonMonths = 3,
        string $source = 'forecast',
        string $statusFilter = 'all'
    ): array {
        $year = ($year >= 2020 && $year <= 2100) ? $year : (int) date('Y');
        $allowedHorizons = [1, 2, 3, 6, 12];
        if (! in_array($horizonMonths, $allowedHorizons, true)) {
            $horizonMonths = 3;
        }
        $source = in_array($source, ['forecast', 'sales', 'combined'], true) ? $source : 'forecast';
        $statusFilter = in_array($statusFilter, ['all', 'shortage', 'available', 'no_bom'], true) ? $statusFilter : 'all';

        if ($startMonth === null || $startMonth < 1 || $startMonth > 12) {
            $startMonth = self::detectDefaultStartMonth($year, $source);
        }

        // Build chronological list of target YYYY-MM periods (supports cross-year horizon)
        $periods = [];
        $yearsNeeded = [];
        for ($i = 0; $i < $horizonMonths; $i++) {
            $totalMonths = (($year * 12) + ($startMonth - 1)) + $i;
            $pYear = intdiv($totalMonths, 12);
            $pMonth = ($totalMonths % 12) + 1;
            $ym = sprintf('%04d-%02d', $pYear, $pMonth);
            $periods[] = [
                'ym' => $ym,
                'year' => $pYear,
                'month' => $pMonth,
                'short_label' => self::MONTH_LABELS[$pMonth].' '.substr((string) $pYear, -2),
                'label' => self::MONTH_LABELS[$pMonth].' '.$pYear,
                'full_label' => self::MONTH_NAMES[$pMonth].' '.$pYear,
            ];
            $yearsNeeded[$pYear] = $pYear;
        }

        // 1. Load products + BigQuery Finish Good & Raw Material snapshots + BOM summary
        $fgSnapshot = MasterController::finishGoodStockSnapshot();
        $fgBqByCode = ! empty($fgSnapshot['query_available']) ? ($fgSnapshot['materials_by_code'] ?? []) : [];
        $rmSnapshot = MasterController::rawMaterialStockSnapshot();
        $rmBqByCode = ! empty($rmSnapshot['query_available']) ? ($rmSnapshot['materials_by_code'] ?? []) : [];

        $products = Database::select('
            SELECT
                p.id,
                p.code,
                p.name,
                p.category,
                p.unit,
                p.standard_batch_size,
                p.min_stock,
                COALESCE(psb.current_qty, 0) AS finished_good_stock,
                psb.updated_at AS stock_updated_at,
                (SELECT COUNT(*) FROM boms b WHERE b.product_id = p.id AND b.is_active = 1) AS has_active_bom,
                (SELECT b.batch_size FROM boms b WHERE b.product_id = p.id AND b.is_active = 1 ORDER BY b.id DESC LIMIT 1) AS active_bom_batch_size,
                (SELECT b.version FROM boms b WHERE b.product_id = p.id AND b.is_active = 1 ORDER BY b.id DESC LIMIT 1) AS active_bom_version
            FROM products p
            LEFT JOIN product_stock_balances psb ON psb.product_id = p.id
            ORDER BY p.name ASC
        ');

        $families = FormulaFamilyCatalogService::getFamilies();
        $familyNames = [];
        foreach ($families as $fam) {
            $familyNames[$fam['id']] = (string) $fam['name'];
        }
        $familyByProductId = [];
        foreach (Database::select('SELECT product_id, family_id FROM product_formula_families') as $mapRow) {
            $fId = strtolower(trim((string) $mapRow['family_id']));
            if (isset($familyNames[$fId])) {
                $familyByProductId[(int) $mapRow['product_id']] = $familyNames[$fId];
            }
        }

        // Load all BOMs & items in one query to evaluate raw material readiness per version
        $bomsByProduct = [];
        $allBomRows = Database::select('
            SELECT b.id AS bom_id, b.product_id, b.version, b.batch_size, b.is_active,
                   bi.quantity_per_batch, m.code AS material_code
            FROM boms b
            LEFT JOIN bom_items bi ON bi.bom_id = b.id
            LEFT JOIN materials m ON m.id = bi.material_id
            ORDER BY b.product_id ASC, b.is_active DESC, b.id DESC
        ');
        foreach ($allBomRows as $bRow) {
            $bPid = (int) $bRow['product_id'];
            $bId = (int) $bRow['bom_id'];
            if (! isset($bomsByProduct[$bPid][$bId])) {
                $bomsByProduct[$bPid][$bId] = [
                    'id' => $bId,
                    'version' => (string) ($bRow['version'] ?? ''),
                    'batch_size' => max(1.0, (float) ($bRow['batch_size'] ?? 1000)),
                    'is_active' => ((int) ($bRow['is_active'] ?? 0)) === 1,
                    'items' => [],
                ];
            }
            if ($bRow['material_code'] !== null) {
                $bomsByProduct[$bPid][$bId]['items'][] = [
                    'material_code' => trim((string) $bRow['material_code']),
                    'quantity_per_batch' => max(0.0, (float) ($bRow['quantity_per_batch'] ?? 0)),
                ];
            }
        }

        // 2. Load forecasts for needed years
        $forecastByProductMonth = [];
        $yearList = array_values($yearsNeeded);
        if ($yearList !== []) {
            $yearPlaceholders = [];
            $yearParams = [];
            foreach ($yearList as $idx => $yr) {
                $key = 'yr_'.$idx;
                $yearPlaceholders[] = ':'.$key;
                $yearParams[$key] = $yr;
            }
            $forecastRows = Database::select(
                'SELECT product_id, forecast_year, m1, m2, m3, m4, m5, m6, m7, m8, m9, m10, m11, m12
                 FROM sales_forecasts
                 WHERE forecast_year IN ('.implode(', ', $yearPlaceholders).')',
                $yearParams
            );
            foreach ($forecastRows as $row) {
                $pid = (int) $row['product_id'];
                $fYear = (int) $row['forecast_year'];
                for ($m = 1; $m <= 12; $m++) {
                    $qty = (float) ($row['m'.$m] ?? 0);
                    if ($qty > 0) {
                        $ym = sprintf('%04d-%02d', $fYear, $m);
                        $forecastByProductMonth[$pid][$ym] = ($forecastByProductMonth[$pid][$ym] ?? 0.0) + $qty;
                    }
                }
            }
        }

        // 3. Load Kebutuhan Sales (quotation & confirmed_so) for target months
        $salesByProductMonth = [];
        if ($periods !== []) {
            $ymPlaceholders = [];
            $ymParams = [];
            foreach ($periods as $idx => $p) {
                $key = 'ym_'.$idx;
                $ymPlaceholders[] = ':'.$key;
                $ymParams[$key] = $p['ym'];
            }
            $salesRows = Database::select(
                "SELECT product_id, sale_month, SUM(quantity) AS total_qty
                 FROM sales_histories
                 WHERE (doc_type IN ('quotation', 'sales_order') OR status IN ('quotation', 'confirmed_so'))
                   AND sale_month IN (".implode(', ', $ymPlaceholders).')
                 GROUP BY product_id, sale_month',
                $ymParams
            );
            foreach ($salesRows as $row) {
                $pid = (int) $row['product_id'];
                $ym = (string) $row['sale_month'];
                $qty = (float) ($row['total_qty'] ?? 0);
                if ($qty > 0) {
                    $salesByProductMonth[$pid][$ym] = $qty;
                }
            }
        }

        // 4. Compute rolling availability per product across the selected horizon
        $allEvaluatedRows = [];
        $summary = [
            'total_products_with_demand' => 0,
            'shortage_count' => 0,
            'available_count' => 0,
            'no_bom_shortage_count' => 0,
            'total_fg_stock' => 0.0,
            'total_demand' => 0.0,
            'total_shortage' => 0.0,
            'total_surplus' => 0.0,
            'total_batches' => 0,
        ];

        foreach ($products as $product) {
            $pid = (int) $product['id'];
            $pCode = trim((string) ($product['code'] ?? ''));
            $bqFgRow = $pCode !== '' ? ($fgBqByCode[$pCode] ?? null) : null;
            $fgStockFromBq = $bqFgRow !== null && ! empty($bqFgRow['stock_available']) && $bqFgRow['finished_good_stock'] !== null;
            $initialStock = $fgStockFromBq
                ? max(0.0, (float) $bqFgRow['finished_good_stock'])
                : max(0.0, (float) ($product['finished_good_stock'] ?? 0));
            $runningStock = $initialStock;

            $totalForecast = 0.0;
            $totalSales = 0.0;
            $totalDemand = 0.0;
            $totalShortage = 0.0;
            $firstShortagePeriod = null;
            $monthlyBreakdown = [];

            foreach ($periods as $p) {
                $ym = $p['ym'];
                $fQty = (float) ($forecastByProductMonth[$pid][$ym] ?? 0.0);
                $sQty = (float) ($salesByProductMonth[$pid][$ym] ?? 0.0);

                $demand = match ($source) {
                    'sales' => $sQty,
                    'combined' => $fQty + $sQty,
                    default => $fQty,
                };

                $openingStock = $runningStock;
                $netBalance = $openingStock - $demand;
                if ($netBalance >= 0) {
                    $shortage = 0.0;
                    $runningStock = $netBalance;
                    $mStatus = $demand > 0 ? 'available' : 'idle';
                } else {
                    $shortage = abs($netBalance);
                    $runningStock = 0.0;
                    $mStatus = 'shortage';
                    if ($firstShortagePeriod === null) {
                        $firstShortagePeriod = $p['label'];
                    }
                }

                $totalForecast += $fQty;
                $totalSales += $sQty;
                $totalDemand += $demand;
                $totalShortage += $shortage;

                $monthlyBreakdown[] = [
                    'ym' => $ym,
                    'short_label' => $p['short_label'],
                    'label' => $p['label'],
                    'forecast_qty' => round($fQty, 2),
                    'sales_qty' => round($sQty, 2),
                    'demand_qty' => round($demand, 2),
                    'opening_stock' => round($openingStock, 2),
                    'ending_stock' => round($runningStock, 2),
                    'shortage_qty' => round($shortage, 2),
                    'status' => $mStatus,
                ];
            }

            // Only include products that have demand in the selected horizon
            if ($totalDemand <= 0.0001) {
                continue;
            }

            $totalDemand = round($totalDemand, 2);
            $totalShortage = round($totalShortage, 2);
            $endingStock = round($runningStock, 2);
            $hasActiveBom = ((int) ($product['has_active_bom'] ?? 0)) > 0;
            $bomBatchSize = (float) ($product['active_bom_batch_size'] ?? 0);
            $stdBatchSize = (float) ($product['standard_batch_size'] ?? 0);
            $batchBasis = $bomBatchSize > 0 ? $bomBatchSize : ($stdBatchSize > 0 ? $stdBatchSize : 0.0);
            $estimatedBatches = ($totalShortage > 0 && $batchBasis > 0)
                ? (int) ceil($totalShortage / $batchBasis)
                : 0;
            $isShortage = $totalShortage > 0.0001;
            $coveragePct = $totalDemand > 0
                ? min(100.0, round(($initialStock / $totalDemand) * 100, 1))
                : 100.0;

            $summary['total_products_with_demand']++;
            $summary['total_fg_stock'] += $initialStock;
            $summary['total_demand'] += $totalDemand;
            if ($isShortage) {
                $summary['shortage_count']++;
                $summary['total_shortage'] += $totalShortage;
                $summary['total_batches'] += $estimatedBatches;
                if (! $hasActiveBom) {
                    $summary['no_bom_shortage_count']++;
                }
            } else {
                $summary['available_count']++;
                $summary['total_surplus'] += $endingStock;
            }

            $resolvedCategory = MasterController::resolveFinishGoodCategory(
                $product['category'] ?? null,
                $familyByProductId[$pid] ?? '',
                (string) ($product['name'] ?? '')
            );

            // Evaluate active BOM and alternative BOM material readiness against target production (shortage or 1 batch)
            $productBoms = array_values($bomsByProduct[$pid] ?? []);
            $bomVersionCount = count($productBoms);
            $activeBomReady = null;
            $activeBomShortCount = 0;
            $activeBomTotalItems = 0;
            $readyAlternativeCount = 0;

            if ($productBoms !== [] && ! empty($rmSnapshot['query_available'])) {
                foreach ($productBoms as $bomDef) {
                    $items = $bomDef['items'];
                    $totalItems = count($items);
                    if ($totalItems === 0) {
                        continue;
                    }
                    $evalTarget = $totalShortage > 0 ? $totalShortage : $bomDef['batch_size'];
                    $scale = $bomDef['batch_size'] > 0 ? ($evalTarget / $bomDef['batch_size']) : 1.0;
                    $shortCount = 0;
                    foreach ($items as $bItem) {
                        $reqQty = $bItem['quantity_per_batch'] * $scale;
                        $rmRow = $rmBqByCode[$bItem['material_code']] ?? null;
                        $availQty = ($rmRow !== null && is_numeric($rmRow['stock'] ?? null))
                            ? max(0.0, (float) $rmRow['stock'])
                            : 0.0;
                        if ($availQty + 0.0001 < $reqQty) {
                            $shortCount++;
                        }
                    }
                    if ($bomDef['is_active']) {
                        $activeBomReady = ($shortCount === 0);
                        $activeBomShortCount = $shortCount;
                        $activeBomTotalItems = $totalItems;
                    } elseif ($shortCount === 0) {
                        $readyAlternativeCount++;
                    }
                }
            }

            $allEvaluatedRows[] = [
                'product_id' => $pid,
                'product_code' => $pCode,
                'product_name' => (string) ($product['name'] ?? ''),
                'product_category' => $resolvedCategory,
                'unit' => (string) ($product['unit'] ?? 'Kg'),
                'finished_good_stock' => round($initialStock, 2),
                'stock_from_bigquery' => $fgStockFromBq,
                'stock_updated_at' => $fgStockFromBq ? ($bqFgRow['stock_as_of_date'] ?? null) : ($product['stock_updated_at'] ?? null),
                'total_forecast' => round($totalForecast, 2),
                'total_sales' => round($totalSales, 2),
                'total_demand' => $totalDemand,
                'total_shortage' => $totalShortage,
                'ending_stock' => $endingStock,
                'coverage_pct' => $coveragePct,
                'status' => $isShortage ? 'shortage' : 'available',
                'first_shortage_period' => $firstShortagePeriod,
                'has_active_bom' => $hasActiveBom,
                'active_bom_version' => (string) ($product['active_bom_version'] ?? ''),
                'bom_version_count' => $bomVersionCount,
                'active_bom_ready' => $activeBomReady,
                'active_bom_short_count' => $activeBomShortCount,
                'active_bom_total_items' => $activeBomTotalItems,
                'ready_alternative_count' => $readyAlternativeCount,
                'batch_basis' => round($batchBasis, 2),
                'estimated_batches' => $estimatedBatches,
                'monthly' => $monthlyBreakdown,
            ];
        }

        // Sort: shortage first (largest shortage on top), then available (largest demand on top)
        usort($allEvaluatedRows, static function (array $a, array $b): int {
            if ($a['status'] !== $b['status']) {
                return $a['status'] === 'shortage' ? -1 : 1;
            }
            if ($a['status'] === 'shortage') {
                return $b['total_shortage'] <=> $a['total_shortage'];
            }

            return $b['total_demand'] <=> $a['total_demand'];
        });

        // Apply status filter for visible rows
        $filteredRows = array_values(array_filter($allEvaluatedRows, static function (array $row) use ($statusFilter): bool {
            return match ($statusFilter) {
                'shortage' => $row['status'] === 'shortage',
                'available' => $row['status'] === 'available',
                'no_bom' => $row['status'] === 'shortage' && ! $row['has_active_bom'],
                default => true,
            };
        }));

        $firstPeriod = $periods[0];
        $lastPeriod = $periods[count($periods) - 1];
        $horizonLabel = count($periods) === 1
            ? $firstPeriod['full_label']
            : $firstPeriod['label'].' – '.$lastPeriod['label'];

        $summary['total_fg_stock'] = round($summary['total_fg_stock'], 2);
        $summary['total_demand'] = round($summary['total_demand'], 2);
        $summary['total_shortage'] = round($summary['total_shortage'], 2);
        $summary['total_surplus'] = round($summary['total_surplus'], 2);

        return [
            'year' => $year,
            'start_month' => $startMonth,
            'horizon' => $horizonMonths,
            'source' => $source,
            'status_filter' => $statusFilter,
            'horizon_label' => $horizonLabel,
            'periods' => $periods,
            'summary' => $summary,
            'fg_stock_snapshot_date' => $fgSnapshot['snapshot_date'] ?? null,
            'fg_stock_from_bigquery' => ! empty($fgSnapshot['query_available']),
            'rows' => $filteredRows,
            'total_unfiltered_rows' => count($allEvaluatedRows),
        ];
    }

    private static function detectDefaultStartMonth(int $year, string $source): int
    {
        if ($source !== 'sales') {
            $row = Database::selectOne(
                'SELECT
                    SUM(m1) AS s1, SUM(m2) AS s2, SUM(m3) AS s3, SUM(m4) AS s4,
                    SUM(m5) AS s5, SUM(m6) AS s6, SUM(m7) AS s7, SUM(m8) AS s8,
                    SUM(m9) AS s9, SUM(m10) AS s10, SUM(m11) AS s11, SUM(m12) AS s12
                 FROM sales_forecasts
                 WHERE forecast_year = :year',
                ['year' => $year]
            );
            if ($row) {
                $currentYear = (int) date('Y');
                $currentMonth = (int) date('n');
                // Prefer current/upcoming month if it has forecast data in current year
                if ($year === $currentYear) {
                    for ($m = $currentMonth; $m <= 12; $m++) {
                        if ((float) ($row['s'.$m] ?? 0) > 0) {
                            return $m;
                        }
                    }
                }
                for ($m = 1; $m <= 12; $m++) {
                    if ((float) ($row['s'.$m] ?? 0) > 0) {
                        return $m;
                    }
                }
            }
        }

        if ($source !== 'forecast') {
            $salesRow = Database::selectOne(
                "SELECT MIN(sale_month) AS first_ym
                 FROM sales_histories
                 WHERE (doc_type IN ('quotation', 'sales_order') OR status IN ('quotation', 'confirmed_so'))
                   AND sale_month LIKE :prefix",
                ['prefix' => sprintf('%04d-%%', $year)]
            );
            if (! empty($salesRow['first_ym']) && preg_match('/^\d{4}-(\d{2})$/', (string) $salesRow['first_ym'], $matches)) {
                return (int) $matches[1];
            }
        }

        return ($year === (int) date('Y')) ? (int) date('n') : 1;
    }
}
