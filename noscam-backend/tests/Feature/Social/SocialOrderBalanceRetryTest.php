<?php

namespace Tests\Feature\Social;

use App\Models\SocialOrder;
use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use App\Models\User;
use App\Services\Social\SocialOrderProviderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SocialOrderBalanceRetryTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(string $driver = 'vietnamfb_v2'): SocialOrder
    {
        $user = User::factory()->create();

        $service = SocialService::create([
            'code' => 'TEST-V2-SUBMIT',
            'platform' => 'instagram',
            'category' => 'followers',
            'name' => 'Test V2 Followers',
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 100000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $provider = SocialProvider::create([
            'name' => 'VietnamFB V2 Test',
            'slug' => 'vietnamfb-v2-submit-test',
            'driver' => $driver,
            'api_url' => 'https://provider.example/api/v2',
            'api_key' => 'fake-test-key',
            'status' => 'active',
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
        ]);

        $mapping = SocialProviderService::create([
            'social_provider_id' => $provider->id,
            'social_service_id' => $service->id,
            'provider_service_id' => '12',
            'provider_service_name' => 'Test V2 Service',
            'cost_price_per_1000' => 2.5,
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'is_active' => true,
        ]);

        return SocialOrder::create([
            'code' => 'TEST-V2-ORDER',
            'user_id' => $user->id,
            'social_service_id' => $service->id,
            'social_provider_id' => $provider->id,
            'social_provider_service_id' => $mapping->id,
            'target' => 'https://example.com/profile',
            'quantity' => 200,
            'sell_amount' => 20000,
            'cost_amount' => 500,
            'profit_amount' => 19500,
            'status' => 'pending',
            'attempts' => 0,
            'refunded_amount' => 0,
        ]);
    }


    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function submitExpectFailure(
        SocialOrder $order
    ): void {
        try {
            app(SocialOrderProviderService::class)
                ->submit($order);
        } catch (RuntimeException $e) {
            return;
        }

        $this->fail('Expected submission failure.');
    }

    public function test_confirmed_balance_rejection_can_retry_until_success(): void
    {
        Http::fakeSequence()
            ->push(['error' => 'Insufficient balance'])
            ->push(['error' => 'Insufficient balance'])
            ->push(['order' => 987654]);

        $order = $this->makeOrder();

        $this->submitExpectFailure($order);

        $fresh = $order->fresh();

        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->provider_order_id);
        $this->assertSame(1, (int) $fresh->attempts);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        $this->assertStringStartsWith(
            '[confirmed_insufficient_balance]',
            $fresh->provider_error
        );

        $this->submitExpectFailure($fresh);

        $fresh = $order->fresh();

        $this->assertSame('pending', $fresh->status);
        $this->assertSame(2, (int) $fresh->attempts);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        $this->assertStringStartsWith(
            '[confirmed_insufficient_balance]',
            $fresh->provider_error
        );

        app(SocialOrderProviderService::class)
            ->submit($fresh);

        $fresh = $order->fresh();

        $this->assertSame('processing', $fresh->status);
        $this->assertSame('987654', $fresh->provider_order_id);
        $this->assertSame(3, (int) $fresh->attempts);
        $this->assertNull($fresh->provider_error);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        app(SocialOrderProviderService::class)
            ->submit($fresh);

        Http::assertSentCount(3);
    }


    public function test_sub24h_full_balance_message_can_retry(): void
    {
        $this->assertFullBalanceMessageCanRetry(
            'Số dư tài khoản không đủ để thực hiện giao dịch'
        );
    }

    public function test_bln_full_balance_message_can_retry(): void
    {
        $this->assertFullBalanceMessageCanRetry(
            'Your balance is insufficient for this transaction.'
        );
    }

    private function assertFullBalanceMessageCanRetry(
        string $message
    ): void {
        Http::fakeSequence()
            ->push(['error' => $message])
            ->push(['order' => 987656]);

        $order = $this->makeOrder();

        $this->submitExpectFailure($order);

        $fresh = $order->fresh();

        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->provider_order_id);
        $this->assertSame(1, (int) $fresh->attempts);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        $this->assertStringStartsWith(
            '[confirmed_insufficient_balance]',
            $fresh->provider_error
        );

        app(SocialOrderProviderService::class)->submit($fresh);

        $fresh = $order->fresh();

        $this->assertSame('processing', $fresh->status);
        $this->assertSame('987656', $fresh->provider_order_id);
        $this->assertSame(2, (int) $fresh->attempts);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        app(SocialOrderProviderService::class)->submit($fresh);

        Http::assertSentCount(2);
    }

    public function test_balance_message_with_http_500_is_not_confirmed(): void
    {
        Http::fake([
            '*' => Http::response([
                'error' => 'Your balance is insufficient for this transaction.',
            ], 500),
        ]);

        $order = $this->makeOrder();

        $this->submitExpectFailure($order);

        $fresh = $order->fresh();

        $this->assertFalse(str_starts_with(
            (string) $fresh->provider_error,
            '[confirmed_insufficient_balance]'
        ));

        $this->submitExpectFailure($fresh);

        Http::assertSentCount(1);
    }

    public function test_balance_message_with_order_id_is_not_confirmed(): void
    {
        Http::fake([
            '*' => Http::response([
                'error' => 'Your balance is insufficient for this transaction.',
                'order' => 987657,
            ]),
        ]);

        $order = $this->makeOrder();

        $this->submitExpectFailure($order);

        $fresh = $order->fresh();

        $this->assertFalse(str_starts_with(
            (string) $fresh->provider_error,
            '[confirmed_insufficient_balance]'
        ));

        $this->submitExpectFailure($fresh);

        Http::assertSentCount(1);
    }


    public function test_sub24h_driver_balance_rejection(): void
    {
        $this->assertDriverBalanceRejection(
            'subs24h',
            'Số dư tài khoản không đủ để thực hiện giao dịch'
        );
    }

    public function test_bln_v2_driver_balance_rejection(): void
    {
        $this->assertDriverBalanceRejection(
            'bufflikenhanh_v2',
            'Your balance is insufficient for this transaction.'
        );
    }

    private function assertDriverBalanceRejection(
        string $driver,
        string $message
    ): void {
        Http::preventStrayRequests();

        Http::fakeSequence()
            ->push(['error' => $message])
            ->push(['order' => 987658]);

        $order = $this->makeOrder($driver);

        $this->submitExpectFailure($order);

        $fresh = $order->fresh();

        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->provider_order_id);
        $this->assertSame(1, (int) $fresh->attempts);

        $this->assertStringStartsWith(
            '[confirmed_insufficient_balance]',
            $fresh->provider_error
        );

        app(SocialOrderProviderService::class)->submit($fresh);

        $fresh = $order->fresh();

        $this->assertSame('processing', $fresh->status);
        $this->assertSame('987658', $fresh->provider_order_id);
        $this->assertSame(2, (int) $fresh->attempts);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        app(SocialOrderProviderService::class)->submit($fresh);

        Http::assertSentCount(2);
    }

    public function test_cron_retries_confirmed_balance_rejection(): void
    {
        Http::fake(function ($request) {
            $action = $request['action'] ?? null;

            if ($action === 'add') {
                return Http::response([
                    'order' => 987655,
                ]);
            }

            if ($action === 'status') {
                return Http::response([
                    'status' => 'Processing',
                    'start_count' => 0,
                    'remains' => 200,
                    'charge' => 500,
                ]);
            }

            return Http::response([
                'balance' => 1000000,
                'currency' => 'VND',
            ]);
        });

        $order = $this->makeOrder();

        $order->forceFill([
            'attempts' => 1,
            'provider_error' =>
                '[confirmed_insufficient_balance] Insufficient balance',
        ])->save();

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        $fresh = $order->fresh();

        $this->assertSame('987655', $fresh->provider_order_id);
        $this->assertSame(2, (int) $fresh->attempts);
        $this->assertEquals(0, (float) $fresh->refunded_amount);

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        $adds = Http::recorded()->filter(
            fn ($pair) =>
                ($pair[0]['action'] ?? null) === 'add'
        );

        $this->assertCount(1, $adds);
    }

    public function test_cron_does_not_retry_uncertain_timeout(): void
    {
        Http::fake();

        $order = $this->makeOrder();

        $order->forceFill([
            'attempts' => 1,
            'provider_error' => '[timeout] Simulated timeout',
        ])->save();

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        Http::assertNothingSent();

        $this->assertSame(1, (int) $order->fresh()->attempts);
        $this->assertNull($order->fresh()->provider_order_id);
    }

    public function test_timeout_after_balance_retry_stops_future_retries(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Simulated timeout');
        });

        $order = $this->makeOrder();

        $order->forceFill([
            'attempts' => 1,
            'provider_error' =>
                '[confirmed_insufficient_balance] Insufficient balance',
        ])->save();

        try {
            app(SocialOrderProviderService::class)
                ->submit($order);
        } catch (\Throwable $e) {
            // Ambiguous provider result.
        }

        $fresh = $order->fresh();

        $this->assertSame(2, (int) $fresh->attempts);
        $this->assertNull($fresh->provider_order_id);

        $this->assertFalse(
            str_starts_with(
                (string) $fresh->provider_error,
                '[confirmed_insufficient_balance]'
            )
        );

        $this->submitExpectFailure($fresh);

        $this->assertSame(2, (int) $order->fresh()->attempts);
    }

    public function test_cancelled_order_is_not_retried(): void
    {
        Http::fake();

        $order = $this->makeOrder();

        $order->forceFill([
            'status' => 'cancelled',
            'attempts' => 1,
            'provider_error' =>
                '[confirmed_insufficient_balance] Insufficient balance',
        ])->save();

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_refunded_order_is_not_retried(): void
    {
        Http::fake();

        $order = $this->makeOrder();

        $order->forceFill([
            'attempts' => 1,
            'refunded_amount' => 20000,
            'provider_error' =>
                '[confirmed_insufficient_balance] Insufficient balance',
        ])->save();

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_unconfirmed_balance_message_is_not_retried(): void
    {
        Http::fake();

        $order = $this->makeOrder();

        $order->forceFill([
            'attempts' => 1,
            'provider_error' =>
                '[insufficient_balance] Insufficient balance',
        ])->save();

        $this->artisan('social:process-orders', [
            '--limit' => 50,
        ])->assertExitCode(0);

        Http::assertNothingSent();
    }
}
