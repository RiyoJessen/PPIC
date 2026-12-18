<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;
use App\Database\Database;

class SalesForecastService
{
    /**
     * Hitung dan simpan Forecast Sales 12 Bulan secara otomatis berdasarkan data riwayat penjualan aktual
     * (BigQuery mulai 1 Sep 2025 hingga terbaru + data lokal sales_histories) menggunakan metode
     * Hybrid OLS Linear Trend + Seasonal Index (fallback rata-rata jika < 2 bulan).
     *
     * @param  array<string, float>|null  $bigQueryMonthlyQty  Peta 'YYYY-MM' => qty (Kg) dari BigQuery; null = ambil otomatis jika tersedia.
     */
    public static function generateForecast12Months(
        int $productId,
        int $targetYear,
        int $userId,
        ?array $bigQueryMonthlyQty = null,
        ?string $bigQueryPeriodLabel = null,
        bool $writeAuditLog = true,
        int $startMonth = 1,
        int $horizonMonths = 12,
        bool $keepOtherMonths = true,
        ?array $geminiForecast = null,
        ?string $cutoff = null,
        ?array $productOverride = null
    ): array {
        $startMonth = max(1, min(12, $startMonth));
        $horizonMonths = max(1, min(12, $horizonMonths));
        $cutoff = $cutoff ?? ForecastSeriesService::lastCompleteMonth();
        $product = Database::selectOne('SELECT * FROM products WHERE id = :id', ['id' => $productId]);
        if (! $product) {
            throw new \RuntimeException('Produk tidak ditemukan.');
        }

        // Ambil agregasi penjualan per bulan (YYYY-MM) dari tabel lokal sales_histories (dibatasi <= cutoff)
        $localRows = Database::select("
            SELECT sale_month, status, SUM(quantity) as qty
            FROM sales_histories
            WHERE product_id = :pid
              AND status IN ('fulfilled', 'confirmed_so')
              AND sale_month <= :cutoff
            GROUP BY sale_month, status
            ORDER BY sale_month ASC
        ", ['pid' => $productId, 'cutoff' => $cutoff]);

        $localFulfilled = [];
        $localConfirmedSo = [];
        foreach ($localRows as $lr) {
            $monthKey = (string) ($lr['sale_month'] ?? '');
            $qty = max(0.0, (float) ($lr['qty'] ?? 0));
            if ($monthKey === '' || $qty <= 0) {
                continue;
            }
            if (($lr['status'] ?? '') === 'confirmed_so') {
                $localConfirmedSo[$monthKey] = ($localConfirmedSo[$monthKey] ?? 0.0) + $qty;
            } else {
                $localFulfilled[$monthKey] = ($localFulfilled[$monthKey] ?? 0.0) + $qty;
            }
        }

        // Jika data BigQuery tidak disuplai dari batch, ambil histori penuh sampai cutoff bulan selesai terakhir
        if ($bigQueryMonthlyQty === null) {
            $bigQueryMonthlyQty = [];
            $productCode = trim((string) ($product['code'] ?? ''));
            if ($productCode !== '') {
                try {
                    $bq = new BigQueryService;
                    $range = $bq->getSalesHistoryDateRange(null, null);
                    $bqStart = (string) ($range['start_date'] ?? '2014-01-01');
                    $bqEndExclusive = ForecastSeriesService::cutoffEndDateExclusive($cutoff);
                    if ($bqStart !== '' && $bqStart < $bqEndExclusive) {
                        $bqRows = $bq->getSalesHistoryByProductAndMonth($productCode, $bqStart, $bqEndExclusive);
                        foreach ($bqRows as $bqRow) {
                            $mKey = (string) ($bqRow['sales_month'] ?? '');
                            $mQty = max(0.0, (float) ($bqRow['quantity_kg'] ?? 0));
                            if ($mKey !== '' && $mKey <= $cutoff && $mQty > 0) {
                                $bigQueryMonthlyQty[$mKey] = ($bigQueryMonthlyQty[$mKey] ?? 0.0) + $mQty;
                            }
                        }
                        if ($bigQueryPeriodLabel === null && $bigQueryMonthlyQty !== []) {
                            $bigQueryPeriodLabel = date('d M Y', strtotime($bqStart)).' – '.ForecastSeriesService::formatMonthLabel($cutoff);
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('BigQuery fallback saat generateForecast12Months produk '.$productId.': '.$e->getMessage());
                }
            }
        }

        // Gabungkan data aktual BigQuery + SO/penjualan lokal tanpa double-counting aktual
        $allMonths = array_unique(array_merge(
            array_keys($bigQueryMonthlyQty),
            array_keys($localFulfilled),
            array_keys($localConfirmedSo)
        ));
        sort($allMonths);

        $rawCombined = [];
        $usedBigQuery = false;
        $usedLocal = false;
        foreach ($allMonths as $monthKey) {
            if ($monthKey > $cutoff) {
                continue;
            }
            $bqQty = max(0.0, (float) ($bigQueryMonthlyQty[$monthKey] ?? 0.0));
            $soQty = max(0.0, (float) ($localConfirmedSo[$monthKey] ?? 0.0));
            $fulfilledQty = max(0.0, (float) ($localFulfilled[$monthKey] ?? 0.0));

            if ($bqQty > 0) {
                $combinedQty = $bqQty + $soQty;
                $usedBigQuery = true;
                if ($soQty > 0) {
                    $usedLocal = true;
                }
            } else {
                $combinedQty = $fulfilledQty + $soQty;
                if ($combinedQty > 0) {
                    $usedLocal = true;
                }
            }

            if ($combinedQty > 0) {
                $rawCombined[$monthKey] = $combinedQty;
            }
        }

        // FASE 1: Bangun deret kalender penuh (bulan kosong diisi 0, data > cutoff dibuang) & hitung statistik standar
        $series = ForecastSeriesService::buildSeries($rawCombined, $cutoff);
        if ($series === []) {
            return [
                'id' => 0,
                'product_name' => $product['name'],
                'used_gemini' => false,
                'status' => ForecastSeriesService::STATUS_INSUFFICIENT,
                'skipped' => true,
                'warning' => 'Belum ada data transaksi hingga cutoff '.$cutoff.'.',
            ];
        }

        // Petakan bulan target per tahun (mendukung lintas tahun bila melewati Desember)
        $targetsByYear = [];
        $targetMonthKeys = [];
        for ($step = 0; $step < $horizonMonths; $step++) {
            $absMonth = ($targetYear * 12) + ($startMonth - 1) + $step;
            $yr = (int) floor($absMonth / 12);
            $m = ($absMonth % 12) + 1;
            $targetsByYear[$yr][$m] = $step + 1;
            $targetMonthKeys[] = sprintf('%04d-%02d', $yr, $m);
        }
        $firstTargetMonth = $targetMonthKeys[0] ?? sprintf('%04d-%02d', $targetYear, $startMonth);

        // FASE 2: Klasifikasi status produk (hormati product_override bila ada)
        if ($productOverride === null) {
            $allOverrides = ForecastSeriesService::loadActiveOverrides($firstTargetMonth);
            $normCode = ForecastSeriesService::normalizeProductCode((string) ($product['code'] ?? ''));
            $productOverride = $normCode !== '' ? ($allOverrides[$normCode] ?? null) : null;
        }
        $seriesStats = ForecastSeriesService::recentStats($series);
        $classification = ForecastSeriesService::classify($series, $productOverride, $firstTargetMonth);
        $productStatus = (string) $classification['status'];

        // Status insufficient (< 3 bulan bertransaksi): tanpa forecast otomatis
        if ($productStatus === ForecastSeriesService::STATUS_INSUFFICIENT) {
            return [
                'id' => 0,
                'product_name' => $product['name'],
                'used_gemini' => false,
                'status' => $productStatus,
                'confidence' => ForecastSeriesService::CONFIDENCE_LOW,
                'classification' => $classification,
                'stats' => $seriesStats,
                'skipped' => true,
                'warning' => $classification['warning'],
            ];
        }

        // FASE 3: Hitung statistik jangkar & stat_ref persis sesuai jalur (smooth / intermittent / new / override baseline)
        $anchors = ForecastSeriesService::computeAnchors($series, $targetMonthKeys, $classification);
        $confidenceLabel = (string) ($anchors['confidence'] ?? ForecastSeriesService::CONFIDENCE_HIGH);
        $statRefByMonth = is_array($anchors['stat_ref'] ?? null) ? $anchors['stat_ref'] : [];

        // Hanya status smooth, new, intermittent yang boleh masuk Gemini (dormant, discontinued, insufficient dilarang)
        if ($classification['send_to_gemini'] && $geminiForecast === null && AppConfig::getGeminiApiKey()) {
            $singleBatch = GeminiService::forecastSalesBatch(
                [[
                    'id' => $productId,
                    'code' => (string) ($product['code'] ?? ''),
                    'name' => (string) ($product['name'] ?? ''),
                    'unit' => (string) ($product['unit'] ?? 'Kg'),
                    'history' => $rawCombined,
                ]],
                $targetMonthKeys,
                null,
                null,
                $cutoff,
                $productOverride !== null && ! empty($product['code'])
                    ? [ForecastSeriesService::normalizeProductCode((string) $product['code']) => $productOverride]
                    : []
            );
            if (isset($singleBatch['forecasts'][$productId])) {
                $geminiForecast = [
                    'months' => $singleBatch['forecasts'][$productId]['months'],
                    'reason' => $singleBatch['forecasts'][$productId]['reason'] ?? '',
                    'model' => $singleBatch['model'],
                ];
            }
        }

        $geminiMonths = ($classification['send_to_gemini'] && is_array($geminiForecast['months'] ?? null))
            ? $geminiForecast['months']
            : [];
        $usedGemini = $geminiMonths !== [];

        if ($productStatus === ForecastSeriesService::STATUS_DISCONTINUED) {
            $methodLabel = 'discontinued';
        } elseif ($productStatus === ForecastSeriesService::STATUS_DORMANT) {
            $methodLabel = 'dormant';
        } elseif ($usedGemini) {
            $methodLabel = 'gemini_ai';
        } elseif ($productStatus === ForecastSeriesService::STATUS_INTERMITTENT) {
            $methodLabel = 'auto_intermittent';
        } elseif ($productStatus === ForecastSeriesService::STATUS_NEW) {
            $methodLabel = 'auto_new';
        } else {
            $methodLabel = 'auto_trend';
        }
        $sourceLabel = match (true) {
            $usedBigQuery && $usedLocal => 'BigQuery'.($bigQueryPeriodLabel ? " ({$bigQueryPeriodLabel})" : '').' & SO lokal',
            $usedBigQuery => 'BigQuery'.($bigQueryPeriodLabel ? " ({$bigQueryPeriodLabel})" : ''),
            default => 'riwayat penjualan / SO lokal',
        };
        $note = \in_array($productStatus, [ForecastSeriesService::STATUS_DORMANT, ForecastSeriesService::STATUS_DISCONTINUED], true)
            ? (string) ($classification['warning'] ?? 'Produk tidak aktif (forecast 0), perlu konfirmasi.')
            : 'Data dibuat dari Forecast AI';
        $geminiReasonText = trim((string) ($geminiForecast['reason'] ?? ''));
        if ($usedGemini && $geminiReasonText !== '') {
            // Simpan alasan AI agar halaman detail bisa menjelaskan kenapa angka forecast segini
            $note .= ' · AI Gemini: '.mb_substr(str_replace('·', '-', $geminiReasonText), 0, 200);
        }

        $primaryResult = null;
        $grandProjectedTotal = 0.0;
        foreach ($targetsByYear as $yr => $monthStepMap) {
            $existing = Database::selectOne(
                'SELECT * FROM sales_forecasts WHERE product_id = :pid AND forecast_year = :yr',
                ['pid' => $productId, 'yr' => $yr]
            );

            $months = [];
            $yearTotal = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                if (isset($monthStepMap[$m])) {
                    $periodKey = sprintf('%04d-%02d', $yr, $m);
                    if (\in_array($productStatus, [ForecastSeriesService::STATUS_DORMANT, ForecastSeriesService::STATUS_DISCONTINUED], true)) {
                        $projected = 0.0;
                    } elseif ($usedGemini && isset($geminiMonths[$periodKey]) && is_numeric($geminiMonths[$periodKey])) {
                        $projected = round(max(0.0, (float) $geminiMonths[$periodKey]), 2);
                    } else {
                        // Fallback stat_ref tanpa pembulatan kelipatan order
                        $projected = round(max(0.0, (float) ($statRefByMonth[$periodKey] ?? 0.0)), 2);
                    }
                    $months['m'.$m] = $projected;
                    $grandProjectedTotal += $projected;
                } elseif ($keepOtherMonths && $existing) {
                    $months['m'.$m] = max(0.0, (float) ($existing['m'.$m] ?? 0));
                } else {
                    $months['m'.$m] = 0.0;
                }
                $yearTotal += $months['m'.$m];
            }

            $payload = array_merge($months, [
                'product_id' => $productId,
                'forecast_year' => $yr,
                'method' => $methodLabel,
                'forecast_status' => $productStatus,
                'confidence' => $confidenceLabel,
                'warning' => $classification['warning'],
                'total_12m_qty' => round($yearTotal, 2),
                'notes' => $note,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            if ($existing) {
                Database::update('sales_forecasts', $payload, 'id = :id', ['id' => $existing['id']]);
                $fcId = (int) $existing['id'];
            } else {
                $payload['created_by'] = $userId;
                $payload['created_at'] = date('Y-m-d H:i:s');
                $fcId = Database::insert('sales_forecasts', $payload);
            }

            if ($primaryResult === null) {
                $primaryResult = array_merge($payload, [
                    'id' => $fcId,
                    'product_name' => $product['name'],
                    'used_gemini' => $usedGemini,
                    'status' => $productStatus,
                    'confidence' => $confidenceLabel,
                    'anchors' => $anchors,
                    'classification' => $classification,
                    'stats' => $seriesStats,
                    'skipped' => false,
                    'warning' => $classification['warning'],
                ]);
            }
        }

        if ($writeAuditLog) {
            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => 'GENERATE_SALES_FORECAST',
                'module' => 'Forecast Sales',
                'description' => "Generate Forecast Sales {$horizonMonths} bulan (mulai ".sprintf('%04d-%02d', $targetYear, $startMonth).") untuk {$product['name']} via ".($usedGemini ? "AI Gemini ({$geminiModel})" : 'fallback statistik')." dari {$sourceLabel}: total ".number_format($grandProjectedTotal, 0, ',', '.')." {$product['unit']}.",
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return $primaryResult ?? ['id' => 0, 'product_name' => $product['name'], 'used_gemini' => $usedGemini];
    }

    /**
     * Evaluasi kebutuhan produksi bersih, formula BOM, dan bahan baku untuk forecast 12 bulan.
     */
    public static function evaluateForecastToRawMaterials(int $year): array
    {
        $forecasts = Database::select('
            SELECT sf.*, p.code as product_code, p.name as product_name, p.unit as product_unit,
                   p.standard_batch_size, COALESCE(psb.current_qty, 0) as finished_good_stock
            FROM sales_forecasts sf
            JOIN products p ON p.id = sf.product_id
            LEFT JOIN product_stock_balances psb ON psb.product_id = p.id
            WHERE sf.forecast_year = :yr
            ORDER BY sf.id DESC
        ', ['yr' => $year]);

        $stockSummary = InventoryService::getMaterialStockSummary();
        $stockById = [];
        foreach ($stockSummary as $s) {
            $stockById[(int) $s['id']] = $s;
        }

        $results = [];
        foreach ($forecasts as $fc) {
            $pid = (int) $fc['product_id'];
            $forecastDemand = 0.0;
            for ($month = 1; $month <= 12; $month++) {
                $forecastDemand += max(0.0, (float) ($fc['m'.$month] ?? 0));
            }
            if ($forecastDemand <= 0) {
                $forecastDemand = max(0.0, (float) ($fc['total_12m_qty'] ?? 0));
            }
            $finishedGoodStock = max(0.0, (float) $fc['finished_good_stock']);
            $netProduction = max(0.0, $forecastDemand - $finishedGoodStock);

            $bom = Database::selectOne('
                SELECT * FROM boms WHERE product_id = :pid AND is_active = 1 ORDER BY id DESC LIMIT 1
            ', ['pid' => $pid]);

            $allBoms = Database::select(
                'SELECT * FROM boms WHERE product_id = :pid ORDER BY id DESC',
                ['pid' => $pid]
            );
            $candidateEvaluations = [];
            foreach ($allBoms as $candidateBom) {
                $candidateEvaluations[] = self::evaluateBomForProduction($candidateBom, $netProduction, $fc, $stockById);
            }

            $activeEvaluation = null;
            $alternativeBoms = [];
            foreach ($candidateEvaluations as $candidate) {
                if ($bom && (int) $candidate['bom']['id'] === (int) $bom['id']) {
                    $activeEvaluation = $candidate;
                } else {
                    $alternativeBoms[] = $candidate;
                }
            }
            usort($alternativeBoms, static function (array $a, array $b): int {
                return [$a['shortage_count'], -$a['covered_item_count'], $a['estimated_replenishment_cost']]
                    <=> [$b['shortage_count'], -$b['covered_item_count'], $b['estimated_replenishment_cost']];
            });

            $hasFormula = $activeEvaluation !== null && ! empty($activeEvaluation['rm_requirements']);
            $shortageCount = $activeEvaluation['shortage_count'] ?? 0;

            $results[] = [
                'forecast' => $fc,
                'forecast_demand' => round($forecastDemand, 2),
                'finished_good_stock' => $finishedGoodStock,
                'net_production' => round($netProduction, 2),
                'monthly_demand' => round($forecastDemand / 12, 2),
                'required_batches' => $activeEvaluation['required_batches'] ?? 0,
                'has_formula' => $hasFormula,
                'bom' => $activeEvaluation['bom'] ?? null,
                'rm_status' => ! $hasFormula
                    ? 'no_formula'
                    : ($netProduction <= 0
                        ? 'not_required'
                        : ($shortageCount === 0 ? 'available' : 'shortage')),
                'rm_requirements' => $activeEvaluation['rm_requirements'] ?? [],
                'shortage_count' => $shortageCount,
                'alternative_boms' => $alternativeBoms,
            ];
        }

        return $results;
    }

    private static function evaluateBomForProduction(array $bom, float $netProduction, array $forecast, array $stockById): array
    {
        $bomItems = Database::select('
            SELECT bi.*, m.code as material_code, m.name as material_name, m.unit as material_unit,
                   m.unit_cost, m.lead_time_days
            FROM bom_items bi
            JOIN materials m ON m.id = bi.material_id
            WHERE bi.bom_id = :bid
        ', ['bid' => $bom['id']]);

        $batchSize = max(1.0, (float) ($bom['batch_size'] ?: $forecast['standard_batch_size'] ?: 1000));
        $requiredBatches = $netProduction > 0 ? (int) ceil($netProduction / $batchSize) : 0;
        $requirements = [];
        $shortageCount = 0;
        $coveredItemCount = 0;
        $estimatedReplenishmentCost = 0.0;

        foreach ($bomItems as $item) {
            $materialId = (int) $item['material_id'];
            $stock = $stockById[$materialId] ?? [];
            $available = max(0.0, (float) ($stock['available_stock'] ?? 0));
            $needed = round((float) $item['quantity_per_batch'] * $requiredBatches, 2);
            $shortage = max(0.0, round($needed - $available, 2));
            if ($shortage > 0) {
                $shortageCount++;
            } else {
                $coveredItemCount++;
            }

            $minimumStock = max(0.0, (float) ($stock['minimum_stock'] ?? $item['min_stock'] ?? 0));
            $buyQty = MaterialPlanningService::calculateReplenishmentQuantity($needed, $minimumStock, $available);
            $unitCost = (float) ($stock['unit_cost'] ?? $item['unit_cost'] ?? 0);
            $estimatedReplenishmentCost += $buyQty * $unitCost;

            $requirements[] = [
                'material_id' => $materialId,
                'material_code' => $item['material_code'],
                'material_name' => $item['material_name'],
                'unit' => $item['material_unit'] ?: $item['unit'],
                'needed_12m' => $needed,
                'available_stock' => $available,
                'shortage_qty' => $shortage,
                'recommended_qty' => $buyQty,
                'supplier_name' => $stock['supplier_name'] ?? '-',
                'lead_time_days' => (int) ($stock['supplier_lead_time'] ?? $item['lead_time_days'] ?? 5),
            ];
        }

        return [
            'bom' => $bom,
            'required_batches' => $requiredBatches,
            'rm_requirements' => $requirements,
            'shortage_count' => $shortageCount,
            'covered_item_count' => $coveredItemCount,
            'estimated_replenishment_cost' => $estimatedReplenishmentCost,
        ];
    }
}
