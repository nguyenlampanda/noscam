<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Social\SmartMappingPricing;
use PHPUnit\Framework\TestCase;
use DomainException;

class SmartMappingApprovedPricingTest extends TestCase
{
    public function test_absolute_profit_is_preserved(): void
    {
        self::assertEquals(
            70000,
            SmartMappingPricing::recommend(60000, 20000, 30000)
        );

        $pricing = SmartMappingPricing::approved(
            60000, 20000, 30000, 70000, 25
        );

        self::assertEquals(40000, $pricing['original_margin_per_1000']);
        self::assertEquals(40000, $pricing['approved_margin_per_1000']);
        self::assertSame(25, $pricing['backup_owner_service_id']);
    }

    public function test_admin_can_change_proposed_retail(): void
    {
        $pricing = SmartMappingPricing::approved(
            60000, 20000, 30000, 75000, 25
        );

        self::assertEquals(45000, $pricing['approved_margin_per_1000']);
        self::assertEquals(75000, $pricing['backup_sell_price_per_1000']);
    }

    public function test_original_price_remains_unchanged(): void
    {
        $service = ['sell_price_per_1000' => 60000];

        $pricing = SmartMappingPricing::approved(
            60000, 20000, 30000, 70000, 25
        );

        $backup = [
            'social_service_id' => 25,
            'cost_per_1000' => 30000,
        ];

        $effective = SmartMappingPricing::backupService(
            $service, $backup, $pricing
        );

        self::assertEquals(70000, $effective['sell_price_per_1000']);
        self::assertEquals(60000, $service['sell_price_per_1000']);

        $backup['cost_per_1000'] = 31000;

        self::assertNull(
            SmartMappingPricing::backupService($service, $backup, $pricing)
        );

        $backup['cost_per_1000'] = 29000;
        $backup['social_service_id'] = 26;

        self::assertNull(
            SmartMappingPricing::backupService($service, $backup, $pricing)
        );
    }

    public function test_no_sale_below_cost(): void
    {
        $this->expectException(DomainException::class);

        SmartMappingPricing::approved(
            60000, 20000, 30000, 25000, null
        );
    }

    public function test_legacy_rules_remain_compatible(): void
    {
        self::assertNull(
            SmartMappingPricing::fromRule([
                'backup_snapshot' => '{"id":2}',
            ])
        );

        $pricing = SmartMappingPricing::approved(
            60000, 20000, 30000, 70000, null
        );

        self::assertEquals(
            $pricing,
            SmartMappingPricing::fromRule([
                'backup_snapshot' => json_encode([
                    'pricing' => $pricing,
                ]),
            ])
        );
    }
}
