<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\InternalBrowser;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminInternalBrowserTest extends TestCase
{
    use RefreshDatabase;

    private const URL =
        '/api/admin/control-center/internal-browser';

    public function test_guest_cannot_issue_cookie(): void
    {
        $this->postJson(self::URL)
            ->assertUnauthorized();
    }

    public function test_customer_cannot_issue_cookie(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'customer'])
        );

        $this->postJson(self::URL)
            ->assertForbidden();
    }

    public function test_moderator_cannot_issue_cookie(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'moderator'])
        );

        $this->postJson(self::URL)
            ->assertForbidden();
    }

    public function test_admin_can_issue_cookie(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $response = $this->postJson(self::URL)
            ->assertOk()
            ->assertCookie(InternalBrowser::COOKIE);

        $cookie = collect(
            $response->headers->getCookies()
        )->first(
            fn ($cookie) =>
                $cookie->getName() === InternalBrowser::COOKIE
        );

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/', $cookie->getPath());
    }

    public function test_valid_cookie_recognized_after_ip_change(): void
    {
        $browser = app(InternalBrowser::class);

        $token = $browser->issue();

        foreach (['192.0.2.1', '192.0.2.2'] as $ip) {
            $request = Request::create(
                '/',
                'GET',
                [],
                [InternalBrowser::COOKIE => $token],
                [],
                ['REMOTE_ADDR' => $ip]
            );

            $this->assertTrue(
                app(InternalTraffic::class)->isInternal($request)
            );
        }
    }

    public function test_forged_cookie_is_rejected(): void
    {
        $request = Request::create(
            '/',
            'GET',
            [],
            [InternalBrowser::COOKIE => 'fake-cookie']
        );

        $this->assertFalse(
            app(InternalBrowser::class)->matches($request)
        );
    }

    public function test_expired_cookie_is_rejected(): void
    {
        $token = Crypt::encryptString(json_encode([
            'purpose' => 'internal_analytics',
            'expires_at' => now()->subDay()->timestamp,
        ]));

        $request = Request::create(
            '/',
            'GET',
            [],
            [InternalBrowser::COOKIE => $token]
        );

        $this->assertFalse(
            app(InternalBrowser::class)->matches($request)
        );
    }

    public function test_admin_can_remove_cookie(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->deleteJson(self::URL)
            ->assertOk()
            ->assertCookieExpired(InternalBrowser::COOKIE);
    }

    public function test_normal_browser_not_excluded(): void
    {
        $request = Request::create('/');

        $this->assertFalse(
            app(InternalBrowser::class)->matches($request)
        );
    }

    public function test_admin_can_read_browser_status(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.excluded', false);
    }
}
