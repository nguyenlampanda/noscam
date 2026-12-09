<?php

namespace Tests\Feature\CustomerCare;

use App\Models\CustomerCareEvent;
use App\Models\User;
use App\Services\CustomerCare\CustomerCareEventService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerCareEventTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create([
            'username' => 'care_' . Str::random(12),
            'role' => 'user',
        ]);
    }

    private function record(User $user): CustomerCareEvent
    {
        return app(CustomerCareEventService::class)->record(
            $user->id,
            'order:123:created',
            'social_order_created',
            'Đã tiếp nhận đơn hàng',
            'Đơn hàng đã được tiếp nhận.',
            'social_order',
            123
        );
    }

    public function test_event_is_recorded_once(): void
    {
        $user = $this->customer();

        $first = DB::transaction(fn () => $this->record($user));
        $second = DB::transaction(fn () => $this->record($user));

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('customer_care_events', 1);
        $this->assertNull($first->read_at);
        $this->assertTrue($first->is_notification);
        $this->assertNotNull($first->occurred_at);
    }

    public function test_event_keys_are_isolated_by_customer(): void
    {
        $first = $this->customer();
        $second = $this->customer();

        $a = DB::transaction(fn () => $this->record($first));
        $b = DB::transaction(fn () => $this->record($second));

        $this->assertNotSame($a->id, $b->id);
        $this->assertDatabaseCount('customer_care_events', 2);
    }

    public function test_event_rolls_back_with_transaction(): void
    {
        $user = $this->customer();

        DB::beginTransaction();

        try {
            $this->record($user);
            $this->assertDatabaseCount('customer_care_events', 1);
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseCount('customer_care_events', 0);
    }

    public function test_internal_fields_are_hidden(): void
    {
        $user = $this->customer();

        $event = DB::transaction(fn () => $this->record($user));

        $data = $event->toArray();

        $this->assertArrayNotHasKey('event_key', $data);
        $this->assertArrayNotHasKey('user_id', $data);
        $this->assertSame('social_order_created', $data['event_type']);
        $this->assertSame('social_order', $data['subject_type']);
    }

    public function test_duplicate_event_preserves_read_state(): void
    {
        $user = $this->customer();

        $event = DB::transaction(fn () => $this->record($user));

        $event->update(['read_at' => now()]);

        $again = DB::transaction(fn () => $this->record($user));

        $this->assertNotNull($again->read_at);
        $this->assertSame($event->id, $again->id);
        $this->assertDatabaseCount('customer_care_events', 1);
    }

    public function test_invalid_event_type_is_rejected(): void
    {
        $user = $this->customer();

        $this->expectException(\InvalidArgumentException::class);

        DB::transaction(fn () =>
            app(CustomerCareEventService::class)->record(
                $user->id,
                'invalid:123',
                'unknown_event',
                'Invalid',
                'Invalid',
                'social_order',
                123
            )
        );
    }
}
