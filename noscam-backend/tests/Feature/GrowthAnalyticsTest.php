<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\GrowthAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException(
                'Growth tests require SQLite memory'
            );
        }
    }

    public function test_guest_cannot_access_growth_report(): void
    {
        $this->getJson('/api/admin/control-center/growth')
            ->assertUnauthorized();
    }

    public function test_customer_cannot_access_growth_report(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/admin/control-center/growth')
            ->assertForbidden();
    }

    public function test_admin_can_access_all_growth_periods(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        foreach (
            ['today', 'yesterday', '7', '30', '90']
            as $period
        ) {
            $this->actingAs($admin, 'sanctum')
                ->getJson(
                    '/api/admin/control-center/growth?period='
                    . $period
                )
                ->assertOk()
                ->assertJsonPath('data.period', $period)
                ->assertJsonPath(
                    'data.timezone',
                    'Asia/Ho_Chi_Minh'
                )
                ->assertJsonPath('data.traffic.sessions', 0)
                ->assertJsonPath('data.cohort.registered', 0)
                ->assertJsonPath('data.cohort.buyer_rate', null);
        }
    }

    public function test_invalid_period_is_rejected(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson(
                '/api/admin/control-center/growth?period=invalid'
            )
            ->assertUnprocessable();
    }

    public function test_admin_is_not_counted_as_customer(): void
    {
        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-15 12:00:00',
                'Asia/Ho_Chi_Minh'
            )->utc()
        );

        $createdAt = now()->subMinutes(5);

        User::factory()->create([
            'role' => 'admin',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        User::factory()->create([
            'role' => 'user',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $report = app(GrowthAnalytics::class)
            ->summarize('7');

        $this->assertSame(
            1,
            $report['cohort']['registered']
        );

        $this->assertSame(
            0,
            $report['cohort']['attributed']
        );

        $this->assertSame(
            1,
            $report['cohort']['unattributed']
        );
    }
}
