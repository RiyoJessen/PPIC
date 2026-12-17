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
     * secara hemat token (batch 35 produk per request, output JSON terstruktur).
     *
     * @param  array<int, array{id:int, code:string, name:string, unit:string, history:array<string,float>}>  $productHistories
     * @param  array<int, string>  $targetMonths  Daftar 'YYYY-MM' yang ingin diproyeksikan
     * @return array{forecasts: array<int, array{months: array<string,float>, reason: string}>, model: string, used_gemini: bool, quota_limited: bool, error: ?string}
     */
    public static function forecastSalesBatch(
        array $productHistories,
        array $targetMonths,
        ?string $apiKey = null,
        ?string $model = null
    ): array {
        $apiKey = $apiKey ?? AppConfig::getGeminiApiKey();
        $model = trim((string) ($model ?? AppConfig::getGeminiModel())) ?: 'gemini-2.5-flash';
        if ($productHistories === [] || $targetMonths === []) {
            return [
                'forecasts' => [],
                'model' => $model,
                'used_gemini' => false,
                'quota_limited' => false,
                'error' => null,
            ];
        }

        if (empty($apiKey)) {
            return [
                'forecasts' => [],
                'model' => $model,
                'used_gemini' => false,
                'quota_limited' => false,
                'error' => 'GEMINI_API_KEY belum dikonfigurasi di Pengaturan AI & Data.',
            ];
        }

        $targetMonths = array_values(array_unique(array_filter(
            $targetMonths,
            static fn ($m): bool => is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) === 1
        )));
        $targetCount = count($targetMonths);
        // Batch lebih kecil jika horizon panjang (12 bln) agar output JSON tidak terpotong
        $chunkSize = $targetCount > 6 ? 20 : 35;
        $chunks = array_chunk(array_values($productHistories), $chunkSize);

        $forecasts = [];
        $activeModel = $model;
        $usedGemini = false;
        $quotaLimited = false;
        $lastError = null;

        foreach ($chunks as $chunkIndex => $chunk) {
            if ($chunkIndex > 0) {
                // Jeda ringan antar batch untuk menghormati rate limit free-tier Gemini
                usleep(250000);
            }

            $compactInput = [];
            foreach ($chunk as $item) {
                $historyMap = is_array($item['history'] ?? null) ? $item['history'] : [];
                ksort($historyMap);

                // Ringkasan pintar: 24 bulan terakhir detail bulanan (`h`), histori lebih lama diringkas rata-rata bulanan per tahun (`y`)
                $totalHistoryMonths = count($historyMap);
                $recentSlice = $totalHistoryMonths > 24
                    ? array_slice($historyMap, -24, null, true)
                    : $historyMap;
                $olderSlice = $totalHistoryMonths > 24
                    ? array_slice($historyMap, 0, $totalHistoryMonths - 24, true)
                    : [];

                $roundedRecent = [];
                foreach ($recentSlice as $monthKey => $qty) {
                    $roundedRecent[$monthKey] = round((float) $qty, 0);
                }

                $entry = [
                    'id' => (int) $item['id'],
                    'name' => mb_substr((string) $item['name'], 0, 48),
                    'h' => $roundedRecent,
                ];

                if ($olderSlice !== []) {
                    $yearlySum = [];
                    $yearlyCount = [];
                    foreach ($olderSlice as $monthKey => $qty) {
                        $yr = substr((string) $monthKey, 0, 4);
                        if ($yr === '') {
                            continue;
                        }
                        $yearlySum[$yr] = ($yearlySum[$yr] ?? 0.0) + (float) $qty;
                        $yearlyCount[$yr] = ($yearlyCount[$yr] ?? 0) + 1;
                    }
                    $yearlyAvg = [];
                    foreach ($yearlySum as $yr => $sumQty) {
                        $cnt = max(1, (int) ($yearlyCount[$yr] ?? 1));
                        $yearlyAvg[$yr] = round($sumQty / $cnt, 0);
                    }
                    if ($yearlyAvg !== []) {
                        $entry['y'] = $yearlyAvg;
                    }
                }

                $compactInput[] = $entry;
            }

            $inputJson = json_encode([
                'target_months' => $targetMonths,
                'products' => $compactInput,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $prompt = "Anda adalah engine forecast permintaan PPIC industri kimia PT Dunia Kimia Jaya.\n"
                ."Tugas: Berdasarkan riwayat penjualan bulanan aktual (Kg) pada key `h` (hingga 24 bulan terakhir) "
                ."dan ringkasan rata-rata bulanan per tahun histori lebih lama pada key `y` (jika ada), "
                ."proyeksikan kuantitas penjualan (Kg, angka bulat non-negatif) untuk setiap bulan di `target_months`.\n"
                ."Prioritaskan tren & pola musiman 12–24 bulan terakhir (`h`), gunakan `y` sebagai konteks baseline jangka panjang, dan redam outlier ekstrem.\n"
                ."WAJIB kembalikan JSON valid saja sesuai skema ini:\n"
                .'{"items":[{"id":1,"f":{"YYYY-MM":12345},"r":"alasan singkat maks 7 kata"}]}'."\n"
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
                'temperature' => 0.2,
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
                CURLOPT_TIMEOUT => 45,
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
