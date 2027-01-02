<?php

namespace Tests\Feature\Digital;

use App\Models\DigitalOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Services\DigitalResourceCheckout;
use App\Services\DigitalResourceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DigitalResourceCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = DigitalResourceProvider::BASE;

    private User $customer;

    private int $resource;

    private int $service;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.trungtammmo_resources.key' => 'test-only', 'services.trungtammmo_resources.purchases_enabled' => true]);
        $this->resource = DB::table('digital_provider_resources')->insertGetId([
            'provider' => 'trungtammmo', 'product_id' => 'demo-license', 'name' => 'Demo commercial license', 'category' => 'software', 'cost_vnd' => 100000, 'stock' => 5, 'available' => true, 'requires_note' => false, 'synced_at' => now(), 'sell_vnd' => 300000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->putJson("/api/admin/digital/resources/{$this->resource}/publication", ['published' => true, 'resale_authorized' => true])->assertOk();
        $this->service = DB::table('digital_services')->where('provider_resource_id', $this->resource)->value('id');
        $this->customer = User::factory()->create(['role' => 'user']);
        Wallet::create(['user_id' => $this->customer->id, 'balance' => 500000, 'total_deposited' => 500000, 'total_spent' => 0, 'total_refunded' => 0, 'currency' => 'VND']);
        Sanctum::actingAs($this->customer);
        $this->payload = ['service_id' => $this->service, 'idempotency_key' => 'test-one', 'expected_price' => 300000];
    }

    private function createOrder(): DigitalOrder
    {
        $id = $this->postJson('/api/digital/resources/checkout', $this->payload)->assertCreated()->assertJsonPath('data.resource_state', 'queued')->json('data.id');

        return DigitalOrder::findOrFail($id);
    }

    private function fakeSupplier(array $purchase, int $status = 200, ?array $lookup = null, int $livePrice = 100000, int $balance = 500000): void
    {
        Http::fake(function ($request) use ($purchase, $status, $lookup, $livePrice, $balance) {
            if (str_starts_with($request->url(), self::BASE.'/product')) {
                return Http::response(['success' => true, 'live' => true, 'sales_open' => true, 'data' => ['product_id' => 'demo-license', 'name' => 'Demo commercial license', 'price' => $livePrice, 'currency' => 'VND', 'sellable' => true, 'in_stock' => true, 'requires_note' => false]]);
            }
            if ($request->url() === self::BASE.'/balance') {
                return Http::response(['success' => true, 'balance' => $balance, 'currency' => 'VND']);
            }
            if ($request->method() === 'POST' && $request->url() === self::BASE.'/order') {
                return Http::response($purchase, $status);
            }
            if ($request->method() === 'GET' && str_starts_with($request->url(), self::BASE.'/order?')) {
                return Http::response($lookup ?? ['success' => false, 'code' => 'ORDER_NOT_FOUND'], $lookup ? 200 : 404);
            }
            throw new \RuntimeException('Unexpected mocked request');
        });
    }

    private function supplierOrder(string $status, ?string $delivery = null): array
    {
        return ['success' => true, 'data' => ['order_code' => 'TN-TEST', 'product_id' => 'demo-license', 'price' => 100000, 'currency' => 'VND', 'status' => $status, 'delivery_content' => $delivery]];
    }

    public function test_key_change_blocked_after_purchases_disabled_if_an_order_is_pending(): void
    {
        $this->createOrder();
        config(['services.trungtammmo_resources.purchases_enabled' => false]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/admin/digital/resources/configuration')->assertOk()->assertJsonPath('can_change_key', false);
        $this->putJson('/api/admin/digital/resources/configuration', ['api_key' => 'fixture-new-key'])->assertConflict();
    }

    public function test_out_of_stock_visible_and_purchase_blocked_then_stock_returns(): void
    {
        DB::table('digital_provider_resources')->where('id', $this->resource)->update(['available' => false, 'stock' => 0]);
        $this->getJson('/api/digital/services')->assertOk()->assertJsonPath('data.0.availability', 'out_of_stock')->assertJsonPath('data.0.price_vnd', 300000)->assertJsonMissingPath('data.0.cost_vnd');
        $this->getJson('/api/digital/services/'.$this->service)->assertOk()->assertJsonPath('data.availability', 'out_of_stock');
        $this->postJson('/api/digital/resources/checkout', $this->payload)->assertUnprocessable();
        $this->assertDatabaseCount('wallet_transactions', 0);
        DB::table('digital_provider_resources')->where('id', $this->resource)->update(['available' => true, 'stock' => 5]);
        $this->getJson('/api/digital/services')->assertJsonPath('data.0.availability', 'available');
    }

    public function test_checkout_debits_once_and_delivers_only_to_owner(): void
    {
        $this->fakeSupplier($this->supplierOrder('completed', 'demo-license-delivery'));
        $order = $this->createOrder();
        $this->postJson('/api/digital/resources/checkout', $this->payload)->assertCreated()->assertJsonPath('data.id', $order->id);
        $this->assertDatabaseCount('wallet_transactions', 1);
        app(DigitalResourceCheckout::class)->process($order->id);
        app(DigitalResourceCheckout::class)->process($order->id);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->hasHeader('Idempotency-Key', $order->resource_request_key) && $r['max_price'] === 100000);
        Http::assertSentCount(3);
        $this->assertEquals('completed', $order->fresh()->status);
        $this->assertNotSame('demo-license-delivery', DB::table('digital_orders')->where('id', $order->id)->value('resource_delivery'));
        $this->getJson('/api/digital/orders/'.$order->id)->assertOk()->assertJsonPath('resource_delivery', 'demo-license-delivery');
        $this->getJson('/api/digital/orders')->assertJsonMissing(['resource_delivery' => 'demo-license-delivery']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/digital/orders/'.$order->id)->assertNotFound();
    }

    public function test_definitive_rejection_refunds_once(): void
    {
        $this->fakeSupplier(['success' => false, 'code' => 'OUT_OF_STOCK'], 409);
        $order = $this->createOrder();
        app(DigitalResourceCheckout::class)->process($order->id);
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertDatabaseHas('digital_orders', ['id' => $order->id, 'status' => 'cancelled', 'payment_status' => 'refunded']);
        $this->assertDatabaseHas('wallets', ['user_id' => $this->customer->id, 'balance' => 500000]);
        $this->assertDatabaseCount('wallet_transactions', 2);
        Http::assertSentCount(3);
    }

    public function test_ambiguous_failure_looks_up_without_second_post_and_refunds_only_on_confirmation(): void
    {
        $this->fakeSupplier(['success' => false, 'code' => 'INTERNAL'], 500, $this->supplierOrder('refunded'));
        $order = $this->createOrder();
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertEquals('unknown', $order->fresh()->resource_state);
        $this->assertDatabaseCount('wallet_transactions', 1);
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertEquals('refunded', $order->fresh()->payment_status);
        $this->assertDatabaseCount('wallet_transactions', 2);
        Http::assertSentCount(4);
    }

    public function test_price_increase_or_insufficient_supplier_balance_never_calls_purchase(): void
    {
        $this->fakeSupplier([], livePrice: 101000);
        $order = $this->createOrder();
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertEquals('refunded', $order->fresh()->payment_status);
        Http::assertSentCount(1);
    }

    public function test_processing_order_later_delivers_and_manual_cancel_blocked(): void
    {
        $this->fakeSupplier($this->supplierOrder('processing'), lookup: $this->supplierOrder('completed', 'demo-delivery'));
        $order = $this->createOrder();
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertEquals('processing', $order->fresh()->resource_state);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->patchJson('/api/admin/digital/orders/'.$order->id.'/status', ['status' => 'cancelled'])->assertUnprocessable();
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertEquals('completed', $order->fresh()->status);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_stale_price_and_old_checkout_endpoint_blocked(): void
    {
        DB::table('digital_provider_resources')->where('id', $this->resource)->update(['synced_at' => now()->subMinutes(16)]);
        $this->getJson('/api/digital/services')->assertJsonPath('data.0.availability', 'unavailable');
        $this->postJson('/api/digital/resources/checkout', $this->payload)->assertUnprocessable();
        $this->postJson('/api/digital/orders', ['service_id' => $this->service, 'idempotency_key' => 'old', 'request_data' => ['zalo_phone' => '0900000000']])->assertUnprocessable();
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_zero_source_balance_refunds_without_purchase(): void
    {
        $this->fakeSupplier([], balance: 0);
        $order = $this->createOrder();
        app(DigitalResourceCheckout::class)->process($order->id);
        $this->assertEquals('refunded', $order->fresh()->payment_status);
        Http::assertSentCount(2);
    }

    public function test_unknown_order_not_found_remains_pending_and_admin_can_reconcile_without_repurchase(): void
    {
        $this->fakeSupplier(['success' => false, 'code' => 'INTERNAL'], 500);
        $order = $this->createOrder();
        app(DigitalResourceCheckout::class)->process($order->id);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson('/api/admin/digital/orders/'.$order->id.'/reconcile-resource')->assertOk()->assertJsonPath('data.resource_state', 'unknown');
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSentCount(4);
    }

    public function test_admin_can_publish_out_of_stock_product_without_opening_purchase(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->putJson('/api/admin/digital/resources/'.$this->resource.'/publication', ['published' => false])->assertOk();
        DB::table('digital_provider_resources')->where('id', $this->resource)->update(['available' => false, 'stock' => 0]);
        $this->putJson('/api/admin/digital/resources/'.$this->resource.'/publication', ['published' => true])->assertUnprocessable();
        $this->putJson('/api/admin/digital/resources/'.$this->resource.'/publication', ['published' => true, 'resale_authorized' => true])->assertOk();
        $this->getJson('/api/digital/services')->assertJsonPath('data.0.availability', 'out_of_stock');
    }
}
