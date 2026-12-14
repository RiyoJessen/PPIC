<?php

namespace Tests\Unit;

use App\Services\AccessControl;
use PHPUnit\Framework\TestCase;

class AccessControlTest extends TestCase
{
    private array $originalSession;

    protected function setUp(): void
    {
        $this->originalSession = $_SESSION ?? [];
        $_SESSION = ['user_division' => AccessControl::ROLE_SALES_MARKETING];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->originalSession;
    }

    public function test_sales_marketing_can_access_dashboard_and_sales_forecast_routes(): void
    {
        self::assertTrue(AccessControl::checkAccess('/'));
        self::assertTrue(AccessControl::checkAccess('/dashboard'));
        self::assertTrue(AccessControl::checkAccess('/forecast-sales'));
        self::assertTrue(AccessControl::checkAccess('/forecast-sales/generate'));
    }

    public function test_sales_marketing_cannot_access_other_or_unmapped_routes(): void
    {
        self::assertFalse(AccessControl::checkAccess('/ai/forecast'));
        self::assertFalse(AccessControl::checkAccess('/master/materials'));
        self::assertFalse(AccessControl::checkAccess('/master/formulas'));
        self::assertFalse(AccessControl::checkAccess('/master/formulas/catalog-variant'));
        self::assertFalse(AccessControl::checkAccess('/master/boms'));
        self::assertFalse(AccessControl::checkAccess('/settings'));
        self::assertFalse(AccessControl::checkAccess('/reports'));
        self::assertFalse(AccessControl::checkAccess('/inventory'));
        self::assertFalse(AccessControl::checkAccess('/notifications/send-stock-alert'));
        self::assertFalse(AccessControl::checkAccess('/forecast-sales-extra'));
    }

    public function test_sales_marketing_uses_forecast_as_its_default_route(): void
    {
        self::assertSame('/forecast-sales', AccessControl::getDefaultRouteForCurrentRole());
    }

    public function test_rd_uses_the_formula_family_catalog_as_its_default_route(): void
    {
        $_SESSION['user_division'] = AccessControl::ROLE_RD;

        self::assertSame('/master/formulas', AccessControl::getDefaultRouteForCurrentRole());
        self::assertTrue(AccessControl::checkAccess('/master/boms'));
        self::assertTrue(AccessControl::checkAccess('/master/formulas/catalog-variant'));
    }

    public function test_only_ppic_can_access_production_realization_endpoint(): void
    {
        $_SESSION['user_division'] = AccessControl::ROLE_RD;
        self::assertFalse(AccessControl::checkAccess('/master/products/production-history/1/2/realize'));

        $_SESSION['user_division'] = AccessControl::ROLE_PPIC;
        self::assertTrue(AccessControl::checkAccess('/master/products/production-history/1/2/realize'));
    }
}
