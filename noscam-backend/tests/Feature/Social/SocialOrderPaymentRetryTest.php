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

class SocialOrderPaymentRetryTest extends TestCase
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

    public function test_order_is_accepted_with_empty_provider_wallet_and_negative_profit(): void
    {
        [$user, $service, $provider] = $this->fixture();

        $order = $this->placeOrder($user, $service);

        $this->assertSame('pending', $order->status);
        $this->assertSame(0, (int) $order->attempts);
        $this->assertNull($order->provider_order_id);

        $this->assertEquals(20000, (float) $order->sell_amount);
        $this->assertEquals(30000, (float) $order->cost_amount);
        $this->assertEquals(-10000, (float) $order->profit_amount);

        $this->assertEquals(
            0,
            (float) $order->provider_balance_snapshot_vnd
        );

        $this->assertNotNull(
            $order->provider_balance_snapshot_at
        );

        $this->assertEquals(80000, $this->balance($user));
        $this->assertSame(1, $this->transactionCount($order, 'order'));

        Http::assertNothingSent();
    }

    public function test_duplicate_order_request_debits_wallet_only_once(): void
    {
        [$user, $service] = $this->fixture();

        $first = $this->placeOrder($user, $service);
        $second = $this->placeOrder($user, $service);

        $this->assertSame($first->id, $second->id);

        $this->assertSame(
            1,
            SocialOrder::where('user_id', $user->id)->count()
        );

        $this->assertEquals(80000, $this->balance($user));

        $this->assertSame(
            1,
            $this->transactionCount($first, 'order')
        );

        Http::assertNothingSent();
    }

    public function test_provider_retries_do_not_debit_customer_again(): void
    {
        [$user, $service] = $this->fixture();

        $order = $this->placeOrder($user, $service);

        Http::fakeSequence()
            ->push(['error' => 'Insufficient balance'])
            ->push(['error' => 'Insufficient balance'])
            ->push(['order' => 987660]);

        $this->rejectForBalance($order);

        $this->assertEquals(80000, $this->balance($user));
        $this->assertSame('pending', $order->fresh()->status);

        $this->rejectForBalance($order->fresh());

        $this->assertEquals(80000, $this->balance($user));

        app(SocialOrderProviderService::class)
            ->submit($order->fresh());

        $fresh = $order->fresh();

        $this->assertSame('processing', $fresh->status);
        $this->assertSame('987660', $fresh->provider_order_id);
        $this->assertSame(3, (int) $fresh->attempts);

        $this->assertEquals(80000, $this->balance($user));
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        $this->assertSame(
            1,
            $this->transactionCount($order, 'order')
        );

        $this->assertSame(
            0,
            $this->transactionCount($order, 'refund')
        );

        Http::assertSentCount(3);
    }

    public function test_cancel_waiting_balance_order_refunds_once(): void
    {
        [$user, $service] = $this->fixture();

        $order = $this->placeOrder($user, $service);

        Http::fakeSequence()
            ->push(['error' => 'Insufficient balance']);

        $this->rejectForBalance($order);

        app(SocialOrderProviderService::class)
            ->cancel($order->fresh());

        $fresh = $order->fresh();

        $this->assertSame('cancelled', $fresh->status);
        $this->assertEquals(20000, (float) $fresh->refunded_amount);
        $this->assertEquals(100000, $this->balance($user));

        app(SocialOrderService::class)
            ->refund($fresh);

        $this->assertEquals(100000, $this->balance($user));

        $this->assertSame(
            1,
            $this->transactionCount($order, 'refund')
        );

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        Http::assertSentCount(1);
    }

    public function test_insufficient_customer_balance_rolls_back_order(): void
    {
        [$user, $service] = $this->fixture(5000);

        try {
            $this->placeOrder($user, $service);
            $this->fail('Order must not be accepted.');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertEquals(5000, $this->balance($user));

        $this->assertSame(
            0,
            SocialOrder::where('user_id', $user->id)->count()
        );

        $this->assertSame(
            0,
            WalletTransaction::where('user_id', $user->id)
                ->where('type', 'order')
                ->count()
        );

        Http::assertNothingSent();
    }
}
