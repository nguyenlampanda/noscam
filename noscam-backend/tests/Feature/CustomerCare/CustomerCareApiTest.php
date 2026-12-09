<?php

namespace Tests\Feature\CustomerCare;

use App\Models\CustomerCareEvent;
use App\Models\SocialOrder;
use App\Models\SocialService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerCareApiTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create([
            'username' => 'care_'.Str::random(12),
            'role' => 'user',
        ]);
    }

    private function notification(
        User $user,
        bool $visible = true,
        ?int $subjectId = null
    ): CustomerCareEvent {
        return CustomerCareEvent::create([
            'user_id' => $user->id,
            'event_key' => 'PRIVATE_KEY_'.Str::random(20),
            'event_type' => 'social_order_completed',
            'subject_type' => 'social_order',
            'subject_id' => $subjectId ?? 123,
            'title' => 'Đơn hàng hoàn thành',
            'message' => 'Đơn hàng của bạn đã hoàn thành.',
            'is_notification' => $visible,
            'occurred_at' => now(),
        ]);
    }

    private function order(User $user): SocialOrder
    {
        $service = SocialService::create([
            'code' => 'CARE-'.Str::upper(Str::random(10)),
            'name' => 'QA TikTok Follow',
            'platform' => 'tiktok',
            'category' => 'follow',
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 50000,
            'is_active' => true,
        ]);

        return SocialOrder::withoutEvents(fn () =>
            SocialOrder::create([
                'user_id' => $user->id,
                'social_service_id' => $service->id,
                'code' => 'NS-QA-'.Str::upper(Str::random(8)),
                'target' => 'https://www.tiktok.com/@qa',
                'quantity' => 1000,
                'sell_amount' => 50000,
                'cost_amount' => 10000,
                'profit_amount' => 40000,
                'status' => 'pending',
                'idempotency_key' => Str::uuid()->toString(),
            ])
        );
    }

    public function test_guest_cannot_access_care_api(): void
    {
        $this->getJson('/api/customer-care/notifications')
            ->assertUnauthorized();

        $this->getJson('/api/customer-care/unread-count')
            ->assertUnauthorized();

        $this->postJson('/api/customer-care/notifications/1/read')
            ->assertUnauthorized();

        $this->postJson('/api/customer-care/notifications/read-all')
            ->assertUnauthorized();

        $this->getJson('/api/social/orders/1/timeline')
            ->assertUnauthorized();
    }

    public function test_customer_only_sees_own_notifications(): void
    {
        $customer = $this->customer();
        $other = $this->customer();

        $mine = $this->notification($customer);

        $this->notification($other);
        $this->notification($customer, false);

        Sanctum::actingAs($customer);

        $response = $this->getJson(
            '/api/customer-care/notifications'
        );

        $response->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.id', $mine->id)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonMissingPath('data.data.0.user_id')
            ->assertJsonMissingPath('data.data.0.event_key');

        $this->assertStringNotContainsString(
            'PRIVATE_KEY_',
            $response->getContent()
        );
    }

    public function test_unread_count_excludes_other_customers(): void
    {
        $customer = $this->customer();

        $this->notification($customer);
        $this->notification($customer, false);
        $this->notification($this->customer());

        $read = $this->notification($customer);
        $read->update(['read_at' => now()]);

        Sanctum::actingAs($customer);

        $this->getJson('/api/customer-care/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);
    }

    public function test_mark_read_is_idempotent(): void
    {
        $customer = $this->customer();
        $event = $this->notification($customer);

        Sanctum::actingAs($customer);

        $url = '/api/customer-care/notifications/'
            .$event->id.'/read';

        $this->postJson($url)
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $first = $event->fresh()->read_at;

        $this->assertNotNull($first);

        $this->travel(1)->minutes();

        $this->postJson($url)
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertTrue(
            $first->equalTo($event->fresh()->read_at)
        );
    }

    public function test_other_customer_notification_cannot_be_read(): void
    {
        $event = $this->notification($this->customer());

        Sanctum::actingAs($this->customer());

        $this->postJson(
            '/api/customer-care/notifications/'.$event->id.'/read'
        )->assertNotFound();

        $this->assertNull($event->fresh()->read_at);
    }

    public function test_timeline_only_event_cannot_be_marked_read(): void
    {
        $customer = $this->customer();
        $event = $this->notification($customer, false);

        Sanctum::actingAs($customer);

        $this->postJson(
            '/api/customer-care/notifications/'.$event->id.'/read'
        )->assertNotFound();

        $this->assertNull($event->fresh()->read_at);
    }

    public function test_mark_all_read_is_customer_scoped(): void
    {
        $customer = $this->customer();

        $mine = $this->notification($customer);
        $other = $this->notification($this->customer());
        $hidden = $this->notification($customer, false);

        Sanctum::actingAs($customer);

        $this->postJson(
            '/api/customer-care/notifications/read-all'
        )->assertOk()
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unread_count', 0);

        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at);
        $this->assertNull($hidden->fresh()->read_at);
    }

    public function test_notification_pagination(): void
    {
        $customer = $this->customer();

        for ($i = 0; $i < 25; $i++) {
            $this->notification($customer);
        }

        Sanctum::actingAs($customer);

        $this->getJson('/api/customer-care/notifications')
            ->assertOk()
            ->assertJsonCount(20, 'data.data')
            ->assertJsonPath('data.total', 25);

        $this->getJson('/api/customer-care/notifications?page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data.data');
    }

    public function test_unread_filter(): void
    {
        $customer = $this->customer();

        $this->notification($customer);

        $this->notification($customer)
            ->update(['read_at' => now()]);

        Sanctum::actingAs($customer);

        $this->getJson('/api/customer-care/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        Sanctum::actingAs($this->customer());

        $this->getJson('/api/customer-care/notifications?page=0')
            ->assertUnprocessable();

        $this->getJson('/api/customer-care/notifications?unread=invalid')
            ->assertUnprocessable();
    }

    public function test_old_order_does_not_receive_fake_timeline(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        Sanctum::actingAs($customer);

        $this->getJson('/api/social/orders/'.$order->id.'/timeline')
            ->assertOk()
            ->assertJsonPath('data.order_code', $order->code)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonCount(0, 'data.events.data');
    }

    public function test_order_timeline_includes_real_events_only(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        $this->notification($customer, false, $order->id);
        $this->notification($customer, true, $order->id);
        $this->notification($customer, true, $order->id + 1);
        $this->notification($this->customer(), true, $order->id);

        Sanctum::actingAs($customer);

        $this->getJson('/api/social/orders/'.$order->id.'/timeline')
            ->assertOk()
            ->assertJsonCount(2, 'data.events.data')
            ->assertJsonMissingPath('data.events.data.0.user_id')
            ->assertJsonMissingPath('data.events.data.0.event_key');
    }

    public function test_other_customer_order_timeline_is_private(): void
    {
        $order = $this->order($this->customer());

        Sanctum::actingAs($this->customer());

        $this->getJson('/api/social/orders/'.$order->id.'/timeline')
            ->assertNotFound();
    }

    public function test_actual_order_update_records_customer_code(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        DB::transaction(fn () =>
            $order->update(['status' => 'completed'])
        );

        $event = CustomerCareEvent::query()
            ->where('subject_type', 'social_order')
            ->where('subject_id', $order->id)
            ->firstOrFail();

        $this->assertSame(
            'social_order_completed',
            $event->event_type
        );

        $this->assertStringContainsString(
            $order->code,
            $event->message
        );
    }
}
