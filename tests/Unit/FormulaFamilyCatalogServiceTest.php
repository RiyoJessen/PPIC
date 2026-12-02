<?php

namespace Tests\Unit;

use App\Services\FormulaFamilyCatalogService;
use PHPUnit\Framework\TestCase;

class FormulaFamilyCatalogServiceTest extends TestCase
{
    public function test_formula_families_are_loaded_as_separate_catalogs(): void
    {
        $families = FormulaFamilyCatalogService::getFamilies();
        $familiesById = [];
        foreach ($families as $family) {
            $familiesById[$family['id']] = $family;
        }

        self::assertArrayHasKey('vaslina', $familiesById);
        self::assertArrayHasKey('whimol', $familiesById);
        self::assertSame(68, $familiesById['vaslina']['variant_count']);
        self::assertSame(312, $familiesById['whimol']['variant_count']);
        self::assertNotSame($familiesById['vaslina']['source_file'], $familiesById['whimol']['source_file']);
    }

    public function test_whimol_variants_keep_unique_workbook_provenance_and_review_status(): void
    {
        $family = FormulaFamilyCatalogService::getFamily('whimol');
        self::assertNotNull($family);

        $variants = [];
        foreach ($family['groups'] as $group) {
            foreach ($group['variants'] as $variant) {
                $variants[] = $variant;
            }
        }

        $ids = array_column($variants, 'id');
        self::assertCount(count(array_unique($ids)), $ids);
        self::assertNotEmpty(array_filter($variants, static fn (array $variant): bool => $variant['source_sheet'] !== '' && $variant['source_row'] !== null));

        $reviewVariant = FormulaFamilyCatalogService::getVariant('whimol-whimol-15-series-r20-c3');
        self::assertNotNull($reviewVariant);
        self::assertSame('needs_review', $reviewVariant['status']);
        self::assertEqualsWithDelta(1.38, $reviewVariant['total_fraction'], 0.000001);
    }

    public function test_whimol_bom_list_groups_catalog_variants_without_marking_them_active(): void
    {
        $groups = FormulaFamilyCatalogService::getBomGroups('whimol');
        self::assertNotNull($groups);
        self::assertCount(16, $groups);

        $variants = [];
        foreach ($groups as $group) {
            self::assertNull($group['active_variant']);
            foreach ($group['variants'] as $variant) {
                $variants[] = $variant;
                self::assertSame('catalog', $variant['status']);
                self::assertSame(0, $variant['bom_id']);
                self::assertNotEmpty($variant['catalog_variant_id']);
                self::assertNotEmpty($variant['items']);
            }
        }

        self::assertCount(312, $variants);
    }

    public function test_vaslina_assignments_remain_attached_to_the_formula_variant(): void
    {
        $variant = FormulaFamilyCatalogService::getVariant('vaslina:3150 (4)');

        self::assertNotNull($variant);
        self::assertNotEmpty($variant['assignments']);
        self::assertSame('1100013398', $variant['assignments'][0]['nomat']);
    }

    public function test_product_family_matching_uses_explicit_catalog_assignments(): void
    {
        self::assertTrue(FormulaFamilyCatalogService::productMatchesFamily('vaslina', '1100013398', ''));
        self::assertFalse(FormulaFamilyCatalogService::productMatchesFamily('vaslina', 'unmapped-code', 'unmapped product'));
        self::assertFalse(FormulaFamilyCatalogService::productMatchesFamily('missing-family', '1100013398', ''));
    }
}
