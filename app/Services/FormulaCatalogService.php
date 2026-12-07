<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use RuntimeException;

class FormulaCatalogService
{
    private const FORMULA_MATERIAL_CODE_ALIASES = [
        'colorant' => '1100021811',
        'dao' => '1100011676',
        'fr60' => '1100011680',
        'lmo' => '1100011675',
        'lp10' => '1100022870',
        'lp100fg' => '1100011674',
        'lp13cg' => '1100011670',
        'lp26' => '1100023443',
        'lp30cgdazong' => '1100015106',
        'lp30tgshell' => '1100011671',
        'po10' => '1100019882',
        'prowax660' => '1100011677',
        's225' => '1100017649',
        's832' => '1100021990',
        'sasolwax' => '1100023248',
        'sn250' => '1100023055',
        'sr60' => '1100014943',
        'seratpanjang' => '1100011705',
        'w445' => '1100020817',
        'w7545' => '1100020985',
    ];

    /**
     * Materialize catalog variants only for existing SAP products with valid
     * material mappings. The newest eligible variant is activated once per sync.
     */
    public static function ensureAssignedBoms(): void
    {
        $assignments = Database::select(<<<'SQL'
            SELECT fp.formula_id, fp.nomat, fp.product_name
            FROM formula_products fp
            ORDER BY fp.formula_id ASC, fp.id ASC
        SQL);
        $unassignedFormulas = Database::select(<<<'SQL'
            SELECT fc.id AS formula_id, '' AS nomat, fc.product_name
            FROM formula_catalog fc
            WHERE NOT EXISTS (
                SELECT 1
                FROM formula_products fp
                WHERE fp.formula_id = fc.id
            )
            ORDER BY fc.id ASC
        SQL);
        $assignments = array_merge($assignments, $unassignedFormulas);

        $formulasByProduct = [];
        foreach ($assignments as $assignment) {
            $product = self::findAssignedProduct($assignment);
            if (! $product) {
                continue;
            }

            $productId = (int) $product['id'];
            $formulaId = (int) $assignment['formula_id'];
            $formulasByProduct[$productId]['product'] = $product;
            $formulasByProduct[$productId]['formula_ids'][$formulaId] = $formulaId;
        }

        foreach ($formulasByProduct as $productId => $productFormulas) {
            $product = $productFormulas['product'];
            $batchSize = (float) ($product['standard_batch_size'] ?? 0);
            if (! is_finite($batchSize) || $batchSize <= 0) {
                continue;
            }

            $bomIdsByFormula = [];
            foreach ($productFormulas['formula_ids'] as $formulaId) {
                $formula = self::getFormulaDetail($formulaId);
                if (! $formula || ! self::isFormulaCompositionComplete($formula)
                    || strlen((string) $formula['formula_code']) > 20) {
                    continue;
                }

                $mappedItems = self::mapFormulaItems($formula, $product, $batchSize);
                if ($mappedItems === []) {
                    continue;
                }

                $existingBom = Database::selectOne(
                    'SELECT id FROM boms WHERE product_id = :product_id AND source_formula_id = :formula_id LIMIT 1',
                    ['product_id' => $productId, 'formula_id' => $formulaId]
                );
                if ($existingBom) {
                    $bomIdsByFormula[$formulaId] = (int) $existingBom['id'];
                    continue;
                }

                Database::beginTransaction();
                try {
                    $bomId = Database::insert('boms', [
                        'product_id' => $productId,
                        'version' => (string) $formula['formula_code'],
                        'batch_size' => $batchSize,
                        'unit' => (string) $product['unit'],
                        'is_active' => 0,
                        'source_formula_id' => $formulaId,
                        'notes' => 'BOM otomatis dari katalog formula Vaslina; komposisi sumber tidak dinormalisasi.',
                        'created_by_name' => 'Sistem / Katalog',
                        'created_at' => date('Y-m-d H:i:s'),
                        'change_note' => 'Dibuat otomatis dari katalog formula.',
                    ]);
                    foreach ($mappedItems as $item) {
                        Database::insert('bom_items', [
                            'bom_id' => $bomId,
                            'material_id' => $item['material_id'],
                            'quantity_per_batch' => $item['quantity'],
                            'unit' => $item['unit'],
                            'notes' => 'Sumber katalog: '.$item['code'],
                            'source_formula_item_id' => $item['formula_item_id'],
                        ]);
                    }
                    Database::commit();
                    $bomIdsByFormula[$formulaId] = $bomId;
                } catch (\Throwable $e) {
                    Database::rollBack();
                    throw $e;
                }
            }

            if ($bomIdsByFormula === []) {
                continue;
            }

            $latestFormulaId = max(array_keys($bomIdsByFormula));
            $latestBomId = $bomIdsByFormula[$latestFormulaId];
            $syncState = Database::selectOne(
                'SELECT latest_formula_id FROM formula_catalog_bom_sync_states WHERE product_id = :product_id',
                ['product_id' => $productId]
            );
            $activeBom = Database::selectOne(
                'SELECT id FROM boms WHERE product_id = :product_id AND is_active = 1 ORDER BY id DESC LIMIT 1',
                ['product_id' => $productId]
            );
            $previousFormulaId = (int) ($syncState['latest_formula_id'] ?? 0);
            if ($activeBom && $previousFormulaId >= $latestFormulaId) {
                continue;
            }

            Database::beginTransaction();
            try {
                Database::update('boms', ['is_active' => 0], 'product_id = :product_id', ['product_id' => $productId]);
                Database::update('boms', ['is_active' => 1], 'id = :id', ['id' => $latestBomId]);
                Database::update('boms', [
                    'updated_by_name' => 'Sistem / Katalog',
                    'updated_at' => date('Y-m-d H:i:s'),
                    'change_note' => 'Sinkronisasi katalog formula.',
                ], 'id = :id', ['id' => $latestBomId]);

                if ($syncState) {
                    Database::update(
                        'formula_catalog_bom_sync_states',
                        ['latest_formula_id' => max($previousFormulaId, $latestFormulaId), 'updated_at' => date('Y-m-d H:i:s')],
                        'product_id = :product_id',
                        ['product_id' => $productId]
                    );
                } else {
                    Database::insert('formula_catalog_bom_sync_states', [
                        'product_id' => $productId,
                        'latest_formula_id' => $latestFormulaId,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollBack();
                throw $e;
            }
        }
    }

    private static function findAssignedProduct(array $assignment): ?array
    {
        $productColumns = 'id, code, name, unit, standard_batch_size';
        $nomat = trim((string) ($assignment['nomat'] ?? ''));
        if ($nomat !== '') {
            $codeMatches = Database::select(
                "SELECT {$productColumns} FROM products WHERE LOWER(TRIM(code)) = LOWER(TRIM(:code)) ORDER BY id ASC",
                ['code' => $nomat]
            );
            if (count($codeMatches) === 1) {
                return $codeMatches[0];
            }
            if ($codeMatches !== []) {
                return null;
            }
        }

        $productName = trim((string) ($assignment['product_name'] ?? ''));
        if ($productName === '') {
            return null;
        }
        $nameMatches = Database::select(
            "SELECT {$productColumns} FROM products WHERE LOWER(TRIM(name)) = LOWER(TRIM(:name)) ORDER BY id ASC",
            ['name' => $productName]
        );

        return count($nameMatches) === 1 ? $nameMatches[0] : null;
    }

    private static function mapFormulaItems(array $formula, array $product, float $batchSize): array
    {
        $mappedItems = [];
        foreach ($formula['items'] as $formulaItem) {
            $materialCode = trim((string) $formulaItem['material_code']);
            $material = self::findActiveMaterial($materialCode);
            if (! $material
                || strcasecmp(trim((string) $material['unit']), trim((string) $product['unit'])) !== 0) {
                return [];
            }

            $quantity = $batchSize * (float) $formulaItem['fraction'];
            if (! is_finite($quantity) || $quantity <= 0) {
                return [];
            }
            $mappedItems[] = [
                'formula_item_id' => (int) $formulaItem['id'],
                'material_id' => (int) $material['id'],
                'quantity' => $quantity,
                'unit' => (string) $material['unit'],
                'code' => $materialCode,
            ];
        }

        return count($mappedItems) === count($formula['items']) ? $mappedItems : [];
    }

    private static function findActiveMaterial(string $materialCode): ?array
    {
        $codeMatches = Database::select(
            'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(code)) = LOWER(TRIM(:code)) ORDER BY id ASC',
            ['code' => $materialCode]
        );
        if (count($codeMatches) === 1) {
            return $codeMatches[0];
        }
        if ($codeMatches !== []) {
            return null;
        }

        $nameMatches = Database::select(
            'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(name)) = LOWER(TRIM(:name))',
            ['name' => $materialCode]
        );
        if (count($nameMatches) === 1) {
            return $nameMatches[0];
        }
        if ($nameMatches !== []) {
            return null;
        }

        $aliasKey = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', trim($materialCode)));
        $aliasCode = self::FORMULA_MATERIAL_CODE_ALIASES[$aliasKey] ?? null;
        if ($aliasCode !== null) {
            $aliasMatches = Database::select(
                'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(code)) = LOWER(TRIM(:code)) ORDER BY id ASC',
                ['code' => $aliasCode]
            );

            return count($aliasMatches) === 1 ? $aliasMatches[0] : null;
        }

        return null;
    }

    public static function getProductBomMappingStatus(int $productId): array
    {
        $product = Database::selectOne(
            'SELECT id, code, name, unit, standard_batch_size FROM products WHERE id = :id',
            ['id' => $productId]
        );
        if (! $product) {
            throw new RuntimeException('Produk jadi tidak ditemukan saat memeriksa pemetaan BOM.');
        }

        $productCode = trim((string) $product['code']);
        $assignments = $productCode === '' ? [] : Database::select(<<<'SQL'
            SELECT fp.formula_id, fc.formula_code
            FROM formula_products fp
            JOIN formula_catalog fc ON fc.id = fp.formula_id
            WHERE LOWER(TRIM(COALESCE(fp.nomat, ''))) = LOWER(TRIM(:product_code))
            ORDER BY fc.formula_code ASC, fp.product_name ASC
        SQL, [
            'product_code' => $productCode,
        ]);
        if ($assignments === []) {
            $assignments = Database::select(<<<'SQL'
                SELECT fp.formula_id, fc.formula_code
                FROM formula_products fp
                JOIN formula_catalog fc ON fc.id = fp.formula_id
                WHERE LOWER(TRIM(fp.product_name)) = LOWER(TRIM(:product_name))
                ORDER BY fc.formula_code ASC, fp.product_name ASC
            SQL, [
                'product_name' => trim((string) $product['name']),
            ]);
            $unassignedFormulaMatches = Database::select(<<<'SQL'
                SELECT fc.id AS formula_id, fc.formula_code
                FROM formula_catalog fc
                WHERE LOWER(TRIM(fc.product_name)) = LOWER(TRIM(:product_name))
                  AND NOT EXISTS (
                      SELECT 1
                      FROM formula_products fp
                      WHERE fp.formula_id = fc.id
                  )
                ORDER BY fc.formula_code ASC
            SQL, [
                'product_name' => trim((string) $product['name']),
            ]);
            $assignments = array_merge($assignments, $unassignedFormulaMatches);
        }

        $formulasById = [];
        foreach ($assignments as $assignment) {
            $formulaId = (int) $assignment['formula_id'];
            $formulasById[$formulaId]['formula_code'] = (string) $assignment['formula_code'];
        }

        if ($formulasById === []) {
            return [
                'title' => 'BOM belum dipetakan',
                'message' => 'Belum ada relasi Nomat produk ini ke formula katalog. Impor forecast hanya membawa data produk dan jumlah; sistem tidak menebak formula.',
                'details' => [],
            ];
        }

        $activeBom = Database::selectOne(<<<'SQL'
            SELECT b.version, fc.formula_code
            FROM boms b
            LEFT JOIN formula_catalog fc ON fc.id = b.source_formula_id
            WHERE b.product_id = :product_id AND b.is_active = 1
            ORDER BY b.id DESC
            LIMIT 1
        SQL, [
            'product_id' => $productId,
        ]);
        if ($activeBom) {
            return [
                'title' => 'BOM operasional aktif',
                'message' => 'Formula ini digunakan sebagai BOM operasional. Varian formula lainnya tetap tersimpan sebagai alternatif.',
                'details' => [(string) ($activeBom['formula_code'] ?: $activeBom['version'])],
            ];
        }

        $formulaId = max(array_keys($formulasById));
        $formulaAssignment = $formulasById[$formulaId];

        $formula = self::getFormulaDetail($formulaId);
        if (! $formula) {
            return [
                'title' => 'Formula katalog tidak tersedia',
                'message' => 'Relasi produk ditemukan, tetapi rincian formula tidak dapat dibaca.',
                'details' => [$formulaAssignment['formula_code']],
            ];
        }
        if (! self::isFormulaCompositionComplete($formula)) {
            return [
                'title' => 'Komposisi formula perlu diverifikasi',
                'message' => 'Total komposisi formula bukan 100%, sehingga formula belum dibuat menjadi BOM.',
                'details' => [
                    $formulaAssignment['formula_code'],
                    'Total komposisi: '.number_format((float) ($formula['total_fraction'] ?? 0) * 100, 2, ',', '.').'%.',
                ],
            ];
        }

        $batchSize = (float) ($product['standard_batch_size'] ?? 0);
        if (! is_finite($batchSize) || $batchSize <= 0) {
            return [
                'title' => 'Ukuran batch perlu diisi',
                'message' => 'Formula sudah cocok, tetapi ukuran batch standar Finish Good belum valid.',
                'details' => [$formulaAssignment['formula_code']],
            ];
        }

        $missingMaterials = [];
        foreach ($formula['items'] as $formulaItem) {
            $materialCode = trim((string) $formulaItem['material_code']);
            $material = self::findActiveMaterial($materialCode);
            if (! $material) {
                $missingMaterials[] = $materialCode.' (belum cocok atau lebih dari satu kecocokan pada master Raw Material)';
            } elseif (strcasecmp(trim((string) $material['unit']), trim((string) $product['unit'])) !== 0) {
                $missingMaterials[] = $materialCode.' (satuan master '.$material['unit'].' tidak cocok dengan '.$product['unit'].')';
            }
        }

        if ($missingMaterials !== []) {
            return [
                'title' => 'Bahan formula perlu dipetakan',
                'message' => 'Formula produk sudah cocok, tetapi BOM belum dibuat karena sebagian bahan belum terhubung dengan master Raw Material.',
                'details' => $missingMaterials,
            ];
        }

        return [
            'title' => 'Pemetaan cocok, BOM belum terbentuk',
            'message' => 'Formula dan bahan sudah cocok. BOM belum ditemukan; muat ulang halaman atau minta pemeriksaan PPIC.',
            'details' => [$formulaAssignment['formula_code']],
        ];
    }

    public static function isFormulaCompositionComplete(array $formula): bool
    {
        $totalFraction = (float) ($formula['total_fraction'] ?? 0);

        return ! empty($formula['items'])
            && is_finite($totalFraction)
            && abs($totalFraction - 1.0) <= 0.005;
    }

    public static function ensureSeeded(): void
    {
        $count = (int) (Database::selectOne('SELECT COUNT(*) AS formula_count FROM formula_catalog')['formula_count'] ?? 0);
        if ($count > 0) {
            return;
        }

        $path = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR
            .'data'.DIRECTORY_SEPARATOR.'vaslina_formulas.json';
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Data katalog formula Vaslina tidak dapat dibaca.');
        }

        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $formulas = $data['formulas'] ?? null;
        $assignments = $data['assignments'] ?? null;
        if (! is_array($formulas) || $formulas === [] || ! is_array($assignments)) {
            throw new RuntimeException('Format data katalog formula Vaslina tidak valid.');
        }

        $formulaIds = [];
        Database::beginTransaction();
        try {
            foreach ($formulas as $formula) {
                $code = trim((string) ($formula['code'] ?? ''));
                $productName = trim((string) ($formula['product'] ?? ''));
                $items = $formula['items'] ?? null;
                if ($code === '' || $productName === '' || ! is_array($items) || $items === []) {
                    throw new RuntimeException('Data formula katalog memiliki kode, nama produk, atau komposisi yang kosong.');
                }

                $formulaId = Database::insert('formula_catalog', [
                    'formula_code' => $code,
                    'product_name' => $productName,
                    'source' => (string) ($data['source'] ?? 'Workbook formula'),
                ]);
                $formulaIds[$code] = $formulaId;

                foreach ($items as $item) {
                    $material = trim((string) ($item['material'] ?? ''));
                    $fraction = $item['fraction'] ?? null;
                    if ($material === '' || ! is_numeric($fraction) || ! is_finite((float) $fraction)
                        || (float) $fraction <= 0 || (float) $fraction > 1) {
                        throw new RuntimeException("Komposisi bahan pada formula {$code} tidak valid.");
                    }

                    Database::insert('formula_catalog_items', [
                        'formula_id' => $formulaId,
                        'material_code' => $material,
                        'fraction' => (float) $fraction,
                        'sort_order' => (int) ($item['sort_order'] ?? 0),
                    ]);
                }
            }

            foreach ($assignments as $assignment) {
                $code = trim((string) ($assignment['formula_code'] ?? ''));
                if ($code === '' || ! isset($formulaIds[$code])) {
                    throw new RuntimeException('Produk Vaslina merujuk kode formula yang tidak ditemukan.');
                }

                $productName = trim((string) ($assignment['product'] ?? ''));
                if ($productName === '') {
                    throw new RuntimeException('Nama produk pada relasi formula Vaslina tidak boleh kosong.');
                }

                Database::insert('formula_products', [
                    'formula_id' => $formulaIds[$code],
                    'customer_name' => trim((string) ($assignment['customer'] ?? '')),
                    'product_name' => $productName,
                    'nomat' => trim((string) ($assignment['nomat'] ?? '')),
                ]);
            }

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    public static function getCatalog(): array
    {
        $formulas = Database::select('SELECT * FROM formula_catalog ORDER BY product_name ASC, formula_code ASC');
        if ($formulas === []) {
            return [];
        }

        $items = Database::select('SELECT * FROM formula_catalog_items ORDER BY formula_id ASC, sort_order ASC, id ASC');
        $products = Database::select('SELECT * FROM formula_products ORDER BY formula_id ASC, product_name ASC, customer_name ASC');
        $itemsByFormula = [];
        $productsByFormula = [];

        foreach ($items as $item) {
            $itemsByFormula[(int) $item['formula_id']][] = $item;
        }
        foreach ($products as $product) {
            $productsByFormula[(int) $product['formula_id']][] = $product;
        }

        foreach ($formulas as &$formula) {
            $id = (int) $formula['id'];
            $formula['items'] = $itemsByFormula[$id] ?? [];
            $formula['products'] = $productsByFormula[$id] ?? [];
            $formula['total_fraction'] = array_sum(array_map(
                static fn (array $item): float => (float) $item['fraction'],
                $formula['items']
            ));
        }
        unset($formula);

        return $formulas;
    }

    public static function getFormulaDetail(int $formulaId): ?array
    {
        $formula = Database::selectOne(
            'SELECT * FROM formula_catalog WHERE id = :id',
            ['id' => $formulaId]
        );
        if (! $formula) {
            return null;
        }

        $formula['items'] = Database::select(
            'SELECT * FROM formula_catalog_items WHERE formula_id = :formula_id ORDER BY sort_order ASC, id ASC',
            ['formula_id' => $formulaId]
        );
        $formula['products'] = Database::select(
            'SELECT * FROM formula_products WHERE formula_id = :formula_id ORDER BY product_name ASC, customer_name ASC',
            ['formula_id' => $formulaId]
        );
        $formula['total_fraction'] = array_sum(array_map(
            static fn (array $item): float => (float) $item['fraction'],
            $formula['items']
        ));

        return $formula;
    }
}
