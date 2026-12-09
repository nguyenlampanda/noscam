<?php

namespace Tests\Feature\CustomerCare;

use App\Models\CustomerCareEvent;
use App\Models\User;
use App\Observers\CustomerWalletTransactionObserver;
use App\Services\Social\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerWalletEventTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create([
            'username' => 'care_'.Str::random(12),
            'role' => 'user',
        ]);
    }

    public function test_actual_wallet_credit_creates_notification(): void
    {
        $user = $this->customer();

        $transaction = app(WalletService::class)->credit(
            user: $user,
            amount: 100000,
            type: 'deposit',
            description: 'PRIVATE_BANK_DESCRIPTION',
            meta: ['secret' => 'PRIVATE_BANK_REFERENCE']
        );

        $event = CustomerCareEvent::firstOrFail();

        $this->assertSame(
            'wallet_topup_completed',
            $event->event_type
        );

        $this->assertSame(
            (int) $user->id,
            (int) $event->user_id
        );

        $this->assertSame(
            (int) $transaction->id,
            (int) $event->subject_id
        );

        $this->assertStringContainsString(
            '100.000đ',
            $event->message
        );

        $this->assertStringNotContainsString(
            'PRIVATE_BANK',
            $event->toJson()
        );

        $this->assertEquals(
            100000,
            app(WalletService::class)->getOrCreate($user)->balance
        );
    }

    public function test_refund_notification_uses_actual_amount(): void
    {
        $user = $this->customer();

        app(WalletService::class)->credit(
            user: $user,
            amount: 25200,
            type: 'refund'
        );

        $event = CustomerCareEvent::firstOrFail();

        $this->assertSame(
            'wallet_refund_completed',
            $event->event_type
        );

        $this->assertStringContainsString(
            '25.200đ',
            $event->message
        );

        $this->assertDatabaseCount('customer_care_events', 1);
    }

    public function test_fractional_amount_is_not_rounded_away(): void
    {
        $user = $this->customer();

        app(WalletService::class)->credit(
            user: $user,
            amount: 12500.125,
            type: 'refund'
        );

        $this->assertStringContainsString(
            '12.500,125đ',
            CustomerCareEvent::firstOrFail()->message
        );
    }

    public function test_promotion_is_not_reported_as_deposit(): void
    {
        $user = $this->customer();

        app(WalletService::class)->credit(
            user: $user,
            amount: 5000,
            type: 'adjustment'
        );

        $this->assertDatabaseCount('customer_care_events', 0);
    }

    public function test_debit_is_not_reported_as_refund(): void
    {
        $user = $this->customer();

        $wallets = app(WalletService::class);

        $wallets->credit($user, 100000, 'deposit');

        $wallets->debit($user, 20000, 'order');

        $this->assertDatabaseCount('customer_care_events', 1);

        $this->assertDatabaseMissing('customer_care_events', [
            'event_type' => 'wallet_refund_completed',
        ]);
    }

    public function test_wallet_notification_rolls_back_with_money(): void
    {
        $user = $this->customer();

        DB::beginTransaction();

        try {
            app(WalletService::class)->credit(
                $user,
                100000,
                'deposit'
            );

            $this->assertDatabaseCount('customer_care_events', 1);
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseCount('customer_care_events', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_repeated_observer_does_not_duplicate_event(): void
    {
        $user = $this->customer();

        $transaction = app(WalletService::class)->credit(
            $user,
            100000,
            'deposit'
        );

        DB::transaction(fn () =>
            app(CustomerWalletTransactionObserver::class)
                ->created($transaction)
        );

        $this->assertDatabaseCount('customer_care_events', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_admin_reply_creates_customer_notification(): void
    {
        $customer = $this->customer();

        $admin = User::factory()->create([
            'username' => 'admin_'.Str::random(12),
            'role' => 'admin',
        ]);

        $conversation = \App\Models\ChatConversation::create([
            'customer_id' => $customer->id,
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $this->postJson(
            '/api/admin/chat/conversations/'.$conversation->id.'/messages',
            ['body' => 'PRIVATE_SUPPORT_CONTENT']
        )->assertCreated();

        $event = CustomerCareEvent::firstOrFail();

        $this->assertSame(
            'support_reply_received',
            $event->event_type
        );

        $this->assertEquals(
            $customer->id,
            $event->user_id
        );

        $this->assertStringNotContainsString(
            'PRIVATE_SUPPORT_CONTENT',
            $event->toJson()
        );
    }

    public function test_customer_message_does_not_notify_customer(): void
    {
        $customer = $this->customer();

        \Laravel\Sanctum\Sanctum::actingAs($customer);

        $this->postJson(
            '/api/chat/messages',
            ['body' => 'Xin hỗ trợ đơn hàng']
        )->assertCreated();

        $this->assertDatabaseCount('customer_care_events', 0);
    }
}
