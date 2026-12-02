<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use RuntimeException;

class FormulaCatalogService
{
    /** Add workbook-assigned finished goods that are not yet in the master. */
    public static function ensureAssignedProducts(): void
    {
        $assignments = Database::select(<<<'SQL'
            SELECT fp.nomat, fp.product_name, fc.formula_code
            FROM formula_products fp
            JOIN formula_catalog fc ON fc.id = fp.formula_id
            ORDER BY fp.nomat ASC, fp.product_name ASC
        SQL);

        $candidates = [];
        foreach ($assignments as $assignment) {
            $nomat = trim((string) ($assignment['nomat'] ?? ''));
            $productName = trim((string) ($assignment['product_name'] ?? ''));
            $formulaCode = trim((string) ($assignment['formula_code'] ?? ''));
            if ($productName === '') {
                continue;
            }

            // Use the workbook Nomat as product code; only use formula code when Nomat is absent.
            $code = $nomat !== '' ? $nomat : $formulaCode;
            if ($code === '') {
                continue;
            }
            $key = strtolower($code);
            $candidates[$key]['code'] = $code;
            $candidates[$key]['names'][$productName] = ($candidates[$key]['names'][$productName] ?? 0) + 1;
            $candidates[$key]['has_nomat'] = $nomat !== '';
        }

        $toCreate = [];
        foreach ($candidates as $candidate) {
            $code = $candidate['code'];
            if (Database::selectOne('SELECT id FROM products WHERE code = :code', ['code' => $code])) {
                continue;
            }
            $names = $candidate['names'];
            uksort($names, static function (string $left, string $right) use ($names): int {
                return [$names[$right], strlen($left), strtolower($left)]
                    <=> [$names[$left], strlen($right), strtolower($right)];
            });
            $toCreate[] = [
                'code' => $code,
                'name' => (string) array_key_first($names),
                'has_nomat' => (bool) $candidate['has_nomat'],
            ];
        }

        if ($toCreate === []) {
            return;
        }

        Database::beginTransaction();
        try {
            foreach ($toCreate as $candidate) {
                if (Database::selectOne('SELECT id FROM products WHERE code = :code', ['code' => $candidate['code']])) {
                    continue;
                }
                $description = $candidate['has_nomat']
                    ? 'Ditambahkan otomatis dari relasi produk pada katalog formula Vaslina. Batch default 1.000 Kg perlu disesuaikan dengan standar produksi.'
                    : 'Ditambahkan otomatis dari katalog formula Vaslina karena Nomat tidak dicantumkan. Kode sementara memakai kode formula; batch default 1.000 Kg perlu disesuaikan.';
                $productId = Database::insert('products', [
                    'code' => $candidate['code'],
                    'name' => $candidate['name'],
                    'category' => 'Belum diklasifikasikan',
                    'unit' => 'Kg',
                    'standard_batch_size' => 1000,
                    'description' => $description,
                    'is_active' => 1,
                ]);
                Database::insert('product_stock_balances', [
                    'product_id' => $productId,
                    'current_qty' => 0,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Materialize catalog assignments as production BOMs when the workbook's
     * Nomat and material codes already exist in the corresponding master data.
     * Existing active BOMs are preserved.
     */
    public static function ensureAssignedBoms(): void
    {
        $assignments = Database::select(<<<'SQL'
            SELECT fp.formula_id, fp.nomat, fp.product_name, fc.formula_code
            FROM formula_products fp
            JOIN formula_catalog fc ON fc.id = fp.formula_id
            ORDER BY fp.nomat ASC, fp.formula_id ASC
        SQL);

        $formulaIdsByProduct = [];
        foreach ($assignments as $assignment) {
            $nomat = trim((string) $assignment['nomat']);
            $productKey = $nomat !== ''
                ? 'nomat:'.strtolower($nomat)
                : 'name:'.strtolower(trim((string) $assignment['product_name']));
            $formulaIdsByProduct[$productKey][(int) $assignment['formula_id']] = $assignment;
        }

        foreach ($formulaIdsByProduct as $formulaAssignments) {
            // A Nomat with multiple workbook formulas needs an explicit business choice.
            if (count($formulaAssignments) !== 1) {
                continue;
            }

            $assignment = reset($formulaAssignments);
            $nomat = trim((string) $assignment['nomat']);
            $product = $nomat !== ''
                ? Database::selectOne(
                    'SELECT id, code, name, unit, standard_batch_size FROM products WHERE code = :code',
                    ['code' => $nomat]
                )
                : null;
            if (! $product) {
                $nameMatches = Database::select(
                    'SELECT id, code, name, unit, standard_batch_size FROM products WHERE LOWER(TRIM(name)) = LOWER(TRIM(:name))',
                    ['name' => $assignment['product_name']]
                );
                $product = count($nameMatches) === 1 ? $nameMatches[0] : null;
            }
            if (! $product) {
                continue;
            }
            if (! self::productNameMatchesWorkbookAssignment((string) $product['name'], (string) $assignment['product_name'])) {
                continue;
            }

            $activeBom = Database::selectOne(
                'SELECT id FROM boms WHERE product_id = :product_id AND is_active = 1 ORDER BY id DESC LIMIT 1',
                ['product_id' => $product['id']]
            );
            $formula = self::getFormulaDetail((int) $assignment['formula_id']);
            if (! $formula || ! self::isFormulaCompositionComplete($formula)) {
                continue;
            }

            $batchSize = (float) ($product['standard_batch_size'] ?? 0);
            if (! is_finite($batchSize) || $batchSize <= 0 || strlen((string) $formula['formula_code']) > 20) {
                continue;
            }

            $mappedItems = [];
            foreach ($formula['items'] as $formulaItem) {
                $materialCode = trim((string) $formulaItem['material_code']);
                $material = Database::selectOne(
                    'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(code)) = LOWER(TRIM(:code)) LIMIT 1',
                    ['code' => $materialCode]
                );
                if (! $material) {
                    $nameMatches = Database::select(
                        'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(name)) = LOWER(TRIM(:name))',
                        ['name' => $materialCode]
                    );
                    $material = count($nameMatches) === 1 ? $nameMatches[0] : null;
                }
                if (! $material
                    || strcasecmp(trim((string) $material['unit']), trim((string) $product['unit'])) !== 0) {
                    $mappedItems = [];
                    break;
                }

                $quantity = $batchSize * (float) $formulaItem['fraction'];
                if (! is_finite($quantity) || $quantity <= 0) {
                    $mappedItems = [];
                    break;
                }
                $mappedItems[] = [
                    'formula_item_id' => (int) $formulaItem['id'],
                    'material_id' => (int) $material['id'],
                    'quantity' => $quantity,
                    'unit' => (string) $material['unit'],
                    'code' => $materialCode,
                ];
            }
            if (count($mappedItems) !== count($formula['items']) || $mappedItems === []) {
                continue;
            }

            $existingBom = Database::selectOne(
                'SELECT id FROM boms WHERE product_id = :product_id AND source_formula_id = :formula_id LIMIT 1',
                ['product_id' => $product['id'], 'formula_id' => $formula['id']]
            );
            Database::beginTransaction();
            try {
                if ($existingBom) {
                    if (! $activeBom) {
                        Database::update('boms', ['is_active' => 1], 'id = :id', ['id' => $existingBom['id']]);
                    }
                } else {
                    $bomId = Database::insert('boms', [
                        'product_id' => (int) $product['id'],
                        'version' => (string) $formula['formula_code'],
                        'batch_size' => $batchSize,
                        'unit' => (string) $product['unit'],
                        'is_active' => $activeBom ? 0 : 1,
                        'source_formula_id' => (int) $formula['id'],
                        'notes' => 'BOM otomatis dari katalog formula Vaslina berdasarkan Nomat; komposisi sumber tidak dinormalisasi.',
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
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollBack();
                throw $e;
            }
        }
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

        $assignments = Database::select(<<<'SQL'
            SELECT fp.formula_id, fp.nomat, fp.product_name, fc.formula_code
            FROM formula_products fp
            JOIN formula_catalog fc ON fc.id = fp.formula_id
            WHERE TRIM(COALESCE(fp.nomat, '')) = :product_code
               OR (
                    TRIM(COALESCE(fp.nomat, '')) = ''
                    AND LOWER(TRIM(fp.product_name)) = LOWER(TRIM(:product_name))
               )
            ORDER BY fc.formula_code ASC, fp.product_name ASC
        SQL, [
            'product_code' => trim((string) $product['code']),
            'product_name' => trim((string) $product['name']),
        ]);

        $formulasById = [];
        foreach ($assignments as $assignment) {
            $formulaId = (int) $assignment['formula_id'];
            $formulasById[$formulaId]['formula_code'] = (string) $assignment['formula_code'];
            $formulasById[$formulaId]['names'][(string) $assignment['product_name']] = (string) $assignment['product_name'];
        }

        if ($formulasById === []) {
            return [
                'title' => 'BOM belum dipetakan',
                'message' => 'Belum ada relasi Nomat produk ini ke formula katalog. Impor forecast hanya membawa data produk dan jumlah; sistem tidak menebak formula.',
                'details' => [],
            ];
        }

        if (count($formulasById) !== 1) {
            $formulaCodes = array_values(array_unique(array_column(array_values($formulasById), 'formula_code')));

            return [
                'title' => 'Formula perlu dipilih',
                'message' => 'Produk ini memiliki lebih dari satu formula katalog. BOM otomatis ditahan sampai formula yang benar ditentukan.',
                'details' => $formulaCodes,
            ];
        }

        $formulaId = (int) array_key_first($formulasById);
        $formulaAssignment = $formulasById[$formulaId];
        $nameMatches = false;
        foreach ($formulaAssignment['names'] as $assignedName) {
            if (self::productNameMatchesWorkbookAssignment((string) $product['name'], $assignedName)) {
                $nameMatches = true;
                break;
            }
        }
        if (! $nameMatches) {
            return [
                'title' => 'Nama produk perlu diverifikasi',
                'message' => 'Nomor produk memiliki relasi formula, tetapi nama produk tidak cocok dengan nama pada katalog. Sistem menahan BOM otomatis agar formula yang salah tidak terpasang.',
                'details' => [$formulaAssignment['formula_code']],
            ];
        }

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
            $material = Database::selectOne(
                'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(code)) = LOWER(TRIM(:code)) LIMIT 1',
                ['code' => $materialCode]
            );
            if (! $material) {
                $nameMatches = Database::select(
                    'SELECT id, code, name, unit FROM materials WHERE is_active = 1 AND LOWER(TRIM(name)) = LOWER(TRIM(:name))',
                    ['name' => $materialCode]
                );
                $material = count($nameMatches) === 1 ? $nameMatches[0] : null;
            }
            if (! $material) {
                $missingMaterials[] = $materialCode.' (belum cocok dengan master Raw Material)';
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

    private static function productNameMatchesWorkbookAssignment(string $masterName, string $workbookName): bool
    {
        $normalize = static fn (string $value): string => strtolower((string) preg_replace('/[^a-z0-9]+/i', '', trim($value)));
        $master = $normalize($masterName);
        $workbook = $normalize($workbookName);
        if ($master === '' || $workbook === '') {
            return false;
        }

        return $master === $workbook || str_contains($workbook, $master) || str_contains($master, $workbook);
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
