<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\GoogleSearchConsole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class AdminSearchConsoleTest extends TestCase
{
    use RefreshDatabase;

    private const URL =
        '/api/admin/control-center/search-console';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();
    }

    public function test_guest_denied(): void
    {
        $this->getJson(self::URL)
            ->assertUnauthorized();
    }

    public function test_customer_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'customer',
            ])
        );

        $this->getJson(self::URL)
            ->assertForbidden();
    }

    public function test_moderator_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'moderator',
            ])
        );

        $this->getJson(self::URL)
            ->assertForbidden();
    }

    public function test_invalid_date_range_rejected(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'admin',
            ])
        );

        $this->getJson(self::URL . '?days=999')
            ->assertUnprocessable();
    }

    public function test_admin_can_read_gsc(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'admin',
            ])
        );

        $gsc = Mockery::mock(
            GoogleSearchConsole::class
        );

        $gsc->shouldReceive('performance')
            ->once()
            ->with(28)
            ->andReturn([
                'totals' => [
                    'clicks' => 10,
                    'impressions' => 200,
                    'ctr' => 0.05,
                    'position' => 8.5,
                ],
            ]);

        $gsc->shouldReceive('sitemaps')
            ->once()
            ->andReturn([]);

        $gsc->shouldReceive('inspectHomepage')
            ->once()
            ->andReturn([
                'verdict' => 'PASS',
            ]);

        $this->app->instance(
            GoogleSearchConsole::class,
            $gsc
        );

        $this->artisan('monitoring:sync-gsc', [
            '--days' => '28',
        ])->assertExitCode(0);

        for ($i = 0; $i < 2; $i++) {
            $this->getJson(self::URL)
                ->assertOk()
                ->assertJsonPath(
                    'data.performance.available',
                    true
                )
                ->assertJsonPath(
                    'data.performance.data.result.totals.clicks',
                    10
                )
                ->assertJsonPath(
                    'data.homepage_inspection.data.result.verdict',
                    'PASS'
                );
        }
    }

    public function test_partial_failure_is_safe(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'admin',
            ])
        );

        $gsc = Mockery::mock(
            GoogleSearchConsole::class
        );

        $gsc->shouldReceive('performance')
            ->once()
            ->andThrow(
                new \RuntimeException('sensitive detail')
            );

        $gsc->shouldReceive('sitemaps')
            ->once()
            ->andReturn([]);

        $gsc->shouldReceive('inspectHomepage')
            ->once()
            ->andReturn([]);

        $this->app->instance(
            GoogleSearchConsole::class,
            $gsc
        );

        $this->artisan('monitoring:sync-gsc', [
            '--days' => '28',
        ])->assertExitCode(1);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath(
                'data.performance.available',
                false
            )
            ->assertJsonPath(
                'data.sitemaps.available',
                true
            )
            ->assertDontSee('sensitive detail');
    }

    public function test_cold_cache_never_calls_google(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $gsc = Mockery::mock(GoogleSearchConsole::class);
        $gsc->shouldNotReceive('performance');
        $gsc->shouldNotReceive('sitemaps');
        $gsc->shouldNotReceive('inspectHomepage');

        $this->app->instance(
            GoogleSearchConsole::class,
            $gsc
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.performance.available', false)
            ->assertJsonPath('data.sitemaps.available', false);

        Http::assertNothingSent();
    }

    public function test_stale_cache_remains_readable(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        Cache::put('monitoring:gsc-performance:28', [
            'checked_at' => now()->subHours(8)->toIso8601String(),
            'result' => ['totals' => ['clicks' => 12]],
        ], 604800);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.performance.available', true)
            ->assertJsonPath('data.performance.stale', true)
            ->assertJsonPath('data.intelligence.available', false)
            ->assertJsonPath('data.intelligence.status', 'insufficient_data')
            ->assertJsonPath('data.intelligence.stale', true)
            ->assertJsonPath(
                'data.performance.data.result.totals.clicks',
                12
            );

        Http::assertNothingSent();
    }

    public function test_admin_can_read_cached_url_inspection(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        Cache::put('monitoring:seo-index-v2', [
            'checked_at' => now()->toIso8601String(),
            'urls' => ['https://noscam.vn/'],
            'rows' => [
                'https://noscam.vn/' => [
                    'result' => ['verdict' => 'PASS'],
                    'checked_at' => now()->toIso8601String(),
                    'error' => false,
                ],
            ],
        ], 604800);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.url_inspection.available', true)
            ->assertJsonPath(
                'data.url_inspection.data.urls.0',
                'https://noscam.vn/'
            );

        Http::assertNothingSent();
    }

    public function test_missing_index_cache_is_not_fake_data(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.url_inspection.available', false)
            ->assertJsonPath('data.url_inspection.data', null);

        Http::assertNothingSent();
    }

    public function test_inspection_rejects_external_urls(): void
    {
        $this->expectException(\RuntimeException::class);

        app(GoogleSearchConsole::class)
            ->inspectUrl('https://example.com/');
    }

    public function test_admin_receives_available_attribution_report(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        foreach ([7, 28, 90] as $days) {
            $this->getJson(self::URL . '?days=' . $days)
                ->assertOk()
                ->assertJsonPath('data.attribution.available', true)
                ->assertJsonPath('data.attribution.data.days', $days)
                ->assertJsonPath(
                    'data.attribution.data.registered_customers',
                    0
                )
                ->assertJsonPath(
                    'data.attribution.data.paying_customers',
                    0
                );
        }

        Http::assertNothingSent();
    }

}
