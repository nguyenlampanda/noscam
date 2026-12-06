<?php

namespace Tests\Feature\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use App\Services\Social\ProviderMappedPriceSyncService;
use App\Services\Social\SocialProviderManager;
use App\Services\Social\SocialProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProviderMappedPriceSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function makeSource(
        string $driver = 'bufflikenhanh_v2',
        string $status = 'active'
    ): array {
        $provider = SocialProvider::create([
            'name' => 'Test '.$driver,
            'slug' => 'test-'.$driver,
            'driver' => $driver,
            'api_url' => 'https://example.com/api/v2',
            'api_key' => 'fake-test-key',
            'status' => $status,
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
            'auto_sync' => true,
        ]);

        $service = SocialService::create([
            'code' => 'PRICE-TEST',
            'platform' => 'tiktok',
            'category' => 'followers',
            'name' => 'Test Followers',
            'sell_price_per_1000' => 140000,
            'min_quantity' => 10,
            'max_quantity' => 100000,
            'is_active' => true,
        ]);

        $source = SocialProviderService::create([
            'social_provider_id' => $provider->id,
            'social_service_id' => $service->id,
            'provider_service_id' => '66076',
            'provider_service_name' => 'Test Source',
            'cost_price_per_1000' => 34000,
            'min_quantity' => 10,
            'max_quantity' => 100000,
            'priority' => 17,
            'is_active' => false,
            'provider_availability' => 'available',
        ]);

        return [$provider, $service, $source];
    }

    private function fakeCatalog(
        SocialProvider $provider,
        array $catalog
    ): void {
        $api = $this->mock(
            SocialProviderInterface::class
        );

        $api->shouldReceive('services')
            ->once()
            ->andReturn($catalog);

        $this->mock(SocialProviderManager::class)
            ->shouldReceive('make')
            ->once()
            ->withArgs(
                fn ($p) => $p->id === $provider->id
            )
            ->andReturn($api);
    }

    public static function pricingCases(): array
    {
        return [
            'BLN price increase' => [
                'bufflikenhanh_v2', 55000, 55000
            ],
            'BLN price decrease' => [
                'bufflikenhanh_v2', 23000, 23000
            ],
            'VietnamFB V2 conversion' => [
                'vietnamfb_v2', 1.48148, 38518.48
            ],
            'VietnamFB legacy per unit' => [
                'vietnamfb', 38.5185, 38.5185
            ],
            'SUB24H raw rate' => [
                'subs24h', 1.2, 1.2
            ],
            'HackLike17 raw rate' => [
                'hacklike17', 0.8, 0.8
            ],
        ];
    }

    #[DataProvider('pricingCases')]
    public function test_price_sync(
        string $driver,
        float $rate,
        float $expected
    ): void {
        [$provider, $service, $source] =
            $this->makeSource($driver);

        $this->fakeCatalog($provider, [
            [
                'service' => '66076',
                'rate' => $rate,
                'min' => 50,
                'max' => 500000,
                'name' => 'New provider name',
            ],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $source->refresh();

        $this->assertSame(1, $result['updated']);

        $this->assertEqualsWithDelta(
            $expected,
            (float) $source->cost_price_per_1000,
            0.0001
        );

        $this->assertSame(
            $service->id,
            $source->social_service_id
        );

        $this->assertSame(
            17,
            (int) $source->priority
        );

        $this->assertFalse($source->is_active);

        $this->assertSame(
            'available',
            $source->provider_availability
        );

        $this->assertEquals(
            140000,
            (float) $service->fresh()
                ->sell_price_per_1000
        );

        $this->assertSame(
            'active',
            $provider->fresh()->status
        );
    }

    public static function invalidRates(): array
    {
        return [
            'zero' => [0],
            'negative' => [-100],
            'null' => [null],
            'text' => ['invalid'],
            'too large' => [1000000000000],
        ];
    }

    #[DataProvider('invalidRates')]
    public function test_invalid_price_is_ignored(
        mixed $rate
    ): void {
        [$provider, $service, $source] =
            $this->makeSource();

        $this->fakeCatalog($provider, [
            [
                'service' => '66076',
                'rate' => $rate,
            ],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $this->assertSame(1, $result['invalid']);

        $this->assertEquals(
            34000,
            (float) $source->fresh()
                ->cost_price_per_1000
        );
    }

    public function test_missing_service_preserves_price(): void
    {
        [$provider, $service, $source] =
            $this->makeSource();

        $source->price_checked_at = now();
        $source->save();


        $this->fakeCatalog($provider, [
            [
                'service' => '99999',
                'rate' => 55000,
            ],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $this->assertSame(1, $result['missing']);

        $this->assertEquals(
            34000,
            (float) $source->fresh()
                ->cost_price_per_1000
        );

        $this->assertSame(
            1,
            SocialProviderService::count()
        );

        $this->assertNull(
            $source->fresh()->price_checked_at
        );
    }

    public function test_duplicate_service_is_ignored(): void
    {
        [$provider, $service, $source] =
            $this->makeSource();

        $source->price_checked_at = now();
        $source->save();


        $this->fakeCatalog($provider, [
            ['service' => '66076', 'rate' => 55000],
            ['service' => '66076', 'rate' => 1000],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $this->assertSame(1, $result['invalid']);

        $this->assertEquals(
            34000,
            (float) $source->fresh()
                ->cost_price_per_1000
        );

        $this->assertNull(
            $source->fresh()->price_checked_at
        );
    }

    public function test_unmapped_service_is_not_updated(): void
    {
        [$provider, $service, $source] =
            $this->makeSource();

        $unmapped = SocialProviderService::create([
            'social_provider_id' => $provider->id,
            'provider_service_id' => '99999',
            'provider_service_name' => 'Unmapped',
            'cost_price_per_1000' => 10000,
            'min_quantity' => 10,
            'max_quantity' => 1000,
            'is_active' => false,
            'provider_availability' => 'available',
        ]);

        $this->fakeCatalog($provider, [
            ['service' => '66076', 'rate' => 55000],
            ['service' => '99999', 'rate' => 99000],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $this->assertSame(1, $result['updated']);

        $this->assertEquals(
            10000,
            (float) $unmapped->fresh()
                ->cost_price_per_1000
        );
    }

    public function test_inactive_provider_is_rejected(): void
    {
        [$provider] = $this->makeSource(
            status: 'inactive'
        );

        $this->mock(SocialProviderManager::class)
            ->shouldNotReceive('make');

        $this->expectException(
            \RuntimeException::class
        );

        app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);
    }

    public function test_empty_catalog_preserves_price(): void
    {
        [$provider, $service, $source] =
            $this->makeSource();

        $source->price_checked_at = now();
        $source->save();


        $this->fakeCatalog($provider, []);

        try {
            app(
                ProviderMappedPriceSyncService::class
            )->sync($provider);

            $this->fail('Expected sync failure.');
        } catch (\RuntimeException $e) {
            $this->assertSame(
                'Empty service catalog.',
                $e->getMessage()
            );
        }

        $this->assertEquals(
            34000,
            (float) $source->fresh()
                ->cost_price_per_1000
        );

        $this->assertNull(
            $source->fresh()->price_checked_at
        );
    }

    public static function catalogFormats(): array
    {
        $items = [
            ['service' => '66076', 'rate' => 55000],
        ];

        return [
            'direct list' => [$items],
            'data list' => [['data' => $items]],
            'services list' => [['services' => $items]],
            'nested services' => [
                ['data' => ['services' => $items]]
            ],
        ];
    }

    #[DataProvider('catalogFormats')]
    public function test_catalog_formats_and_freshness(
        array $catalog
    ): void {
        [$provider, $service, $source] =
            $this->makeSource();

        $this->assertNull($source->price_checked_at);

        $this->fakeCatalog($provider, $catalog);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $source->refresh();

        $this->assertSame(1, $result['updated']);

        $this->assertEquals(
            55000,
            (float) $source->cost_price_per_1000
        );

        $this->assertNotNull($source->price_checked_at);
    }

    public function test_invalid_rate_invalidates_price_timestamp(): void
    {
        [$provider, $service, $source] =
            $this->makeSource();

        $source->price_checked_at =
            now()->subHour()->format('Y-m-d H:i:s');

        $source->save();

        $before = (string) $source->fresh()->price_checked_at;

        $this->fakeCatalog($provider, [
            ['service' => '66076', 'rate' => 0],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $this->assertSame(1, $result['invalid']);

        $this->assertNull(
            $source->fresh()->price_checked_at
        );

        $this->assertEquals(
            34000,
            (float) $source->fresh()->cost_price_per_1000
        );

        $this->assertEquals(
            34000,
            (float) $source->fresh()->cost_price_per_1000
        );
    }

    public function test_sync_respects_shared_lock(): void
    {
        [$provider] = $this->makeSource();

        $lock = \Illuminate\Support\Facades\Cache::lock(
            'social-mapped-price-sync-'.$provider->id,
            600
        );

        $this->assertTrue($lock->get());

        $this->mock(SocialProviderManager::class)
            ->shouldNotReceive('make');

        try {
            $this->expectException(\RuntimeException::class);

            app(
                ProviderMappedPriceSyncService::class
            )->sync($provider);
        } finally {
            $lock->release();
        }
    }


    public function test_unavailable_service_invalidates_price(): void
    {
        [$provider, $service, $source] =
            $this->makeSource();

        $source->price_checked_at = now();
        $source->save();

        $this->fakeCatalog($provider, [
            [
                'service' => '66076',
                'rate' => 55000,
                'provider_active' => false,
            ],
        ]);

        $result = app(
            ProviderMappedPriceSyncService::class
        )->sync($provider);

        $this->assertSame(1, $result['invalid']);

        $this->assertNull(
            $source->fresh()->price_checked_at
        );

        $this->assertEquals(
            34000,
            (float) $source->fresh()->cost_price_per_1000
        );
    }

}
