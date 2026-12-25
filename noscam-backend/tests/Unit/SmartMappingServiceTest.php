<?php

namespace Tests\Unit;

use App\Services\Social\SmartMappingService;
use App\Services\Social\SocialServiceClassifier;
use PHPUnit\Framework\TestCase;

class SmartMappingServiceTest extends TestCase
{
    private function engine(): SmartMappingService
    {
        return new SmartMappingService(
            new SocialServiceClassifier()
        );
    }

    private function source(): array
    {
        return [
            'id' => 1,
            'social_provider_id' => 10,
            'social_service_id' => 100,
            'provider_service_id' => '123',
            'provider_service_name' =>
                'Instagram Followers Server 1',
            'is_active' => true,
            'provider_availability' => 'unavailable',
            'cost_price_per_1000' => 20000,
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'catalog_fresh' => true,
            'price_fresh' => true,
            'provider_data' => [
                'type' => 'Default',
                'refill' => true,
                'description' => 'Stable quality',
            ],
        ];
    }

    private function candidate(array $changes = []): array
    {
        return array_replace($this->source(), [
            'id' => 2,
            'social_service_id' => null,
            'provider_service_id' => '456',
            'provider_service_name' =>
                'Instagram Followers Server 2',
            'provider_availability' => 'available',
        ], $changes);
    }

    private function service(): array
    {
        return [
            'platform' => 'instagram',
            'category' => 'follow',
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 35000,
        ];
    }

    private function rank(array $candidates): array
    {
        return $this->engine()->rank(
            $this->source(),
            $candidates,
            $this->service(),
            'bufflikenhanh_v2'
        );
    }

    public function test_same_provider_candidate_is_returned(): void
    {
        $result = $this->rank([$this->candidate()]);

        self::assertCount(1, $result);
        self::assertSame(10, $result[0]['social_provider_id']);
        self::assertTrue($result[0]['requires_review']);
        self::assertFalse($result[0]['auto_replace_allowed']);
    }

    public function test_other_provider_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate(['social_provider_id' => 11])
        ]));
    }

    public function test_unavailable_server_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate([
                'provider_availability' => 'unavailable'
            ])
        ]));
    }

    public function test_inactive_server_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate(['is_active' => false])
        ]));
    }

    public function test_other_platform_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate([
                'provider_service_name' =>
                    'TikTok Followers Server 2'
            ])
        ]));
    }

    public function test_other_category_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate([
                'provider_service_name' =>
                    'Instagram Likes Server 2'
            ])
        ]));
    }

    public function test_mapping_conflict_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate(['social_service_id' => 999])
        ]));
    }

    public function test_different_input_type_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate([
                'provider_data' => ['type' => 'Custom']
            ])
        ]));
    }

    public function test_auto_service_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate([
                'provider_service_name' =>
                    'Instagram Auto Followers'
            ])
        ]));
    }

    public function test_nonoverlapping_quantity_is_rejected(): void
    {
        self::assertSame([], $this->rank([
            $this->candidate([
                'min_quantity' => 20000,
                'max_quantity' => 50000
            ])
        ]));
    }

    public function test_loss_and_stale_price_are_flagged(): void
    {
        $result = $this->rank([
            $this->candidate([
                'cost_price_per_1000' => 40000,
                'price_fresh' => false,
            ])
        ]);

        self::assertCount(1, $result);

        self::assertEquals(
            -5000,
            $result[0]['gross_profit_per_1000']
        );

        self::assertNotEmpty($result[0]['warnings']);

        self::assertFalse(
            $result[0]['auto_replace_allowed']
        );
    }

    public function test_legacy_requires_same_service_group(): void
    {
        $source = array_replace($this->source(), [
            'provider_service_id' => 'INSTAGRAM_FOLLOW:1',
            'cost_price_per_1000' => 20,
        ]);

        $result = $this->engine()->rank(
            $source,
            [
                $this->candidate([
                    'provider_service_id' => 'INSTAGRAM_COMMENT:2',
                    'cost_price_per_1000' => 20,
                ]),
                $this->candidate([
                    'id' => 3,
                    'provider_service_id' => 'INSTAGRAM_FOLLOW:2',
                    'cost_price_per_1000' => 21,
                ]),
            ],
            $this->service(),
            'vietnamfb',
            1000
        );

        self::assertCount(1, $result);
        self::assertEquals(21000, $result[0]['cost_per_1000']);
        self::assertFalse($result[0]['range_verified']);
    }

    public function test_auto_post_count_must_match(): void
    {
        $source = array_replace($this->source(), [
            'provider_service_name' =>
                'Telegram Auto Post Views Last 500 Post',
        ]);

        $service = array_replace($this->service(), [
            'platform' => 'telegram',
            'category' => 'view',
        ]);

        $results = $this->engine()->rank(
            $source,
            [
                $this->candidate([
                    'provider_service_name' =>
                        'Telegram Auto Post Views Last 1000 Post',
                ]),
                $this->candidate([
                    'id' => 3,
                    'provider_service_id' => '789',
                    'provider_service_name' =>
                        'Telegram Auto Post Views Last 500 Posts',
                ]),
            ],
            $service,
            'subs24h'
        );

        self::assertCount(1, $results);
        self::assertSame(3, $results[0]['id']);
    }

    public function test_similarity_never_claims_perfect_match(): void
    {
        $result = $this->rank([$this->candidate()]);

        self::assertCount(1, $result);

        self::assertLessThanOrEqual(
            95,
            $result[0]['score']
        );

        self::assertTrue(
            $result[0]['requires_review']
        );
    }

    public function test_profitable_candidates_appear_first(): void
    {
        $results = $this->rank([
            $this->candidate([
                'cost_price_per_1000' => 40000,
            ]),
            $this->candidate([
                'id' => 3,
                'provider_service_id' => '789',
                'cost_price_per_1000' => 10000,
            ]),
        ]);

        self::assertCount(2, $results);
        self::assertSame(3, $results[0]['id']);
        self::assertTrue($results[0]['financially_eligible']);
        self::assertFalse($results[1]['financially_eligible']);
    }

}
