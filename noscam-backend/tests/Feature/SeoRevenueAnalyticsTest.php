<?php

namespace Tests\Feature;

use App\Models\DigitalOrder;
use App\Models\SocialOrder;
use App\Models\User;
use App\Models\WalletTopup;
use App\Services\Monitoring\SeoRevenueAnalytics;
use App\Services\Social\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoRevenueAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function customer(
        string $source = 'google_organic',
        int $age = 1
    ): User {
        $user = User::factory()->create([
            'role' => 'user',
            'created_at' => now()->subDays($age),
        ]);

        DB::table('customer_attributions')->insert([
            'user_id' => $user->id,
            'session_hash' => hash('sha256', Str::uuid()),
            'source' => $source,
            'landing_page' => '/tang-follow',
            'first_seen_at' => now()->subDays($age),
            'registered_at' => now()->subDays($age),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_empty_report_is_valid(): void
    {
        $data = app(SeoRevenueAnalytics::class)->summarize(28);

        $this->assertSame(0, $data['registered_customers']);
        $this->assertSame(0.0, $data['net_vnd']);
        $this->assertNull($data['buyer_conversion_pct']);
    }

    public function test_sales_refunds_and_deposits_are_separate(): void
    {
        $user = $this->customer();

        $wallet = app(WalletService::class);

        $wallet->getOrCreate($user);

        $wallet->credit(
            $user, 1000000, 'deposit', WalletTopup::class, 1
        );

        $wallet->credit(
            $user, 100000, 'adjustment', WalletTopup::class, 1
        );

        $wallet->debit(
            $user, 200000, 'order', SocialOrder::class, 1
        );

        $wallet->debit(
            $user, 300000, 'order', DigitalOrder::class, 2
        );

        $wallet->debit(
            $user, 50000, 'order', 'custom_service_order', 3
        );

        $wallet->debit(
            $user, 10000, 'order', 'exchange_campaign', 4
        );

        $wallet->credit(
            $user, 50000, 'refund', SocialOrder::class, 1
        );

        $wallet->credit(
            $user, 10000, 'refund', 'exchange_campaign', 4
        );

        $data = app(SeoRevenueAnalytics::class)->summarize(28);

        $this->assertSame(1, $data['registered_customers']);
        $this->assertSame(1, $data['deposited_customers']);
        $this->assertSame(1, $data['paying_customers']);
        $this->assertSame(1000000.0, $data['deposit_vnd']);
        $this->assertSame(550000.0, $data['gross_vnd']);
        $this->assertSame(50000.0, $data['refund_vnd']);
        $this->assertSame(500000.0, $data['net_vnd']);
        $this->assertSame(100.0, $data['buyer_conversion_pct']);

        $this->assertSame(
            150000.0,
            $data['breakdown']['social']['net_vnd']
        );

        $this->assertSame(
            300000.0,
            $data['breakdown']['digital']['net_vnd']
        );

        $this->assertSame(
            50000.0,
            $data['breakdown']['custom']['net_vnd']
        );
    }

    public function test_excludes_paid_search_and_old_cohorts(): void
    {
        $wallet = app(WalletService::class);

        foreach ([
            $this->customer('paid_search'),
            $this->customer('google'),
            $this->customer('direct'),
            $this->customer('google_organic', 40),
        ] as $user) {
            $wallet->getOrCreate($user);

            $wallet->credit(
                $user, 100000, 'deposit', WalletTopup::class, 1
            );

            $wallet->debit(
                $user, 50000, 'order', SocialOrder::class, 1
            );
        }

        $data = app(SeoRevenueAnalytics::class)->summarize(28);

        $this->assertSame(0, $data['registered_customers']);
        $this->assertSame(0.0, $data['gross_vnd']);
        $this->assertSame(0.0, $data['deposit_vnd']);
    }

    public function test_unattributed_customers_are_excluded(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $wallet = app(WalletService::class);

        $wallet->getOrCreate($user);

        $wallet->credit(
            $user, 100000, 'deposit', WalletTopup::class, 1
        );

        $wallet->debit(
            $user, 50000, 'order', SocialOrder::class, 1
        );

        $data = app(SeoRevenueAnalytics::class)->summarize(28);

        $this->assertSame(0, $data['registered_customers']);
        $this->assertSame(0.0, $data['net_vnd']);
    }

    public function test_confirmed_bank_payment_is_counted(): void
    {
        $user = $this->customer();

        $service = \App\Models\DigitalService::create([
            'code' => 'seo-bank-test',
            'category' => 'account_support',
            'name' => 'SEO bank payment test',
            'pricing_type' => 'fixed',
            'price_vnd' => 150000,
            'platform' => 'facebook',
            'requirements' => [],
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $order = new DigitalOrder();
        $order->user_id = $user->id;
        $order->digital_service_id = $service->id;
        $order->status = 'pending';
        $order->pricing_type = 'fixed';
        $order->amount_vnd = 150000;
        $order->payment_status = 'unpaid';
        $order->request_data = [];
        $order->save();

        $analytics = app(SeoRevenueAnalytics::class);

        $before = $analytics->summarize(28);

        $this->assertSame(0.0, $before['gross_vnd']);
        $this->assertSame(0, $before['paying_customers']);

        \Laravel\Sanctum\Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->postJson(
            "/api/admin/digital/orders/{$order->id}/confirm-bank-payment",
            [
                'bank_reference' => 'SEO-BANK-TEST-001',
                'note' => 'Automated test only',
            ]
        )->assertOk();

        $data = $analytics->summarize(28);

        $this->assertSame(150000.0, $data['gross_vnd']);
        $this->assertSame(150000.0, $data['digital_bank_vnd']);
        $this->assertSame(150000.0, $data['net_vnd']);
        $this->assertSame(1, $data['paying_customers']);
        $this->assertSame(0.0, $data['deposit_vnd']);

        $this->assertDatabaseCount('wallet_transactions', 0);

        $wallet = app(WalletService::class);

        $wallet->getOrCreate($user);

        $wallet->credit(
            $user, 150000, 'deposit', WalletTopup::class, 1
        );

        $wallet->debit(
            $user, 150000, 'order', DigitalOrder::class, $order->id
        );

        $deduplicated = $analytics->summarize(28);

        $this->assertSame(
            150000.0,
            $deduplicated['gross_vnd']
        );

        $this->assertSame(
            0.0,
            $deduplicated['digital_bank_vnd']
        );

        $this->assertSame(
            1,
            $deduplicated['paying_customers']
        );
    }

}
