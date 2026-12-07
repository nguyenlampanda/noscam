<?php

namespace Tests\Feature\Social;

use App\Models\User;
use App\Models\SocialOrder;
use App\Models\SocialService;
use App\Services\Social\SocialOrderProviderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminManualRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function makeOrder(
        string $status = 'in_progress',
        float $refunded = 0
    ): SocialOrder {
        $customer = User::factory()->create();

        $service = SocialService::create([
            'code' => 'MANUAL-REFUND-TEST',
            'platform' => 'instagram',
            'category' => 'followers',
            'name' => 'Manual Refund Test',
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 100000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return SocialOrder::create([
            'code' => 'TEST-MANUAL-REFUND',
            'user_id' => $customer->id,
            'social_service_id' => $service->id,
            'target' => 'https://example.com/test',
            'quantity' => 100,
            'sell_amount' => 70000,
            'cost_amount' => 50000,
            'profit_amount' => 20000,
            'status' => $status,
            'provider_order_id' => 'TEST-468248',
            'attempts' => 1,
            'refunded_amount' => $refunded,
        ]);
    }

    private function loginAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Sanctum::actingAs($admin, ['*']);

        return $admin;
    }

    private function endpoint(SocialOrder $order): string
    {
        return "/api/admin/social/orders/{$order->id}/cancel-manual";
    }

    private function payload(): array
    {
        return [
            'reason' => 'Test manual cancellation and refund',
            'confirmation' => 'CONFIRM_MANUAL_REFUND',
        ];
    }

    public function test_admin_refunds_submitted_order_once(): void
    {
        $order = $this->makeOrder();
        $admin = $this->loginAdmin();

        $this->postJson(
            $this->endpoint($order),
            $this->payload()
        )->assertOk();

        $this->assertSame(
            'cancelled',
            $order->fresh()->status
        );

        $this->assertEquals(
            70000,
            $order->fresh()->refunded_amount
        );

        $this->assertEquals(
            70000,
            DB::table('wallets')
                ->where('user_id', $order->user_id)
                ->value('balance')
        );

        $this->assertDatabaseHas(
            'social_order_admin_closures',
            [
                'social_order_id' => $order->id,
                'admin_id' => $admin->id,
                'status_before' => 'in_progress',
                'status_after' => 'cancelled',
            ]
        );

        $this->postJson(
            $this->endpoint($order),
            $this->payload()
        )->assertStatus(409);

        $this->assertEquals(
            70000,
            DB::table('wallets')
                ->where('user_id', $order->user_id)
                ->value('balance')
        );

        $this->assertEquals(
            1,
            DB::table('social_order_admin_closures')
                ->where('social_order_id', $order->id)
                ->count()
        );

        app(SocialOrderProviderService::class)
            ->sync($order);

        $this->assertSame(
            'cancelled',
            $order->fresh()->status
        );

        Http::assertNothingSent();
    }

    public function test_refunds_only_remaining_amount(): void
    {
        $order = $this->makeOrder('in_progress', 20000);
        $this->loginAdmin();

        $this->postJson(
            $this->endpoint($order),
            $this->payload()
        )->assertOk();

        $this->assertEquals(
            70000,
            $order->fresh()->refunded_amount
        );

        $this->assertEquals(
            50000,
            DB::table('wallets')
                ->where('user_id', $order->user_id)
                ->value('balance')
        );

        Http::assertNothingSent();
    }

    public function test_completed_order_cannot_be_refunded(): void
    {
        $order = $this->makeOrder('completed');
        $this->loginAdmin();

        $this->postJson(
            $this->endpoint($order),
            $this->payload()
        )->assertStatus(409);

        $this->assertSame(
            'completed',
            $order->fresh()->status
        );

        $this->assertEquals(
            0,
            $order->fresh()->refunded_amount
        );
    }

    public function test_confirmation_is_required(): void
    {
        $order = $this->makeOrder();
        $this->loginAdmin();

        $this->postJson(
            $this->endpoint($order),
            ['reason' => 'Test cancellation']
        )->assertStatus(422);

        $this->assertEquals(
            0,
            $order->fresh()->refunded_amount
        );
    }

    public function test_guest_cannot_refund(): void
    {
        $order = $this->makeOrder();

        $this->postJson(
            $this->endpoint($order),
            $this->payload()
        )->assertStatus(401);
    }

    public function test_customer_cannot_refund(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs(
            User::findOrFail($order->user_id),
            ['*']
        );

        $this->postJson(
            $this->endpoint($order),
            $this->payload()
        )->assertStatus(403);

        $this->assertEquals(
            0,
            $order->fresh()->refunded_amount
        );
    }

    public function test_busy_order_cannot_be_refunded(): void
    {
        $order = $this->makeOrder();
        $this->loginAdmin();

        $lock = Cache::lock(
            'social-order-operation-'.$order->id,
            120
        );

        $this->assertTrue($lock->get());

        try {
            $this->postJson(
                $this->endpoint($order),
                $this->payload()
            )->assertStatus(409);

            $this->assertEquals(
                0,
                $order->fresh()->refunded_amount
            );
        } finally {
            $lock->release();
        }
    }
}
