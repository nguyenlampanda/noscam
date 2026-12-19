<?php

namespace Tests\Feature\Chat;

use App\Events\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\SocialOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatOrderAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/chat/messages';

    private function customer(string $role = 'user'): User
    {
        return User::factory()->create([
            'username' => 'chat_'.Str::random(12),
            'role' => $role,
        ]);
    }

    private function order(User $user): SocialOrder
    {
        $serviceId = DB::table('social_services')->insertGetId([
            'code' => 'CHAT-'.Str::random(10),
            'name' => 'Instagram Follow QA',
            'platform' => 'instagram',
            'category' => 'follow',
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 50000,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $id = DB::table('social_orders')->insertGetId([
            'code' => 'NS-QA-'.Str::random(10),
            'user_id' => $user->id,
            'social_service_id' => $serviceId,
            'target' => 'https://instagram.com/qa_test',
            'quantity' => 1000,
            'sell_amount' => 50000,
            'cost_amount' => 20000,
            'profit_amount' => 30000,
            'refunded_amount' => 0,
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return SocialOrder::findOrFail($id);
    }

    public function test_admin_can_send_owned_order_attachment(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        $admin = $this->customer('admin');
        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/chat/start', [
            'customer_id' => $customer->id,
            'social_order_id' => $order->id,
        ])->assertOk()
          ->assertJsonPath('order_attachment.id', $order->id);

        $id = $response->json('conversation.id');

        $this->postJson("/api/admin/chat/conversations/{$id}/messages", [
            'social_order_id' => $order->id,
        ])->assertCreated()
          ->assertJsonPath('message.social_order_id', $order->id)
          ->assertJsonPath('message.order_attachment.id', $order->id);
    }

    public function test_admin_cannot_attach_another_customers_order(): void
    {
        $customer = $this->customer();
        $other = $this->customer();
        $order = $this->order($other);

        $admin = $this->customer('admin');
        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $this->postJson('/api/admin/chat/start', [
            'customer_id' => $customer->id,
            'social_order_id' => $order->id,
        ])->assertUnprocessable();

        $id = $this->postJson('/api/admin/chat/start', [
            'customer_id' => $customer->id,
        ])->assertOk()->json('conversation.id');

        $this->postJson("/api/admin/chat/conversations/{$id}/messages", [
            'social_order_id' => $order->id,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_customer_can_send_order_only(): void
    {
        $user = $this->customer();
        $order = $this->order($user);

        Sanctum::actingAs($user);

        Event::fake([ChatMessageSent::class]);

        $response = $this->postJson(self::API, [
            'social_order_id' => $order->id,
        ])->assertCreated();

        $response
            ->assertJsonPath('message.social_order_id', $order->id)
            ->assertJsonPath('message.order_attachment.id', $order->id)
            ->assertJsonPath('message.order_attachment.code', $order->code)
            ->assertJsonPath('message.order_attachment.service_name', 'Instagram Follow QA')
            ->assertJsonPath('message.order_attachment.quantity', 1000)
            ->assertJsonPath('message.order_attachment.status', 'pending')
            ->assertJsonPath('message.has_image', false);

        $this->assertEquals(
            50000,
            $response->json('message.order_attachment.sell_amount')
        );

        Event::assertDispatched(
            ChatMessageSent::class,
            fn ($event) =>
                $event->message['social_order_id'] === $order->id
                && $event->message['order_attachment']['code'] === $order->code
        );
    }

    public function test_customer_can_send_order_with_text(): void
    {
        $user = $this->customer();
        $order = $this->order($user);

        Sanctum::actingAs($user);

        $this->postJson(self::API, [
            'body' => 'Please check this order.',
            'social_order_id' => $order->id,
        ])->assertCreated()
            ->assertJsonPath('message.body', 'Please check this order.')
            ->assertJsonPath('message.social_order_id', $order->id);
    }

    public function test_customer_can_send_order_with_image(): void
    {
        Storage::fake('local');

        $user = $this->customer();
        $order = $this->order($user);

        Sanctum::actingAs($user);

        $this->post(self::API, [
            'social_order_id' => $order->id,
            'image' => UploadedFile::fake()->image('qa.png'),
        ], [
            'Accept' => 'application/json',
        ])->assertCreated()
            ->assertJsonPath('message.has_image', true)
            ->assertJsonPath('message.social_order_id', $order->id);
    }

    public function test_other_customer_order_is_rejected(): void
    {
        $owner = $this->customer();
        $other = $this->customer();

        $order = $this->order($owner);

        Sanctum::actingAs($other);

        $before = ChatMessage::count();

        $this->postJson(self::API, [
            'body' => 'Unauthorized attachment',
            'social_order_id' => $order->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('social_order_id');

        $this->assertSame($before, ChatMessage::count());
    }

    public function test_unauthorized_order_does_not_store_image(): void
    {
        Storage::fake('local');

        $order = $this->order($this->customer());

        Sanctum::actingAs($this->customer());

        $this->post(self::API, [
            'social_order_id' => $order->id,
            'image' => UploadedFile::fake()->image('qa.png'),
        ], [
            'Accept' => 'application/json',
        ])->assertUnprocessable();

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_missing_order_is_rejected(): void
    {
        Sanctum::actingAs($this->customer());

        $this->postJson(self::API, [
            'social_order_id' => 999999999,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('social_order_id');
    }

    public function test_invalid_order_identifiers_are_rejected(): void
    {
        Sanctum::actingAs($this->customer());

        foreach ([0, -1, 'invalid', [], 1.5] as $id) {
            $this->postJson(self::API, [
                'body' => 'QA',
                'social_order_id' => $id,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('social_order_id');
        }
    }

    public function test_snapshot_cannot_be_forged(): void
    {
        $user = $this->customer();
        $order = $this->order($user);

        Sanctum::actingAs($user);

        $response = $this->postJson(self::API, [
            'social_order_id' => $order->id,
            'order_attachment' => [
                'code' => 'FORGED',
                'sell_amount' => 1,
                'status' => 'completed',
                'provider_id' => 999,
            ],
        ])->assertCreated();

        $snapshot = $response->json('message.order_attachment');

        $this->assertSame($order->code, $snapshot['code']);
        $this->assertEquals(50000, $snapshot['sell_amount']);
        $this->assertSame('pending', $snapshot['status']);

        $this->assertEqualsCanonicalizing([
            'id',
            'code',
            'service_name',
            'platform',
            'quantity',
            'sell_amount',
            'status',
            'captured_at',
        ], array_keys($snapshot));
    }

    public function test_history_is_private_and_admin_can_read_attachment(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $admin = $this->customer('admin');

        $order = $this->order($owner);

        Sanctum::actingAs($owner);

        $sent = $this->postJson(self::API, [
            'social_order_id' => $order->id,
        ])->assertCreated();

        $conversation = $sent->json('message.conversation_id');

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath(
                'messages.0.order_attachment.code',
                $order->code
            );

        Sanctum::actingAs($other);

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonCount(0, 'messages');

        $url = "/api/admin/chat/conversations/{$conversation}/messages";

        $this->getJson($url)->assertForbidden();

        Sanctum::actingAs($admin);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath(
                'messages.0.order_attachment.code',
                $order->code
            );
    }

    public function test_sending_attachment_does_not_modify_order_or_wallet(): void
    {
        $user = $this->customer();
        $order = $this->order($user);

        Sanctum::actingAs($user);

        $before = (array) DB::table('social_orders')
            ->where('id', $order->id)->first();

        $wallets = DB::table('wallets')->count();
        $transactions = DB::table('wallet_transactions')->count();

        $this->postJson(self::API, [
            'social_order_id' => $order->id,
        ])->assertCreated();

        $after = (array) DB::table('social_orders')
            ->where('id', $order->id)->first();

        $this->assertSame($before, $after);
        $this->assertSame($wallets, DB::table('wallets')->count());
        $this->assertSame(
            $transactions,
            DB::table('wallet_transactions')->count()
        );
    }

    public function test_snapshot_preserves_status_at_send_time(): void
    {
        $user = $this->customer();
        $order = $this->order($user);

        Sanctum::actingAs($user);

        $this->postJson(self::API, [
            'social_order_id' => $order->id,
        ])->assertCreated();

        DB::table('social_orders')
            ->where('id', $order->id)
            ->update(['status' => 'completed']);

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath(
                'messages.0.order_attachment.status',
                'pending'
            );
    }

    public function test_legacy_message_has_no_attachment(): void
    {
        Sanctum::actingAs($this->customer());

        $this->postJson(self::API, [
            'body' => 'Normal text message',
        ])->assertCreated();

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('messages.0.social_order_id', null)
            ->assertJsonPath('messages.0.order_attachment', null);
    }

    public function test_guest_cannot_send_attachment(): void
    {
        $this->postJson(self::API, [
            'social_order_id' => 1,
        ])->assertUnauthorized();
    }

    public function test_admin_cannot_use_customer_attachment_endpoint(): void
    {
        Sanctum::actingAs($this->customer('admin'));

        $this->postJson(self::API, [
            'social_order_id' => 1,
        ])->assertForbidden();
    }

    public function test_admin_order_filter_returns_exact_id(): void
    {
        $owner = $this->customer();

        $first = $this->order($owner);
        $second = $this->order($owner);

        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(
            '/api/admin/social/orders?order_id='.$first->id
        )->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id);

        $this->getJson(
            '/api/admin/social/orders?order_id='.$second->id
        )->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $second->id);
    }

    public function test_admin_order_filter_missing_order_is_empty(): void
    {
        $this->order($this->customer());

        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(
            '/api/admin/social/orders?order_id=999999999'
        )->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_order_filter_rejects_invalid_ids(): void
    {
        Sanctum::actingAs($this->customer('admin'));

        foreach (['0', '-1', 'abc', '1.5'] as $id) {
            $this->getJson(
                '/api/admin/social/orders?order_id='.$id
            )->assertUnprocessable()
                ->assertJsonValidationErrors('order_id');
        }
    }

    public function test_customer_cannot_use_admin_order_filter(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner);

        Sanctum::actingAs($owner);

        $this->getJson(
            '/api/admin/social/orders?order_id='.$order->id
        )->assertForbidden();
    }

    public function test_guest_cannot_use_admin_order_filter(): void
    {
        $this->getJson(
            '/api/admin/social/orders?order_id=1'
        )->assertUnauthorized();
    }

    public function test_admin_order_filter_combines_with_status(): void
    {
        $order = $this->order($this->customer());

        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(
            '/api/admin/social/orders?order_id='
            .$order->id.'&status=completed'
        )->assertOk()
            ->assertJsonPath('total', 0);
    }

}
