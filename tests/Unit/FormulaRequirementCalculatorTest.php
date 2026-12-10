<?php

namespace Tests\Unit;

use App\Services\FormulaRequirementCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FormulaRequirementCalculatorTest extends TestCase
{
    public function test_scales_material_requirements_by_batch_size(): void
    {
        $result = FormulaRequirementCalculator::calculate(50, 100, [
            ['quantity_per_batch' => 20, 'available_stock' => 5],
            ['quantity_per_batch' => 80, 'available_stock' => 100],
        ]);

        self::assertEqualsWithDelta(10, $result['items'][0]['required_quantity'], 0.000001);
        self::assertEqualsWithDelta(5, $result['items'][0]['shortage_quantity'], 0.000001);
        self::assertEqualsWithDelta(0, $result['items'][1]['shortage_quantity'], 0.000001);
    }

    public function test_rejects_invalid_production_targets(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FormulaRequirementCalculator::calculate(0, 100, []);
    }

    public function test_estimates_whole_batches_from_the_limiting_raw_material(): void
    {
        $estimate = FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'Kg', [
            [
                'quantity_per_batch' => 125,
                'unit' => 'Kg',
                'material_unit' => 'Kg',
                'available_stock' => 260,
            ],
            [
                'quantity_per_batch' => 250,
                'unit' => 'Kg',
                'material_unit' => 'Kg',
                'available_stock' => 1000,
            ],
        ]);

        self::assertSame(10000.0, $estimate);
    }

    public function test_estimate_uses_updated_stock_and_returns_zero_if_no_full_batch_is_available(): void
    {
        $items = [
            [
                'quantity_per_batch' => 125,
                'unit' => 'Kg',
                'material_unit' => 'Kg',
                'available_stock' => 260,
            ],
            [
                'quantity_per_batch' => 250,
                'unit' => 'Kg',
                'material_unit' => 'Kg',
                'available_stock' => 1000,
            ],
        ];

        self::assertSame(10000.0, FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'Kg', $items));

        $items[0]['available_stock'] = 400;
        self::assertSame(15000.0, FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'Kg', $items));

        $items[1]['available_stock'] = 249;
        self::assertSame(0.0, FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'Kg', $items));
    }

    public function test_converts_supported_mass_units_and_rejects_incomplete_or_unknown_units(): void
    {
        $items = [[
            'quantity_per_batch' => 250000,
            'unit' => 'g',
            'material_unit' => 'Kg',
            'available_stock' => 600,
        ]];

        self::assertSame(10.0, FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'g', $items));

        $items[0]['available_stock'] = null;
        self::assertNull(FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'g', $items));

        $items[0]['available_stock'] = 600;
        $items[0]['unit'] = 'L';
        self::assertNull(FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'g', $items));

        self::assertNull(FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'L', $items));
        self::assertNull(FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'Kg', []));

        $items[0]['unit'] = 'Kg';
        $items[0]['quantity_per_batch'] = 0;
        self::assertNull(FormulaRequirementCalculator::estimateMaximumOutputKg(5000, 'Kg', $items));
    }
}
