<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\CustomerAttribution;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerAttributionTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user']);
    }

    private function requestFor(string $session): Request
    {
        return Request::create('/api/auth/register', 'POST', [
            'analytics_session' => $session,
        ]);
    }

    private function traffic(bool $internal = false): void
    {
        $this->mock(InternalTraffic::class, function ($mock) use ($internal) {
            $mock->shouldReceive('isInternal')->andReturn($internal);
        });
    }

    private function visit(
        string $session,
        string $source = 'google',
        int $minutes = 0,
        string $page = '/article'
    ): void {
        DB::table('website_page_visits')->insert([
            'session_hash' => hash_hmac(
                'sha256',
                $session,
                config('app.key')
            ),
            'page' => $page,
            'source' => $source,
            'views' => 1,
            'first_seen_at' => now()->subMinutes($minutes),
            'last_seen_at' => now()->subMinutes($minutes),
        ]);
    }

    private function record(string $session, User $user): void
    {
        app(CustomerAttribution::class)
            ->record($this->requestFor($session), $user);
    }

    public function test_records_session_source(): void
    {
        $this->traffic();

        $user = $this->customer();
        $session = (string) Str::uuid();

        $this->visit($session);
        $this->record($session, $user);

        $this->assertDatabaseHas('customer_attributions', [
            'user_id' => $user->id,
            'source' => 'google',
            'landing_page' => '/article',
        ]);
    }

    public function test_unknown_session_is_excluded(): void
    {
        $this->traffic();

        $this->record(
            (string) Str::uuid(),
            $this->customer()
        );

        $this->assertDatabaseCount('customer_attributions', 0);
    }

    public function test_internal_traffic_is_excluded(): void
    {
        $this->traffic(true);

        $session = (string) Str::uuid();

        $this->visit($session);
        $this->record($session, $this->customer());

        $this->assertDatabaseCount('customer_attributions', 0);
    }

    public function test_expired_session_is_excluded(): void
    {
        $this->traffic();

        $session = (string) Str::uuid();

        $this->visit($session, 'google', 60);
        $this->record($session, $this->customer());

        $this->assertDatabaseCount('customer_attributions', 0);
    }

    public function test_paid_search_remains_separate(): void
    {
        $this->traffic();

        $session = (string) Str::uuid();

        $this->visit($session, 'paid_search');
        $this->record($session, $this->customer());

        $this->assertDatabaseHas('customer_attributions', [
            'source' => 'paid_search',
        ]);

        $this->assertDatabaseMissing('customer_attributions', [
            'source' => 'google',
        ]);
    }

    public function test_session_cannot_attribute_two_accounts(): void
    {
        $this->traffic();

        $session = (string) Str::uuid();

        $this->visit($session);

        $this->record($session, $this->customer());
        $this->record($session, $this->customer());

        $this->assertDatabaseCount('customer_attributions', 1);
    }

    public function test_active_session_preserves_first_landing_page(): void
    {
        $this->traffic();

        $session = (string) Str::uuid();

        $this->visit($session, 'google', 60, '/article');
        $this->visit($session, 'google', 5, '/register');

        $this->record($session, $this->customer());

        $this->assertDatabaseHas('customer_attributions', [
            'source' => 'google',
            'landing_page' => '/article',
        ]);
    }

    public function test_invalid_session_is_excluded(): void
    {
        $this->traffic();

        $this->record('invalid-session', $this->customer());

        $this->assertDatabaseCount('customer_attributions', 0);
    }

    public function test_admin_is_not_attributed(): void
    {
        $session = (string) Str::uuid();

        $this->visit($session);

        $this->record(
            $session,
            User::factory()->create(['role' => 'admin'])
        );

        $this->assertDatabaseCount('customer_attributions', 0);
    }

    public function test_registration_api_records_attribution(): void
    {
        $this->traffic();

        $session = (string) Str::uuid();

        $this->visit($session);

        $this->postJson('/api/auth/register', [
            'username' => 'seo_test_customer',
            'password' => 'TestPassword123!',
            'password_confirmation' => 'TestPassword123!',
            'analytics_session' => $session,
        ])->assertCreated();

        $user = User::where(
            'username',
            'seo_test_customer'
        )->firstOrFail();

        $this->assertDatabaseHas('customer_attributions', [
            'user_id' => $user->id,
            'source' => 'google',
            'landing_page' => '/article',
        ]);

        $this->assertDatabaseHas('wallets', [
            'user_id' => $user->id,
            'balance' => 0,
        ]);
    }

    public function test_registration_survives_analytics_failure(): void
    {
        $this->mock(CustomerAttribution::class, function ($mock) {
            $mock->shouldReceive('record')
                ->once()
                ->andThrow(new \RuntimeException('Analytics unavailable'));
        });

        $this->postJson('/api/auth/register', [
            'username' => 'seo_failure_customer',
            'password' => 'TestPassword123!',
            'password_confirmation' => 'TestPassword123!',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'username' => 'seo_failure_customer',
        ]);

        $this->assertDatabaseCount('customer_attributions', 0);
    }

}
