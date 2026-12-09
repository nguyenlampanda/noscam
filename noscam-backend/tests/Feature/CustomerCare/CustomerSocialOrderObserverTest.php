<?php

namespace Tests\Feature\CustomerCare;

use App\Models\CustomerCareEvent;
use App\Models\SocialOrder;
use App\Models\User;
use App\Observers\CustomerSocialOrderObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerSocialOrderObserverTest extends TestCase
{
    use RefreshDatabase;

    private function order(): SocialOrder
    {
        $user = User::factory()->create([
            'username' => 'care_'.Str::random(12),
            'role' => 'user',
        ]);

        $order = new SocialOrder();

        $order->forceFill([
            'id' => 98765,
            'user_id' => $user->id,
            'code' => 'NS-QA-98765',
            'status' => 'pending',
            'provider_error' => 'PRIVATE_PROVIDER_ERROR',
        ]);

        $order->syncOriginal();

        return $order;
    }

    private function transition(
        SocialOrder $order,
        string $status
    ): void {
        $order->status = $status;
        $order->syncChanges();

        app(CustomerSocialOrderObserver::class)
            ->updated($order);

        $order->syncOriginal();
    }

    public function test_order_creation_is_recorded_once(): void
    {
        $order = $this->order();

        $observer = app(CustomerSocialOrderObserver::class);

        DB::transaction(function () use ($observer, $order) {
            $observer->created($order);
            $observer->created($order);
        });

        $this->assertDatabaseCount('customer_care_events', 1);

        $this->assertDatabaseHas('customer_care_events', [
            'user_id' => $order->user_id,
            'subject_id' => $order->id,
            'event_type' => 'social_order_created',
        ]);
    }

    public function test_order_lifecycle(): void
    {
        $order = $this->order();

        DB::transaction(function () use ($order) {
            $this->transition($order, 'processing');
            $this->transition($order, 'in_progress');
            $this->transition($order, 'completed');
        });

        $this->assertDatabaseCount('customer_care_events', 3);

        $this->assertDatabaseHas('customer_care_events', [
            'event_type' => 'social_order_completed',
            'is_notification' => true,
        ]);

        $this->assertSame(
            1,
            CustomerCareEvent::where('is_notification', true)->count()
        );
    }

    public function test_repeated_status_is_not_duplicated(): void
    {
        $order = $this->order();

        DB::transaction(function () use ($order) {
            $this->transition($order, 'processing');
            $this->transition($order, 'pending');
            $this->transition($order, 'processing');
        });

        $this->assertDatabaseCount('customer_care_events', 1);
    }

    public function test_cancelled_does_not_claim_refund(): void
    {
        $order = $this->order();

        DB::transaction(
            fn () => $this->transition($order, 'cancelled')
        );

        $event = CustomerCareEvent::firstOrFail();

        $this->assertSame(
            'social_order_cancelled',
            $event->event_type
        );

        $this->assertStringNotContainsString(
            'đã hoàn tiền',
            mb_strtolower($event->message)
        );

        $this->assertStringNotContainsString(
            'PRIVATE_PROVIDER_ERROR',
            $event->toJson()
        );
    }

    public function test_non_status_update_is_ignored(): void
    {
        $order = $this->order();

        $order->provider_error = 'PRIVATE_NEW_ERROR';
        $order->syncChanges();

        DB::transaction(fn () =>
            app(CustomerSocialOrderObserver::class)->updated($order)
        );

        $this->assertDatabaseCount('customer_care_events', 0);
    }

    public function test_order_event_rolls_back(): void
    {
        $order = $this->order();

        DB::beginTransaction();

        try {
            $this->transition($order, 'completed');

            $this->assertDatabaseCount('customer_care_events', 1);
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseCount('customer_care_events', 0);
    }

    public function test_partial_order_event(): void
    {
        $order = $this->order();

        DB::transaction(
            fn () => $this->transition($order, 'partial')
        );

        $this->assertDatabaseHas('customer_care_events', [
            'event_type' => 'social_order_partial',
            'is_notification' => true,
        ]);
    }

    public function test_failed_order_event(): void
    {
        $order = $this->order();

        DB::transaction(
            fn () => $this->transition($order, 'failed')
        );

        $this->assertDatabaseHas('customer_care_events', [
            'event_type' => 'social_order_failed',
            'is_notification' => true,
        ]);
    }
}
