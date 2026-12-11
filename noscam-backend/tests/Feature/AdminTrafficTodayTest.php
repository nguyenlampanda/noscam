<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTrafficTodayTest extends TestCase
{
    use RefreshDatabase;

    private const URL =
        '/api/admin/control-center/customers';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->travelTo(
            Carbon::parse('2026-12-10 01:00:00', 'UTC')
        );
    }

    private function admin(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );
    }

    private function visit(
        string $session,
        string $page,
        string $first,
        string $last
    ): void {
        DB::table('website_page_visits')->insert([
            'session_hash' => hash('sha256', $session),
            'page' => $page,
            'source' => 'direct',
            'views' => 1,
            'first_seen_at' => $first,
            'last_seen_at' => $last,
        ]);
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

    public function test_empty_traffic_returns_measured_zero(): void
    {
        $this->admin();

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.today_date', '2026-12-10')
            ->assertJsonPath('data.today_timezone', 'Asia/Ho_Chi_Minh')
            ->assertJsonPath('data.sessions_today', 0)
            ->assertJsonPath('data.active_sessions', 0);
    }

    public function test_vietnam_midnight_and_distinct_sessions(): void
    {
        $this->admin();

        // Midnight Vietnam = 17:00 UTC on previous day.
        $this->visit(
            'before-midnight',
            '/',
            '2026-12-09 16:50:00',
            '2026-12-09 16:59:59'
        );

        $this->visit(
            'at-midnight',
            '/',
            '2026-12-09 17:00:00',
            '2026-12-09 17:00:00'
        );

        $this->visit(
            'at-midnight',
            '/search',
            '2026-12-09 17:01:00',
            '2026-12-09 17:02:00'
        );

        $this->visit(
            'returning-session',
            '/',
            '2026-12-09 16:00:00',
            '2026-12-10 00:58:00'
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.sessions_today', 2)
            ->assertJsonPath('data.active_sessions', 1)
            ->assertJsonPath('data.sessions_24h', 3);

        $this->assertDatabaseCount(
            'website_page_visits',
            4
        );

        Http::assertNothingSent();
    }
}
