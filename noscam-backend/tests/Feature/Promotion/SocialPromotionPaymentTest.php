<?php

namespace Tests\Feature\Promotion;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\SocialOrder;
use App\Models\SocialService;
use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\PromotionCode;
use App\Models\PromotionRedemption;
use App\Services\Social\SocialOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SocialPromotionPaymentTest extends TestCase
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
            'cost_price_per_1000' => 60000,
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'priority' => 1,
            'is_active' => true,
            'provider_availability' => 'available',
        ]);

        return [$user, $service, $provider];
    }


    private function promotion(array $overrides = []): PromotionCode
    {
        return PromotionCode::create(array_merge([
            'code' => 'TEST10',
            'name' => 'Integration test only',
            'scope' => 'social',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'min_amount' => 10000,
            'max_discount' => 20000,
            'max_total_uses' => 100,
            'max_uses_per_user' => 1,
            'audience' => 'all',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'is_enabled' => true,
        ], $overrides));
    }

    private function order(
        User $user,
        SocialService $service,
        ?string $code = 'TEST10',
        string $key = 'promotion-test-order-001'
    ): SocialOrder {
        return app(SocialOrderService::class)->create(
            $user,
            $service,
            'https://www.tiktok.com/@test/video/123456789',
            200,
            $key,
            promotionCode: $code
        );
    }

    private function balance(User $user): float
    {
        return (float) Wallet::query()
            ->where('user_id', $user->id)
            ->value('balance');
    }

    public function test_discounted_order_debits_net_amount(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $order = $this->order($user, $service);

        $this->assertEquals(18000, $order->fresh()->sell_amount);
        $this->assertEquals(12000, $order->fresh()->cost_amount);
        $this->assertEquals(6000, $order->fresh()->profit_amount);
        $this->assertEquals(82000, $this->balance($user));

        $this->assertDatabaseCount('promotion_redemptions', 1);

        $record = $order->fresh()->promotionRedemption;

        $this->assertNotNull($record);
        $this->assertEquals('TEST10', $record->code_snapshot);
        $this->assertEquals(20000, $record->original_amount);
        $this->assertEquals(2000, $record->discount_amount);
        $this->assertEquals(18000, $record->paid_amount);
    }

    public function test_discounted_order_can_use_exact_net_balance(): void
    {
        [$user, $service] = $this->fixture(18000);

        $this->promotion();

        $order = $this->order($user, $service);

        $this->assertEquals(18000, $order->fresh()->sell_amount);
        $this->assertEquals(0, $this->balance($user));
        $this->assertDatabaseCount('promotion_redemptions', 1);
    }

    public function test_duplicate_request_does_not_debit_twice(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $first = $this->order($user, $service);
        $second = $this->order($user, $service);

        $this->assertEquals($first->id, $second->id);
        $this->assertEquals(82000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 1);
        $this->assertDatabaseCount('promotion_redemptions', 1);
    }

    public function test_insufficient_balance_does_not_consume_code(): void
    {
        [$user, $service] = $this->fixture(17000);

        $this->promotion();

        try {
            $this->order($user, $service);

            $this->fail('Expected insufficient balance rejection');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertEquals(17000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 0);
        $this->assertDatabaseCount('promotion_redemptions', 0);
    }

    public function test_expired_code_does_not_create_order(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion([
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);

        try {
            $this->order($user, $service);

            $this->fail('Expected expired promotion rejection');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Mã đã hết hạn.',
                $e->getMessage()
            );
        }

        $this->assertEquals(100000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 0);
        $this->assertDatabaseCount('promotion_redemptions', 0);
    }

    public function test_order_without_code_is_unchanged(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $order = $this->order($user, $service, null);

        $this->assertEquals(20000, $order->fresh()->sell_amount);
        $this->assertEquals(80000, $this->balance($user));
        $this->assertDatabaseCount('promotion_redemptions', 0);
        $this->assertNull($order->fresh()->promotionRedemption);
    }

    public function test_code_edit_does_not_change_order_history(): void
    {
        [$user, $service] = $this->fixture();

        $promotion = $this->promotion();

        $order = $this->order($user, $service);

        $promotion->update([
            'discount_value' => 20,
            'is_enabled' => false,
        ]);

        $record = $order->fresh()->promotionRedemption;

        $this->assertEquals('TEST10', $record->code_snapshot);
        $this->assertEquals(2000, $record->discount_amount);
        $this->assertEquals(18000, $record->paid_amount);
        $this->assertEquals(18000, $order->fresh()->sell_amount);
    }

    public function test_idempotency_key_cannot_change_promotion(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $this->order($user, $service);

        try {
            $this->order($user, $service, null);

            $this->fail('Expected idempotency conflict');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertEquals(82000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 1);
        $this->assertDatabaseCount('promotion_redemptions', 1);
    }

    public function test_discounted_order_refunds_net_amount_once(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $order = $this->order($user, $service);

        $this->assertEquals(82000, $this->balance($user));

        $engine = app(SocialOrderService::class);

        $engine->refund($order->fresh());
        $engine->refund($order->fresh());

        $this->assertEquals(
            18000,
            $order->fresh()->refunded_amount
        );

        $this->assertEquals(
            100000,
            $this->balance($user)
        );

        $this->assertEquals(
            1,
            WalletTransaction::query()
                ->where('reference_type', SocialOrder::class)
                ->where('reference_id', $order->id)
                ->where('type', 'refund')
                ->count()
        );

        $this->assertDatabaseCount(
            'promotion_redemptions', 1
        );

        $this->assertEquals(
            'TEST10',
            $order->fresh()->promotionRedemption->code_snapshot
        );

        Http::assertNothingSent();
    }

    public function test_cancelled_promotion_usage_is_not_restored(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $order = $this->order($user, $service);

        app(SocialOrderService::class)
            ->refund($order->fresh());

        try {
            $this->order(
                $user,
                $service,
                'TEST10',
                'promotion-test-order-002'
            );

            $this->fail('Expected promotion usage limit');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Bạn đã hết lượt sử dụng mã này.',
                $e->getMessage()
            );
        }

        $this->assertEquals(100000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 1);
        $this->assertDatabaseCount('promotion_redemptions', 1);
    }

    public function test_partial_refund_uses_discounted_amount(): void
    {
        [$user, $service] = $this->fixture();

        $this->promotion();

        $order = $this->order($user, $service);

        $order->remains = 50;
        $order->status = 'partial';
        $order->save();

        $engine = app(SocialOrderService::class);

        $engine->refundPartial($order->fresh());
        $engine->refundPartial($order->fresh());

        $this->assertEquals(
            4500,
            $order->fresh()->refunded_amount
        );

        $this->assertEquals(
            86500,
            $this->balance($user)
        );

        $engine->refund($order->fresh());

        $this->assertEquals(
            18000,
            $order->fresh()->refunded_amount
        );

        $this->assertEquals(
            100000,
            $this->balance($user)
        );

        $this->assertDatabaseCount(
            'promotion_redemptions', 1
        );

        Http::assertNothingSent();
    }

    public function test_changed_promotion_price_rolls_back_payment(): void
    {
        [$user, $service] = $this->fixture();
        $promotion = $this->promotion();

        $engine = app(SocialOrderService::class);

        $quote = $engine->quotePromotion(
            $user, $service, 200, 'TEST10'
        );

        $this->assertEquals(18000, $quote['paid_amount']);

        $promotion->update(['discount_value' => 5]);

        try {
            $engine->create(
                $user,
                $service,
                'https://www.tiktok.com/@test/video/123456789',
                200,
                'promotion-price-lock-test-001',
                promotionCode: 'TEST10',
                expectedPaidAmount: (float) $quote['paid_amount']
            );

            $this->fail('Changed price must be rejected');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Giá thanh toán đã thay đổi. Vui lòng áp dụng lại mã khuyến mãi.',
                $e->getMessage()
            );
        }

        $this->assertEquals(100000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 0);
        $this->assertDatabaseCount('promotion_redemptions', 0);

        $this->assertEquals(0, WalletTransaction::query()
            ->where('type', 'order')->count());
    }

    public function test_confirmed_promotion_price_is_charged_once(): void
    {
        [$user, $service] = $this->fixture();
        $this->promotion();

        $engine = app(SocialOrderService::class);

        $place = fn () => $engine->create(
            $user,
            $service,
            'https://www.tiktok.com/@test/video/123456789',
            200,
            'promotion-price-lock-test-002',
            promotionCode: 'TEST10',
            expectedPaidAmount: 18000
        );

        $first = $place();
        $second = $place();

        $this->assertEquals($first->id, $second->id);
        $this->assertEquals(18000, $first->sell_amount);
        $this->assertEquals(82000, $this->balance($user));
        $this->assertDatabaseCount('social_orders', 1);
        $this->assertDatabaseCount('promotion_redemptions', 1);
    }

}
