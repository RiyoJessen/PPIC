<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;
use App\Database\Database;

/**
 * Single source of truth for:
 * - Normalized product codes
 * - Cutoff window (`lastCompleteMonth`)
 * - Full-calendar monthly series (`buildSeries`)
 * - Calendar-inclusive statistics (`recentStats`)
 * - Product classification (`classify`) & immutable-audit `product_overrides`
 * - Phase 3 anchor calculation (`computeAnchors`: smooth OLS 24-36m + MA-12 seasonality, intermittent order_unit, new avg_3m)
 */
class ForecastSeriesService
{
    public const STATUS_INSUFFICIENT = 'insufficient';

    public const STATUS_DORMANT = 'dormant';

    public const STATUS_DISCONTINUED = 'discontinued';

    public const STATUS_NEW = 'new';

    public const STATUS_INTERMITTENT = 'intermittent';

    public const STATUS_SMOOTH = 'smooth';

    public const CONFIDENCE_HIGH = 'tinggi';

    public const CONFIDENCE_LOW = 'rendah';

    /** Pola penjualan per bulan kalender (Jan–Des) */
    public const PATTERN_ROUTINE = 'rutin';

    public const PATTERN_SEASONAL = 'musiman';

    public const PATTERN_SPORADIC = 'sporadis';

    public const PATTERN_UNKNOWN = 'belum_cukup';

    /** Jendela histori (bulan) untuk profil bulanan */
    private const PROFILE_WINDOW_MONTHS = 36;

    /** Peluang minimal agar sebuah bulan dianggap "bulan biasa laku" */
    private const PROFILE_PEAK_PROB = 0.6;

    /** Bobot minimum bulan di luar musim: forecast tetap kecil, tidak nol mutlak */
    private const PROFILE_OFFSEASON_FLOOR = 0.1;

    /** @var list<string> */
    public const ALL_STATUSES = [
        self::STATUS_INSUFFICIENT,
        self::STATUS_DORMANT,
        self::STATUS_DISCONTINUED,
        self::STATUS_NEW,
        self::STATUS_INTERMITTENT,
        self::STATUS_SMOOTH,
    ];

    /** @var list<string> */
    public const GEMINI_ELIGIBLE_STATUSES = [
        self::STATUS_SMOOTH,
        self::STATUS_NEW,
        self::STATUS_INTERMITTENT,
    ];

    private const MONTH_SHORT_ID = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private const MONTH_FULL_ID = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Satu fungsi normalisasi kode produk yang dipakai di mana-mana (BigQuery, MySQL, Override, Evaluasi).
     * Menyamakan '000000001100011807' dengan '1100011807', menjaga 'YB01' tetap apa adanya.
     */
    public static function normalizeProductCode(string $productCode): string
    {
        return BigQueryService::normalizeSalesProductCode($productCode);
    }

    /**
     * FASE 1: Bulan kalender terakhir yang sudah selesai (default: bulan lalu Asia/Jakarta).
     */
    public static function lastCompleteMonth(
        ?\DateTimeInterface $now = null,
        ?string $configuredCutoff = null,
        ?int $lagMonths = null
    ): string {
        $explicit = $configuredCutoff !== null ? trim($configuredCutoff) : (AppConfig::getForecastCutoffMonth() ?? '');
        if ($explicit !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $explicit) === 1) {
            return $explicit;
        }

