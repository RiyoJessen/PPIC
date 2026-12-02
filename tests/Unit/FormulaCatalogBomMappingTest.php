<?php

namespace Tests\Unit;

use App\Services\FormulaCatalogService;
use PHPUnit\Framework\TestCase;

class FormulaCatalogBomMappingTest extends TestCase
{
    public function test_only_complete_formula_compositions_are_eligible_for_automatic_bom_creation(): void
    {
        self::assertTrue(FormulaCatalogService::isFormulaCompositionComplete([
            'total_fraction' => 1.00001,
            'items' => [['material_code' => 'RM-1', 'fraction' => 1.00001]],
        ]));

        self::assertFalse(FormulaCatalogService::isFormulaCompositionComplete([
            'total_fraction' => 0.05,
            'items' => [['material_code' => 'SASOL WAX', 'fraction' => 0.05]],
        ]));

        self::assertFalse(FormulaCatalogService::isFormulaCompositionComplete([
            'total_fraction' => 1,
            'items' => [],
        ]));
    }
}
