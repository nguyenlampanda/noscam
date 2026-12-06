<?php

namespace Tests\Feature\Social;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\SocialOrder;
use App\Models\SocialService;
use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Services\Social\SocialOrderService;
use App\Services\Social\SocialOrderProviderService;
use App\Services\Social\ProviderInsufficientBalanceException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SocialOrderFundingDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function fixture(float $balance = 100000): array
    {
        $user = User::factory()->create();

        Wallet::updateOrCreate(
            ['user_id' => $user->id],
            [
                'balance' => $balance,
                'total_deposited' => $balance,
                'total_spent' => 0,
                'total_refunded' => 0,
                'currency' => 'VND',
            ]
        );

        $service = SocialService::create([
            'code' => 'TEST-PAYMENT-RETRY',
            'platform' => 'tiktok',
            'category' => 'like',
            'name' => 'Test Payment Retry',
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 100000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $provider = SocialProvider::create([
            'name' => 'Test Provider',
            'slug' => 'test-payment-provider',
            'driver' => 'vietnamfb_v2',
            'api_url' => 'https://provider.example/api/v2',
            'api_key' => 'fake-test-key',
            'status' => 'active',
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
        ]);

        $provider->forceFill([
            'wallet_balance_vnd' => 0,
            'wallet_checked_at' => now(),
        ])->save();

        SocialProviderService::create([
            'social_service_id' => $service->id,
            'social_provider_id' => $provider->id,
            'provider_service_id' => '3010',
            'cost_price_per_1000' => 150000,
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'priority' => 1,
            'is_active' => true,
            'provider_availability' => 'available',
        ]);

        return [$user, $service, $provider];
    }

    private function placeOrder(
        User $user,
        SocialService $service
    ): SocialOrder {
        return app(SocialOrderService::class)->create(
            $user,
            $service,
            'https://www.tiktok.com/@test/video/123456789',
            200,
            'payment-retry-idempotency-001'
        );
    }

    private function balance(User $user): float
    {
        return (float) Wallet::query()
            ->where('user_id', $user->id)
            ->value('balance');
    }

    private function transactionCount(
        SocialOrder $order,
        string $type
    ): int {
        return WalletTransaction::query()
            ->where('reference_type', SocialOrder::class)
            ->where('reference_id', $order->id)
            ->where('type', $type)
            ->count();
    }

    private function rejectForBalance(SocialOrder $order): void
    {
        try {
            app(SocialOrderProviderService::class)
                ->submit($order);
        } catch (ProviderInsufficientBalanceException $e) {
            return;
        }

        $this->fail('Expected confirmed balance rejection.');
    }


    private function authenticateAdmin(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        \Laravel\Sanctum\Sanctum::actingAs(
            $admin,
            ['*']
        );
    }

    private function dashboard(): array
    {
        // MariaDB GREATEST compatibility for SQLite tests.
        \Illuminate\Support\Facades\DB::connection()
            ->getPdo()
            ->sqliteCreateFunction(
                'GREATEST',
                fn (...$values) => max($values)
            );

        return $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->json('data');
    }

    public function test_dashboard_counts_unsent_and_waiting_balance_orders(): void
    {
        [$user, $service, $provider] = $this->fixture();

        $order = $this->placeOrder($user, $service);

        $this->authenticateAdmin();

        $data = $this->dashboard();

        $summary = $data['wallet_summary'];

        $this->assertEquals(
            30000,
            $summary['unsent_payable_total_vnd']
        );

        $this->assertEquals(
            30000,
            $summary['deficit_total_vnd']
        );

        $this->assertEquals(1, $summary['unsent_order_count']);

        $this->assertEquals(
            0,
            $summary['waiting_balance_order_count']
        );

        $order->forceFill([
            'attempts' => 1,
            'provider_error' =>
                '[confirmed_insufficient_balance] Insufficient balance',
        ])->save();

        $data = $this->dashboard();

        $summary = $data['wallet_summary'];

        $this->assertEquals(
            30000,
            $summary['unsent_payable_total_vnd']
        );

        $this->assertEquals(
            1,
            $summary['waiting_balance_order_count']
        );

        $this->assertEquals(
            0,
            $summary['unconfirmed_payable_total_vnd']
        );

        Http::assertNothingSent();
    }

    public function test_dashboard_excludes_uncertain_orders_from_funding(): void
    {
        [$user, $service] = $this->fixture();

        $order = $this->placeOrder($user, $service);

        $order->forceFill([
            'attempts' => 1,
            'provider_error' => '[timeout] Simulated timeout',
        ])->save();

        $this->authenticateAdmin();

        $summary = $this->dashboard()['wallet_summary'];

        $this->assertEquals(
            0,
            $summary['unsent_payable_total_vnd']
        );

        $this->assertEquals(
            30000,
            $summary['unconfirmed_payable_total_vnd']
        );

        $this->assertEquals(
            0,
            $summary['deficit_total_vnd']
        );

        Http::assertNothingSent();
    }

    public function test_dashboard_shared_wallet_is_not_counted_twice(): void
    {
        [$user, $service, $provider] = $this->fixture();

        $this->placeOrder($user, $service);

        $provider->forceFill([
            'wallet_balance_vnd' => 10000,
            'wallet_checked_at' => now(),
        ])->save();

        $legacy = $provider->replicate();

        $legacy->forceFill([
            'name' => 'VietnamFB Legacy Test',
            'slug' => 'vietnamfb-legacy-test',
            'driver' => 'vietnamfb',
            'wallet_balance_vnd' => 10000,
            'wallet_checked_at' => now(),
        ])->save();

        $this->authenticateAdmin();

        $data = $this->dashboard();

        $wallets = collect($data['provider_wallets'])
            ->where('group', 'vietnamfb');

        $this->assertCount(1, $wallets);

        $wallet = $wallets->first();

        $this->assertEquals(10000, $wallet['balance_vnd']);
        $this->assertEquals(30000, $wallet['unsent_payable_vnd']);
        $this->assertEquals(20000, $wallet['deficit_vnd']);

        Http::assertNothingSent();
    }

    public function test_dashboard_does_not_estimate_deficit_using_stale_balance(): void
    {
        [$user, $service, $provider] = $this->fixture();

        $this->placeOrder($user, $service);

        $provider->forceFill([
            'wallet_balance_vnd' => 10000,
            'wallet_checked_at' => now()->subMinutes(10),
        ])->save();

        $this->authenticateAdmin();

        $data = $this->dashboard();

        $wallet = collect($data['provider_wallets'])
            ->firstWhere('group', 'vietnamfb');

        $this->assertSame('stale', $wallet['status']);
        $this->assertNull($wallet['deficit_vnd']);

        $this->assertTrue(
            $data['wallet_summary']['has_unknown_deficit']
        );

        $this->assertNull(
            $data['wallet_summary']['deficit_total_vnd']
        );

        Http::assertNothingSent();
    }

    public function test_admin_filters_separate_waiting_balance_from_reconciliation(): void
    {
        [$user, $service] = $this->fixture();

        $order = $this->placeOrder($user, $service);

        $order->forceFill([
            'attempts' => 1,
            'provider_error' =>
                '[confirmed_insufficient_balance] Insufficient balance',
        ])->save();

        $this->authenticateAdmin();

        $base = '/api/admin/social/orders';

        $waiting = $this->getJson(
            $base.'?status=waiting_balance'
        )->assertOk()->json('data');

        $this->assertContains(
            $order->id,
            array_column($waiting, 'id')
        );

        $reconciliation = $this->getJson(
            $base.'?status=api_reconciliation'
        )->assertOk()->json('data');

        $this->assertNotContains(
            $order->id,
            array_column($reconciliation, 'id')
        );

        $order->forceFill([
            'provider_error' => '[timeout] Simulated timeout',
        ])->save();

        $waiting = $this->getJson(
            $base.'?status=waiting_balance'
        )->assertOk()->json('data');

        $this->assertNotContains(
            $order->id,
            array_column($waiting, 'id')
        );

        $reconciliation = $this->getJson(
            $base.'?status=api_reconciliation'
        )->assertOk()->json('data');

        $this->assertContains(
            $order->id,
            array_column($reconciliation, 'id')
        );

        Http::assertNothingSent();
    }
}
