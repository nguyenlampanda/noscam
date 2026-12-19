<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\InternalBrowser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LiveUsersTest extends TestCase
{
    use RefreshDatabase;

    private const PRESENCE =
        '/api/monitoring/live-presence';

    private const ADMIN =
        '/api/admin/live-users';

    private const TABLE =
        'website_live_presence';

    private function payload(array $extra = []): array
    {
        return array_merge([
            'browser' => (string) Str::uuid(),
            'page' => 'home',
            'event' => 'heartbeat',
        ], $extra);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
        ]);
    }

    private function customer(): User
    {
        return User::factory()->create([
            'role' => 'user',
        ]);
    }

    private function heartbeat(array $payload)
    {
        return $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 Chrome/130.0'
        )->postJson(self::PRESENCE, $payload);
    }

    private function seedPresence(
        ?int $userId = null,
        int $age = 0,
        string $page = 'home'
    ): void {
        DB::table(self::TABLE)->insert([
            'browser_hash' => hash(
                'sha256',
                (string) Str::uuid()
            ),
            'user_id' => $userId,
            'page' => $page,
            'device' => 'desktop',
            'last_seen_at' => now()->subSeconds($age),
            'created_at' => now()->subSeconds($age),
            'updated_at' => now()->subSeconds($age),
        ]);
    }

    public function test_guest_presence_is_recorded(): void
    {
        $this->heartbeat($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 1);

        $this->assertDatabaseHas(self::TABLE, [
            'user_id' => null,
            'page' => 'home',
        ]);
    }

    public function test_browser_identifier_is_hashed(): void
    {
        $payload = $this->payload();

        $this->heartbeat($payload)
            ->assertNoContent();

        $this->assertSame(
            hash_hmac(
                'sha256',
                strtolower($payload['browser']),
                config('app.key')
            ),
            DB::table(self::TABLE)
                ->value('browser_hash')
        );
    }

    public function test_same_browser_is_not_duplicated(): void
    {
        $payload = $this->payload();

        $this->heartbeat($payload)
            ->assertNoContent();

        $payload['page'] = 'social';

        $this->heartbeat($payload)
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 1);

        $this->assertDatabaseHas(self::TABLE, [
            'page' => 'social',
        ]);
    }

    public function test_customer_identity_comes_from_authentication(): void
    {
        $customer = $this->customer();
        $other = $this->customer();

        Sanctum::actingAs($customer);

        $this->heartbeat($this->payload([
            'user_id' => $other->id,
            'page' => 'wallet',
        ]))->assertNoContent();

        $this->assertDatabaseHas(self::TABLE, [
            'user_id' => $customer->id,
            'page' => 'wallet',
        ]);

        $this->assertDatabaseMissing(self::TABLE, [
            'user_id' => $other->id,
        ]);
    }

    public function test_real_customer_bearer_token(): void
    {
        $customer = $this->customer();

        $token = $customer
            ->createToken('presence-test')
            ->plainTextToken;

        $this->withToken($token)
            ->heartbeat($this->payload())
            ->assertNoContent();

        $this->assertDatabaseHas(self::TABLE, [
            'user_id' => $customer->id,
        ]);
    }

    public function test_invalid_token_is_not_counted_as_guest(): void
    {
        $this->withToken('invalid-test-token')
            ->heartbeat($this->payload())
            ->assertUnauthorized();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_admin_presence_is_excluded(): void
    {
        Sanctum::actingAs($this->admin());

        $this->heartbeat($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_moderator_presence_is_excluded(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'moderator',
            ])
        );

        $this->heartbeat($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_internal_browser_is_excluded(): void
    {
        $cookie = app(InternalBrowser::class)->issue();

        $this->withCredentials()
            ->withUnencryptedCookie(
                InternalBrowser::COOKIE,
                $cookie
            )
            ->heartbeat($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_excluded_ip_is_not_counted(): void
    {
        DB::table('monitoring_excluded_ips')->insert([
            'ip' => '192.0.2.10',
            'label' => 'Presence test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.10',
        ])->heartbeat($this->payload())
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_bot_is_excluded(): void
    {
        $this->withHeader(
            'User-Agent',
            'Googlebot'
        )->postJson(
            self::PRESENCE,
            $this->payload()
        )->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_private_url_is_rejected(): void
    {
        $this->heartbeat($this->payload([
            'page' => '/wallet?token=secret',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_invalid_browser_identifier_is_rejected(): void
    {
        $this->heartbeat($this->payload([
            'browser' => 'invalid-browser',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_leave_removes_presence(): void
    {
        $payload = $this->payload();

        $this->heartbeat($payload)
            ->assertNoContent();

        $payload['event'] = 'leave';

        $this->heartbeat($payload)
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_guest_cannot_read_live_users(): void
    {
        $this->getJson(self::ADMIN)
            ->assertUnauthorized();
    }

    public function test_customer_cannot_read_live_users(): void
    {
        Sanctum::actingAs($this->customer());

        $this->getJson(self::ADMIN)
            ->assertForbidden();
    }

    public function test_moderator_cannot_read_live_users(): void
    {
        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'moderator',
            ])
        );

        $this->getJson(self::ADMIN)
            ->assertForbidden();
    }

    public function test_admin_receives_correct_counts(): void
    {
        $customer = $this->customer();

        $this->seedPresence($customer->id);
        $this->seedPresence();
        $this->seedPresence();

        Sanctum::actingAs($this->admin());

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.online_total', 3)
            ->assertJsonPath('data.online_customers', 1)
            ->assertJsonPath('data.online_guests', 2)
            ->assertJsonCount(3, 'data.users');
    }

    public function test_customer_devices_are_deduplicated(): void
    {
        $customer = $this->customer();

        $this->seedPresence(
            $customer->id,
            30,
            'home'
        );

        $this->seedPresence(
            $customer->id,
            5,
            'wallet'
        );

        Sanctum::actingAs($this->admin());

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.online_total', 1)
            ->assertJsonPath('data.online_customers', 1)
            ->assertJsonPath('data.users.0.page', 'wallet')
            ->assertJsonCount(1, 'data.users');
    }

    public function test_expired_presence_is_not_online(): void
    {
        $this->seedPresence(null, 119);
        $this->seedPresence(null, 121);
        $this->seedPresence(null, 600);

        Sanctum::actingAs($this->admin());

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.online_total', 1);
    }

    public function test_admin_records_are_filtered_from_results(): void
    {
        $admin = $this->admin();

        $this->seedPresence($admin->id);
        $this->seedPresence();

        Sanctum::actingAs($admin);

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.online_total', 1)
            ->assertJsonPath('data.online_customers', 0);
    }

    public function test_list_limit_does_not_limit_total(): void
    {
        for ($i = 0; $i < 105; $i++) {
            $this->seedPresence();
        }

        Sanctum::actingAs($this->admin());

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.online_total', 105)
            ->assertJsonCount(100, 'data.users');
    }

    public function test_response_does_not_expose_sensitive_fields(): void
    {
        $customer = $this->customer();

        $this->seedPresence($customer->id);

        Sanctum::actingAs($this->admin());

        $response = $this->getJson(self::ADMIN)
            ->assertOk();

        $row = $response->json('data.users.0');

        foreach ([
            'email',
            'phone',
            'password',
            'token',
            'browser_hash',
            'ip_address',
            'user_agent',
        ] as $field) {
            $this->assertArrayNotHasKey(
                $field,
                $row
            );
        }

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );
    }

    public function test_prune_removes_old_records_only(): void
    {
        $this->seedPresence(null, 30);
        $this->seedPresence(null, 601);

        $this->artisan(
            'monitoring:prune-live-presence'
        )->assertExitCode(0);

        $this->assertDatabaseCount(self::TABLE, 1);
    }

    public function test_empty_presence_returns_zero(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson(self::ADMIN)
            ->assertOk()
            ->assertJsonPath('data.online_total', 0)
            ->assertJsonPath('data.online_customers', 0)
            ->assertJsonPath('data.online_guests', 0)
            ->assertJsonCount(0, 'data.users');
    }
}
