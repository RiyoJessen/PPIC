<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class FormulaFamilyCatalogService
{
    private static ?array $families = null;

    public static function getFamilies(): array
    {
        return array_values(self::loadFamilies());
    }

    public static function getFamily(string $familyId): ?array
    {
        return self::loadFamilies()[strtolower(trim($familyId))] ?? null;
    }

    public static function getVariant(string $variantId): ?array
    {
        foreach (self::loadFamilies() as $family) {
            foreach ($family['groups'] as $group) {
                foreach ($group['variants'] as $variant) {
                    if ($variant['id'] === $variantId) {
                        $variant['family_id'] = $family['id'];
                        $variant['family_name'] = $family['name'];
                        $variant['product_group'] = $group['name'];

                        return $variant;
                    }
                }
            }
        }

        return null;
    }

    public static function productMatchesFamily(string $familyId, string $productCode, string $productName): bool
    {
        $family = self::getFamily($familyId);
        if (! $family) {
            return false;
        }

        $productCode = strtolower(trim($productCode));
        $productName = strtolower(trim($productName));
        foreach ($family['groups'] as $group) {
            foreach ($group['variants'] as $variant) {
                foreach ($variant['assignments'] as $assignment) {
                    $nomat = strtolower(trim((string) $assignment['nomat']));
                    $assignedProduct = strtolower(trim((string) $assignment['product']));
                    if (($nomat !== '' && $nomat === $productCode)
                        || ($assignedProduct !== '' && $assignedProduct === $productName)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public static function getBomGroups(string $familyId): ?array
    {
        $family = self::getFamily($familyId);
        if (! $family) {
            return null;
        }

        $statusLabels = [
            'catalog' => 'Workbook belum dipetakan',
            'existing' => 'Existing (catatan workbook)',
            'alternative' => 'Alternatif workbook',
            'needs_review' => 'Perlu verifikasi',
        ];
        $groups = [];

        foreach ($family['groups'] as $familyGroup) {
            $variants = [];
            foreach ($familyGroup['variants'] as $catalogVariant) {
                $items = array_map(static function (array $item): array {
                    return [
                        'material_name' => $item['name'],
                        'material_code' => $item['name'],
                        'quantity_per_batch' => $item['quantity'],
                        'unit' => '',
                        'fraction' => (float) $item['fraction'],
                        'notes' => '',
                    ];
                }, $catalogVariant['items']);
                $sourceStatusLabel = $statusLabels[$catalogVariant['status']] ?? 'Workbook belum dipetakan';
                $searchText = $catalogVariant['label'].' '.$catalogVariant['source_sheet'].' '.$sourceStatusLabel.' '.implode(' ', $catalogVariant['notes']);
                foreach ($items as $item) {
                    $searchText .= ' '.$item['material_name'];
                }

                $variants[] = [
                    'key' => 'catalog:'.$catalogVariant['id'],
                    'formula_id' => 0,
                    'bom_id' => 0,
                    'catalog_variant_id' => $catalogVariant['id'],
                    'catalog_product_name' => $familyGroup['name'],
                    'catalog_products' => [],
                    'version' => $catalogVariant['label'],
                    'status' => 'catalog',
                    'source_status_label' => $sourceStatusLabel,
                    'source_sheet' => $catalogVariant['source_sheet'],
                    'source_row' => $catalogVariant['source_row'],
                    'batch_size' => null,
                    'unit' => '',
                    'total_fraction' => (float) $catalogVariant['total_fraction'],
                    'items' => $items,
                    'search_text' => $searchText,
                ];
            }

            $groups[] = [
                'key' => 'family:'.$family['id'].':'.$familyGroup['name'],
                'product_id' => 0,
                'product_name' => $familyGroup['name'],
                'product_code' => '',
                'variants' => $variants,
                'search_text' => strtolower($familyGroup['name'].' '.implode(' ', array_column($variants, 'search_text'))),
                'search_name' => strtolower($familyGroup['name']),
                'variant_count' => count($variants),
                'active_variant' => null,
            ];
        }

        return $groups;
    }

    private static function loadFamilies(): array
    {
        if (self::$families !== null) {
            return self::$families;
        }

        $dataDirectory = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'data';
        $paths = glob($dataDirectory.DIRECTORY_SEPARATOR.'*_formulas.json') ?: [];
        $families = [];

        foreach ($paths as $path) {
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new RuntimeException('File katalog formula tidak dapat dibaca: '.basename($path));
            }

            $payload = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            $familyName = trim((string) ($payload['family'] ?? self::familyNameFromPath($path)));
            $familyId = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $familyName), '-'));
            if ($familyId === '') {
                throw new RuntimeException('Nama kategori formula tidak valid pada '.basename($path));
            }

            $assignmentsByFormula = [];
            foreach ($payload['assignments'] ?? [] as $assignment) {
                $formulaCode = trim((string) ($assignment['formula_code'] ?? ''));
                if ($formulaCode !== '') {
                    $assignmentsByFormula[$formulaCode][] = [
                        'product' => (string) ($assignment['product'] ?? ''),
                        'nomat' => (string) ($assignment['nomat'] ?? ''),
                        'customer' => (string) ($assignment['customer'] ?? ''),
                    ];
                }
            }

            $variants = isset($payload['variants'])
                ? self::normalizeWorkbookVariants($payload['variants'], $familyId, $payload)
                : self::normalizeFormulaCatalog($payload['formulas'] ?? [], $familyId, $payload, $assignmentsByFormula);

            $groups = [];
            foreach ($variants as $variant) {
                $groupName = trim((string) ($variant['product_group'] ?? ''));
                if ($groupName === '') {
                    $groupName = 'Belum dikelompokkan';
                }
                $groups[$groupName]['name'] = $groupName;
                $groups[$groupName]['variants'][] = $variant;
            }

            uksort($groups, 'strnatcasecmp');
            foreach ($groups as &$group) {
                usort($group['variants'], static function (array $left, array $right): int {
                    return strnatcasecmp($left['label'], $right['label'])
                        ?: strnatcasecmp($left['source_sheet'], $right['source_sheet'])
                        ?: (($left['source_row'] ?? 0) <=> ($right['source_row'] ?? 0));
                });
                $group['variant_count'] = count($group['variants']);
            }
            unset($group);

            $families[$familyId] = [
                'id' => $familyId,
                'name' => $familyName,
                'source_file' => (string) ($payload['source_file'] ?? $payload['source'] ?? basename($path)),
                'groups' => array_values($groups),
                'group_count' => count($groups),
                'variant_count' => count($variants),
            ];
        }

        uasort($families, static fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
        self::$families = $families;

        return self::$families;
    }

    private static function normalizeFormulaCatalog(array $formulas, string $familyId, array $payload, array $assignmentsByFormula): array
    {
        $variants = [];
        foreach ($formulas as $formula) {
            $code = trim((string) ($formula['code'] ?? ''));
            if ($code === '') {
                continue;
            }

            $items = [];
            foreach ($formula['items'] ?? [] as $item) {
                $items[] = [
                    'name' => (string) ($item['material'] ?? ''),
                    'quantity' => null,
                    'fraction' => (float) ($item['fraction'] ?? 0),
                ];
            }
            $totalFraction = array_sum(array_column($items, 'fraction'));

            $variants[] = [
                'id' => $familyId.':'.$code,
                'label' => $code,
                'formula_code' => $code,
                'product_group' => (string) ($formula['product'] ?? 'Belum dikelompokkan'),
                'items' => $items,
                'total_fraction' => $totalFraction,
                'source_total' => $totalFraction,
                'source_file' => (string) ($payload['source'] ?? ''),
                'source_sheet' => 'Database formula',
                'source_row' => null,
                'properties' => [],
                'notes' => [],
                'assignments' => $assignmentsByFormula[$code] ?? [],
                'status' => abs($totalFraction - 1) > 0.005 ? 'needs_review' : 'catalog',
            ];
        }

        return $variants;
    }

    private static function normalizeWorkbookVariants(array $sourceVariants, string $familyId, array $payload): array
    {
        $variants = [];
        foreach ($sourceVariants as $sourceVariant) {
            $items = [];
            foreach ($sourceVariant['items'] ?? [] as $item) {
                $items[] = [
                    'name' => (string) ($item['name'] ?? ''),
                    'quantity' => isset($item['quantity']) ? (float) $item['quantity'] : null,
                    'fraction' => (float) ($item['fraction'] ?? 0),
                ];
            }

            $variants[] = [
                'id' => (string) ($sourceVariant['id'] ?? $familyId.':'.count($variants)),
                'label' => (string) ($sourceVariant['label'] ?? 'Varian tanpa nama'),
                'formula_code' => null,
                'product_group' => (string) ($sourceVariant['product_group'] ?? ''),
                'items' => $items,
                'total_fraction' => (float) ($sourceVariant['total_fraction'] ?? array_sum(array_column($items, 'fraction'))),
                'source_total' => (float) ($sourceVariant['source_total'] ?? 0),
                'source_file' => (string) ($payload['source_file'] ?? ''),
                'source_sheet' => (string) ($sourceVariant['source_sheet'] ?? ''),
                'source_row' => isset($sourceVariant['source_row']) ? (int) $sourceVariant['source_row'] : null,
                'properties' => $sourceVariant['properties'] ?? [],
                'notes' => $sourceVariant['notes'] ?? [],
                'assignments' => [],
                'status' => (string) ($sourceVariant['status'] ?? 'catalog'),
            ];
        }

        return $variants;
    }

    private static function familyNameFromPath(string $path): string
    {
        $name = basename($path, '_formulas.json');

        return ucwords(str_replace(['-', '_'], ' ', $name));
    }
}
