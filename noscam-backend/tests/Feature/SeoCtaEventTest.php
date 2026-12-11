<?php

namespace Tests\Feature;

use App\Services\Monitoring\SeoCtaAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoCtaEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'sqlite',
            config('database.default')
        );

        $this->assertSame(
            ':memory:',
            config('database.connections.sqlite.database')
        );

        $this->seed(
            \Database\Seeders\SeoArticleSeeder::class
        );

        DB::table('seo_articles')
            ->whereIn('slug', [
                'tang-follow-instagram',
                'mo-khoa-facebook',
                'dich-vu-sms',
            ])
            ->update([
                'status' => 'published',
                'published_at' => now()->subDay(),
            ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'event_id' => (string) Str::uuid(),
            'session' => (string) Str::uuid(),
            'page' => '/tang-follow-instagram',
            'source' => 'google_organic',
            'cta' => 'service',
            'position' => 'top',
        ], $overrides);
    }

    private function sendCta(array $payload)
    {
        return $this->postJson(
            '/api/monitoring/seo-cta',
            $payload
        );
    }

    public function test_cta_schema_exists(): void
    {
        $this->assertTrue(
            Schema::hasTable('seo_cta_events')
        );

        $this->assertTrue(
            Schema::hasColumns('seo_cta_events', [
                'event_hash',
                'session_hash',
                'page',
                'source',
                'cta',
                'position',
                'created_at',
            ])
        );

        $this->assertFalse(
            Schema::hasColumn('seo_cta_events', 'ip')
        );
    }

    public function test_valid_service_cta_is_recorded(): void
    {
        $payload = $this->payload();

        $this->sendCta($payload)
            ->assertNoContent();

        $this->assertDatabaseHas('seo_cta_events', [
            'page' => '/tang-follow-instagram',
            'source' => 'google_organic',
            'cta' => 'service',
            'position' => 'top',
        ]);

        $row = DB::table('seo_cta_events')->first();

        $this->assertNotSame(
            $payload['session'],
            $row->session_hash
        );

        $this->assertNotSame(
            $payload['event_id'],
            $row->event_hash
        );

        $this->assertSame(
            64,
            strlen($row->session_hash)
        );

        $this->assertDatabaseCount(
            'website_page_visits',
            0
        );
    }

    public function test_duplicate_event_is_recorded_once(): void
    {
        $payload = $this->payload();

        $this->sendCta($payload)->assertNoContent();
        $this->sendCta($payload)->assertNoContent();

        $this->assertDatabaseCount(
            'seo_cta_events',
            1
        );
    }

    public function test_distinct_clicks_in_same_session_are_preserved(): void
    {
        $session = (string) Str::uuid();

        $this->sendCta($this->payload([
            'session' => $session,
            'cta' => 'zalo',
        ]))->assertNoContent();

        $this->sendCta($this->payload([
            'session' => $session,
            'cta' => 'phone',
            'position' => 'bottom',
        ]))->assertNoContent();

        $this->assertDatabaseCount(
            'seo_cta_events',
            2
        );

        $summary = app(SeoCtaAnalytics::class)
            ->summarize(7);

        $this->assertSame(
            2,
            $summary['total_clicks']
        );

        $this->assertSame(
            1,
            $summary['clicked_sessions']
        );
    }

    public function test_invalid_event_fields_are_rejected(): void
    {
        foreach ([
            ['event_id' => 'invalid'],
            ['session' => 'invalid'],
            ['source' => 'invalid'],
            ['cta' => 'purchase'],
            ['position' => 'unknown'],
            ['page' => 'https://example.com'],
        ] as $invalid) {
            $this->sendCta(
                $this->payload($invalid)
            )->assertUnprocessable();
        }

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_unknown_article_is_rejected(): void
    {
        $this->sendCta($this->payload([
            'page' => '/unknown-seo-article',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_draft_article_is_rejected(): void
    {
        DB::table('seo_articles')
            ->where('slug', 'tang-follow-instagram')
            ->update(['status' => 'draft']);

        $this->sendCta($this->payload())
            ->assertUnprocessable();

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_future_article_is_rejected(): void
    {
        DB::table('seo_articles')
            ->where('slug', 'tang-follow-instagram')
            ->update([
                'published_at' => now()->addDay(),
            ]);

        $this->sendCta($this->payload())
            ->assertUnprocessable();

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_guide_contact_ctas_are_allowed(): void
    {
        foreach (['zalo', 'phone'] as $cta) {
            $this->sendCta($this->payload([
                'page' => '/mo-khoa-facebook',
                'cta' => $cta,
                'position' => 'bottom',
            ]))->assertNoContent();
        }

        $this->assertDatabaseCount(
            'seo_cta_events',
            2
        );
    }

    public function test_guide_service_cta_is_rejected(): void
    {
        $this->sendCta($this->payload([
            'page' => '/mo-khoa-facebook',
            'cta' => 'service',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_pricing_position_only_accepts_service(): void
    {
        foreach (['zalo', 'phone'] as $cta) {
            $this->sendCta($this->payload([
                'cta' => $cta,
                'position' => 'pricing',
            ]))->assertUnprocessable();
        }

        $this->sendCta($this->payload([
            'page' => '/dich-vu-sms',
            'cta' => 'service',
            'position' => 'pricing',
        ]))->assertNoContent();

        $this->assertDatabaseCount(
            'seo_cta_events',
            1
        );
    }

    public function test_known_session_source_takes_priority(): void
    {
        $session = (string) Str::uuid();

        $this->postJson('/api/monitoring/visit', [
            'session' => $session,
            'page' => '/tang-follow-instagram',
            'source' => 'google_organic',
            'event' => 'view',
        ])->assertNoContent();

        $this->sendCta($this->payload([
            'session' => $session,
            'source' => 'direct',
        ]))->assertNoContent();

        $this->assertDatabaseHas('seo_cta_events', [
            'source' => 'google_organic',
        ]);

        $this->assertSame(
            1,
            (int) DB::table('website_page_visits')
                ->sum('views')
        );
    }

    public function test_internal_ip_is_excluded(): void
    {
        DB::table('monitoring_excluded_ips')
            ->insert([
                'ip' => '127.0.0.1',
                'label' => 'CTA test',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        $this->sendCta($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_internal_traffic_service_is_respected(): void
    {
        $this->mock(
            \App\Services\Monitoring\InternalTraffic::class,
            function ($mock) {
                $mock->shouldReceive('isInternal')
                    ->once()
                    ->andReturn(true);
            }
        );

        $this->sendCta($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'seo_cta_events',
            0
        );
    }

    public function test_google_organic_and_paid_search_are_separate(): void
    {
        foreach ([
            'google_organic',
            'paid_search',
            'direct',
        ] as $source) {
            $this->sendCta($this->payload([
                'source' => $source,
            ]))->assertNoContent();
        }

        $summary = app(SeoCtaAnalytics::class)
            ->summarize(7);

        $this->assertSame(
            3,
            $summary['total_clicks']
        );

        $this->assertSame(
            1,
            $summary['google_organic_clicks']
        );

        $this->assertSame(
            3,
            $summary['clicked_sessions']
        );

        $this->assertSame(
            1,
            $summary['google_clicked_sessions']
        );
    }

    public function test_article_and_position_statistics(): void
    {
        $this->sendCta($this->payload([
            'cta' => 'zalo',
            'position' => 'top',
        ]))->assertNoContent();

        $this->sendCta($this->payload([
            'cta' => 'phone',
            'position' => 'bottom',
        ]))->assertNoContent();

        $this->sendCta($this->payload([
            'page' => '/dich-vu-sms',
            'cta' => 'service',
            'position' => 'pricing',
        ]))->assertNoContent();

        $summary = app(SeoCtaAnalytics::class)
            ->summarize(28);

        $this->assertSame(3, $summary['total_clicks']);

        $this->assertSame([
            'service' => 1,
            'zalo' => 1,
            'phone' => 1,
        ], $summary['totals']);

        $this->assertCount(2, $summary['pages']);
        $this->assertCount(3, $summary['positions']);

        $this->assertSame(
            '/tang-follow-instagram',
            $summary['pages']->first()->page
        );

        $this->assertSame(
            2,
            (int) $summary['pages']->first()->clicks
        );
    }

    public function test_reporting_window_is_limited_to_retention(): void
    {
        $this->sendCta($this->payload())
            ->assertNoContent();

        DB::table('seo_cta_events')
            ->update([
                'created_at' => now()->subDays(31),
            ]);

        $this->sendCta($this->payload())
            ->assertNoContent();

        $summary = app(SeoCtaAnalytics::class)
            ->summarize(90);

        $this->assertSame(
            90,
            $summary['requested_days']
        );

        $this->assertSame(
            30,
            $summary['effective_days']
        );

        $this->assertSame(
            1,
            $summary['total_clicks']
        );
    }

    public function test_empty_statistics_return_zero(): void
    {
        $summary = app(SeoCtaAnalytics::class)
            ->summarize(7);

        $this->assertTrue($summary['available']);
        $this->assertSame(0, $summary['total_clicks']);
        $this->assertSame(0, $summary['clicked_sessions']);
        $this->assertSame(0, $summary['google_organic_clicks']);
        $this->assertCount(0, $summary['pages']);
    }

    public function test_missing_cta_table_is_handled(): void
    {
        Schema::drop('seo_cta_events');

        $summary = app(SeoCtaAnalytics::class)
            ->summarize(7);

        $this->assertFalse($summary['available']);
    }

    public function test_invalid_reporting_period_is_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        app(SeoCtaAnalytics::class)
            ->summarize(365);
    }
}
