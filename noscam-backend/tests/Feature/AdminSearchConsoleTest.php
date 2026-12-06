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
            ->assertJsonPath(
                'data.performance.data.result.totals.clicks',
                12
            );

        Http::assertNothingSent();
    }
}
