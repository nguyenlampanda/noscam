<?php

namespace Tests\Feature\Social;

use App\Models\CustomService;
use App\Models\CustomServiceOrder;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SmsCustomServiceFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createSmsService(int $sellPrice = 50000, int $costPrice = 20000): CustomService
    {
        return CustomService::create([
            'code' => 'SMS-PACK-50K',
            'name' => 'Gói SMS thủ công 50K',
            'platform' => 'sms',
            'sell_price' => $sellPrice,
            'cost_price' => $costPrice,
            'min_quantity' => 1,
            'max_quantity' => 1,
            'is_active' => true,
            'description' => 'Gói SMS thủ công 1 gói / đơn',
        ]);
    }

    private function createWallet(User $user, float $balance): Wallet
    {
        return Wallet::create([
            'user_id' => $user->id,
            'balance' => $balance,
            'total_deposited' => $balance,
            'total_spent' => 0,
            'total_refunded' => 0,
            'currency' => 'VND',
        ]);
    }

    public function test_sms_order_created_pending_without_immediate_wallet_debit_and_requires_consent(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $wallet = $this->createWallet($user, 200000);
        $service = $this->createSmsService(50000, 20000);

        Sanctum::actingAs($user);

        // Missing consent -> 422
        $this->postJson('/api/custom-service-orders', [
            'service_id' => $service->id,
            'target' => '0912345678',
            'quantity' => 1,
            'idempotency_key' => 'idem-sms-consent-001',
            'recipient_consent' => false,
        ])->assertStatus(422);

        // Valid order -> 201, status pending, balance still 200000
        $res = $this->postJson('/api/custom-service-orders', [
            'service_id' => $service->id,
            'target' => '+84912345678',
            'quantity' => 1,
            'idempotency_key' => 'idem-sms-create-001',
            'recipient_consent' => true,
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.target', '0912345678')
            ->assertJsonPath('data.quantity', 1)
            ->assertJsonPath('data.recipient_consent_verified', true);

        $this->assertEquals(200000.0, (float) $wallet->fresh()->balance);
    }

    public function test_sms_anti_abuse_blocks_duplicate_active_recipient_and_excess_24h_orders(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->createWallet($user, 500000);
        $service = $this->createSmsService(50000, 20000);

        Sanctum::actingAs($user);

        $this->postJson('/api/custom-service-orders', [
            'service_id' => $service->id,
            'target' => '0987654321',
            'quantity' => 1,
            'idempotency_key' => 'idem-sms-abuse-001',
            'recipient_consent' => true,
        ])->assertStatus(201);

        // Same recipient while pending -> blocked
        $this->postJson('/api/custom-service-orders', [
            'service_id' => $service->id,
            'target' => '84987654321',
            'quantity' => 1,
            'idempotency_key' => 'idem-sms-abuse-002',
            'recipient_consent' => true,
        ])->assertStatus(422);

        // Complete first order, then create second order -> allowed
        $order = CustomServiceOrder::query()->firstOrFail();
        $order->update(['status' => 'completed', 'completed_at' => now()]);

        $this->postJson('/api/custom-service-orders', [
            'service_id' => $service->id,
            'target' => '0987654321',
            'quantity' => 1,
            'idempotency_key' => 'idem-sms-abuse-003',
            'recipient_consent' => true,
        ])->assertStatus(201);

        // Complete second order, third within 24h for same recipient -> blocked
        CustomServiceOrder::query()->latest('id')->firstOrFail()->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        $this->postJson('/api/custom-service-orders', [
            'service_id' => $service->id,
            'target' => '0987654321',
            'quantity' => 1,
            'idempotency_key' => 'idem-sms-abuse-004',
            'recipient_consent' => true,
        ])->assertStatus(422);
    }

    public function test_admin_activates_sms_order_debits_wallet_and_cancel_refunds(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);
        $wallet = $this->createWallet($customer, 120000);
        $service = $this->createSmsService(50000, 20000);

        $order = CustomServiceOrder::create([
            'code' => 'CS-SMS-TEST-001',
            'user_id' => $customer->id,
            'custom_service_id' => $service->id,
            'platform' => 'sms',
            'service_name' => $service->name,
            'target' => '0911223344',
            'quantity' => 1,
            'unit_price' => 50000,
            'unit_cost' => 20000,
            'sell_amount' => 50000,
            'cost_amount' => 20000,
            'profit_amount' => 30000,
            'refunded_amount' => 0,
            'status' => 'pending',
            'idempotency_key' => 'idem-admin-sms-001',
            'request_hash' => hash('sha256', 'test'),
            'recipient_consent_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        // Activate -> debits 50,000
        $this->patchJson("/api/admin/custom-service-orders/{$order->id}/status", [
            'status' => 'in_progress',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'in_progress');

        $this->assertEquals(70000.0, (float) $wallet->fresh()->balance);

        // Cancel -> refunds 50,000 back to 120,000
        $this->patchJson("/api/admin/custom-service-orders/{$order->id}/status", [
            'status' => 'cancelled',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.refunded_amount', '50000.0000');

        $this->assertEquals(120000.0, (float) $wallet->fresh()->balance);
    }
}
