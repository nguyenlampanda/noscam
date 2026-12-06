<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\InternalBrowser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebsiteVisitTest extends TestCase
{
    use RefreshDatabase;

    private const VISIT = '/api/monitoring/visit';

    private const ADMIN =
        '/api/admin/control-center/customers';

    private function payload(array $extra = []): array
    {
        return array_merge([
            'session' => (string) Str::uuid(),
            'page' => '/',
            'source' => 'direct',
            'event' => 'view',
        ], $extra);
    }

    public function test_guest_visit_is_recorded(): void
    {
        $this->postJson(self::VISIT, $this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'website_page_visits', 1
        );
    }

    public function test_admin_visit_is_excluded(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->postJson(self::VISIT, $this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'website_page_visits', 0
        );
    }

    public function test_internal_browser_is_excluded(): void
    {
        $cookie = app(InternalBrowser::class)->issue();

        $this->withCredentials()->withUnencryptedCookie(
            InternalBrowser::COOKIE,
            $cookie
        )->postJson(self::VISIT, $this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'website_page_visits', 0
        );
    }

    public function test_private_url_is_rejected(): void
    {
        $this->postJson(
            self::VISIT,
            $this->payload([
                'page' => '/admin?token=secret',
            ])
        )->assertUnprocessable();

        $this->assertDatabaseCount(
            'website_page_visits', 0
        );
    }

    public function test_heartbeat_does_not_increment_views(): void
    {
        $payload = $this->payload();

        $this->postJson(self::VISIT, $payload)
            ->assertNoContent();

        $payload['event'] = 'heartbeat';

        $this->postJson(self::VISIT, $payload)
            ->assertNoContent();

        $this->assertSame(
            1,
            (int) DB::table('website_page_visits')
                ->value('views')
        );
    }

    public function test_guest_cannot_read_analytics(): void
    {
        $this->getJson(self::ADMIN)
            ->assertUnauthorized();
    }

    public function test_customer_cannot_read_analytics(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'customer'])
        );

        $this->getJson(self::ADMIN)
            ->assertForbidden();
    }

    public function test_admin_can_read_analytics(): void
    {
        $this->postJson(self::VISIT, $this->payload())
            ->assertNoContent();

        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.active_sessions', 1)
            ->assertJsonPath('data.sessions_24h', 1);
    }

    public function test_excluded_ip_is_not_recorded(): void
    {
        DB::table('monitoring_excluded_ips')->insert([
            'ip' => '192.0.2.10',
            'label' => 'Test internal IP',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.10',
        ])->postJson(self::VISIT, $this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'website_page_visits', 0
        );
    }

    public function test_forged_browser_cookie_does_not_exclude_visit(): void
    {
        $this->withCredentials()
            ->withUnencryptedCookie(
                InternalBrowser::COOKIE,
                'invalid-cookie'
            )
            ->postJson(self::VISIT, $this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(
            'website_page_visits', 1
        );
    }
}
