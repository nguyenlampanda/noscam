<?php

namespace Tests\Feature\CustomerAnalytics;

use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Social\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerSpendingTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/customer/spending-analytics';

    private function customer(string $role = 'user'): User
    {
        return User::factory()->create([
            'username' => 'spend_'.Str::random(12),
            'role' => $role,
        ]);
    }

    public function test_guest_is_denied(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
    }

    public function test_admin_is_denied(): void
    {
        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(self::API)->assertForbidden();
    }

    public function test_empty_account_returns_zero(): void
    {
        Sanctum::actingAs($this->customer());

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 0)
            ->assertJsonPath('data.summary.wallet_spending', 0)
            ->assertJsonPath('data.summary.wallet_refunds', 0)
            ->assertJsonPath('data.summary.total_orders', 0)
            ->assertJsonCount(0, 'data.daily');
    }

    public function test_financial_totals_are_isolated(): void
    {
        $user = $this->customer();
        $other = $this->customer();

        $wallet = app(WalletService::class);

        $wallet->credit($user, 100000, 'deposit');
        $wallet->credit($user, 5000, 'adjustment');
        $wallet->debit($user, 60000, 'order');
        $wallet->credit($user, 20000, 'refund');
        $wallet->debit($user, 3000, 'adjustment');

        $wallet->credit($other, 900000, 'deposit');
        $wallet->debit($other, 500000, 'order');

        Sanctum::actingAs($user);

        $this->getJson(self::API.'?period=all')
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 100000)
            ->assertJsonPath('data.summary.wallet_spending', 60000)
            ->assertJsonPath('data.summary.wallet_refunds', 20000)
            ->assertJsonPath('data.summary.net_wallet_spending', 40000)
            ->assertJsonPath('data.summary.adjustments_credit', 5000)
            ->assertJsonPath('data.summary.adjustments_debit', 3000)
            ->assertJsonCount(1, 'data.daily')
            ->assertJsonPath('data.daily.0.spending', 60000);
    }

    public function test_date_filter_excludes_old_transactions(): void
    {
        $user = $this->customer();

        $wallet = app(WalletService::class);

        $old = $wallet->credit($user, 50000, 'deposit');

        WalletTransaction::whereKey($old->id)->update([
            'created_at' => now()->subDays(40),
        ]);

        $wallet->credit($user, 20000, 'deposit');

        Sanctum::actingAs($user);

        $this->getJson(self::API.'?period=30d')
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 20000);

        $this->getJson(self::API.'?period=all')
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 70000);
    }

    public function test_refund_can_exceed_spending_in_period(): void
    {
        $user = $this->customer();

        app(WalletService::class)
            ->credit($user, 25000, 'refund');

        Sanctum::actingAs($user);

        $this->getJson(self::API.'?period=today')
            ->assertOk()
            ->assertJsonPath('data.summary.net_wallet_spending', -25000);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        Sanctum::actingAs($this->customer());

        $this->getJson(self::API.'?period=invalid')
            ->assertUnprocessable();

        $this->getJson(self::API.'?period=custom')
            ->assertUnprocessable();

        $this->getJson(
            self::API.'?period=custom&from=2026-12-09&to=2026-12-01'
        )->assertUnprocessable();
    }

    public function test_requested_user_id_cannot_change_owner(): void
    {
        $user = $this->customer();
        $other = $this->customer();

        app(WalletService::class)
            ->credit($other, 999999, 'deposit');

        Sanctum::actingAs($user);

        $this->getJson(self::API.'?user_id='.$other->id)
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 0);
    }

    public function test_analytics_does_not_modify_financial_data(): void
    {
        $user = $this->customer();

        $wallet = app(WalletService::class);

        $wallet->credit($user, 100000, 'deposit');

        $before = $wallet->getOrCreate($user)->balance;

        Sanctum::actingAs($user);

        $this->getJson(self::API)->assertOk();
        $this->getJson(self::API)->assertOk();

        $this->assertEquals(
            $before,
            $wallet->getOrCreate($user)->balance
        );

        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_vietnam_day_boundary(): void
    {
        $user = $this->customer();
        $wallet = app(WalletService::class);

        $before = $wallet->credit(
            $user, 10000, 'deposit'
        );

        $first = $wallet->credit(
            $user, 20000, 'deposit'
        );

        $last = $wallet->credit(
            $user, 30000, 'deposit'
        );

        $after = $wallet->credit(
            $user, 40000, 'deposit'
        );

        WalletTransaction::whereKey($before->id)->update([
            'created_at' => '2026-11-19 16:59:59',
        ]);

        WalletTransaction::whereKey($first->id)->update([
            'created_at' => '2026-11-19 17:00:00',
        ]);

        WalletTransaction::whereKey($last->id)->update([
            'created_at' => '2026-11-20 16:59:59',
        ]);

        WalletTransaction::whereKey($after->id)->update([
            'created_at' => '2026-11-20 17:00:00',
        ]);

        Sanctum::actingAs($user);

        $this->getJson(
            self::API
            .'?period=custom&from=2026-11-20&to=2026-11-20'
        )
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 50000)
            ->assertJsonPath('data.period.from', '2026-11-20')
            ->assertJsonPath('data.period.to', '2026-11-20')
            ->assertJsonPath(
                'data.period.timezone',
                'Asia/Ho_Chi_Minh'
            )
            ->assertJsonCount(1, 'data.daily')
            ->assertJsonPath('data.daily.0.date', '2026-11-20');
    }

    public function test_fractional_wallet_amounts(): void
    {
        $user = $this->customer();
        $wallet = app(WalletService::class);

        $wallet->credit($user, 100000, 'deposit');
        $wallet->debit($user, 12500.125, 'order');
        $wallet->credit($user, 2500.0125, 'refund');

        Sanctum::actingAs($user);

        $this->getJson(self::API.'?period=all')
            ->assertOk()
            ->assertJsonPath(
                'data.summary.total_spending',
                12500.125
            )
            ->assertJsonPath(
                'data.summary.net_spending',
                10000.1125
            );
    }

    public function test_csv_guest_is_denied(): void
    {
        $this->getJson(self::API.'/export')
            ->assertUnauthorized();
    }

    public function test_csv_admin_is_denied(): void
    {
        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(self::API.'/export')
            ->assertForbidden();
    }

    public function test_csv_only_exports_own_transactions(): void
    {
        $user = $this->customer();
        $other = $this->customer();

        $wallet = app(WalletService::class);

        $wallet->credit($user, 123456, 'deposit');
        $wallet->debit($user, 23456, 'order');
        $wallet->credit($other, 987654, 'deposit');

        Sanctum::actingAs($user);

        $response = $this->get(
            self::API.'/export?period=all&user_id='.$other->id
        );

        $response->assertOk();

        $csv = $response->streamedContent();

        $this->assertStringContainsString('123456', $csv);
        $this->assertStringContainsString('23456', $csv);
        $this->assertStringNotContainsString('987654', $csv);
        $this->assertStringNotContainsString(
            $other->username,
            $csv
        );

        $this->assertStringStartsWith(
            "\xEF\xBB\xBF",
            $csv
        );

        $this->assertDatabaseCount('wallet_transactions', 3);
    }

    public function test_csv_rejects_invalid_date_range(): void
    {
        Sanctum::actingAs($this->customer());

        $this->getJson(
            self::API.'/export?period=custom'
            .'&from=2026-11-20&to=2026-11-01'
        )->assertUnprocessable();
    }

    public function test_csv_excludes_transactions_outside_period(): void
    {
        $user = $this->customer();
        $wallet = app(WalletService::class);

        $old = $wallet->credit($user, 111111, 'deposit');
        $new = $wallet->credit($user, 222222, 'deposit');

        WalletTransaction::whereKey($old->id)->update([
            'created_at' => '2026-11-19 16:59:59',
        ]);

        WalletTransaction::whereKey($new->id)->update([
            'created_at' => '2026-11-19 17:00:00',
        ]);

        Sanctum::actingAs($user);

        $response = $this->get(
            self::API.'/export?period=custom'
            .'&from=2026-11-20&to=2026-11-20'
        );

        $response->assertOk();

        $csv = $response->streamedContent();

        $this->assertStringContainsString('222222', $csv);
        $this->assertStringNotContainsString('111111', $csv);
        $this->assertStringContainsString(
            '2026-11-20 00:00:00',
            $csv
        );
    }

    public function test_confirmed_bank_payment_is_counted_once(): void
    {
        $user = $this->customer();
        $other = $this->customer();
        $admin = $this->customer('admin');

        $service = \App\Models\DigitalService::create([
            'code' => 'analytics-bank-'.Str::random(10),
            'category' => 'account_support',
            'name' => 'Analytics bank test',
            'pricing_type' => 'fixed',
            'price_vnd' => 150000,
            'platform' => 'facebook',
            'requirements' => [],
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $createOrder = function ($customer) use ($service) {
            $order = new \App\Models\DigitalOrder();
            $order->user_id = $customer->id;
            $order->digital_service_id = $service->id;
            $order->status = 'pending';
            $order->pricing_type = 'fixed';
            $order->amount_vnd = 150000;
            $order->payment_status = 'unpaid';
            $order->request_data = [];
            $order->save();

            return $order;
        };

        $order = $createOrder($user);
        $otherOrder = $createOrder($other);

        // Unpaid orders must not count as spending.
        $createOrder($user);

        Sanctum::actingAs($admin);

        foreach ([$order, $otherOrder] as $item) {
            $this->postJson(
                "/api/admin/digital/orders/{$item->id}/confirm-bank-payment",
                [
                    'bank_reference' => 'BANK-'.Str::random(16),
                    'note' => 'Analytics integration test',
                ]
            )->assertOk();
        }

        Sanctum::actingAs($user);

        $this->getJson(self::API.'?period=all')
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 0)
            ->assertJsonPath('data.summary.wallet_spending', 0)
            ->assertJsonPath('data.summary.bank_spending', 150000)
            ->assertJsonPath('data.summary.total_spending', 150000)
            ->assertJsonPath('data.summary.net_spending', 150000)
            ->assertJsonPath('data.summary.total_orders', 2)
            ->assertJsonPath('data.orders_by_type.digital', 2)
            ->assertJsonPath('data.spending_by_platform.facebook', 150000)
            ->assertJsonPath('data.daily.0.bank_spending', 150000);

        $response = $this->get(
            self::API.'/export?period=all'
        );

        $response->assertOk();

        $csv = $response->streamedContent();

        $this->assertSame(
            1,
            substr_count($csv, '150000')
        );

        $this->assertStringContainsString(
            'Chuyển khoản trực tiếp',
            $csv
        );

        $this->assertStringNotContainsString(
            'BANK-',
            $csv
        );

        $this->assertDatabaseCount(
            'wallet_transactions',
            0
        );

        $this->assertDatabaseCount(
            'digital_order_payments',
            2
        );
    }

    public function test_digital_wallet_payment_is_not_double_counted(): void
    {
        $user = $this->customer();

        $service = \App\Models\DigitalService::create([
            'code' => 'analytics-wallet-'.Str::random(10),
            'category' => 'account_support',
            'name' => 'Analytics wallet test',
            'pricing_type' => 'fixed',
            'price_vnd' => 300000,
            'platform' => 'facebook',
            'requirements' => [],
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $order = new \App\Models\DigitalOrder();
        $order->user_id = $user->id;
        $order->digital_service_id = $service->id;
        $order->status = 'pending';
        $order->pricing_type = 'fixed';
        $order->amount_vnd = 300000;
        $order->payment_status = 'unpaid';
        $order->request_data = [];
        $order->save();

        app(WalletService::class)
            ->credit($user, 500000, 'deposit');

        Sanctum::actingAs($user);

        $this->postJson(
            "/api/digital/orders/{$order->id}/pay-wallet"
        )->assertOk()
            ->assertJsonPath('data.payment_status', 'paid');

        $this->getJson(self::API.'?period=all')
            ->assertOk()
            ->assertJsonPath('data.summary.deposits', 500000)
            ->assertJsonPath('data.summary.wallet_spending', 300000)
            ->assertJsonPath('data.summary.bank_spending', 0)
            ->assertJsonPath('data.summary.total_spending', 300000)
            ->assertJsonPath('data.summary.net_spending', 300000)
            ->assertJsonPath('data.spending_by_platform.facebook', 300000)
            ->assertJsonPath('data.orders_by_type.digital', 1);

        $response = $this->get(
            self::API.'/export?period=all'
        );

        $response->assertOk();

        $csv = $response->streamedContent();

        $this->assertSame(
            1,
            substr_count($csv, '300000')
        );

        $this->assertDatabaseCount(
            'wallet_transactions',
            2
        );
    }

    public function test_long_period_chart_preserves_totals(): void
    {
        $user = $this->customer();

        $wallet = app(WalletService::class);

        $wallet->credit($user, 1000000, 'deposit');

        for ($i = 1; $i <= 40; $i++) {
            $transaction = $wallet->debit(
                $user,
                1000,
                'order'
            );

            WalletTransaction::whereKey(
                $transaction->id
            )->update([
                'created_at' => now()->subDays($i),
            ]);
        }

        Sanctum::actingAs($user);

        $response = $this->getJson(
            self::API.'?period=all'
        );

        $response->assertOk()
            ->assertJsonPath(
                'data.chart_granularity',
                'month'
            )
            ->assertJsonPath(
                'data.summary.total_spending',
                40000
            );

        $daily = collect(
            $response->json('data.daily')
        );

        $this->assertLessThanOrEqual(
            3,
            $daily->count()
        );

        $this->assertEquals(
            40000,
            $daily->sum('total_spending')
        );
    }
}
