<?php

namespace Tests\Feature\Digital;

use App\Models\DigitalOrder;
use App\Models\DigitalService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DigitalOrderAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function service(): DigitalService
    {
        return DigitalService::create([
            'code' => 'OTHER-ACCOUNT-SUPPORT',
            'category' => 'account_support',
            'platform' => 'other',
            'name' => 'Các vấn đề khác - gửi ảnh',
            'description' => 'Dịch vụ kiểm thử',
            'pricing_type' => 'quote',
            'price_vnd' => null,
            'requirements' => [
                [
                    'key' => 'problem_description',
                    'type' => 'textarea',
                    'label' => 'Mô tả vấn đề',
                    'required' => true,
                ],
            ],
            'is_active' => true,
            'sort_order' => 90,
        ]);
    }

    private function payload(
        DigitalService $service
    ): array {
        return [
            'idempotency_key' => 'attachment-test-001',
            'service_id' => $service->id,
            'request_data' => [
                'zalo_phone' => '0901234567',
                'problem_description' => 'Kiểm thử ảnh',
            ],
        ];
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()
            ->image('screenshot.png', 300, 300);
    }

    public function test_image_is_required(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $this->actingAs($user)
            ->postJson(
                '/api/digital/orders',
                $this->payload($service)
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments');

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_valid_image_creates_unpaid_quote(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $response = $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $order = DigitalOrder::findOrFail(
            $response->json('data.id')
        );

        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame('pending', $order->status);
        $this->assertSame('quote', $order->pricing_type);
        $this->assertNull($order->amount_vnd);

        $images = $order->request_data['_attachments'];

        $this->assertCount(1, $images);

        Storage::disk('local')->assertExists(
            $images[0]['path']
        );
    }

    public function test_non_image_is_rejected(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);

        $payload['attachments'] = [
            UploadedFile::fake()->create(
                'document.pdf',
                100,
                'application/pdf'
            ),
        ];

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertUnprocessable();

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_more_than_five_images_is_rejected(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);

        $payload['attachments'] = array_map(
            fn () => $this->image(),
            range(1, 6)
        );

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertUnprocessable();

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_oversized_image_is_rejected(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);

        $payload['attachments'] = [
            $this->image()->size(5121),
        ];

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertUnprocessable();

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_owner_can_view_image(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $response = $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $id = $response->json('data.id');

        $this->get(
            "/api/digital/orders/{$id}/attachments/0"
        )
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get(
            "/api/digital/orders/{$id}/attachments/99"
        )->assertNotFound();
    }

    public function test_other_customer_cannot_view_image(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $response = $this->actingAs($owner)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $id = $response->json('data.id');

        $this->actingAs($other)
            ->get(
                "/api/digital/orders/{$id}/attachments/0"
            )
            ->assertNotFound();
    }

    public function test_same_image_request_is_not_duplicated(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);

        $image = $this->image();

        $payload['attachments'] = [$image];

        $first = $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $second = $this->post(
            '/api/digital/orders',
            $payload,
            ['Accept' => 'application/json']
        )->assertOk();

        $this->assertSame(
            $first->json('data.id'),
            $second->json('data.id')
        );

        $this->assertDatabaseCount('digital_orders', 1);

        $this->assertCount(
            1,
            Storage::disk('local')->allFiles('digital-orders')
        );
    }

    public function test_changed_image_with_same_key_conflicts(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $payload['attachments'] = [
            UploadedFile::fake()
                ->image('different.png', 500, 500),
        ];

        $this->post(
            '/api/digital/orders',
            $payload,
            ['Accept' => 'application/json']
        )->assertConflict();

        $this->assertDatabaseCount('digital_orders', 1);

        $this->assertCount(
            1,
            Storage::disk('local')->allFiles('digital-orders')
        );
    }

    public function test_admin_can_view_attachment(): void
    {
        $owner = User::factory()->create();

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $response = $this->actingAs($owner)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $id = $response->json('data.id');

        $this->actingAs($admin)
            ->get(
                "/api/admin/digital/orders/{$id}/attachments/0"
            )
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_guest_cannot_view_attachment(): void
    {
        $this->getJson(
            '/api/digital/orders/1/attachments/0'
        )->assertUnauthorized();
    }

    public function test_customer_cannot_use_admin_attachment_route(): void
    {
        $owner = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $response = $this->actingAs($owner)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $id = $response->json('data.id');

        $this->getJson(
            "/api/admin/digital/orders/{$id}/attachments/0"
        )->assertForbidden();
    }

    public function test_fixed_price_service_rejects_attachments(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $service->update([
            'code' => 'FIXED-ATTACHMENT-TEST',
            'pricing_type' => 'fixed',
            'price_vnd' => 150000,
        ]);

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments');

        $this->assertDatabaseCount('digital_orders', 0);

        $this->assertCount(
            0,
            Storage::disk('local')->allFiles('digital-orders')
        );
    }

    public function test_client_cannot_inject_attachment_paths(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $payload['request_data']['_attachments'] = [
            ['path' => '../../.env'],
        ];

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('request_data');

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_missing_private_file_returns_not_found(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $response = $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertCreated();

        $id = $response->json('data.id');

        $order = DigitalOrder::findOrFail($id);

        Storage::disk('local')->delete(
            $order->request_data['_attachments'][0]['path']
        );

        $this->getJson(
            "/api/digital/orders/{$id}/attachments/0"
        )->assertNotFound();
    }


    public function test_guest_cannot_bypass_required_images(): void
    {
        $service = $this->service();

        $payload = $this->payload($service);

        $payload['guest_name'] = 'Test Guest';
        $payload['guest_phone'] = '0901234567';

        $this->postJson(
            '/api/digital/guest/orders',
            $payload
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('service_id');

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_storage_failure_rolls_back_order(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);
        $payload['attachments'] = [$this->image()];

        $disk = \Mockery::mock(
            \Illuminate\Filesystem\FilesystemAdapter::class
        );

        $disk->shouldReceive('putFileAs')
            ->once()
            ->andReturn(false);

        $disk->shouldReceive('delete')
            ->with([])
            ->once()
            ->andReturn(true);

        Storage::set('local', $disk);

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertStatus(500);

        $this->assertDatabaseCount('digital_orders', 0);
    }

    public function test_second_image_failure_cleans_first_image(): void
    {
        $user = User::factory()->create();
        $service = $this->service();

        $payload = $this->payload($service);

        $payload['attachments'] = [
            $this->image(),
            $this->image(),
        ];

        $disk = \Mockery::mock(
            \Illuminate\Filesystem\FilesystemAdapter::class
        );

        $disk->shouldReceive('putFileAs')
            ->twice()
            ->andReturn(
                'digital-orders/1/test.png',
                false
            );

        $disk->shouldReceive('delete')
            ->with(['digital-orders/1/test.png'])
            ->once()
            ->andReturn(true);

        Storage::set('local', $disk);

        $this->actingAs($user)
            ->post(
                '/api/digital/orders',
                $payload,
                ['Accept' => 'application/json']
            )
            ->assertStatus(500);

        $this->assertDatabaseCount('digital_orders', 0);
    }

}
