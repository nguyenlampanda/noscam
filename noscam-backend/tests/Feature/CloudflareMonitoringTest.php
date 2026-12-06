<?php

namespace Tests\Feature;

use App\Services\Monitoring\CloudflareAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class CloudflareMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.cloudflare.token' => 'test-token',
            'services.cloudflare.zone_id' => 'test-zone',
        ]);

        Http::preventStrayRequests();
    }

    private function response(array $rows): array
    {
        return [
            'data' => [
                'viewer' => [
                    'zones' => [
                        [
                            'httpRequestsAdaptiveGroups' => $rows,
                        ],
                    ],
                ],
            ],
        ];
    }

    private function fakeCollector(): void
    {
        Http::fake([
            'https://api.cloudflare.com/client/v4/graphql' =>
                function ($request) {
                    $query = $request['query'];

                    if (str_contains($query, 'clientIP_notin')) {
                        return Http::response(
                            $this->response([
                                [
                                    'count' => 70,
                                    'sum' => [
                                        'visits' => 20,
                                        'edgeResponseBytes' => 7000,
                                    ],
                                ],
                            ])
                        );
                    }

                    if (str_contains($query, 'edgeResponseBytes')) {
                        return Http::response(
                            $this->response([
                                [
                                    'count' => 100,
                                    'sum' => [
                                        'visits' => 30,
                                        'edgeResponseBytes' => 10000,
                                    ],
                                ],
                            ])
                        );
                    }

                    if (str_contains($query, 'clientCountryName')) {
                        return Http::response(
                            $this->response([
                                [
                                    'count' => 100,
                                    'dimensions' => [
                                        'clientCountryName' => 'VN',
                                    ],
                                ],
                            ])
                        );
                    }

                    if (str_contains($query, 'edgeResponseStatus')) {
                        return Http::response(
                            $this->response([
                                [
                                    'count' => 100,
                                    'dimensions' => [
                                        'edgeResponseStatus' => 200,
                                    ],
                                ],
                            ])
                        );
                    }

                    return Http::response(
                        $this->response([])
                    );
                },
        ]);
    }

    public function test_collects_raw_and_filtered_traffic(): void
    {
        DB::table('monitoring_excluded_ips')->insert([
            'ip' => '192.0.2.10',
            'label' => 'Test IP',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->fakeCollector();

        $data = app(CloudflareAnalytics::class)
            ->collect('2026-12-06 12:03:00');

        $this->assertEquals(100, $data['requests']);
        $this->assertEquals(30, $data['visits']);
        $this->assertEquals(10000, $data['bandwidth_bytes']);
        $this->assertEquals(100, $data['countries']['VN']);
        $this->assertEquals(100, $data['http_statuses'][200]);

        $this->assertEquals(
            70,
            $data['filtered_traffic']['requests']
        );

        $this->assertEquals(
            1,
            $data['filtered_traffic']['excluded_ip_count']
        );

        $this->assertSame(
            '2026-12-06 12:00:00',
            $data['period_end']
        );

        $this->assertSame(
            '2026-12-06 11:55:00',
            $data['period_start']
        );

        Http::assertSent(fn ($request) =>
            str_contains(
                $request['query'],
                'clientIP_notin: ["192.0.2.10"]'
            )
        );
    }

    public function test_invalid_ip_is_rejected(): void
    {
        Http::fake();

        $this->expectException(RuntimeException::class);

        app(CloudflareAnalytics::class)->query(
            'count',
            '2026-12-06T11:55:00Z',
            '2026-12-06T12:00:00Z',
            ['invalid-ip']
        );
    }

    public function test_http_error_is_rejected(): void
    {
        Http::fake([
            'https://api.cloudflare.com/*' =>
                Http::response([], 403),
        ]);

        $this->expectException(RuntimeException::class);

        app(CloudflareAnalytics::class)->collect();
    }

    public function test_graphql_error_is_rejected(): void
    {
        Http::fake([
            'https://api.cloudflare.com/*' =>
                Http::response([
                    'errors' => [
                        ['message' => 'Test error'],
                    ],
                ]),
        ]);

        $this->expectException(RuntimeException::class);

        app(CloudflareAnalytics::class)->collect();
    }

    public function test_dry_run_does_not_save_snapshot(): void
    {
        $this->fakeCollector();

        $this->artisan('monitoring:sync-traffic', [
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount(
            'website_traffic_snapshots',
            0
        );
    }

    public function test_sync_is_idempotent(): void
    {
        $this->fakeCollector();

        for ($i = 0; $i < 2; $i++) {
            $this->artisan('monitoring:sync-traffic', [
                '--period-end' => '2026-12-06 12:00:00',
            ])->assertExitCode(0);
        }

        $this->assertDatabaseCount(
            'website_traffic_snapshots',
            1
        );
    }

    public function test_concurrent_sync_is_blocked(): void
    {
        Http::fake();

        $lock = Cache::lock(
            'monitoring:cloudflare-sync',
            600
        );

        $this->assertTrue($lock->get());

        try {
            $this->artisan('monitoring:sync-traffic')
                ->assertExitCode(1);

            Http::assertNothingSent();

            $this->assertDatabaseCount(
                'website_traffic_snapshots',
                0
            );
        } finally {
            $lock->release();
        }
    }

    public function test_retention_preserves_recent_data(): void
    {
        foreach ([91, 10] as $days) {
            $end = now('UTC')->subDays($days);

            DB::table('website_traffic_snapshots')->insert([
                'period_start' => $end->copy()->subMinutes(5),
                'period_end' => $end,
                'requests' => 100,
                'visits' => 30,
                'bandwidth_bytes' => 10000,
                'countries' => '{}',
                'http_statuses' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->artisan('monitoring:prune-traffic', [
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount(
            'website_traffic_snapshots',
            2
        );

        $this->artisan('monitoring:prune-traffic')
            ->assertExitCode(0);

        $this->assertDatabaseCount(
            'website_traffic_snapshots',
            1
        );

        $this->assertEquals(
            now('UTC')->subDays(10)->toDateString(),
            substr(
                DB::table('website_traffic_snapshots')
                    ->value('period_end'),
                0,
                10
            )
        );
    }
}
