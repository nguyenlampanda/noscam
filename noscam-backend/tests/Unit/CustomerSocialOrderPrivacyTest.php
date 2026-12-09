<?php

namespace Tests\Unit;

use App\Http\Resources\CustomerSocialOrderResource;
use App\Models\SocialOrder;
use App\Models\SocialService;
use Illuminate\Http\Request;
use Tests\TestCase;

class CustomerSocialOrderPrivacyTest extends TestCase
{
    public function test_customer_resource_does_not_expose_business_data(): void
    {
        $order = new SocialOrder();

        $order->forceFill([
            'id' => 123,
            'code' => 'NS-TEST',
            'social_service_id' => 12,
            'user_id' => 99,
            'social_provider_id' => 6,
            'social_provider_service_id' => 100,
            'provider_order_id' => 'SECRET-ORDER',
            'target' => 'https://example.com/demo',
            'quantity' => 100,
            'sell_amount' => 50000,
            'cost_amount' => 20000,
            'profit_amount' => 30000,
            'status' => 'in_progress',
            'remains' => 30,
            'attempts' => 2,
            'provider_error' => 'SECRET-ERROR',
            'provider_response' => [
                'secret' => 'SECRET-RESPONSE',
            ],
            'idempotency_key' => 'SECRET-IDEMPOTENCY',
            'order_options' => [
                'comments' => 'Customer comment',
                'reaction' => 'LIKE',
                'secret' => 'SECRET-OPTION',
            ],
        ]);

        $service = new SocialService();

        $service->forceFill([
            'id' => 12,
            'name' => 'Customer service',
            'code' => 'TEST',
            'platform' => 'facebook',
            'category' => 'comment',
            'cost_price_per_1000' => 20000,
        ]);

        $order->setRelation('service', $service);

        $data = (new CustomerSocialOrderResource($order))
            ->resolve(Request::create('/'));

        foreach ([
            'user_id',
            'social_provider_id',
            'social_provider_service_id',
            'provider_order_id',
            'cost_amount',
            'profit_amount',
            'provider_error',
            'provider_response',
            'idempotency_key',
            'attempts',
            'provider_balance_snapshot_vnd',
            'provider_balance_snapshot_at',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $data);
        }

        $this->assertSame('NS-TEST', $data['code']);
        $this->assertSame(100, $data['quantity']);
        $this->assertSame(30, $data['remains']);
        $this->assertSame('50000.0000', $data['sell_amount']);

        $this->assertSame(
            'Customer comment',
            $data['order_options']['comments']
        );

        $this->assertSame(
            'LIKE',
            $data['order_options']['reaction']
        );

        $this->assertArrayNotHasKey(
            'secret',
            $data['order_options']
        );

        $this->assertArrayNotHasKey(
            'cost_price_per_1000',
            $data['service']
        );

        $this->assertStringNotContainsString(
            'SECRET-',
            json_encode($data)
        );

        // Admin model serialization remains unchanged.
        $this->assertSame(
            '20000.0000',
            $order->toArray()['cost_amount']
        );

        $this->assertSame(
            '30000.0000',
            $order->toArray()['profit_amount']
        );
    }

    public function test_safe_customer_error_codes(): void
    {
        $cases = [
            ['in_progress', null, null],
            ['failed', 'Invalid URL.', 'invalid_target'],
            ['failed', 'Link không hợp lệ', 'invalid_target'],
            ['cancelled', 'SECRET-PROVIDER', 'order_failed'],
            ['in_progress', 'SECRET-PROVIDER', 'order_review'],
        ];

        foreach ($cases as [$status, $raw, $expected]) {
            $order = new SocialOrder();

            $order->forceFill([
                'status' => $status,
                'provider_error' => $raw,
            ]);

            $data = (new CustomerSocialOrderResource($order))
                ->resolve(Request::create('/'));

            $this->assertSame(
                $expected,
                $data['customer_error_code']
            );

            $this->assertArrayNotHasKey(
                'provider_error',
                $data
            );

            $this->assertStringNotContainsString(
                'SECRET-PROVIDER',
                json_encode($data)
            );
        }
    }

}
