<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config\AppConfig;
use App\Services\ForecastSeriesService;
use App\Services\GeminiService;
use PHPUnit\Framework\TestCase;

class ForecastSeriesServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        AppConfig::set('FORECAST_CUTOFF_MONTH', '');
        AppConfig::set('FORECAST_CUTOFF_LAG_MONTHS', 1);
        parent::tearDown();
    }

    public function test_last_complete_month_returns_previous_calendar_month_and_supports_config_override(): void
    {
        $now = new \DateTimeImmutable('2026-12-18 11:30:00', new \DateTimeZone('Asia/Jakarta'));

        self::assertSame('2026-11', ForecastSeriesService::lastCompleteMonth($now));
        self::assertSame('2026-10', ForecastSeriesService::lastCompleteMonth($now, null, 2));
        self::assertSame('2026-09', ForecastSeriesService::lastCompleteMonth($now, '2026-09'));

        AppConfig::set('FORECAST_CUTOFF_MONTH', '2026-10');
        self::assertSame('2026-10', ForecastSeriesService::lastCompleteMonth($now));
    }

    public function test_normalize_product_code_strips_leading_zeros_consistently(): void
    {
        self::assertSame('1100011807', ForecastSeriesService::normalizeProductCode('000000001100011807'));
        self::assertSame('1100011807', ForecastSeriesService::normalizeProductCode('1100011807'));
        self::assertSame('YB01', ForecastSeriesService::normalizeProductCode('  YB01  '));
    }

    public function test_build_series_fills_missing_zero_months_and_drops_incomplete_months_after_cutoff(): void
    {
        $raw = [
            '2026-06' => 1000,
            '2026-08' => 1500,
            '2026-12' => 400, // bulan berjalan belum lengkap -> wajib dibuang
            '2027-01' => 999, // setelah cutoff -> wajib dibuang
        ];

        $series = ForecastSeriesService::buildSeries($raw, '2026-11');

        self::assertSame([
            '2026-06' => 1000.0,
            '2026-07' => 0.0,
            '2026-08' => 1500.0,
            '2026-09' => 0.0,
            '2026-10' => 0.0,
            '2026-11' => 0.0,
        ], $series);
        self::assertArrayNotHasKey('2026-12', $series);
        self::assertArrayNotHasKey('2027-01', $series);
    }

    public function test_recent_stats_includes_zero_months_and_separates_typical_order_and_probability(): void
    {
        $raw = [
            '2025-12' => 0,
            '2026-01' => 4020,
            '2026-02' => 8040,
            '2026-03' => 4020,
            '2026-05' => 4020,
        ];
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');
        $stats = ForecastSeriesService::recentStats($series);

        self::assertSame(11, $stats['total_months']);
        self::assertSame(4, $stats['active_months']);
        self::assertSame(0.0, $stats['last']);
        self::assertSame(0.0, $stats['avg_3m']);
        self::assertSame(0.0, $stats['avg_6m']);
        self::assertSame(0.0, $stats['med_12m']);
        self::assertSame(5025.0, $stats['active_avg_12m']);
        self::assertEqualsWithDelta(4 / 11, $stats['order_prob_12m'], 0.001);
        self::assertEqualsWithDelta(20100 / 11, $stats['intermittent_forecast'], 0.05);
    }

    public function test_classify_detects_insufficient_dormant_new_intermittent_and_smooth(): void
    {
        // insufficient
        $insuf = ForecastSeriesService::buildSeries(['2024-10' => 500], '2026-11');
        self::assertSame(ForecastSeriesService::STATUS_INSUFFICIENT, ForecastSeriesService::classify($insuf)['status']);

        // dormant gap >= 6 (SP 5)
        $sp5 = [];
        for ($m = 1; $m <= 12; $m++) {
            $sp5[sprintf('2025-%02d', $m)] = 4020.0;
        }
        $sp5['2026-01'] = 4020.0;
        $sp5['2026-02'] = 8040.0;
        $sp5['2026-03'] = 4020.0;
        $sp5['2026-05'] = 4020.0;
        $clsSp5 = ForecastSeriesService::classify(ForecastSeriesService::buildSeries($sp5, '2026-11'));
        self::assertSame(ForecastSeriesService::STATUS_DORMANT, $clsSp5['status']);
        self::assertSame(6, $clsSp5['gap']);

        // new (< 12 months)
        $newSeries = ForecastSeriesService::buildSeries([
            '2026-06' => 1000, '2026-07' => 1200, '2026-09' => 1100, '2026-10' => 1300, '2026-11' => 1250,
        ], '2026-11');
        self::assertSame(ForecastSeriesService::STATUS_NEW, ForecastSeriesService::classify($newSeries)['status']);

        // intermittent (> 30% zero months)
        $interRaw = [];
        for ($i = 0; $i < 24; $i += 2) {
            $ym = \DateTimeImmutable::createFromFormat('!Y-m', '2024-12')->modify("+{$i} months")->format('Y-m');
            $interRaw[$ym] = 150.0;
        }
        $interRaw['2026-11'] = 150.0;
        self::assertSame(ForecastSeriesService::STATUS_INTERMITTENT, ForecastSeriesService::classify(ForecastSeriesService::buildSeries($interRaw, '2026-11'))['status']);
    }

    public function test_classify_respects_manual_override_berlaku_sampai_discontinued_and_baseline_kg(): void
    {
        $raw = [
            '2025-12' => 4000, '2026-01' => 4000, '2026-02' => 4000,
            '2026-03' => 4000, '2026-04' => 4000, '2026-05' => 4000,
        ];
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');

        // Override aktif kembali dengan baseline_kg=12500 berlaku 2027-03..2027-06
        $overrideReactivate = [
            'kode_produk' => '1100011763',
            'status_manual' => 'smooth',
            'baseline_kg' => 12500,
            'alasan' => 'Kontrak aktif Maret-Juni 2027',
            'berlaku_mulai' => '2027-03',
            'berlaku_sampai' => '2027-06',
            'is_active' => 1,
            'diubah_oleh' => 'Tim Sales',
        ];

        $before = ForecastSeriesService::classify($series, $overrideReactivate, '2027-02');
        self::assertSame(ForecastSeriesService::STATUS_DORMANT, $before['status']);

        $during = ForecastSeriesService::classify($series, $overrideReactivate, '2027-04');
        self::assertSame(ForecastSeriesService::STATUS_SMOOTH, $during['status']);
        self::assertSame(12500.0, $during['override_baseline_kg']);
        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-04', '2027-05'], $during);
        // Harus memakai baseline_kg = 12500, bukan deret nol historis!
        self::assertSame('override_baseline', $anchors['pathway']);
        self::assertSame(12500.0, $anchors['trend_base']);
        self::assertSame(12500.0, $anchors['stat_ref']['2027-04']);
        self::assertTrue($anchors['used_override_baseline']);

        $afterEnd = ForecastSeriesService::classify($series, $overrideReactivate, '2027-07');
        self::assertSame(ForecastSeriesService::STATUS_DORMANT, $afterEnd['status']);

        // Override discontinued dengan kode_produk_pengganti
        $overrideDisc = [
            'kode_produk' => '000000001100011763',
            'status_manual' => 'discontinued',
            'kode_produk_pengganti' => '000000001100099999',
            'alasan' => 'Diganti formula baru',
            'berlaku_mulai' => '2027-01',
            'is_active' => 1,
            'diubah_oleh' => 'PPIC',
        ];
        $discCls = ForecastSeriesService::classify($series, $overrideDisc, '2027-02');
        self::assertSame(ForecastSeriesService::STATUS_DISCONTINUED, $discCls['status']);
        self::assertFalse($discCls['send_to_gemini']);
        self::assertSame('1100099999', $discCls['override_replacement_code']);
        $discAnchors = ForecastSeriesService::computeAnchors($series, ['2027-02'], $discCls);
        self::assertSame(0.0, $discAnchors['stat_ref']['2027-02']);
    }

    public function test_phase3_smooth_pathway_uses_24_to_36m_ols_direction_guard_and_ma12_seasonality(): void
    {
        // Buat 60 bulan data:
        // Tahun 1-3 turun kecil ke 10.000 lalu tahun 4 (24..13 bln lalu) rata-rata 15.000 dan 12 bln terakhir turun ke 8.000
        // atau kasus di mana 36 bulan terakhir naik dari 2.000 ke 10.000 kecuali 12 bln terakhir turun dr 12.000 -> 7.000
        $raw = [];
        $start = \DateTimeImmutable::createFromFormat('!Y-m', '2022-01');
        // 59 bulan s.d. 2026-11: pola musiman jelas pada Feb (+25%) dan Jul (-20%) dengan pertumbuhan konsisten
        for ($i = 0; $i < 59; $i++) {
            $dt = $start->modify("+{$i} months");
            $ym = $dt->format('Y-m');
            $m = (int) $dt->format('n');
            $base = 10000 + ($i * 150);
            $factor = $m === 2 ? 1.25 : ($m === 7 ? 0.80 : 1.0);
            $raw[$ym] = round($base * $factor, 0);
        }
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');
        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-02', '2027-07']);

        self::assertSame(ForecastSeriesService::STATUS_SMOOTH, $anchors['status']);
        self::assertSame('smooth_ols_ma12', $anchors['pathway']);
        self::assertSame(36, $anchors['ols_window_months']);
        self::assertGreaterThan(0, $anchors['ols_raw_slope']);
        // Tanpa tambahan tren per bulan: level sama untuk semua bulan target
        self::assertSame(0.0, $anchors['slope']);
        self::assertEqualsWithDelta(
            $anchors['stat_ref']['2027-02'] / $anchors['season_idx']['02'],
            $anchors['stat_ref']['2027-07'] / $anchors['season_idx']['07'],
            1.0
        );
        self::assertGreaterThan(1.05, $anchors['season_idx']['02']);
        self::assertLessThan(0.95, $anchors['season_idx']['07']);
        self::assertSame(ForecastSeriesService::CONFIDENCE_HIGH, $anchors['confidence']);
        // stat_ref = round(trend * season_idx, 2) tanpa pembulatan kelipatan order
        self::assertGreaterThan($anchors['stat_ref']['2027-07'], $anchors['stat_ref']['2027-02']);
    }

    public function test_phase3_smooth_direction_guard_triggers_when_ols_opposes_recent_annual_direction(): void
    {
        // 36 bulan: 24 bulan pertama naik terus (1000..15000), lalu 12 bulan terakhir anjlok dari 8000 ke 1000
        // Rata-rata 12m terakhir (~3000) << 12m sebelumnya (~12250), sementara jikalau ada 24 bulan naik tajam (slope +) lalu turun mendadak 6 bln terakhir (<12m):
        $raw = [];
        $start = \DateTimeImmutable::createFromFormat('!Y-m', '2023-12');
        for ($i = 0; $i < 36; $i++) {
            $ym = $start->modify("+{$i} months")->format('Y-m');
            if ($i < 12) {
                $raw[$ym] = 1000;
            } elseif ($i < 24) {
                $raw[$ym] = 10000; // tahun sebelumnya avg = 10.000 (naik dari 1.000 ke 10.000)
            } else {
                $raw[$ym] = 6000;  // tahun terakhir avg = 6.000 (turun dari 10.000 -> slope OLS 36m masih +, padahal tahunan turun!)
            }
        }
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');
        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-02']);

        self::assertTrue($anchors['slope_guard_triggered']);
        self::assertSame(0.0, $anchors['slope']);
        self::assertSame(6000.0, $anchors['trend_base']); // Level 6-12 bln terakhir = 6000
        self::assertSame(ForecastSeriesService::CONFIDENCE_LOW, $anchors['confidence']);
    }

    public function test_phase3_smooth_sets_neutral_seasonality_and_low_confidence_when_obs_lt_4(): void
    {
        // 24 bulan penuh -> untuk i >= 11, setiap bulan kalender hanya punya tepat 1 observasi (< 4)
        $raw = [];
        $start = \DateTimeImmutable::createFromFormat('!Y-m', '2024-12');
        for ($i = 0; $i < 24; $i++) {
            $dt = $start->modify("+{$i} months");
            $ym = $dt->format('Y-m');
            $raw[$ym] = ((int) $dt->format('n') === 2) ? 9000.0 : 4000.0;
        }
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');
        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-02']);

        self::assertSame(1.0, $anchors['season_idx']['02']);
        self::assertSame(ForecastSeriesService::CONFIDENCE_LOW, $anchors['confidence']);
        self::assertSame(1, $anchors['season_confidence']['02']['obs']);
    }

    public function test_phase3_intermittent_pathway_skips_ols_and_seasonality_and_detects_order_unit(): void
    {
        // 24 bulan: pesanan sporadis kelipatan tetap 150 Kg dengan 10 dari 12 bulan terakhir aktif (~83% atau buat 4/24 aktif)
        // Gunakan 24 bulan: hanya 3 bulan aktif di 12m terakhir (3/12 = 0.25 < 0.3 -> confidence rendah!) + 8 bulan aktif di 12m awal -> total 11/24 (>54% nol -> intermittent)
        $raw = [
            '2024-12' => 150, '2025-01' => 150, '2025-03' => 150, '2025-05' => 150,
            '2025-07' => 150, '2025-09' => 150, '2025-11' => 150,
            '2026-02' => 150, '2026-06' => 150, '2026-10' => 150,
            '2026-11' => 0,
        ];
        // Build via custom cutoff or include active 2026-11 to avoid dormant (gap=1)
        $raw['2026-11'] = 150; // 4/12 active? Let's make 12m window have 3 active for prob < 0.3:
        $raw2 = [
            '2024-12' => 150, '2025-02' => 150, '2025-04' => 150, '2025-06' => 150,
            '2025-08' => 150, '2025-10' => 150,
            '2026-03' => 150, '2026-07' => 150, '2026-11' => 150, // gap=0, 12m last has 3/12 = 0.25!
        ];
        $series = ForecastSeriesService::buildSeries($raw2, '2026-11');
        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-02', '2027-03']);

        self::assertSame(ForecastSeriesService::STATUS_INTERMITTENT, $anchors['status']);
        self::assertSame('intermittent_expected', $anchors['pathway']);
        self::assertSame(1.0, $anchors['season_idx']['02']);
        self::assertSame(1.0, $anchors['season_idx']['03']);
        self::assertSame(0.0, $anchors['slope']);
        self::assertSame(150.0, $anchors['order_unit']);
        // active_avg_12m = 150, order_prob_12m = 3/12 = 0.25 -> stat_ref = 37.50 (tanpa dibulatkan ke 150!)
        self::assertSame(37.5, $anchors['stat_ref']['2027-02']);
        self::assertSame(ForecastSeriesService::CONFIDENCE_LOW, $anchors['confidence']);
    }

    public function test_monthly_profile_detects_seasonal_product_and_forecast_differs_per_month(): void
    {
        // 3 tahun: produk hanya laku Maret, April & September
        $raw = [];
        foreach (['2024', '2025', '2026'] as $yr) {
            $raw["{$yr}-03"] = 1000;
            $raw["{$yr}-04"] = 800;
            $raw["{$yr}-09"] = 1200;
        }
        $raw['2023-12'] = 0;
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');

        $profile = ForecastSeriesService::monthlyProfile($series);
        self::assertSame(ForecastSeriesService::PATTERN_SEASONAL, $profile['pattern']);
        self::assertSame(['03', '04', '09'], $profile['peak_months']);
        self::assertSame(1.0, $profile['months']['03']['prob']);
        self::assertSame(0.0, $profile['months']['06']['prob']);
        // Bulan di luar musim tetap kecil (bukan nol mutlak)
        self::assertSame(0.1, $profile['months']['06']['weight']);

        // Jeda nol Okt–Nov hanyalah "di luar musim" -> bukan dormant
        $cls = ForecastSeriesService::classify($series, null, '2027-03');
        self::assertNotSame(ForecastSeriesService::STATUS_DORMANT, $cls['status']);
        self::assertSame(ForecastSeriesService::STATUS_INTERMITTENT, $cls['status']);

        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-03', '2027-06', '2027-09'], $cls);
        self::assertSame('intermittent_seasonal', $anchors['pathway']);
        self::assertGreaterThan($anchors['stat_ref']['2027-06'] * 5, $anchors['stat_ref']['2027-03']);
        self::assertGreaterThan($anchors['stat_ref']['2027-06'] * 5, $anchors['stat_ref']['2027-09']);
        self::assertGreaterThan(0.0, $anchors['stat_ref']['2027-06']);
    }

    public function test_seasonal_product_sold_once_a_year_is_not_marked_dormant_during_off_season(): void
    {
        $raw = ['2023-12' => 0, '2024-02' => 5000, '2025-02' => 5200, '2026-02' => 4800];
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');
        $cls = ForecastSeriesService::classify($series, null, '2027-02');

        self::assertSame(ForecastSeriesService::PATTERN_SEASONAL, $cls['sales_pattern']['pattern']);
        self::assertSame(ForecastSeriesService::STATUS_INTERMITTENT, $cls['status']);
    }

    public function test_routine_intermittent_product_gets_smaller_forecast_in_months_rarely_sold(): void
    {
        // 36 bulan (Des 2023 – Nov 2026): Mei & Juli hanya laku 1 dari 3 tahun, bulan lain laku setiap tahun
        $raw = [];
        $start = \DateTimeImmutable::createFromFormat('!Y-m', '2023-12');
        for ($i = 0; $i < 36; $i++) {
            $dt = $start->modify("+{$i} months");
            $m = (int) $dt->format('n');
            $year = (int) $dt->format('Y');
            if (\in_array($m, [5, 7], true) && $year !== 2025) {
                continue;
            }
            if (\in_array($m, [2, 4, 6, 8, 9, 10, 11], true) && $year === 2024) {
                continue; // laku 2 dari 3 tahun
            }
            $raw[$dt->format('Y-m')] = 5000;
        }
        $raw['2023-11'] = 0;
        $series = ForecastSeriesService::buildSeries($raw, '2026-11');
        $cls = ForecastSeriesService::classify($series, null, '2027-01');

        self::assertSame(ForecastSeriesService::PATTERN_ROUTINE, $cls['sales_pattern']['pattern']);
        self::assertSame(ForecastSeriesService::STATUS_INTERMITTENT, $cls['status']);

        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-01', '2027-05', '2027-06'], $cls);
        self::assertSame('intermittent_monthly', $anchors['pathway']);
        self::assertGreaterThan($anchors['stat_ref']['2027-06'], $anchors['stat_ref']['2027-01']);
        self::assertGreaterThan($anchors['stat_ref']['2027-05'], $anchors['stat_ref']['2027-06']);
        self::assertGreaterThan(0.0, $anchors['stat_ref']['2027-05']);
    }

    public function test_phase3_new_pathway_uses_full_calendar_avg3m_and_low_confidence(): void
    {
        $series = ForecastSeriesService::buildSeries([
            '2026-08' => 3000,
            '2026-09' => 1500,
            '2026-11' => 4500, // 2026-10 adalah 0 Kg -> avg_3m = (1500 + 0 + 4500) / 3 = 2000
        ], '2026-11');
        $anchors = ForecastSeriesService::computeAnchors($series, ['2027-02']);

        self::assertSame(ForecastSeriesService::STATUS_NEW, $anchors['status']);
        self::assertSame('new_avg_3m', $anchors['pathway']);
        self::assertSame(1.0, $anchors['season_idx']['02']);
        self::assertSame(2000.0, $anchors['trend_base']);
        self::assertSame(2000.0, $anchors['stat_ref']['2027-02']);
        self::assertSame(ForecastSeriesService::CONFIDENCE_LOW, $anchors['confidence']);
    }

    public function test_gemini_batch_excludes_dormant_and_insufficient_products_completely(): void
    {
        $products = [
            [
                'id' => 1,
                'code' => '1100011763',
                'name' => 'GOLD PARAWAX SP 5',
                'unit' => 'Kg',
                'history' => [
                    '2025-10' => 4020, '2025-11' => 4020, '2025-12' => 4020,
                    '2026-01' => 4020, '2026-02' => 8040, '2026-05' => 4020,
                ],
            ],
            [
                'id' => 2,
                'code' => '1100019502',
                'name' => 'PARAFFIN WAX',
                'unit' => 'Kg',
                'history' => ['2024-10' => 500],
            ],
        ];

        $result = GeminiService::forecastSalesBatch($products, ['2027-02'], '', 'gemini-2.5-flash', '2026-11');

        self::assertSame(0, $result['eligible_count']);
        self::assertSame([], $result['forecasts']);
        self::assertFalse($result['used_gemini']);
        self::assertSame(1, $result['skipped_by_status'][ForecastSeriesService::STATUS_DORMANT] ?? 0);
        self::assertSame(1, $result['skipped_by_status'][ForecastSeriesService::STATUS_INSUFFICIENT] ?? 0);
    }
}
