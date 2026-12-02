<?php

namespace Tests\Unit;

use App\Services\MaterialPlanningService;
use PHPUnit\Framework\TestCase;

class MaterialPlanningServiceTest extends TestCase
{
    public function testReplenishmentCoversPeriodDemandAndRestoresMinimumStock(): void
    {
        self::assertSame(
            80.0,
            MaterialPlanningService::calculateReplenishmentQuantity(30, 100, 50)
        );
    }

    public function testReplenishmentIsZeroWhenAvailableStockCoversDemandAndMinimum(): void
    {
        self::assertSame(
            0.0,
            MaterialPlanningService::calculateReplenishmentQuantity(30, 100, 150)
        );
    }

    public function testReplenishmentRestoresMinimumStockWithoutPeriodDemand(): void
    {
        self::assertSame(
            50.0,
            MaterialPlanningService::calculateReplenishmentQuantity(0, 100, 50)
        );
    }
}
