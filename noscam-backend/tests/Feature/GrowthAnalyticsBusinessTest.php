<?php

namespace Tests\Feature;

use App\Services\Monitoring\GrowthAnalytics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GrowthAnalyticsBusinessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            !app()->environment('testing') ||
            config('database.default') !== 'sqlite' ||
            DB::connection()->getDriverName() !== 'sqlite' ||
            DB::connection()->getDatabaseName() !== ':memory:'
        ) {
            throw new \RuntimeException(
                'SQLite memory required'
            );
        }

        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-15 05:00:00',
                'UTC'
            )
        );

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('role');
            $t->timestamp('created_at');
        });

        Schema::create(
            'website_page_visits',
            function (Blueprint $t) {
                $t->id();
                $t->string('session_hash');
                $t->string('page');
                $t->string('source');
                $t->integer('views');
                $t->timestamp('first_seen_at');
                $t->timestamp('last_seen_at');
            }
        );

        Schema::create(
            'customer_attributions',
            function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique();
                $t->string('session_hash')->unique();
                $t->string('source');
                $t->string('landing_page');
                $t->timestamp('first_seen_at');
                $t->timestamp('registered_at');
            }
        );

        Schema::create(
            'wallet_transactions',
            function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('type');
                $t->string('direction');
                $t->decimal('amount', 18, 4);
                $t->timestamp('created_at');
            }
        );

        Schema::create(
            'social_orders',
            function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('status');
                $t->timestamp('completed_at')->nullable();
            }
        );
    }

    private function visit(
        string $session,
        string $page,
        string $source,
        string $time,
        int $views = 1
    ): void {
        DB::table('website_page_visits')->insert([
            'session_hash' => $session,
            'page' => $page,
            'source' => $source,
            'views' => $views,
            'first_seen_at' => $time,
            'last_seen_at' => $time,
        ]);
    }

    private function customer(
        int $id,
        string $role = 'user',
        string $time = '2026-12-15 02:00:00'
    ): void {
        DB::table('users')->insert([
            'id' => $id,
            'role' => $role,
            'created_at' => $time,
        ]);
    }

    private function attribution(
        int $id,
        string $session,
        string $source
    ): void {
        DB::table('customer_attributions')->insert([
            'user_id' => $id,
            'session_hash' => $session,
            'source' => $source,
            'landing_page' => '/',
            'first_seen_at' => '2026-12-15 01:00:00',
            'registered_at' => '2026-12-15 02:00:00',
        ]);
    }

    private function transaction(
        int $id,
        string $type,
        string $direction,
        int $amount
    ): void {
        DB::table('wallet_transactions')->insert([
            'user_id' => $id,
            'type' => $type,
            'direction' => $direction,
            'amount' => $amount,
            'created_at' => '2026-12-15 03:00:00',
        ]);
    }

    public function test_sessions_and_conversion(): void
    {
        // Insert a later page before the actual landing page.
        $this->visit(
            'session-a',
            '/register',
            'direct',
            '2026-12-15 01:30:00'
        );

        $this->visit(
            'session-a',
            '/',
            'instagram',
            '2026-12-15 01:00:00'
        );

        $this->visit(
            'session-b',
            '/social-services',
            'google_organic',
            '2026-12-15 01:00:00'
        );

        // Heartbeat-only row must not count.
        $this->visit(
            'session-c',
            '/',
            'direct',
            '2026-12-15 01:00:00',
            0
        );

        $this->customer(1);
        $this->customer(2);
        $this->customer(3, 'admin');

        $this->attribution(1, 'session-a', 'instagram');

        $r = app(GrowthAnalytics::class)->summarize('today');

        $this->assertSame(2, $r['traffic']['sessions']);
        $this->assertSame(1, $r['traffic']['converted_sessions']);
        $this->assertEquals(
            50,
            $r['traffic']['session_conversion_pct']
        );

        $this->assertSame(2, $r['cohort']['registered']);
        $this->assertSame(1, $r['cohort']['attributed']);
        $this->assertSame(1, $r['cohort']['unattributed']);

        $instagram = collect($r['sources'])
            ->firstWhere('source', 'instagram');

        $this->assertSame(1, $instagram['sessions']);
        $this->assertSame(1, $instagram['converted_sessions']);
        $this->assertEquals(
            100,
            $instagram['session_conversion_pct']
        );

        $this->assertNull(
            collect($r['sources'])
                ->firstWhere('source', 'direct')
        );
    }

    public function test_wallet_totals_and_distinct_buyers(): void
    {
        $this->customer(1);
        $this->customer(2);
        $this->customer(3, 'admin');

        $this->attribution(1, 'session-a', 'instagram');

        $this->transaction(1, 'deposit', 'credit', 100000);
        $this->transaction(1, 'deposit', 'credit', 50000);
        $this->transaction(1, 'order', 'debit', 60000);
        $this->transaction(1, 'order', 'debit', 40000);
        $this->transaction(1, 'refund', 'credit', 20000);
        $this->transaction(2, 'order', 'debit', 30000);
        $this->transaction(3, 'order', 'debit', 999999);
        $this->transaction(1, 'adjustment', 'credit', 5000);

        $r = app(GrowthAnalytics::class)->summarize('today');

        $this->assertEquals(150000, $r['financial']['deposit_vnd']);
        $this->assertEquals(130000, $r['financial']['gross_vnd']);
        $this->assertEquals(20000, $r['financial']['refund_vnd']);
        $this->assertEquals(110000, $r['financial']['net_vnd']);

        $this->assertSame(1, $r['cohort']['depositors']);
        $this->assertSame(2, $r['cohort']['buyers']);

        $instagram = collect($r['sources'])
            ->firstWhere('source', 'instagram');

        $this->assertSame(1, $instagram['buyers']);
        $this->assertEquals(80000, $instagram['net_vnd']);

        $unknown = collect($r['sources'])
            ->firstWhere('source', 'unattributed');

        $this->assertEquals(30000, $unknown['net_vnd']);

        $this->assertEquals(
            $r['financial']['net_vnd'],
            collect($r['sources'])->sum('net_vnd')
        );
    }

    public function test_vietnam_calendar_boundaries(): void
    {
        // Midnight in Vietnam is 17:00 UTC the previous day.
        $this->customer(
            1, 'user', '2026-12-14 16:59:59'
        );

        $this->customer(
            2, 'user', '2026-12-14 17:00:00'
        );

        $this->customer(
            3, 'user', '2026-12-15 04:59:59'
        );

        $this->customer(
            4, 'user', '2026-12-15 05:00:00'
        );

        $service = app(GrowthAnalytics::class);

        $today = $service->summarize('today');
        $yesterday = $service->summarize('yesterday');

        $this->assertSame(2, $today['cohort']['registered']);
        $this->assertSame(1, $yesterday['cohort']['registered']);
        $this->assertSame(
            '2026-12-15T00:00:00+07:00',
            $today['start_at']
        );

        $this->assertNull(
            $today['traffic']['session_conversion_pct']
        );
    }

    public function test_repeat_and_returning_customers(): void
    {
        $this->customer(1);
        $this->customer(2);
        $this->customer(3, 'admin');

        foreach ([
            [1, 'completed', '2026-12-14 12:00:00'],
            [1, 'completed', '2026-12-15 01:00:00'],
            [1, 'completed', '2026-12-15 02:00:00'],
            [2, 'completed', '2026-12-15 03:00:00'],
            [2, 'cancelled', '2026-12-15 04:00:00'],
            [3, 'completed', '2026-12-15 03:00:00'],
        ] as [$id, $status, $time]) {
            DB::table('social_orders')->insert([
                'user_id' => $id,
                'status' => $status,
                'completed_at' => $time,
            ]);
        }

        $r = app(GrowthAnalytics::class)->summarize('today');

        $this->assertSame(
            2,
            $r['retention']['completed_social_buyers']
        );

        $this->assertSame(
            1,
            $r['retention']['repeat_buyers']
        );

        $this->assertSame(
            1,
            $r['retention']['returning_buyers']
        );

        $this->assertEquals(
            50,
            $r['retention']['returning_pct']
        );
    }
}