        $lag = $lagMonths !== null ? max(1, $lagMonths) : AppConfig::getForecastCutoffLagMonths();
        $ref = $now !== null
            ? \DateTimeImmutable::createFromInterface($now)
            : new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));

        return $ref
            ->modify('first day of this month')
            ->modify("-{$lag} months")
            ->format('Y-m');
    }

    public static function cutoffEndDateExclusive(string $cutoff): string
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m', $cutoff);
        if (! $dt) {
            throw new \InvalidArgumentException("Format cutoff tidak valid: {$cutoff}");
        }

        return $dt->modify('+1 month')->format('Y-m-01');
    }

    /**
     * FASE 1: Bangun deret kalender penuh per produk dari bulan transaksi pertama sampai cutoff.
     *
     * @param  array<string, float|int|string>  $raw
     * @return array<string, float>
     */
    public static function buildSeries(array $raw, ?string $cutoff = null): array
    {
        $cutoff = $cutoff ?? self::lastCompleteMonth();
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $cutoff) !== 1) {
            throw new \InvalidArgumentException("Format cutoff tidak valid: {$cutoff}");
        }

        $clean = [];
        foreach ($raw as $monthKey => $qty) {
            $ym = trim((string) $monthKey);
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym) !== 1) {
                continue;
            }
            if ($ym > $cutoff) {
                continue;
            }
            if (! is_numeric($qty)) {
                continue;
            }
            $val = (float) $qty;
            if (! is_finite($val) || $val <= 0.0) {
                continue;
            }
            $clean[$ym] = ($clean[$ym] ?? 0.0) + $val;
        }

        if ($clean === []) {
            return [];
        }

        ksort($clean);
        $firstYm = (string) array_key_first($clean);
        $cursor = \DateTimeImmutable::createFromFormat('!Y-m', $firstYm);
        $end = \DateTimeImmutable::createFromFormat('!Y-m', $cutoff);
        if (! $cursor || ! $end || $cursor > $end) {
            return [];
        }

        $series = [];
        while ($cursor <= $end) {
            $ym = $cursor->format('Y-m');
            $series[$ym] = isset($clean[$ym]) ? round((float) $clean[$ym], 2) : 0.0;
            $cursor = $cursor->modify('+1 month');
        }

        return $series;
    }

    /**
     * FASE 1: Hitung statistik standar dari deret kalender penuh (bulan nol ikut dihitung).
     *
     * @param  array<string, float>  $series
     * @return array<string, mixed>
     */
    public static function recentStats(array $series): array
    {
        if ($series === []) {
            return [
                'total_months' => 0,
                'active_months' => 0,
                'zero_months' => 0,
                'zero_ratio' => 1.0,
                'first_month' => null,
                'cutoff' => null,
                'last_active_month' => null,
                'last' => 0.0,
                'avg_all' => 0.0,
                'active_avg_all' => 0.0,
                'avg_3m' => 0.0,
                'avg_6m' => 0.0,
                'avg_12m' => 0.0,
                'med_12m' => 0.0,
                'active_avg_12m' => 0.0,
                'active_months_12m' => 0,
                'window_12m_len' => 0,
                'order_prob_12m' => 0.0,
                'intermittent_forecast' => 0.0,
                'min_12m' => 0.0,
                'max_12m' => 0.0,
            ];
        }

        ksort($series);
        $keys = array_keys($series);
        $values = array_map(static fn ($v): float => max(0.0, (float) $v), array_values($series));
        $totalMonths = count($values);

        $activeValuesAll = [];
        $lastActiveMonth = null;
        foreach ($series as $ym => $qty) {
            $q = max(0.0, (float) $qty);
            if ($q > 0.0) {
                $activeValuesAll[] = $q;
                $lastActiveMonth = (string) $ym;
            }
        }
        $activeMonths = count($activeValuesAll);
        $zeroMonths = $totalMonths - $activeMonths;
        $zeroRatio = $totalMonths > 0 ? round($zeroMonths / $totalMonths, 4) : 1.0;

        $avgAll = array_sum($values) / $totalMonths;
        $activeAvgAll = $activeMonths > 0 ? (array_sum($activeValuesAll) / $activeMonths) : 0.0;

        $win3 = array_slice($values, -min(3, $totalMonths));
        $win6 = array_slice($values, -min(6, $totalMonths));
        $win12 = array_slice($values, -min(12, $totalMonths));

        $avg3m = count($win3) > 0 ? (array_sum($win3) / count($win3)) : 0.0;
        $avg6m = count($win6) > 0 ? (array_sum($win6) / count($win6)) : 0.0;
        $avg12m = count($win12) > 0 ? (array_sum($win12) / count($win12)) : 0.0;
        $med12m = self::median($win12);

        $active12 = array_values(array_filter($win12, static fn (float $v): bool => $v > 0.0));
        $window12Len = count($win12);
        $activeMonths12 = count($active12);
        $activeAvg12m = $activeMonths12 > 0 ? (array_sum($active12) / $activeMonths12) : 0.0;
        $orderProb12m = $window12Len > 0 ? ($activeMonths12 / $window12Len) : 0.0;
        $intermittentForecast = $activeAvg12m * $orderProb12m;

        return [
            'total_months' => $totalMonths,
            'active_months' => $activeMonths,
            'zero_months' => $zeroMonths,
            'zero_ratio' => $zeroRatio,
            'first_month' => (string) $keys[0],
            'cutoff' => (string) $keys[$totalMonths - 1],
            'last_active_month' => $lastActiveMonth,
            'last' => round($values[$totalMonths - 1], 2),
            'avg_all' => round($avgAll, 2),
            'active_avg_all' => round($activeAvgAll, 2),
            'avg_3m' => round($avg3m, 2),
            'avg_6m' => round($avg6m, 2),
            'avg_12m' => round($avg12m, 2),
            'med_12m' => round($med12m, 2),
            'active_avg_12m' => round($activeAvg12m, 2),
            'active_months_12m' => $activeMonths12,
            'window_12m_len' => $window12Len,
            'order_prob_12m' => round($orderProb12m, 4),
            'intermittent_forecast' => round($intermittentForecast, 2),
            'min_12m' => $win12 !== [] ? round(min($win12), 2) : 0.0,
            'max_12m' => $win12 !== [] ? round(max($win12), 2) : 0.0,
        ];
    }

    /**
     * Profil penjualan per bulan kalender (Jan–Des) dari histori maksimal 36 bulan terakhir.
     *
     * Untuk tiap bulan kalender dihitung:
     * - prob: dari sekian tahun teramati, berapa kali bulan itu ada penjualan (0..1)
     * - avg_when_sold: rata-rata qty saat bulan itu laku
     * - weight: bobot relatif bulan itu terhadap rata-rata bulanan (rata-rata 12 bobot = 1).
     *   Untuk pola musiman, bulan di luar musim tetap diberi bobot kecil (PROFILE_OFFSEASON_FLOOR), bukan nol mutlak.
     *
     * Pola:
     * - rutin: >= 80% bulan dalam jendela ada penjualan, atau >= 10 bulan kalender biasa laku
     * - musiman: penjualan terkumpul (>= 70%) pada 1–9 bulan kalender yang berulang tiap tahun (prob >= 0.6)
     * - sporadis: kosong acak tanpa pola bulan
     * - belum_cukup: histori < 24 bulan (belum bisa membandingkan antar tahun)
     *
     * @param  array<string, float>  $series
     * @return array<string, mixed>
     */
    public static function monthlyProfile(array $series): array
    {
        ksort($series);
        $window = array_slice($series, -self::PROFILE_WINDOW_MONTHS, null, true);
        $windowLen = count($window);

        $obs = array_fill_keys(self::calendarMonthKeys(), 0);
        $sold = $obs;
        $sumSold = array_fill_keys(self::calendarMonthKeys(), 0.0);
        $activeTotal = 0;
        foreach ($window as $ym => $qty) {
            $mm = substr((string) $ym, 5, 2);
            if (! isset($obs[$mm])) {
                continue;
            }
            $obs[$mm]++;
            $q = max(0.0, (float) $qty);
            if ($q > 0.0) {
                $sold[$mm]++;
                $sumSold[$mm] += $q;
                $activeTotal++;
            }
        }

        $months = [];
        $peakMonths = [];
        $expectedSum = 0.0;
        foreach (self::calendarMonthKeys() as $mm) {
            $prob = $obs[$mm] > 0 ? $sold[$mm] / $obs[$mm] : 0.0;
            $avgSold = $sold[$mm] > 0 ? $sumSold[$mm] / $sold[$mm] : 0.0;
            $expected = $prob * $avgSold;
            $expectedSum += $expected;
            $isPeak = $obs[$mm] >= 2 && $prob >= self::PROFILE_PEAK_PROB;
            if ($isPeak) {
                $peakMonths[] = $mm;
            }
            $months[$mm] = [
                'label' => self::MONTH_SHORT_ID[(int) $mm],
                'obs' => $obs[$mm],
                'sold' => $sold[$mm],
                'prob' => round($prob, 2),
                'avg_when_sold' => round($avgSold, 2),
                'expected' => round($expected, 2),
                'is_peak' => $isPeak,
                'weight' => 1.0,
            ];
        }

        $activeInPeak = 0;
        foreach ($peakMonths as $mm) {
            $activeInPeak += $sold[$mm];
        }
        $activeRatio = $windowLen > 0 ? $activeTotal / $windowLen : 0.0;
        $peakCount = count($peakMonths);

        if ($windowLen < 24 || $activeTotal === 0) {
            $pattern = self::PATTERN_UNKNOWN;
        } elseif ($activeRatio >= 0.8 || $peakCount >= 10) {
            $pattern = self::PATTERN_ROUTINE;
        } elseif ($peakCount >= 1 && $peakCount <= 9 && ($activeInPeak / $activeTotal) >= 0.7) {
            $pattern = self::PATTERN_SEASONAL;
        } else {
            $pattern = self::PATTERN_SPORADIC;
        }

        // Bobot per bulan untuk pola musiman & rutin (bulan dengan peluang laku rendah dibuat lebih kecil).
        // Rata-rata 12 bobot ≈ 1 agar total tahunan tetap terjaga.
        $meanExpected = $expectedSum / 12.0;
        $usesWeights = $pattern === self::PATTERN_SEASONAL || $pattern === self::PATTERN_ROUTINE;
        if ($usesWeights && $meanExpected > 0.0) {
            $floor = self::PROFILE_OFFSEASON_FLOOR;
            foreach ($months as $mm => $info) {
                $shape = $info['expected'] / $meanExpected;
                $months[$mm]['weight'] = round(((1.0 - $floor) * $shape) + $floor, 2);
            }
        }

        $peakLabels = array_map(static fn (string $mm): string => self::MONTH_SHORT_ID[(int) $mm], $peakMonths);
        $meta = self::getPatternMeta($pattern);

        return [
            'pattern' => $pattern,
            'label' => $meta['label'],
            'tone' => $meta['tone'],
            'description' => $pattern === self::PATTERN_SEASONAL
                ? 'Biasanya hanya laku di bulan: '.implode(', ', $peakLabels).'. Bulan lain forecast dibuat kecil.'
                : $meta['description'],
            'window_months' => $windowLen,
            'active_ratio' => round($activeRatio, 2),
            'uses_weights' => $usesWeights && $meanExpected > 0.0,
            'peak_months' => $peakMonths,
            'peak_labels' => $peakLabels,
            'months' => $months,
        ];
    }

    /**
     * @return array{label:string, tone:string, description:string}
     */
    public static function getPatternMeta(string $pattern): array
    {
        return match ($pattern) {
            self::PATTERN_ROUTINE => [
                'label' => 'Laku Rutin Tiap Bulan',
                'tone' => 'success',
                'description' => 'Produk terjual hampir setiap bulan. Bulan dengan peluang laku lebih rendah forecast-nya dibuat lebih kecil.',
            ],
            self::PATTERN_SEASONAL => [
                'label' => 'Musiman (Bulan Tertentu)',
                'tone' => 'warning',
                'description' => 'Produk hanya laku di bulan-bulan tertentu.',
            ],
            self::PATTERN_SPORADIC => [
                'label' => 'Sporadis (Tidak Berpola)',
                'tone' => 'secondary',
                'description' => 'Penjualan muncul acak, tidak terikat bulan tertentu.',
            ],
            default => [
                'label' => 'Pola Belum Terbaca',
                'tone' => 'light',
                'description' => 'Histori kurang dari 24 bulan, pola bulanan belum bisa dibandingkan antar tahun.',
            ],
        };
    }

    /**
     * @return list<string>
     */
    private static function calendarMonthKeys(): array
    {
        return ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'];
    }

    /**
     * FASE 2: Klasifikasi status produk (aturan dormant tetap dipertahankan menunggu konfirmasi revisi B).
     *
     * @param  array<string, float>  $series
     * @param  array<string, mixed>|null  $override
     * @return array<string, mixed>
     */
    public static function classify(
        array $series,
        ?array $override = null,
        ?string $targetStartMonth = null
    ): array {
        $stats = self::recentStats($series);
        $totalMonths = (int) $stats['total_months'];
        $activeMonths = (int) $stats['active_months'];
        $zeroRatio = (float) $stats['zero_ratio'];
        $lastActiveMonth = $stats['last_active_month'];

        $values = array_values(array_map(static fn ($v): float => max(0.0, (float) $v), $series));
        $gap = 0;
        for ($i = $totalMonths - 1; $i >= 0; $i--) {
            if ($values[$i] <= 0.0) {
                $gap++;
            } else {
                break;
            }
        }

        $beforeTrailing = array_slice($values, 0, max(0, $totalMonths - $gap));
        $allTimeMaxPastGap = self::longestZeroRun($beforeTrailing);
        $recentBeforeTrailing = count($beforeTrailing) > 36
            ? array_slice($beforeTrailing, -36)
            : $beforeTrailing;
        $recentMaxPastGap = self::longestZeroRun($recentBeforeTrailing);

        $lastActiveLabel = is_string($lastActiveMonth) && $lastActiveMonth !== ''
            ? self::formatMonthLabel($lastActiveMonth, true)
            : 'awal pencatatan';

        $salesPattern = self::monthlyProfile($series);
        // Produk musiman yang sedang "di luar musim": jeda nol saat ini masih sepanjang jeda normal antar musim → bukan dormant
        $isOffSeasonGap = $salesPattern['pattern'] === self::PATTERN_SEASONAL
            && $gap > 0
            && $gap <= $recentMaxPastGap;

        $warning = null;
        if ($activeMonths < 3) {
            $autoStatus = self::STATUS_INSUFFICIENT;
            $warning = 'Data tidak cukup (kurang dari 3 bulan bertransaksi).';
        } elseif (! $isOffSeasonGap && ($gap >= 6 || ($gap >= 3 && $gap > (2 * $recentMaxPastGap)))) {
            $autoStatus = self::STATUS_DORMANT;
            $warning = "Tidak ada pengiriman sejak {$lastActiveLabel}, perlu konfirmasi.";
        } elseif ($totalMonths < 12) {
            $autoStatus = self::STATUS_NEW;
        } elseif ($zeroRatio > 0.30) {
            $autoStatus = self::STATUS_INTERMITTENT;
        } else {
            $autoStatus = self::STATUS_SMOOTH;
        }

        $finalStatus = $autoStatus;
        $overrideApplied = false;
        $overrideBaselineKg = null;
        $overrideReplacementCode = null;
        $overrideInfo = null;
        if ($override !== null) {
            $isActiveOverride = ! array_key_exists('is_active', $override) || ((int) $override['is_active']) === 1;
            $manualStatus = strtolower(trim((string) ($override['status_manual'] ?? '')));
            $effectiveFrom = trim((string) ($override['berlaku_mulai'] ?? ''));
            $effectiveUntil = trim((string) ($override['berlaku_sampai'] ?? ''));

            $startsOk = $effectiveFrom === ''
                || $targetStartMonth === null
                || $targetStartMonth === ''
                || $effectiveFrom <= $targetStartMonth;
            $endsOk = $effectiveUntil === ''
                || $targetStartMonth === null
                || $targetStartMonth === ''
                || $targetStartMonth <= $effectiveUntil;

            if ($isActiveOverride && $startsOk && $endsOk && \in_array($manualStatus, self::ALL_STATUSES, true)) {
                $finalStatus = $manualStatus;
                $overrideApplied = true;
                $rawBase = $override['baseline_kg'] ?? null;
                if (is_numeric($rawBase) && (float) $rawBase > 0) {
                    $overrideBaselineKg = round((float) $rawBase, 2);
                }
                $repCode = trim((string) ($override['kode_produk_pengganti'] ?? ''));
                $overrideReplacementCode = $repCode !== '' ? self::normalizeProductCode($repCode) : null;
                $overrideInfo = [
                    'id' => isset($override['id']) ? (int) $override['id'] : null,
                    'status_manual' => $manualStatus,
                    'baseline_kg' => $overrideBaselineKg,
                    'kode_produk_pengganti' => $overrideReplacementCode,
                    'alasan' => trim((string) ($override['alasan'] ?? '')),
                    'berlaku_mulai' => $effectiveFrom !== '' ? $effectiveFrom : null,
                    'berlaku_sampai' => $effectiveUntil !== '' ? $effectiveUntil : null,
                    'diubah_oleh' => trim((string) ($override['diubah_oleh'] ?? '')),
                ];

                if ($finalStatus === self::STATUS_DISCONTINUED) {
                    $repNote = $overrideReplacementCode !== null
                        ? " Pengganti: {$overrideReplacementCode}."
                        : '';
                    $warning = "Produk dihentikan (discontinued) sejak {$effectiveFrom}.{$repNote}";
                } elseif ($finalStatus === self::STATUS_DORMANT) {
                    $warning = "Status manual dormant: tidak ada pengiriman sejak {$lastActiveLabel}, perlu konfirmasi.";
                } elseif ($finalStatus === self::STATUS_INSUFFICIENT) {
                    $warning = 'Status manual: data tidak cukup untuk forecast otomatis.';
                } else {
                    $warning = null;
                }
            }
        }

        $sendToGemini = \in_array($finalStatus, self::GEMINI_ELIGIBLE_STATUSES, true);
        $meta = self::getStatusMeta($finalStatus);

        return [
            'status' => $finalStatus,
            'auto_status' => $autoStatus,
            'label' => $meta['label'],
            'tone' => $meta['tone'],
            'description' => $meta['description'],
            'gap' => $gap,
            'max_past_gap' => $recentMaxPastGap,
            'all_time_max_past_gap' => $allTimeMaxPastGap,
            'active_months' => $activeMonths,
            'total_months' => $totalMonths,
            'zero_ratio' => $zeroRatio,
            'last_active_month' => $lastActiveMonth,
            'last_active_label' => $lastActiveLabel,
            'send_to_gemini' => $sendToGemini,
            'warning' => $warning,
            'override_applied' => $overrideApplied,
            'override_baseline_kg' => $overrideBaselineKg,
            'override_replacement_code' => $overrideReplacementCode,
            'override' => $overrideInfo,
            'sales_pattern' => $salesPattern,
        ];
    }

    /**
     * FASE 3: Hitung statistik jangkar & stat_ref per bulan target sesuai jalur klasifikasi produk.
     *
     * Jalur:
     * 1. dormant / discontinued / insufficient: baseline = 0, stat_ref = 0 (kecuali override ke smooth/intermittent dengan baseline_kg)
     * 2. override baseline_kg (misal dormant -> smooth/intermittent): pakai baseline_kg sebagai trend_base/baseline, BUKAN deret 0
     * 3. new (< 12 bulan): tanpa OLS & musiman -> avg_3m kalender penuh, season_idx = 1.0, confidence = 'rendah'
     * 4. intermittent (> 30% nol): tanpa OLS & musiman (season_idx = 1.0) -> active_avg_12m * order_prob_12m;
     *    hitung juga order_unit (modus/GCD ukuran order 24 bln terakhir untuk info UI); confidence = 'rendah' jika order_prob_12m < 0.3
     * 5. smooth:
     *    - OLS jendela 24-36 bulan terakhir (minimal 12 bulan), slope dibatasi +-8% rata-rata jendela
     *    - Pengaman arah: jika tanda slope berlawanan dengan arah rata-rata tahunan terakhir, kecilkan/netralkan slope & pakai level 6-12 bulan terakhir sebagai trend_base
     *    - Indeks musiman: rasio terhadap rata-rata bergerak 12 bulan (MA-12), dihaluskan 0.6 * ratio + 0.4 di rentang 0.70 - 1.35.
     *      Bila observasi bulan target < 4 atau variasi (CV) sangat tinggi (> 0.65), pakai 1.00 dan confidence = 'rendah'.
     *    - stat_ref = trend_base * season_idx (tidak dibulatkan ke kelipatan order)
     *
     * @param  array<string, float>  $series
     * @param  list<string>  $targetMonths
     * @param  array<string, mixed>|null  $classification
     * @return array<string, mixed>
     */
    public static function computeAnchors(
        array $series,
        array $targetMonths,
        ?array $classification = null
    ): array {
        $stats = self::recentStats($series);
        $classification = $classification ?? self::classify($series, null, $targetMonths[0] ?? null);
        $status = (string) ($classification['status'] ?? self::STATUS_SMOOTH);
        $overrideBaselineKg = isset($classification['override_baseline_kg']) && is_numeric($classification['override_baseline_kg'])
            ? (float) $classification['override_baseline_kg']
            : null;
        $overrideApplied = ! empty($classification['override_applied']);
        $salesPattern = is_array($classification['sales_pattern'] ?? null)
            ? $classification['sales_pattern']
            : self::monthlyProfile($series);
        $isSeasonal = ($salesPattern['pattern'] ?? null) === self::PATTERN_SEASONAL;
        $usesMonthWeights = ! empty($salesPattern['uses_weights']);

        $zeroResult = static fn (string $conf, ?string $note = null): array => [
            'status' => $status,
            'pathway' => $status,
            'confidence' => $conf,
            'confidence_reason' => $note,
            'trend_base' => 0.0,
            'slope' => 0.0,
            'ols_window_months' => 0,
            'ols_raw_slope' => 0.0,
            'slope_guard_triggered' => false,
            'season_idx' => array_fill_keys(array_map(static fn ($m) => substr($m, 5, 2), $targetMonths), 1.0),
            'season_confidence' => [],
            'stat_ref' => array_fill_keys($targetMonths, 0.0),
            'order_unit' => null,
            'used_override_baseline' => false,
            'stats' => $stats,
        ];

        if ($status === self::STATUS_INSUFFICIENT) {
            return $zeroResult(self::CONFIDENCE_LOW, 'Data transaksi kurang dari 3 bulan');
        }
        if ($status === self::STATUS_DORMANT || $status === self::STATUS_DISCONTINUED) {
            return $zeroResult(self::CONFIDENCE_HIGH, $classification['warning'] ?? 'Produk tidak aktif');
        }

        // Jalur Override Baseline (misal produk dormant diaktifkan lagi mulai Maret dengan baseline_kg)
        if ($overrideApplied && $overrideBaselineKg !== null && $overrideBaselineKg > 0) {
            $base = round($overrideBaselineKg, 2);
            $seasonIdx = [];
            $statRef = [];
            foreach ($targetMonths as $tm) {
                $mm = substr($tm, 5, 2);
                $seasonIdx[$mm] = 1.0;
                $statRef[$tm] = $base;
            }

            return [
                'status' => $status,
                'pathway' => 'override_baseline',
                'confidence' => self::CONFIDENCE_LOW,
                'confidence_reason' => 'Menggunakan baseline manual dari product_overrides (bukan deret nol historis)',
                'trend_base' => $base,
                'slope' => 0.0,
                'ols_window_months' => 0,
                'ols_raw_slope' => 0.0,
                'slope_guard_triggered' => false,
                'season_idx' => $seasonIdx,
                'season_confidence' => [],
                'stat_ref' => $statRef,
                'order_unit' => $status === self::STATUS_INTERMITTENT ? self::detectOrderUnit($series) : null,
                'used_override_baseline' => true,
                'stats' => $stats,
            ];
        }

        // Jalur NEW (< 12 bulan): tanpa OLS dan musiman, pakai avg_3m kalender penuh, confidence = rendah
        if ($status === self::STATUS_NEW) {
            $avg3m = round((float) $stats['avg_3m'], 2);
            $seasonIdx = [];
            $statRef = [];
            foreach ($targetMonths as $tm) {
                $mm = substr($tm, 5, 2);
                $seasonIdx[$mm] = 1.0;
                $statRef[$tm] = $avg3m;
            }

            return [
                'status' => $status,
                'pathway' => 'new_avg_3m',
                'confidence' => self::CONFIDENCE_LOW,
                'confidence_reason' => 'Produk baru (< 12 bulan histori) — menggunakan rata-rata 3 bulan kalender penuh',
                'trend_base' => $avg3m,
                'slope' => 0.0,
                'ols_window_months' => 0,
                'ols_raw_slope' => 0.0,
                'slope_guard_triggered' => false,
                'season_idx' => $seasonIdx,
                'season_confidence' => [],
                'stat_ref' => $statRef,
                'order_unit' => null,
                'used_override_baseline' => false,
                'stats' => $stats,
            ];
        }

        // Jalur INTERMITTENT (> 30% bulan nol): tanpa OLS & musiman (season_idx = 1.0), baseline = active_avg_12m * order_prob_12m
        if ($status === self::STATUS_INTERMITTENT) {
            $base = round((float) $stats['active_avg_12m'] * (float) $stats['order_prob_12m'], 2);
            $orderProb12 = (float) $stats['order_prob_12m'];
            $conf = $orderProb12 < 0.30 ? self::CONFIDENCE_LOW : self::CONFIDENCE_HIGH;
            $confReason = $orderProb12 < 0.30
                ? sprintf('Peluang order rendah (%.0f%% < 30%% dalam 12 bln terakhir)', $orderProb12 * 100)
                : null;
            $orderUnit = self::detectOrderUnit($series);

            // Pola musiman/rutin: sebar baseline tahunan sesuai bobot bulan (bulan biasa laku besar, bulan lain kecil)
            $seasonIdx = [];
            $statRef = [];
            foreach ($targetMonths as $tm) {
                $mm = substr($tm, 5, 2);
                $weight = $usesMonthWeights ? (float) ($salesPattern['months'][$mm]['weight'] ?? 1.0) : 1.0;
                $seasonIdx[$mm] = $weight;
                $statRef[$tm] = round($base * $weight, 2);
            }
            if ($isSeasonal) {
                $confReason = trim(($confReason ?? '').' Pola musiman: biasa laku di '.implode(', ', $salesPattern['peak_labels']).'.');
            }

            return [
                'status' => $status,
                'pathway' => $isSeasonal ? 'intermittent_seasonal' : ($usesMonthWeights ? 'intermittent_monthly' : 'intermittent_expected'),
                'sales_pattern' => $salesPattern,
                'confidence' => $conf,
                'confidence_reason' => $confReason,
                'trend_base' => $base,
                'slope' => 0.0,
                'ols_window_months' => 0,
                'ols_raw_slope' => 0.0,
                'slope_guard_triggered' => false,
                'season_idx' => $seasonIdx,
                'season_confidence' => [],
                'stat_ref' => $statRef,
                'order_unit' => $orderUnit,
                'used_override_baseline' => false,
                'stats' => $stats,
            ];
        }

        // Jalur SMOOTH: OLS pada jendela 24-36 bulan terakhir (minimal 12 bulan) + pengaman arah + musiman rasio terhadap MA-12
        ksort($series);
        $keys = array_keys($series);
        $values = array_map(static fn ($v): float => max(0.0, (float) $v), array_values($series));
        $totalMonths = count($values);

        // Jendela OLS: maksimal 36 bulan terakhir, minimal 12 bulan (atau semua jika < 12)
        $olsLen = $totalMonths >= 36 ? 36 : ($totalMonths >= 24 ? $totalMonths : min($totalMonths, 24));
        $olsValues = array_slice($values, -$olsLen);
        $olsCount = count($olsValues);
        $winMean = $olsCount > 0 ? (array_sum($olsValues) / $olsCount) : 0.0;

        $slope = 0.0;
        $rawSlope = 0.0;
        $intercept = $winMean;
        if ($olsCount >= 2) {
            $sumX = 0.0;
            $sumY = 0.0;
            $sumXY = 0.0;
            $sumXX = 0.0;
            for ($i = 0; $i < $olsCount; $i++) {
                $x = (float) ($i + 1);
                $y = $olsValues[$i];
                $sumX += $x;
                $sumY += $y;
                $sumXY += $x * $y;
                $sumXX += $x * $x;
            }
            $denom = ($olsCount * $sumXX) - ($sumX * $sumX);
            if (abs($denom) > 0.0001) {
                $rawSlope = (($olsCount * $sumXY) - ($sumX * $sumY)) / $denom;
                $maxSlope = max(1.0, $winMean * 0.08);
                $slope = max(-$maxSlope, min($maxSlope, $rawSlope));
                $intercept = ($sumY - $slope * $sumX) / $olsCount;
            }
        }

        // Pengaman arah terhadap rata-rata tahunan terakhir (bandingkan 12 bln terakhir vs rata-rata sebelumnya)
        $slopeGuardTriggered = false;
        $recent12Avg = (float) $stats['avg_12m'];
        $recent6Avg = (float) $stats['avg_6m'];
        $prev12Slice = $totalMonths >= 24 ? array_slice($values, -24, 12) : [];
        $recentLevel = ($recent6Avg + $recent12Avg) / 2.0;

        if ($prev12Slice !== []) {
            $prev12Avg = array_sum($prev12Slice) / count($prev12Slice);
            $annualDelta = $recent12Avg - $prev12Avg;
            $annualMeaningful = $prev12Avg > 0 && abs($annualDelta / $prev12Avg) >= 0.05;
            if ($annualMeaningful && (($slope > 0 && $annualDelta < 0) || ($slope < 0 && $annualDelta > 0))) {
                $slopeGuardTriggered = true;
            }
        }
        // Cek juga arah perubahan terbaru 6 bln vs 12 bln terakhir jika belum terpicu
        if (! $slopeGuardTriggered && $recent12Avg > 0) {
            $recentMomentumDelta = $recent6Avg - $recent12Avg;
            if (abs($recentMomentumDelta / $recent12Avg) >= 0.15
                && (($slope > 0 && $recentMomentumDelta < 0) || ($slope < 0 && $recentMomentumDelta > 0))) {
                $slopeGuardTriggered = true;
            }
        }

        $projectedStep1 = max($winMean * 0.35, $intercept + ($slope * ($olsCount + 1)));
        if ($slopeGuardTriggered) {
            $slope = 0.0;
            $trendBase = round(max(0.0, $recentLevel), 2);
        } else {
            $trendBase = round($projectedStep1, 2);
        }

        // Hitung rasio terhadap rata-rata bergerak 12 bulan (MA-12) hanya untuk indeks i yang punya jendela penuh unik
        $ratiosByCalMonth = [];
        if ($totalMonths >= 12) {
            // Gunakan centered 12-month MA hanya bila i memiliki >=5 bulan sebelum & >=6 bulan sesudah,
            // atau trailing MA-12 penuh untuk i >= 11 agar bulan yang sama tidak ter-duplicate observasinya!
            for ($i = 11; $i < $totalMonths; $i++) {
                $maSlice = array_slice($values, $i - 11, 12);
                $ma12 = array_sum($maSlice) / 12.0;
                if ($ma12 <= 0.0) {
                    continue;
                }
                $ym = (string) $keys[$i];
                $mm = substr($ym, 5, 2);
                $ratiosByCalMonth[$mm][] = $values[$i] / $ma12;
            }
        }

        $seasonIdx = [];
        $seasonConf = [];
        $anyLowConfidence = $slopeGuardTriggered || ($totalMonths < 24);
        $lowConfReasons = [];
        if ($slopeGuardTriggered) {
            $lowConfReasons[] = 'Arah tren OLS berlawanan dengan rata-rata tahunan terakhir (pakai level 6–12 bln terakhir)';
        }
        if ($totalMonths < 24) {
            $lowConfReasons[] = "Histori < 24 bulan ({$totalMonths} bln)";
        }

        $targetCalMonths = [];
        foreach ($targetMonths as $tm) {
            $mm = substr($tm, 5, 2);
            $targetCalMonths[$mm] = $mm;
        }

        foreach ($targetCalMonths as $mm) {
            $obs = $ratiosByCalMonth[$mm] ?? [];
            $obsCount = count($obs);
            if ($obsCount < 4) {
                $seasonIdx[$mm] = 1.0;
                $seasonConf[$mm] = ['index' => 1.0, 'obs' => $obsCount, 'cv' => null, 'confidence' => self::CONFIDENCE_LOW, 'reason' => "Observasi bulan {$mm} < 4 ({$obsCount}×)"];
                $anyLowConfidence = true;
                $lowConfReasons[] = "Observasi bulan {$mm} < 4 ({$obsCount}×)";
                continue;
            }

            $meanRatio = array_sum($obs) / $obsCount;
            $cv = self::coefficientOfVariation($obs);
            if ($cv !== null && $cv > 0.65) {
                $seasonIdx[$mm] = 1.0;
                $seasonConf[$mm] = ['index' => 1.0, 'obs' => $obsCount, 'cv' => round($cv, 2), 'confidence' => self::CONFIDENCE_LOW, 'reason' => sprintf('Variasi bulan %s terlalu tinggi (CV=%.2f)', $mm, $cv)];
                $anyLowConfidence = true;
                $lowConfReasons[] = sprintf('Variasi bulan %s sangat tinggi (CV=%.2f)', $mm, $cv);
                continue;
            }

            $smoothed = max(0.70, min(1.35, 0.6 * $meanRatio + 0.4));
            $seasonIdx[$mm] = round($smoothed, 2);
            $seasonConf[$mm] = ['index' => $seasonIdx[$mm], 'obs' => $obsCount, 'cv' => $cv !== null ? round($cv, 2) : 0.0, 'confidence' => self::CONFIDENCE_HIGH, 'reason' => null];
        }

        // Produk smooth yang ternyata musiman (ada bulan rutin kosong tiap tahun): indeks MA-12 dibatasi 0,70–1,35
        // sehingga terlalu datar. Pakai bobot profil bulanan agar bulan di luar musim benar-benar kecil.
        if ($isSeasonal) {
            foreach ($targetCalMonths as $mm) {
                $weight = (float) ($salesPattern['months'][$mm]['weight'] ?? 1.0);
                $seasonIdx[$mm] = $weight;
                $seasonConf[$mm] = [
                    'index' => $weight,
                    'obs' => (int) ($salesPattern['months'][$mm]['obs'] ?? 0),
                    'cv' => null,
                    'confidence' => self::CONFIDENCE_HIGH,
                    'reason' => 'Bobot pola musiman bulanan',
                ];
            }
        }

        // Level tren dipakai sama untuk semua bulan target (tanpa tambahan kemiringan per bulan):
        // backtest menunjukkan memperpanjang slope ke depan membuat forecast lebih meleset.
        $slope = 0.0;
        $statRef = [];
        foreach ($targetMonths as $tm) {
            $mm = substr($tm, 5, 2);
            $statRef[$tm] = round(max(0.0, $trendBase * ($seasonIdx[$mm] ?? 1.0)), 2);
        }

        return [
            'status' => $status,
            'pathway' => $isSeasonal ? 'smooth_ols_seasonal' : 'smooth_ols_ma12',
            'sales_pattern' => $salesPattern,
            'confidence' => $anyLowConfidence ? self::CONFIDENCE_LOW : self::CONFIDENCE_HIGH,
            'confidence_reason' => $lowConfReasons !== [] ? implode('; ', array_unique($lowConfReasons)) : null,
            'trend_base' => $trendBase,
            'slope' => round($slope, 2),
            'ols_window_months' => $olsCount,
            'ols_raw_slope' => round($rawSlope, 2),
            'slope_guard_triggered' => $slopeGuardTriggered,
            'season_idx' => $seasonIdx,
            'season_confidence' => $seasonConf,
            'stat_ref' => $statRef,
            'order_unit' => null,
            'used_override_baseline' => false,
            'stats' => $stats,
        ];
    }

    /**
     * Hitung ukuran order tipikal / unit kemasan (modus atau GCD pembulatan 24 bulan terakhir)
     * khusus untuk informasi tampilan produk intermittent (tidak mengubah nilai stat_ref).
     *
     * @param  array<string, float>  $series
     */
    public static function detectOrderUnit(array $series): ?float
    {
        $win24 = array_slice(array_values($series), -24);
        $active = [];
        foreach ($win24 as $v) {
            $rounded = (int) round((float) $v);
            if ($rounded > 0) {
                $active[] = $rounded;
            }
        }
        if (count($active) < 2) {
            return $active !== [] ? (float) $active[0] : null;
        }

        $counts = array_count_values($active);
        arsort($counts);
        $modeVal = (int) array_key_first($counts);
        $modeFreq = (int) ($counts[$modeVal] ?? 0);
        if ($modeFreq >= 2 && ($modeFreq / count($active)) >= 0.30) {
            return (float) $modeVal;
        }

        // Cek apakah semua order aktif adalah kelipatan bersih dari bilangan tertentu (GCD)
        $gcd = $active[0];
        foreach ($active as $val) {
            $gcd = self::gcdInt($gcd, $val);
            if ($gcd <= 1) {
                break;
            }
        }
        if ($gcd >= 10) {
            return (float) $gcd;
        }

        return (float) round(self::median(array_map('floatval', $active)), 0);
    }

    /**
     * @return array{label:string, tone:string, description:string}
     */
    public static function getStatusMeta(string $status): array
    {
        return match ($status) {
            self::STATUS_INSUFFICIENT => [
                'label' => 'Data Tidak Cukup',
                'tone' => 'secondary',
                'description' => 'Kurang dari 3 bulan bertransaksi — tidak di-forecast otomatis.',
            ],
            self::STATUS_DORMANT => [
                'label' => 'Dormant',
                'tone' => 'danger',
                'description' => 'Tidak ada pengiriman dalam jeda panjang — forecast 0, perlu konfirmasi sales.',
            ],
            self::STATUS_DISCONTINUED => [
                'label' => 'Discontinued',
                'tone' => 'dark',
                'description' => 'Produk dihentikan secara manual oleh tim sales/PPIC — forecast 0.',
            ],
            self::STATUS_NEW => [
                'label' => 'Produk Baru',
                'tone' => 'info',
                'description' => 'Histori kalender kurang dari 12 bulan — pakai rata-rata 3 bulan kalender penuh.',
            ],
            self::STATUS_INTERMITTENT => [
                'label' => 'Intermittent',
                'tone' => 'warning',
                'description' => 'Permintaan sporadis (>30% bulan tanpa order) — baseline ukuran order tipikal × peluang order.',
            ],
            default => [
                'label' => 'Smooth',
                'tone' => 'success',
                'description' => 'Permintaan rutin — pipeline tren OLS 24–36 bulan + musiman MA-12.',
            ],
        };
    }

    /**
     * Ambil override aktif terbaru sesuai aturan:
     * is_active = 1, berlaku_mulai <= target <= (berlaku_sampai atau NULL), ambil berlaku_mulai terbesar.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function loadActiveOverrides(?string $targetMonth = null): array
    {
        try {
            $rows = Database::select(
                'SELECT id, kode_produk, status_manual, baseline_kg, kode_produk_pengganti,
                        alasan, berlaku_mulai, berlaku_sampai, is_active, diubah_oleh, created_at
                 FROM product_overrides
                 WHERE is_active = 1
                 ORDER BY berlaku_mulai DESC, id DESC'
            );
        } catch (\Throwable) {
            return [];
        }

        $byCode = [];
        foreach ($rows as $row) {
            $norm = self::normalizeProductCode((string) ($row['kode_produk'] ?? ''));
            if ($norm === '' || isset($byCode[$norm])) {
                continue;
            }
            $startYm = trim((string) ($row['berlaku_mulai'] ?? ''));
            $endYm = trim((string) ($row['berlaku_sampai'] ?? ''));
            if ($targetMonth !== null && $targetMonth !== '') {
                if ($startYm !== '' && $startYm > $targetMonth) {
                    continue;
                }
                if ($endYm !== '' && $targetMonth > $endYm) {
                    continue;
                }
            }
            $byCode[$norm] = $row;
        }

        return $byCode;
    }

    /**
     * Catat override baru secara immutable: nonaktifkan override aktif sebelumnya lalu INSERT baris baru.
     *
     * @param  array<string, mixed>  $data
     */
    public static function createOverrideAuditEntry(array $data): int
    {
        $rawCode = trim((string) ($data['kode_produk'] ?? ''));
        $normCode = self::normalizeProductCode($rawCode);
        if ($normCode === '') {
            throw new \InvalidArgumentException('Kode produk wajib diisi.');
        }

        $statusManual = strtolower(trim((string) ($data['status_manual'] ?? '')));
        if (! \in_array($statusManual, self::ALL_STATUSES, true)) {
            throw new \InvalidArgumentException('Status manual tidak valid.');
        }

        $alasan = trim((string) ($data['alasan'] ?? ''));
        if ($alasan === '') {
            throw new \InvalidArgumentException('Alasan perubahan status wajib diisi.');
        }

        $berlakuMulai = trim((string) ($data['berlaku_mulai'] ?? ''));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $berlakuMulai) !== 1) {
            throw new \InvalidArgumentException('Bulan berlaku mulai wajib berformat YYYY-MM.');
        }

        $berlakuSampaiRaw = trim((string) ($data['berlaku_sampai'] ?? ''));
        $berlakuSampai = null;
        if ($berlakuSampaiRaw !== '') {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $berlakuSampaiRaw) !== 1) {
                throw new \InvalidArgumentException('Bulan berlaku sampai harus berformat YYYY-MM.');
            }
            if ($berlakuSampaiRaw < $berlakuMulai) {
                throw new \InvalidArgumentException('Bulan berlaku sampai tidak boleh sebelum berlaku mulai.');
            }
            $berlakuSampai = $berlakuSampaiRaw;
        }

        $baselineRaw = $data['baseline_kg'] ?? null;
        $baselineKg = null;
        if ($baselineRaw !== null && $baselineRaw !== '') {
            if (! is_numeric($baselineRaw) || (float) $baselineRaw < 0) {
                throw new \InvalidArgumentException('Baseline (Kg) harus berupa angka >= 0.');
            }
            $baselineKg = round((float) $baselineRaw, 2);
        }

        $replacementRaw = trim((string) ($data['kode_produk_pengganti'] ?? ''));
        $replacementCode = $replacementRaw !== '' ? self::normalizeProductCode($replacementRaw) : null;

        $diubahOleh = trim((string) ($data['diubah_oleh'] ?? ''));
        if ($diubahOleh === '') {
            throw new \InvalidArgumentException('Nama pengubah (diubah_oleh) wajib diisi.');
        }

        $now = date('Y-m-d H:i:s');
        Database::beginTransaction();
        try {
            // Nonaktifkan baris aktif lama dengan kode ternormalisasi yang sama (jejak audit tidak dihapus)
            $activeRows = Database::select(
                'SELECT id, kode_produk FROM product_overrides WHERE is_active = 1'
            );
            foreach ($activeRows as $old) {
                if (self::normalizeProductCode((string) ($old['kode_produk'] ?? '')) === $normCode) {
                    Database::update('product_overrides', [
                        'is_active' => 0,
                        'updated_at' => $now,
                    ], 'id = :id', ['id' => (int) $old['id']]);
                }
            }

            $newId = Database::insert('product_overrides', [
                'kode_produk' => $normCode,
                'status_manual' => $statusManual,
                'baseline_kg' => $baselineKg,
                'kode_produk_pengganti' => $replacementCode,
                'alasan' => $alasan,
                'berlaku_mulai' => $berlakuMulai,
                'berlaku_sampai' => $berlakuSampai,
                'is_active' => 1,
                'diubah_oleh' => $diubahOleh,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            Database::commit();

            return $newId;
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Nonaktifkan override aktif suatu produk tanpa menghapus riwayatnya (inserts record deactivated state / clears is_active).
     */
    public static function deactivateOverride(string $kodeProduk, string $diubahOleh, string $alasan = 'Dikembalikan ke klasifikasi otomatis'): void
    {
        $normCode = self::normalizeProductCode($kodeProduk);
        if ($normCode === '') {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $activeRows = Database::select('SELECT id, kode_produk FROM product_overrides WHERE is_active = 1');
        foreach ($activeRows as $old) {
            if (self::normalizeProductCode((string) ($old['kode_produk'] ?? '')) === $normCode) {
                Database::update('product_overrides', [
                    'is_active' => 0,
                    'updated_at' => $now,
                ], 'id = :id', ['id' => (int) $old['id']]);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public static function listOverrideHistory(?string $kodeProduk = null): array
    {
        try {
            $rows = Database::select(
                'SELECT id, kode_produk, status_manual, baseline_kg, kode_produk_pengganti,
                        alasan, berlaku_mulai, berlaku_sampai, is_active, diubah_oleh, created_at, updated_at
                 FROM product_overrides
                 ORDER BY is_active DESC, id DESC'
            );
        } catch (\Throwable) {
            return [];
        }

        if ($kodeProduk !== null && trim($kodeProduk) !== '') {
            $targetNorm = self::normalizeProductCode($kodeProduk);
            $rows = array_values(array_filter(
                $rows,
                static fn (array $r): bool => self::normalizeProductCode((string) ($r['kode_produk'] ?? '')) === $targetNorm
            ));
        }

        return $rows;
    }

    public static function formatMonthLabel(string $ym, bool $fullMonth = false): string
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $ym, $m) !== 1) {
            return $ym;
        }
        $monthNum = (int) $m[2];
        $name = $fullMonth
            ? (self::MONTH_FULL_ID[$monthNum] ?? $ym)
            : (self::MONTH_SHORT_ID[$monthNum] ?? $ym);

        return $name.' '.$m[1];
    }

    /**
     * @param  list<float>  $values
     */
    private static function longestZeroRun(array $values): int
    {
        $maxRun = 0;
        $run = 0;
        foreach ($values as $v) {
            if ($v <= 0.0) {
                $run++;
                if ($run > $maxRun) {
                    $maxRun = $run;
                }
            } else {
                $run = 0;
            }
        }

        return $maxRun;
    }

    /**
     * @param  list<float>  $values
     */
    private static function median(array $values): float
    {
        $count = count($values);
        if ($count === 0) {
            return 0.0;
        }
        sort($values);
        $mid = intdiv($count, 2);
        if ($count % 2 === 1) {
            return (float) $values[$mid];
        }

        return ((float) $values[$mid - 1] + (float) $values[$mid]) / 2.0;
    }

    /**
     * @param  list<float>  $values
     */
    private static function coefficientOfVariation(array $values): ?float
    {
        $count = count($values);
        if ($count < 2) {
            return null;
        }
        $mean = array_sum($values) / $count;
        if ($mean <= 0.0) {
            return null;
        }
        $sqDiff = 0.0;
        foreach ($values as $v) {
            $sqDiff += ($v - $mean) * ($v - $mean);
        }
        $stdDev = sqrt($sqDiff / ($count - 1));

        return $stdDev / $mean;
    }

    private static function gcdInt(int $a, int $b): int
    {
        $a = abs($a);
        $b = abs($b);
        while ($b !== 0) {
            $t = $a % $b;
            $a = $b;
            $b = $t;
        }

        return $a;
    }
}
