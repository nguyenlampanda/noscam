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

class AdminRecentSearchConsoleTest extends TestCase
{
    use RefreshDatabase;

    private const URL =
        '/api/admin/control-center/search-console/recent';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();
    }

    private function admin(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );
    }

    public function test_guest_denied(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_customer_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'customer'])
        );

        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_moderator_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'moderator'])
        );

        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_missing_cache_is_not_zero(): void
    {
        $this->admin();

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.result', null);

        Http::assertNothingSent();
    }

    public function test_admin_reads_recent_cache(): void
    {
        $this->admin();

        $today = now('America/Los_Angeles')->toDateString();

        Cache::put('monitoring:gsc-recent-v1', [
            'checked_at' => now()->toIso8601String(),
            'result' => [
                'end_date' => $today,
                'today' => [
                    'date' => $today,
                    'status' => 'provisional',
                    'metrics' => [
                        'impressions' => 20,
                        'clicks' => 0,
                    ],
                ],
            ],
        ], 3600);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.stale', false)
            ->assertJsonPath(
                'data.result.today.metrics.impressions',
                20
            )
            ->assertJsonPath(
                'data.result.today.metrics.clicks',
                0
            );

        Http::assertNothingSent();
    }

    public function test_previous_day_cache_is_stale(): void
    {
        $this->admin();

        Cache::put('monitoring:gsc-recent-v1', [
            'checked_at' => now()->toIso8601String(),
            'result' => [
                'end_date' => now('America/Los_Angeles')
                    ->subDay()->toDateString(),
            ],
        ], 3600);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.stale', true);
    }

    public function test_sync_failure_preserves_cache(): void
    {
        $previous = [
            'checked_at' => now()->toIso8601String(),
            'result' => ['example' => true],
        ];

        Cache::put(
            'monitoring:gsc-recent-v1',
            $previous,
            3600
        );

        $google = Mockery::mock(GoogleSearchConsole::class);

        $google->shouldReceive('recentPerformance')
            ->once()
            ->andThrow(new \RuntimeException('private detail'));

        $this->app->instance(
            GoogleSearchConsole::class,
            $google
        );

        $this->artisan('monitoring:sync-gsc-recent')
            ->assertExitCode(1);

        $this->assertSame(
            $previous,
            Cache::get('monitoring:gsc-recent-v1')
        );

        $this->assertNotNull(
            Cache::get('monitoring:gsc-recent-error')
        );

        Http::assertNothingSent();
    }

    public function test_recent_google_response(): void
    {
        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-10 12:00:00',
                'America/Los_Angeles'
            )
        );

        $google = Mockery::mock(
            GoogleSearchConsole::class
        )->makePartial();

        $google->shouldReceive('token')
            ->once()
            ->andReturn('fake-token');

        config([
            'services.gsc.property' => 'sc-domain:noscam.vn',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/*' =>
                Http::response([
                    'rows' => [
                        [
                            'keys' => ['2026-12-09'],
                            'clicks' => 0,
                            'impressions' => 14,
                            'ctr' => 0,
                            'position' => 11.07,
                        ],
                    ],
                    'metadata' => [
                        'firstIncompleteDate' => '2026-12-09',
                    ],
                ]),
        ]);

        $result = $google->recentPerformance();

        $this->assertCount(14, $result['dates']);

        $this->assertNull($result['today']['metrics']);

        $this->assertSame(
            'unavailable',
            $result['today']['status']
        );

        $this->assertSame(
            'provisional',
            $result['yesterday']['status']
        );

        $this->assertSame(
            14,
            $result['yesterday']['metrics']['impressions']
        );

        $this->assertSame(
            0,
            $result['yesterday']['metrics']['clicks']
        );

        $this->assertSame(
            '2026-12-09',
            $result['latest_available']['date']
        );

        Http::assertSent(fn ($request) =>
            $request['dataState'] === 'all'
            && $request['dimensions'] === ['date']
            && $request['startDate'] === '2026-11-27'
            && $request['endDate'] === '2026-12-10'
        );
    }
}
