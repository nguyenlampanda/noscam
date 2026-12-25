<?php

namespace Tests\Unit;

use App\Services\Social\SmartMappingPricing;
use App\Services\Social\SmartMappingService;
use App\Services\Social\SocialServiceClassifier;
use PHPUnit\Framework\TestCase;

class SmartMappingProfitPreviewTest extends TestCase
{
    public function test_preserves_absolute_profit(): void
    {
        self::assertSame(
            70000.0,
            SmartMappingPricing::recommend(60000, 20000, 30000)
        );

        self::assertSame(
            120000.0,
            SmartMappingPricing::recommend(100000, 10000, 30000)
        );

        self::assertSame(
            110000.0,
            SmartMappingPricing::recommend(100000, 10000, 20000)
        );

        self::assertNull(
            SmartMappingPricing::recommend(10000, 20000, 30000)
        );
    }

    public function test_member_group_proposes_existing_channels(): void
    {
        $engine = new SmartMappingService(
            new SocialServiceClassifier()
        );

        $row = static function (
            int $id,
            int $channel,
            float $cost,
            ?int $service,
            string $availability = 'available',
            int $provider = 1
        ): array {
            return [
                'id' => $id,
                'social_provider_id' => $provider,
                'social_service_id' => $service,
                'provider_service_id' => 'GROUP_MEMBER:'.$channel,
                'provider_service_name' => 'GROUP MEMBER - Kênh '.$channel,
                'cost_price_per_1000' => $cost,
                'min_quantity' => 1,
                'max_quantity' => 1000000,
                'is_active' => true,
                'provider_availability' => $availability,
                'provider_data' => [
                    'group' => 'GROUP_MEMBER',
                    'channel' => $channel,
                ],
                'catalog_fresh' => true,
                'price_fresh' => true,
            ];
        };

        $results = $engine->rank(
            $row(326, 13, 10, 27, 'unavailable'),
            [
                $row(324, 3, 30, 25),
                $row(325, 9, 20, 26),
                $row(2525, 12, 3, null, 'unavailable'),
                $row(9999, 15, 2, null, 'available', 5),
            ],
            [
                'platform' => 'facebook',
                'category' => 'member',
                'min_quantity' => 100,
                'max_quantity' => 10000,
                'sell_price_per_1000' => 100000,
            ],
            'vietnamfb',
            1000,
            10,
            true
        );

        $rows = array_column($results, null, 'id');

        self::assertCount(2, $rows);

        self::assertArrayHasKey(324, $rows);
        self::assertArrayHasKey(325, $rows);

        self::assertTrue($rows[324]['is_shared_mapping']);
        self::assertTrue($rows[325]['is_shared_mapping']);

        self::assertSame(
            120000.0,
            $rows[324]['suggested_sell_per_1000']
        );

        self::assertSame(
            110000.0,
            $rows[325]['suggested_sell_per_1000']
        );

        self::assertArrayNotHasKey(2525, $rows);
        self::assertArrayNotHasKey(9999, $rows);

        self::assertFalse($rows[324]['auto_replace_allowed']);
        self::assertFalse($rows[325]['auto_replace_allowed']);
    }
}
