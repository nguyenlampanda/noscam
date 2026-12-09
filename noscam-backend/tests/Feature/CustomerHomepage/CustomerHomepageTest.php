<?php

namespace Tests\Feature\CustomerHomepage;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerHomepageTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/customer/homepage';

    private function customer(string $role = 'user'): User
    {
        return User::factory()->create([
            'username' => 'homepage_'.Str::random(12),
            'role' => $role,
        ]);
    }

    public function test_guest_cannot_access_homepage_data(): void
    {
        $this->getJson(self::API)
            ->assertUnauthorized();
    }

    public function test_admin_cannot_access_customer_homepage(): void
    {
        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(self::API)
            ->assertForbidden();
    }

    public function test_new_customer_has_empty_homepage(): void
    {
        Sanctum::actingAs($this->customer());

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.wallet_balance', 0)
            ->assertJsonPath('data.currency', 'VND')
            ->assertJsonPath('data.active_orders.social', 0)
            ->assertJsonPath('data.active_orders.digital', 0)
            ->assertJsonPath('data.active_orders.custom', 0)
            ->assertJsonCount(0, 'data.recent_social_orders')
            ->assertJsonCount(0, 'data.frequent_services');
    }

    public function test_homepage_does_not_create_wallet(): void
    {
        $user = $this->customer();

        Sanctum::actingAs($user);

        $before = DB::table('wallets')->count();

        $this->getJson(self::API)->assertOk();

        $this->assertSame(
            $before,
            DB::table('wallets')->count()
        );
    }

    public function test_wallet_balance_is_isolated_by_customer(): void
    {
        $owner = $this->customer();
        $other = $this->customer();

        foreach ([
            [$owner, 150000],
            [$other, 999999],
        ] as [$user, $balance]) {
            DB::table('wallets')->insert([
                'user_id' => $user->id,
                'balance' => $balance,
                'total_deposited' => $balance,
                'total_spent' => 0,
                'total_refunded' => 0,
                'currency' => 'VND',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Sanctum::actingAs($owner);

        $this->getJson(
            self::API.'?user_id='.$other->id
        )
            ->assertOk()
            ->assertJsonPath('data.wallet_balance', 150000);
    }

    public function test_homepage_response_is_not_publicly_cached(): void
    {
        Sanctum::actingAs($this->customer());

        $response = $this->getJson(self::API)
            ->assertOk();

        $cache = $response->headers->get('Cache-Control');

        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
    }

    public function test_homepage_does_not_modify_financial_data(): void
    {
        Sanctum::actingAs($this->customer());

        $tables = [
            'wallets',
            'wallet_transactions',
            'wallet_topups',
            'social_orders',
            'digital_orders',
            'custom_service_orders',
        ];

        $before = [];

        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }

        $this->getJson(self::API)->assertOk();

        foreach ($tables as $table) {
            $this->assertSame(
                $before[$table],
                DB::table($table)->count(),
                $table
            );
        }
    }

    public function test_order_overview_is_private(): void
    {
        $owner = $this->customer();
        $other = $this->customer();

        $service = \App\Models\SocialService::create([
            'code' => 'HOME-QA-'.Str::random(10),
            'name' => 'Homepage QA Follow',
            'platform' => 'tiktok',
            'category' => 'follow',
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 50000,
            'is_active' => true,
        ]);

        $create = function ($user, $status) use ($service) {
            return \App\Models\SocialOrder::withoutEvents(
                fn () => \App\Models\SocialOrder::create([
                    'user_id' => $user->id,
                    'social_service_id' => $service->id,
                    'code' => 'NS-QA-'.Str::random(10),
                    'target' => 'https://www.tiktok.com/@private_target',
                    'quantity' => 1000,
                    'sell_amount' => 50000,
                    'cost_amount' => 10000,
                    'profit_amount' => 40000,
                    'status' => $status,
                    'provider_order_id' => 'PRIVATE-PROVIDER',
                    'idempotency_key' => Str::uuid()->toString(),
                ])
            );
        };

        $create($owner, 'completed');
        $create($owner, 'cancelled');
        $active = $create($owner, 'in_progress');
        $foreign = $create($other, 'processing');

        Sanctum::actingAs($owner);

        $response = $this->getJson(
            self::API.'?user_id='.$other->id
        );

        $response->assertOk()
            ->assertJsonPath('data.active_orders.social', 1)
            ->assertJsonCount(3, 'data.recent_social_orders')
            ->assertJsonPath('data.recent_social_orders.0.id', $active->id)
            ->assertJsonCount(1, 'data.frequent_services')
            ->assertJsonPath('data.frequent_services.0.order_count', 2)
            ->assertJsonPath(
                'data.frequent_services.0.latest_order_id',
                $active->id
            );

        $this->assertStringNotContainsString(
            $foreign->code,
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            'PRIVATE-PROVIDER',
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            'private_target',
            $response->getContent()
        );

        foreach ($response->json('data.recent_social_orders') as $row) {
            foreach ([
                'user_id',
                'cost_amount',
                'profit_amount',
                'provider_order_id',
                'idempotency_key',
                'target',
            ] as $field) {
                $this->assertArrayNotHasKey($field, $row);
            }
        }
    }


    public function test_digital_order_counts_are_private(): void
    {
        $owner = $this->customer();
        $other = $this->customer();

        $service = new \App\Models\DigitalService();
        $service->code = 'homepage-digital-'.uniqid();
        $service->name = 'Homepage digital QA';
        $service->category = 'account_support';
        $service->platform = 'facebook';
        $service->pricing_type = 'fixed';
        $service->price_vnd = 300000;
        $service->requirements = [];
        $service->is_active = true;
        $service->sort_order = 0;
        $service->save();

        $create = function ($user, $status) use ($service) {
            $order = new \App\Models\DigitalOrder();
            $order->user_id = $user->id;
            $order->digital_service_id = $service->id;
            $order->pricing_type = 'fixed';
            $order->status = $status;
            $order->payment_status = 'unpaid';
            $order->amount_vnd = 300000;
            $order->request_data = [];
            $order->save();
        };

        $create($owner, 'pending');
        $create($owner, 'completed');
        $create($owner, 'cancelled');
        $create($other, 'pending');

        \Laravel\Sanctum\Sanctum::actingAs($owner);

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.active_orders.digital', 1)
            ->assertJsonPath('data.active_orders.social', 0)
            ->assertJsonPath('data.active_orders.custom', 0);

        $this->assertDatabaseCount('wallet_transactions', 0);
    }


    public function test_custom_order_counts_are_private(): void
    {
        $owner = $this->customer();
        $other = $this->customer();

        $service = \App\Models\CustomService::create([
            'code' => 'HOME-SMS-'.Str::random(10),
            'platform' => 'sms',
            'name' => 'Homepage SMS QA',
            'cost_price' => 20000,
            'sell_price' => 50000,
            'min_quantity' => 1,
            'max_quantity' => 1,
            'is_active' => true,
        ]);

        $create = function ($user, $status) use ($service) {
            return \App\Models\CustomServiceOrder::create([
                'code' => 'CS-QA-'.Str::random(10),
                'user_id' => $user->id,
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
                'status' => $status,
                'idempotency_key' => Str::uuid()->toString(),
                'request_hash' => hash('sha256', Str::random(20)),
                'recipient_consent_at' => now(),
            ]);
        };

        $create($owner, 'pending');
        $create($owner, 'in_progress');
        $create($owner, 'completed');
        $create($owner, 'cancelled');
        $create($other, 'pending');

        \Laravel\Sanctum\Sanctum::actingAs($owner);

        $response = $this->getJson(self::API);

        $response->assertOk()
            ->assertJsonPath('data.active_orders.custom', 2)
            ->assertJsonPath('data.active_orders.digital', 0)
            ->assertJsonPath('data.active_orders.social', 0);

        $this->assertStringNotContainsString(
            '0911223344',
            $response->getContent()
        );

        $this->assertDatabaseCount('wallet_transactions', 0);
    }

}
