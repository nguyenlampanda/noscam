<?php

namespace Tests\Feature\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use App\Services\Social\ProviderCatalogSyncService;
use App\Services\Social\SocialProviderManager;
use App\Services\Social\SocialProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProviderCatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function provider(
        string $driver = 'subs24h',
        array $overrides = []
    ): SocialProvider {
        return SocialProvider::create(array_merge([
            'name' => 'Catalog '.$driver,
            'slug' => 'catalog-'.$driver,
            'driver' => $driver,
            'api_url' => 'https://example.com/api/v2',
            'api_key' => 'fake-test-key',
            'status' => 'active',
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
            'auto_sync' => true,
        ], $overrides));
    }

    private function item(
        string $id = '6993',
        float $rate = 6.164079,
        array $overrides = []
    ): array {
        return array_merge([
            'service' => $id,
            'name' => 'New catalog service '.$id,
            'platform' => 'TikTok',
            'category' => 'Followers',
            'rate' => $rate,
            'min' => 10,
            'max' => 1000,
        ], $overrides);
    }

    private function fakeCatalog(
        SocialProvider $provider,
        array $catalog,
        int $times = 1
    ): void {
        $api = $this->mock(
            SocialProviderInterface::class
        );

        $api->shouldReceive('services')
            ->times($times)
            ->andReturn($catalog);

        $this->mock(SocialProviderManager::class)
            ->shouldReceive('make')
            ->times($times)
            ->withArgs(
                fn ($p) => $p->id === $provider->id
            )
            ->andReturn($api);
    }

    private function source(
        SocialProvider $provider,
        string $id,
        array $overrides = []
    ): SocialProviderService {
        return SocialProviderService::create(
            array_merge([
                'social_provider_id' => $provider->id,
                'provider_service_id' => $id,
                'provider_service_name' => 'Old service',
                'cost_price_per_1000' => 5,
                'min_quantity' => 10,
                'max_quantity' => 1000,
                'priority' => 17,
                'is_active' => false,
                'provider_availability' => 'available',
            ], $overrides)
        );
    }

    public static function drivers(): array
    {
        return [
            'VietnamFB' => [
                'vietnamfb', 38.5185, 38.5185
            ],
            'VietnamFB V2' => [
                'vietnamfb_v2', 1.48148, 38518.48
            ],
            'SUB24H' => [
                'subs24h', 6.164079, 6.1641
            ],
            'HackLike17' => [
                'hacklike17', 0.8, 0.8
            ],
            'BLN V2' => [
                'bufflikenhanh_v2', 55000, 55000
            ],
        ];
    }

    #[DataProvider('drivers')]
    public function test_new_catalog_import_and_price(
        string $driver,
        float $rate,
        float $expected
    ): void {
        $provider = $this->provider($driver);

        $this->fakeCatalog($provider, [
            $this->item('6993', $rate),
        ], 2);

        $sync = app(ProviderCatalogSyncService::class);

        $first = $sync->sync($provider, true);
        $second = $sync->sync($provider, true);

        $this->assertSame(1, $first['created']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, $provider->services()->count());

        $row = $provider->services()->firstOrFail();

        $this->assertNull($row->social_service_id);

        $this->assertEqualsWithDelta(
            $expected,
            (float) $row->cost_price_per_1000,
            0.0001
        );

        $this->assertSame(
            'available',
            $row->provider_availability
        );

        $this->assertNotNull($row->price_checked_at);
    }

    public function test_mapping_and_manual_settings_preserved(): void
    {
        $provider = $this->provider();

        $service = SocialService::create([
            'code' => 'CATALOG-TEST',
            'platform' => 'tiktok',
            'category' => 'followers',
            'name' => 'Customer service',
            'sell_price_per_1000' => 300000,
            'min_quantity' => 10,
            'max_quantity' => 1000,
            'is_active' => true,
        ]);

        $source = $this->source($provider, '6975', [
            'social_service_id' => $service->id,
        ]);

        $this->fakeCatalog($provider, [
            $this->item('6975', 5.903847),
            $this->item('6993'),
        ]);

        app(ProviderCatalogSyncService::class)
            ->sync($provider, true);

        $source->refresh();

        $this->assertSame(
            $service->id,
            $source->social_service_id
        );

        $this->assertSame(17, (int) $source->priority);
        $this->assertFalse($source->is_active);

        $this->assertEqualsWithDelta(
            300000,
            (float) $service->fresh()->sell_price_per_1000,
            0.001
        );

        $this->assertSame(2, $provider->services()->count());
    }

    public function test_empty_catalog_preserves_existing_data(): void
    {
        $provider = $this->provider();
        $source = $this->source($provider, '6975');

        $this->fakeCatalog($provider, []);

        try {
            app(ProviderCatalogSyncService::class)
                ->sync($provider, true);

            $this->fail('Empty catalog must be rejected.');

        } catch (RuntimeException $e) {
            $this->assertSame(
                'Empty service catalog.',
                $e->getMessage()
            );
        }

        $this->assertSame(
            'available',
            $source->fresh()->provider_availability
        );

        $this->assertSame(1, $provider->services()->count());
    }

    public function test_duplicate_and_invalid_services_are_rejected(): void
    {
        $provider = $this->provider();
        $source = $this->source($provider, '6975');

        $this->fakeCatalog($provider, [
            $this->item('6975', 10),
            $this->item('6975', 20),
            $this->item('6993'),
            $this->item('9999', 2, ['min' => 500, 'max' => 0]),
        ]);

        $result = app(ProviderCatalogSyncService::class)
            ->sync($provider, true);

        $this->assertSame(2, $result['invalid']);
        $this->assertTrue($result['missing_check_skipped']);

        $this->assertEqualsWithDelta(
            5,
            (float) $source->fresh()->cost_price_per_1000,
            0.0001
        );

        $this->assertFalse(
            $provider->services()
                ->where('provider_service_id', '9999')
                ->exists()
        );
    }

    public function test_partial_catalog_preserves_missing_services(): void
    {
        $provider = $this->provider();

        foreach (['1', '2', '3', '4', '5'] as $id) {
            $this->source($provider, $id);
        }

        $this->fakeCatalog($provider, [
            $this->item('1'),
            $this->item('6993'),
        ]);

        $result = app(ProviderCatalogSyncService::class)
            ->sync($provider, true);

        $this->assertTrue($result['missing_check_skipped']);

        $this->assertSame(
            6,
            $provider->services()
                ->where('provider_availability', 'available')
                ->count()
        );
    }

    public function test_missing_service_is_retained_but_unavailable(): void
    {
        $provider = $this->provider();

        foreach (['1', '2', '3', '4', '5'] as $id) {
            $this->source($provider, $id);
        }

        $this->fakeCatalog($provider, [
            $this->item('1'),
            $this->item('2'),
            $this->item('3'),
            $this->item('4'),
        ]);

        $result = app(ProviderCatalogSyncService::class)
            ->sync($provider, true);

        $this->assertFalse($result['missing_check_skipped']);
        $this->assertSame(1, $result['missing']);
        $this->assertSame(5, $provider->services()->count());

        $row = $provider->services()
            ->where('provider_service_id', '5')
            ->firstOrFail();

        $this->assertSame(
            'unavailable',
            $row->provider_availability
        );

        $this->assertNull($row->price_checked_at);
    }

    public function test_explicit_unavailable_service(): void
    {
        $provider = $this->provider();

        $this->fakeCatalog($provider, [
            $this->item('6993', 5, [
                'provider_active' => 'false',
            ]),
        ]);

        app(ProviderCatalogSyncService::class)
            ->sync($provider, true);

        $row = $provider->services()->firstOrFail();

        $this->assertSame(
            'unavailable',
            $row->provider_availability
        );

        $this->assertNull($row->price_checked_at);
    }

    public function test_shared_lock_prevents_concurrent_sync(): void
    {
        $provider = $this->provider();

        $lock = Cache::lock(
            'social-mapped-price-sync-'.$provider->id,
            600
        );

        $this->assertTrue($lock->get());

        try {
            $this->expectException(RuntimeException::class);

            app(ProviderCatalogSyncService::class)
                ->sync($provider, true);

        } finally {
            $lock->release();
        }
    }

    public function test_command_skips_ineligible_providers(): void
    {
        $this->provider('subs24h', [
            'auto_sync' => false,
        ]);

        $this->provider('hacklike17', [
            'status' => 'inactive',
        ]);

        $this->provider('nganhangsub');

        $this->mock(SocialProviderManager::class)
            ->shouldNotReceive('make');

        $this->artisan('social:sync-provider-catalogs')
            ->assertExitCode(1);
    }

    public function test_command_continues_after_provider_failure(): void
    {
        $bad = $this->provider('subs24h');
        $good = $this->provider('hacklike17');

        $badApi = \Mockery::mock(
            SocialProviderInterface::class
        );

        $badApi->shouldReceive('services')
            ->once()
            ->andThrow(new RuntimeException('API unavailable'));

        $goodApi = \Mockery::mock(
            SocialProviderInterface::class
        );

        $goodApi->shouldReceive('services')
            ->once()
            ->andReturn([$this->item('6993')]);

        $manager = $this->mock(SocialProviderManager::class);

        $manager->shouldReceive('make')
            ->once()
            ->withArgs(fn ($p) => $p->id === $bad->id)
            ->andReturn($badApi);

        $manager->shouldReceive('make')
            ->once()
            ->withArgs(fn ($p) => $p->id === $good->id)
            ->andReturn($goodApi);

        $this->artisan('social:sync-provider-catalogs')
            ->assertExitCode(1);

        $this->assertSame(0, $bad->services()->count());
        $this->assertSame(1, $good->services()->count());
    }
}
