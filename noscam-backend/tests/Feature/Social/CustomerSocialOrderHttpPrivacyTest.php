<?php

namespace Tests\Feature\Social;

use App\Models\User;
use App\Models\SocialOrder;
use App\Models\SocialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerSocialOrderHttpPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create([
            'username' => 'qa_' . Str::lower(Str::random(12)),
            'role' => 'user',
        ]);
    }

    private function order(User $user): SocialOrder
    {
        $service = SocialService::create([
            'code' => 'QA-' . Str::random(12),
            'platform' => 'tiktok',
            'category' => 'comment',
            'name' => 'QA Customer Service',
            'min_quantity' => 1,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 100000,
            'is_active' => true,
        ]);

        return SocialOrder::create([
            'code' => 'NS-QA-' . Str::random(12),
            'user_id' => $user->id,
            'social_service_id' => $service->id,
            'target' => 'https://www.tiktok.com/@qa_demo/video/123',
            'quantity' => 100,
            'sell_amount' => 10000,
            'cost_amount' => 4000,
            'profit_amount' => 6000,
            'status' => 'in_progress',
            'provider_order_id' => 'PRIVATE-PROVIDER-ID',
            'provider_error' => 'PRIVATE-PROVIDER-ERROR',
            'provider_response' => [
                'internal' => 'PRIVATE-PROVIDER-RESPONSE',
            ],
            'order_options' => [
                'comments' => "Customer comment 1\nCustomer comment 2",
                'reaction' => 'LIKE',
                'internal' => 'PRIVATE-OPTION',
            ],
            'idempotency_key' => Str::uuid()->toString(),
        ]);
    }

    private function assertPrivateFieldsHidden(array $data): void
    {
        foreach ([
            'user_id',
            'cost_amount',
            'profit_amount',
            'social_provider_id',
            'social_provider_service_id',
            'provider_order_id',
            'provider_error',
            'provider_response',
            'provider_balance_snapshot_vnd',
            'provider_balance_snapshot_at',
            'idempotency_key',
            'attempts',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $data);
        }

        $this->assertStringNotContainsString(
            'PRIVATE-',
            json_encode($data)
        );
    }

    public function test_guest_cannot_read_order_list(): void
    {
        $this->getJson('/api/social/orders')
            ->assertUnauthorized();
    }

    public function test_guest_cannot_read_order_detail(): void
    {
        $order = $this->order($this->customer());

        $this->getJson("/api/social/orders/{$order->id}")
            ->assertUnauthorized();
    }

    public function test_customer_only_receives_own_orders(): void
    {
        $customer = $this->customer();
        $own = $this->order($customer);
        $other = $this->order($this->customer());

        Sanctum::actingAs($customer);

        $response = $this->getJson('/api/social/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('total', 1)
            ->assertJsonMissing(['code' => $other->code]);

        $this->assertPrivateFieldsHidden(
            $response->json('data.0')
        );
    }

    public function test_customer_cannot_read_another_customers_order(): void
    {
        $order = $this->order($this->customer());

        Sanctum::actingAs($this->customer());

        $this->getJson("/api/social/orders/{$order->id}")
            ->assertNotFound();
    }

    public function test_order_detail_preserves_customer_data_only(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        Sanctum::actingAs($customer);

        $response = $this->getJson(
            "/api/social/orders/{$order->id}"
        )
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.code', $order->code)
            ->assertJsonPath('data.quantity', 100)
            ->assertJsonPath('data.sell_amount', '10000.0000')
            ->assertJsonPath(
                'data.customer_error_code',
                'order_review'
            )
            ->assertJsonPath(
                'data.order_options.comments',
                "Customer comment 1\nCustomer comment 2"
            )
            ->assertJsonPath(
                'data.service.id',
                $order->social_service_id
            );

        $data = $response->json('data');

        $this->assertPrivateFieldsHidden($data);

        $this->assertArrayNotHasKey(
            'internal',
            $data['order_options']
        );
    }

    public function test_guest_cannot_create_order(): void
    {
        $this->postJson('/api/social/orders', [])
            ->assertUnauthorized();
    }

    public function test_invalid_order_request_is_rejected(): void
    {
        Sanctum::actingAs($this->customer());

        $this->postJson('/api/social/orders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'service_id',
                'target',
                'quantity',
                'idempotency_key',
            ]);
    }

    private function validOrderPayload(SocialOrder $order): array
    {
        return [
            'service_id' => $order->social_service_id,
            'target' => $order->target,
            'quantity' => $order->quantity,
            'idempotency_key' => Str::uuid()->toString(),
        ];
    }

    public function test_successful_creation_hides_provider_data(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        Sanctum::actingAs($customer);

        $this->mock(
            \App\Services\Social\SocialOrderService::class,
            function ($mock) use ($order) {
                $mock->shouldReceive('create')
                    ->once()
                    ->andReturn($order);
            }
        );

        $response = $this->postJson(
            '/api/social/orders',
            $this->validOrderPayload($order)
        )
            ->assertCreated()
            ->assertJsonPath('data.id', $order->id);

        $this->assertPrivateFieldsHidden(
            $response->json('data')
        );
    }

    public function test_internal_creation_error_is_sanitized(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        Sanctum::actingAs($customer);

        $this->mock(
            \App\Services\Social\SocialOrderService::class,
            function ($mock) {
                $mock->shouldReceive('create')
                    ->once()
                    ->andThrow(
                        new \RuntimeException(
                            'PRIVATE-PROVIDER-ERROR VietnamFB'
                        )
                    );
            }
        );

        $response = $this->postJson(
            '/api/social/orders',
            $this->validOrderPayload($order)
        )->assertStatus(503);

        $this->assertStringNotContainsString(
            'PRIVATE-PROVIDER',
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            'VietnamFB',
            $response->getContent()
        );
    }

    public function test_known_validation_error_is_preserved(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        Sanctum::actingAs($customer);

        $this->mock(
            \App\Services\Social\SocialOrderService::class,
            function ($mock) {
                $mock->shouldReceive('create')
                    ->once()
                    ->andThrow(
                        new \RuntimeException(
                            'Dịch vụ hiện đang tạm ngưng.'
                        )
                    );
            }
        );

        $this->postJson(
            '/api/social/orders',
            $this->validOrderPayload($order)
        )
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Dịch vụ hiện đang tạm ngưng.'
            );
    }

}
