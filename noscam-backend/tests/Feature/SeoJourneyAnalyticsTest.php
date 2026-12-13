<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\SeoJourneyAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeoJourneyAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase()
    {
        if (
            config('database.default') !== 'sqlite'
            || config(
                'database.connections.sqlite.database'
            ) !== ':memory:'
        ) {
            throw new \RuntimeException(
                'Tests require in-memory SQLite.'
            );
        }
    }

    private function event(
        string $session,
        string $source,
        $time,
        string $page = '/tang-follow-facebook',
        string $position = 'top'
    ): void {
        DB::table('seo_cta_events')->insert([
            'event_hash' => hash(
                'sha256',
                random_bytes(32)
            ),
            'session_hash' => $session,
            'page' => $page,
            'source' => $source,
            'cta' => 'service',
            'position' => $position,
            'created_at' => $time,
        ]);
    }

    private function registration(
        string $session,
        string $source,
        $time,
        string $role = 'user'
    ): void {
        $user = User::factory()->create([
            'role' => $role,
            'created_at' => $time,
            'updated_at' => $time,
        ]);

        DB::table('customer_attributions')->insert([
            'user_id' => $user->id,
            'session_hash' => $session,
            'source' => $source,
            'landing_page' => '/tang-follow-facebook',
            'first_seen_at' => $time->copy()->subMinutes(20),
            'registered_at' => $time,
            'created_at' => $time,
            'updated_at' => $time,
        ]);
    }

    private function report(): array
    {
        return app(SeoJourneyAnalytics::class)
            ->summarize(
                now()->subDays(7),
                now()
            );
    }

    public function test_empty_data_is_not_zero_conversion(): void
    {
        $report = $this->report();

        $this->assertTrue($report['available']);

        $this->assertSame(
            'no_observed_cta',
            $report['status']
        );

        $this->assertSame(
            0,
            $report['all_sources']['cta_clicks']
        );

        $this->assertNull(
            $report['all_sources']
                ['registration_conversion_pct']
        );

        $this->assertNull(
            $report['google_organic']
                ['registration_conversion_pct']
        );

        $this->assertFalse(
            $report['coverage']['causal_attribution']
        );

        $this->assertFalse(
            $report['coverage']['raw_cloudflare_included']
        );
    }

    public function test_multiple_clicks_are_one_session(): void
    {
        $session = str_repeat('a', 64);

        $this->event(
            $session,
            'google_organic',
            now()->subMinutes(15)
        );

        $this->event(
            $session,
            'google_organic',
            now()->subMinutes(12),
            '/tang-follow-facebook',
            'bottom'
        );

        $this->registration(
            $session,
            'google_organic',
            now()->subMinutes(5)
        );

        $report = $this->report();

        $this->assertSame(
            2,
            $report['all_sources']['cta_clicks']
        );

        $this->assertSame(
            1,
            $report['all_sources']['cta_sessions']
        );

        $this->assertSame(
            1,
            $report['all_sources']['linked_registrations']
        );

        $this->assertEquals(
            100,
            $report['google_organic']
                ['registration_conversion_pct']
        );

        $this->assertSame(
            'limited_sample',
            $report['status']
        );

        $this->assertSame(
            2,
            $report['pages'][0]['clicks']
        );

        $this->assertSame(
            1,
            $report['pages'][0]['sessions']
        );
    }

    public function test_click_after_registration_is_not_conversion(): void
    {
        $session = str_repeat('b', 64);

        $this->registration(
            $session,
            'google_organic',
            now()->subMinutes(15)
        );

        $this->event(
            $session,
            'google_organic',
            now()->subMinutes(5)
        );

        $report = $this->report();

        $this->assertSame(
            0,
            $report['all_sources']['linked_registrations']
        );

        $this->assertSame(
            1,
            $report['all_sources']
                ['same_session_registrations']
        );

        $this->assertEquals(
            0,
            $report['all_sources']
                ['registration_conversion_pct']
        );
    }

    public function test_unrelated_sources_are_not_attributed(): void
    {
        $session = str_repeat('c', 64);

        $this->event(
            $session,
            'instagram',
            now()->subMinutes(15)
        );

        $this->registration(
            $session,
            'google_organic',
            now()->subMinutes(5)
        );

        $report = $this->report();

        $this->assertSame(
            0,
            $report['all_sources']['linked_registrations']
        );

        $this->assertSame(
            0,
            $report['google_organic']['cta_sessions']
        );

        $this->assertSame(
            1,
            $report['google_organic']
                ['attributed_registrations']
        );

        $this->assertNull(
            $report['google_organic']
                ['registration_conversion_pct']
        );
    }

    public function test_events_outside_period_are_excluded(): void
    {
        $this->event(
            str_repeat('d', 64),
            'google_organic',
            now()->subDays(8)
        );

        $this->event(
            str_repeat('e', 64),
            'instagram',
            now()->subMinutes(10)
        );

        $report = $this->report();

        $this->assertSame(
            1,
            $report['all_sources']['cta_clicks']
        );

        $this->assertSame(
            0,
            $report['google_organic']['cta_clicks']
        );
    }

    public function test_admin_registration_is_excluded(): void
    {
        $session = str_repeat('f', 64);

        $this->registration(
            $session,
            'google_organic',
            now()->subMinutes(5),
            'admin'
        );

        $report = $this->report();

        $this->assertSame(
            0,
            $report['coverage']
                ['customer_accounts_created']
        );

        $this->assertSame(
            0,
            $report['coverage']
                ['attributed_registrations']
        );
    }

    public function test_click_before_first_seen_is_excluded(): void
    {
        $session = str_repeat('1', 64);

        $this->event(
            $session,
            'google_organic',
            now()->subMinutes(60)
        );

        $this->registration(
            $session,
            'google_organic',
            now()->subMinutes(5)
        );

        $report = $this->report();

        $this->assertSame(
            0,
            $report['all_sources']['linked_registrations']
        );
    }

    public function test_attribution_coverage_is_measured(): void
    {
        $this->registration(
            str_repeat('2', 64),
            'instagram',
            now()->subMinutes(5)
        );

        User::factory()->create([
            'role' => 'user',
            'created_at' => now()->subMinutes(3),
        ]);

        $report = $this->report();

        $this->assertSame(
            2,
            $report['coverage']
                ['customer_accounts_created']
        );

        $this->assertSame(
            1,
            $report['coverage']
                ['attributed_registrations']
        );

        $this->assertEquals(
            50,
            $report['coverage']
                ['attribution_coverage_pct']
        );
    }
}
