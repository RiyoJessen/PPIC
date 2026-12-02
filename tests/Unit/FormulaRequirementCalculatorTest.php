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
}
