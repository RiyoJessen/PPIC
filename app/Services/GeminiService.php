<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;
use App\Database\Database;

class GeminiService
{
    public static function analyzeMaterial(int $materialId, int $lookbackDays = 90): array
    {
        $rec = MaterialPlanningService::calculateRecommendation($materialId, 30, $lookbackDays);
        $mat = $rec['material'];

        $apiKey = AppConfig::getGeminiApiKey();
        $analysis = $apiKey
            ? self::callGeminiApi($rec, $apiKey)
            : self::generateLocalSimulation($rec);

        $logId = Database::insert('ai_forecast_logs', [
            'material_id' => $materialId,
            'analysis_date' => date('Y-m-d'),
            'current_stock' => $mat['physical_stock'],
            'projected_demand_30d' => $rec['period_demand'],
            'recommended_qty' => $rec['final_recommended_qty'],
            'risk_level' => $mat['stock_status'],
            'trend_direction' => $analysis['trend_direction'] ?? 'stabil',
            'ai_narrative' => $analysis['narrative'],
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return array_merge($rec, $analysis, ['log_id' => $logId]);
    }

    private static function callGeminiApi(array $rec, string $apiKey): array
    {
        $mat = $rec['material'];
        $model = AppConfig::getGeminiModel();
        $minimumStock = ! empty($mat['minimum_stock_note'])
            ? $mat['minimum_stock_note']
            : number_format((float) $mat['minimum_stock'], 0, ',', '.');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".urlencode($apiKey);

        $prompt = <<<PROMPT
Anda adalah asisten kecerdasan buatan PPIC untuk PT DUNIA KIMIA JAYA GRESIK.
Tugas Anda adalah menganalisis kondisi persediaan bahan baku kimia dan memberi rekomendasi perencanaan untuk PPIC.

Data Bahan Baku:
- Nama Bahan: {$mat['name']} ({$mat['code']})
- Kategori: {$mat['category_name']}
- Satuan: {$mat['unit']}
- Stok Fisik: {$mat['physical_stock']} {$mat['unit']}
- Stok Teralokasi: {$mat['allocated_stock']} {$mat['unit']}
- Stok Bebas Tersedia: {$mat['available_stock']} {$mat['unit']}
- Minimum Stock (batas pemesanan kembali): {$minimumStock} {$mat['unit']}
- Supplier Utama: {$mat['supplier_name']} (Lead Time: {$mat['supplier_lead_time']} hari)
- Perkiraan Kebutuhan 30 Hari: {$rec['period_demand']} {$mat['unit']}
- Rekomendasi Jumlah Tambahan (Q): {$rec['final_recommended_qty']} {$mat['unit']}
- Status Stok Saat Ini: {$mat['stock_status']}

Tolong susun ringkasan analisis naratif (maksimal 3 paragraf singkat) mencakup:
1. Penjelasan kondisi stok saat ini & evaluasi ketersediaan dibanding kebutuhan produksi dan lead time.
2. Identifikasi risiko operasional bila rencana kebutuhan tidak ditindaklanjuti.
3. Rekomendasi jumlah dan waktu tindak lanjut untuk PPIC.

Jawab dalam Bahasa Indonesia formal dengan nada profesional industri kimia.
PROMPT;

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 600,
            ],
        ];

        $ch = curl_init($url);
        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        $caBundle = self::resolveCaBundlePath();
        if ($caBundle !== null) {
            $curlOptions[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($ch, $curlOptions);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $resData = json_decode($response, true);
            $text = $resData['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if ($text) {
                return [
                    'narrative' => trim($text),
                    'source' => 'Gemini API Live ('.$model.')',
                    'trend_direction' => ($rec['final_recommended_qty'] > 0) ? 'naik' : 'stabil',
                ];
            }
        }

        $fallback = self::generateLocalSimulation($rec);
        $fallback['source'] = 'Simulasi Cerdas PPIC (Gemini Offline / Fallback)';

        return $fallback;
    }

    private static function generateLocalSimulation(array $rec): array
    {
        $mat = $rec['material'];
        $name = $mat['name'];
        $avail = number_format((float) $mat['available_stock'], 0, ',', '.');
        $minimum = ! empty($mat['minimum_stock_note'])
            ? $mat['minimum_stock_note']
            : number_format((float) $mat['minimum_stock'], 0, ',', '.');
        $phys = number_format((float) $mat['physical_stock'], 0, ',', '.');
        $alloc = number_format((float) $mat['allocated_stock'], 0, ',', '.');
        $supplier = $mat['supplier_name'] ?: 'Supplier Terdaftar';
        $leadTime = (int) ($mat['supplier_lead_time'] ?: 5);
        $q = number_format((float) $rec['final_recommended_qty'], 0, ',', '.');
        $unit = $mat['unit'];

        if ($mat['stock_status'] === 'Kritis') {
            $narrative = "Persediaan {$name} saat ini berada dalam status **Kritis**. Saldo stok fisik tercatat {$phys} {$unit}, dengan stok teralokasi sebesar {$alloc} {$unit}, sehingga persediaan bebas yang siap pakai hanya tersisa {$avail} {$unit}. Stok berada di bawah minimum stok ({$minimum} {$unit}).\n\n"
                ."Dengan lead time acuan {$supplier} sekitar {$leadTime} hari kerja, keterlambatan menindaklanjuti kebutuhan material berpotensi menghambat pemenuhan target quotation/SO PT Dunia Kimia Jaya Gresik.\n\n"
                ."Sistem merekomendasikan jumlah tambahan **{$q} {$unit}** berdasarkan rencana kebutuhan, stok bebas, dan minimum stok untuk bahan pertimbangan PPIC.";
            $trend = 'naik';
        } elseif ($mat['stock_status'] === 'Waspada') {
            $narrative = "Kondisi stok {$name} teridentifikasi dalam kategori **Waspada**. Stok bebas tersedia ({$avail} {$unit}) telah mencapai atau berada di bawah minimum stok ({$minimum} {$unit}).\n\n"
                ."Dengan rata-rata pemakaian harian serta lead time pemesanan {$leadTime} hari ke {$supplier}, persediaan diperkirakan memasuki zona merah dalam kurun waktu 5–7 hari mendatang apabila terdapat penambahan permintaan sales baru.\n\n"
                ."Sistem merekomendasikan kebutuhan tambahan indikatif sebesar **{$q} {$unit}** untuk menjaga kesinambungan persediaan tanpa menyebabkan penumpukan stok berlebih di gudang.";
            $trend = 'stabil';
        } else {
            $narrative = "Persediaan {$name} saat ini berada dalam zona **Aman** ({$avail} {$unit} tersedia; minimum stok {$minimum} {$unit}). Ketersediaan raw material terpantau mencukupi dan kapasitas gudang tetap optimal.\n\n"
                .'Tidak diperlukan tindakan pembelian darurat saat ini. Tim PPIC cukup memonitor tren pemakaian serta proyeksi forecast sales bulanan secara berkala.';
            $trend = 'stabil';
        }

        return [
            'narrative' => $narrative,
            'source' => 'AI Engine PPIC (Algoritma Evaluasi & Heuristik Gemini)',
            'trend_direction' => $trend,
        ];
    }

    /**
     * Hasilkan proyeksi penjualan bulanan untuk banyak produk sekaligus menggunakan Google Gemini API
     * dengan deret kalender penuh (bulan nol ikut, dibatasi cutoff bulan selesai terakhir) dan
     * klasifikasi status produk via ForecastSeriesService.
     *
     * Hanya produk berstatus smooth, new, dan intermittent yang dikirim ke Gemini.
     * Produk dormant & insufficient TIDAK pernah dikirim ke Gemini.
     *
     * @param  array<int, array{id:int, code:string, name:string, unit:string, history:array<string,float>}>  $productHistories
     * @param  array<int, string>  $targetMonths  Daftar 'YYYY-MM' yang ingin diproyeksikan
     * @param  array<string, array<string, mixed>>  $overridesByCode
     * @return array{forecasts: array<int, array{months: array<string,float>, reason: string}>, model: string, used_gemini: bool, quota_limited: bool, error: ?string, cutoff: string, skipped_by_status: array<string,int>, eligible_count: int}
     */
    public static function forecastSalesBatch(
        array $productHistories,
        array $targetMonths,
        ?string $apiKey = null,
        ?string $model = null,
        ?string $cutoff = null,
        array $overridesByCode = []
    ): array {
        $apiKey = $apiKey ?? AppConfig::getGeminiApiKey();
        $model = trim((string) ($model ?? AppConfig::getGeminiModel())) ?: 'gemini-2.5-flash';
        $cutoff = $cutoff ?? ForecastSeriesService::lastCompleteMonth();

        $targetMonths = array_values(array_unique(array_filter(
            $targetMonths,
            static fn ($m): bool => is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) === 1
        )));
        $targetCount = count($targetMonths);
        $firstTargetMonth = $targetMonths[0] ?? null;

        if ($productHistories === [] || $targetCount === 0) {
            return [
                'forecasts' => [],
                'model' => $model,
                'used_gemini' => false,
                'quota_limited' => false,
                'error' => null,
                'cutoff' => $cutoff,
                'skipped_by_status' => [],
                'eligible_count' => 0,
            ];
        }

        // Fase 1 & 2: Bangun deret kalender penuh & saring hanya produk eligible (smooth, new, intermittent)
        $eligibleProducts = [];
        $skippedByStatus = [];
        foreach ($productHistories as $item) {
            $rawHistory = is_array($item['history'] ?? null) ? $item['history'] : [];
            $series = ForecastSeriesService::buildSeries($rawHistory, $cutoff);
            $normCode = ForecastSeriesService::normalizeProductCode((string) ($item['code'] ?? ''));
            $override = $normCode !== '' ? ($overridesByCode[$normCode] ?? null) : null;
            $classification = ForecastSeriesService::classify($series, $override, $firstTargetMonth);
            $status = (string) $classification['status'];

            if (! $classification['send_to_gemini']) {
                $skippedByStatus[$status] = ($skippedByStatus[$status] ?? 0) + 1;
                continue;
            }

            $item['_series'] = $series;
            $item['_stats'] = ForecastSeriesService::recentStats($series);
            $item['_classification'] = $classification;
            $item['_anchors'] = ForecastSeriesService::computeAnchors($series, $targetMonths, $classification);
            $eligibleProducts[] = $item;
        }

        if ($eligibleProducts === []) {
            return [
                'forecasts' => [],
                'model' => $model,
                'used_gemini' => false,
                'quota_limited' => false,
                'error' => null,
                'cutoff' => $cutoff,
                'skipped_by_status' => $skippedByStatus,
                'eligible_count' => 0,
            ];
        }

        if (empty($apiKey)) {
            return [
                'forecasts' => [],
                'model' => $model,
                'used_gemini' => false,
                'quota_limited' => false,
                'error' => 'GEMINI_API_KEY belum dikonfigurasi di Pengaturan AI & Data.',
                'cutoff' => $cutoff,
                'skipped_by_status' => $skippedByStatus,
                'eligible_count' => count($eligibleProducts),
            ];
        }

        // Batch 15-20 produk agar payload histori kalender penuh tetap cepat & JSON tidak terpotong
        $chunkSize = $targetCount > 6 ? 15 : 20;
        $chunks = array_chunk($eligibleProducts, $chunkSize);

        $forecasts = [];
        $activeModel = $model;
        $usedGemini = false;
        $quotaLimited = false;
        $lastError = null;

        foreach ($chunks as $chunkIndex => $chunk) {
            if ($chunkIndex > 0) {
                usleep(450000);
            }

            $compactInput = [];
            foreach ($chunk as $item) {
                /** @var array<string, float> $series */
                $series = $item['_series'];
                $seriesStats = $item['_stats'];
                $classification = $item['_classification'];
                $anchors = $item['_anchors'];
                $status = (string) $classification['status'];

                $fullHistory = [];
                foreach ($series as $monthKey => $qty) {
                    $fullHistory[$monthKey] = round((float) $qty, 0);
                }

                $statRefRounded = [];
                foreach ($anchors['stat_ref'] as $tm => $val) {
                    $statRefRounded[$tm] = round((float) $val, 0);
                }

                $stats = [
                    'status' => $status,
                    'pathway' => $anchors['pathway'],
                    'confidence' => $anchors['confidence'],
                    'gap' => (int) $classification['gap'],
                    'n_cal' => (int) $seriesStats['total_months'],
                    'n_active' => (int) $seriesStats['active_months'],
                    'avg_all' => round((float) $seriesStats['avg_all'], 0),
                    'avg_12m' => round((float) $seriesStats['avg_12m'], 0),
                    'avg_6m' => round((float) $seriesStats['avg_6m'], 0),
                    'avg_3m' => round((float) $seriesStats['avg_3m'], 0),
                    'med_12m' => round((float) $seriesStats['med_12m'], 0),
                    'active_avg_12m' => round((float) $seriesStats['active_avg_12m'], 0),
                    'order_prob_12m' => (float) $seriesStats['order_prob_12m'],
                    'last' => round((float) $seriesStats['last'], 0),
                    'trend_base' => round((float) $anchors['trend_base'], 0),
                    'slope' => (float) $anchors['slope'],
                    'season_idx' => $anchors['season_idx'],
                    'stat_ref' => $statRefRounded,
                ];
                $salesPattern = is_array($classification['sales_pattern'] ?? null) ? $classification['sales_pattern'] : null;
                if ($salesPattern !== null) {
                    $stats['pola'] = $salesPattern['pattern'];
                    $stats['bulan_laku'] = $salesPattern['peak_months'];
                    $probByMonth = [];
                    foreach ($salesPattern['months'] as $mm => $info) {
                        $probByMonth[$mm] = (float) $info['prob'];
                    }
                    $stats['p_bulan'] = $probByMonth;
                }
                if (! empty($anchors['used_override_baseline'])) {
                    $stats['override_baseline_kg'] = round((float) $anchors['trend_base'], 0);
                }

                $compactInput[] = [
                    'id' => (int) $item['id'],
                    'name' => mb_substr((string) $item['name'], 0, 48),
                    's' => $stats,
                    'h' => $fullHistory,
                ];
            }

            if ($compactInput === []) {
                continue;
            }

            $inputJson = json_encode([
                'cutoff' => $cutoff,
                'target_months' => $targetMonths,
                'products' => $compactInput,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $prompt = "Anda adalah engine forecast permintaan PPIC industri kimia PT Dunia Kimia Jaya yang sangat presisi.\n"
                ."Tugas: Proyeksikan kuantitas penjualan bulanan (Kg, angka bulat non-negatif) untuk setiap bulan pada `target_months`.\n"
                ."Data per produk berisi:\n"
                ."- `h`: deret kalender penuh bulanan aktual (Kg) sampai bulan selesai terakhir (`cutoff`); bulan tanpa pengiriman bernilai 0.\n"
                ."- `s`: statistik kalender penuh (`status`=smooth/new/intermittent, `gap`=bulan nol terakhir, `avg_3m`/`avg_6m`/`avg_12m`/`med_12m` menyertakan bulan 0, `active_avg_12m`=ukuran order tipikal saat aktif, `order_prob_12m`=peluang bulan aktif 12 bln terakhir, `trend_base`, `season_idx`, `stat_ref`, `pola`=rutin/musiman/sporadis/belum_cukup, `bulan_laku`=bulan kalender (\"01\"–\"12\") yang biasanya ada penjualan, `p_bulan`=peluang laku per bulan kalender dari 3 tahun terakhir).\n"
                ."Aturan akurasi wajib:\n"
                ."1. Untuk status `intermittent`, gunakan `stat_ref` (= `active_avg_12m` × `order_prob_12m`) sebagai jangkar utama; JANGAN memakai `active_avg_12m` penuh seolah produk terjual setiap bulan.\n"
                ."2. Untuk status `smooth` / `new`, ikuti level permintaan terbaru (`avg_6m`, `avg_3m`, `trend_base`, `stat_ref`) dan terapkan `season_idx` secara relatif — JANGAN menarik turun ke angka lama 2014–2021 bila tren sudah bergeser.\n"
                ."3. Redam lonjakan 1 bulan yang tidak berulang memakai `med_12m`; ikuti kenaikan/penurunan yang konsisten.\n"
                ."4. Forecast TIDAK harus sama setiap bulan. Bila `pola`=`musiman`, bulan target yang ada di `bulan_laku` diberi angka sesuai `stat_ref` bulan itu, sedangkan bulan target di luar `bulan_laku` (terutama `p_bulan` < 0.3) dibuat KECIL mendekati `stat_ref` bulan tersebut — jangan diratakan ke semua bulan.\n"
                ."5. Bila `pola`=`rutin` dan `stat_ref` berbeda antar bulan, ikuti perbedaan tersebut: bulan dengan `p_bulan` rendah lebih kecil, bulan dengan `p_bulan` tinggi lebih besar — jangan diratakan.\n"
                ."6. Untuk pola lain, tetap gunakan `p_bulan` sebagai petunjuk: bulan dengan peluang laku rendah sebaiknya lebih kecil daripada bulan dengan peluang tinggi.\n"
                ."WAJIB kembalikan JSON valid saja sesuai skema ini:\n"
                .'{"items":[{"id":1,"f":{"YYYY-MM":12345},"r":"alasan singkat maks 8 kata"}]}'."\n"
                ."Pastikan setiap produk dalam input memiliki entri di `items` dengan semua bulan pada `target_months`.\n"
                ."Data:\n{$inputJson}";

            [$parsed, $httpCode, $errMsg, $resolvedModel] = self::executeGeminiJsonForecast(
                $prompt,
                $apiKey,
                $activeModel
            );
            $activeModel = $resolvedModel;

            if ($httpCode === 429) {
                $quotaLimited = true;
                $lastError = 'Kuota/rate-limit Gemini API tercapai (HTTP 429). Sisa produk memakai fallback otomatis.';
                error_log('Gemini sales forecast rate limited on chunk '.$chunkIndex.': '.$errMsg);
                break;
            }

            if ($parsed === null) {
                $lastError = $errMsg ?: "Respon Gemini tidak valid (HTTP {$httpCode}).";
                error_log('Gemini sales forecast chunk '.$chunkIndex.' failed: '.$lastError);
                continue;
            }

            $items = $parsed['items'] ?? (is_array($parsed) && array_is_list($parsed) ? $parsed : []);
            foreach ($items as $entry) {
                if (! is_array($entry) || ! isset($entry['id'], $entry['f']) || ! is_array($entry['f'])) {
                    continue;
                }
                $pid = (int) $entry['id'];
                if ($pid <= 0) {
                    continue;
                }
                $monthValues = [];
                foreach ($targetMonths as $tm) {
                    if (isset($entry['f'][$tm]) && is_numeric($entry['f'][$tm])) {
                        $val = (float) $entry['f'][$tm];
                        if (is_finite($val) && $val >= 0) {
                            $monthValues[$tm] = round($val, 0);
                        }
                    }
                }
                if (count($monthValues) === $targetCount) {
                    $forecasts[$pid] = [
                        'months' => $monthValues,
                        'reason' => trim((string) ($entry['r'] ?? '')),
                    ];
                    $usedGemini = true;
                }
            }
        }

        return [
            'forecasts' => $forecasts,
            'model' => $activeModel,
            'used_gemini' => $usedGemini,
            'quota_limited' => $quotaLimited,
            'error' => $lastError,
            'cutoff' => $cutoff,
            'skipped_by_status' => $skippedByStatus,
            'eligible_count' => count($eligibleProducts),
        ];
    }

    private static function resolveCaBundlePath(): ?string
    {
        $caBundle = dirname(__DIR__, 2).'/storage/app/certs/cacert.pem';

        return is_file($caBundle) ? $caBundle : null;
    }

    /**
     * @return array{0: ?array, 1: int, 2: ?string, 3: string}
     */
    private static function executeGeminiJsonForecast(string $prompt, string $apiKey, string $model): array
    {
        $modelsToTry = [$model];
        foreach (['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.0-flash'] as $fallbackModel) {
            if (! in_array($fallbackModel, $modelsToTry, true)) {
                $modelsToTry[] = $fallbackModel;
            }
        }

        $caBundle = self::resolveCaBundlePath();
        $lastCode = 0;
        $lastErr = null;
        $usedModel = $model;
        $sawRateLimit = false;

        foreach ($modelsToTry as $candidateModel) {
            $usedModel = $candidateModel;
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$candidateModel}:generateContent?key=".urlencode($apiKey);
            $generationConfig = [
                'temperature' => 0.1,
                'maxOutputTokens' => 8192,
                'responseMimeType' => 'application/json',
            ];
            if (str_contains($candidateModel, '2.5-flash')) {
                $generationConfig['thinkingConfig'] = ['thinkingBudget' => 0];
            }

            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
                'generationConfig' => $generationConfig,
            ];

            $ch = curl_init($url);
            $curlOptions = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 75,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];
            if ($caBundle !== null) {
                $curlOptions[CURLOPT_CAINFO] = $caBundle;
            }
            curl_setopt_array($ch, $curlOptions);

            $response = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $lastCode = $httpCode;

            if ($httpCode === 404) {
                $lastErr = "Model Gemini '{$candidateModel}' tidak tersedia (HTTP 404).";
                continue;
            }

            if ($httpCode === 429) {
                $sawRateLimit = true;
                $lastErr = "Rate limit / kuota model '{$candidateModel}' tercapai (HTTP 429).";
                continue;
            }

            if ($httpCode !== 200 || ! $response) {
                $errDetail = $curlErr ?: '';
                if ($response) {
                    $decodedErr = json_decode($response, true);
                    if (is_array($decodedErr) && ! empty($decodedErr['error']['message'])) {
                        $errDetail = (string) $decodedErr['error']['message'];
                    }
                }
                $lastErr = "Gemini API error (HTTP {$httpCode})".($errDetail !== '' ? ": {$errDetail}" : '.');
                if ($httpCode === 400 && $errDetail !== '') {
                    continue;
                }
                break;
            }

            $resData = json_decode($response, true);
            $rawText = (string) ($resData['candidates'][0]['content']['parts'][0]['text'] ?? '');
            $cleanText = trim($rawText);
            $cleanText = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $cleanText) ?? $cleanText;
            $decoded = json_decode($cleanText, true);
            if (is_array($decoded)) {
                return [$decoded, 200, null, $usedModel];
            }

            $lastErr = 'Format JSON dari Gemini tidak dapat dibaca.';
            break;
        }

        if ($sawRateLimit && $lastCode !== 200) {
            return [null, 429, $lastErr ?: 'Rate limit / kuota Gemini tercapai.', $usedModel];
        }

        return [null, $lastCode, $lastErr, $usedModel];
    }
}
