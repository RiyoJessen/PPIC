<?php

namespace Tests\Unit;

use App\Services\MaterialPlanningService;
use PHPUnit\Framework\TestCase;

class MaterialPlanningServiceTest extends TestCase
{
    public function test_replenishment_covers_period_demand_and_restores_minimum_stock(): void
    {
        self::assertSame(
            80.0,
            MaterialPlanningService::calculateReplenishmentQuantity(30, 100, 50)
        );
    }

    public function test_replenishment_is_zero_when_available_stock_covers_demand_and_minimum(): void
    {
        self::assertSame(
            0.0,
            MaterialPlanningService::calculateReplenishmentQuantity(30, 100, 150)
        );
    }

    public function test_replenishment_restores_minimum_stock_without_period_demand(): void
    {
        self::assertSame(
            50.0,
            MaterialPlanningService::calculateReplenishmentQuantity(0, 100, 50)
        );
    }
}
