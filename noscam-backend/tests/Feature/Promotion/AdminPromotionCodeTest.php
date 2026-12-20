<?php

namespace Tests\Feature\Promotion;

use App\Models\PromotionCode;
use App\Models\User;
use App\Services\Promotion\PromotionEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPromotionCodeTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/finance/promotion-codes';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function admin(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin']),
            ['*']
        );
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => 'test10',
            'name' => 'Local test only',
            'scope' => 'social',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'min_amount' => 10000,
            'max_discount' => 20000,
            'max_total_uses' => 100,
            'max_uses_per_user' => 1,
            'audience' => 'all',
            'starts_at' => now('Asia/Ho_Chi_Minh')
                ->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now('Asia/Ho_Chi_Minh')
                ->addHour()->format('Y-m-d\TH:i'),
        ], $overrides);
    }

    private function createCode(array $overrides = []): int
    {
        return (int) $this->postJson(
            self::URL, $this->payload($overrides)
        )->assertCreated()->json('data.id');
    }

    public function test_guest_cannot_access_codes(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_customer_cannot_create_codes(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->postJson(self::URL, $this->payload())
            ->assertForbidden();

        $this->assertDatabaseCount('promotion_codes', 0);
    }

    public function test_admin_creates_disabled_normalized_code(): void
    {
        $this->admin();
        $id = $this->createCode();

        $code = PromotionCode::findOrFail($id);

        $this->assertSame('TEST10', $code->code);
        $this->assertFalse($code->is_enabled);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.status', 'disabled')
            ->assertJsonPath('data.0.remaining_uses', 100);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        $this->admin();
        $this->createCode();

        $this->postJson(self::URL, $this->payload([
            'code' => 'TEST10',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount('promotion_codes', 1);
    }

    public function test_invalid_percent_is_rejected(): void
    {
        $this->admin();

        $this->postJson(self::URL, $this->payload([
            'discount_value' => 100,
        ]))->assertUnprocessable();
    }

    public function test_vietnam_time_is_converted_to_utc(): void
    {
        $this->admin();

        $id = $this->createCode([
            'starts_at' => '2027-01-01T07:00',
            'ends_at' => '2027-01-01T09:00',
        ]);

        $code = PromotionCode::findOrFail($id);

        $this->assertSame(
            '2027-01-01 00:00:00',
            $code->starts_at->utc()->format('Y-m-d H:i:s')
        );
    }

    public function test_admin_can_enable_and_disable(): void
    {
        $this->admin();
        $id = $this->createCode();

        $url = self::URL.'/'.$id.'/toggle';

        $this->patchJson($url, ['is_enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->patchJson($url, ['is_enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled');
    }

    public function test_expired_code_cannot_be_enabled(): void
    {
        $this->admin();

        $id = $this->createCode([
            'starts_at' => '2020-01-01T07:00',
            'ends_at' => '2020-01-01T09:00',
        ]);

        $this->patchJson(
            self::URL.'/'.$id.'/toggle',
            ['is_enabled' => true]
        )->assertUnprocessable();
    }

    public function test_unintegrated_scope_cannot_be_enabled(): void
    {
        $this->admin();

        $id = $this->createCode(['scope' => 'topup']);

        $this->patchJson(
            self::URL.'/'.$id.'/toggle',
            ['is_enabled' => true]
        )->assertUnprocessable();
    }

    public function test_history_and_statistics_survive_edit(): void
    {
        $this->admin();
        $id = $this->createCode();

        $this->patchJson(
            self::URL.'/'.$id.'/toggle',
            ['is_enabled' => true]
        )->assertOk();

        $customer = User::factory()->create();

        DB::transaction(fn () =>
            app(PromotionEngine::class)->consume(
                $customer,
                'TEST10',
                'social',
                100000,
                60000,
                null,
                'test_order',
                1
            )
        );

        $this->putJson(
            self::URL.'/'.$id,
            $this->payload(['discount_value' => 20])
        )->assertOk();

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.uses', 1)
            ->assertJsonPath('data.0.customers', 1)
            ->assertJsonPath('data.0.remaining_uses', 99);

        $response = $this->getJson(
            self::URL.'/'.$id.'/history'
        )->assertOk()
         ->assertJsonPath('data.0.code_snapshot', 'TEST10');

        $this->assertEquals(
            10000,
            $response->json('data.0.discount_amount')
        );

        $this->putJson(
            self::URL.'/'.$id,
            $this->payload(['code' => 'OTHER10'])
        )->assertUnprocessable();

        Http::assertNothingSent();
    }

    private function durationPayload(array $overrides = []): array
    {
        $data = $this->payload();
        unset($data['name'], $data['starts_at'], $data['ends_at']);

        return array_merge($data, [
            'duration_seconds' => 259200,
        ], $overrides);
    }

    public function test_new_social_code_activates_immediately(): void
    {
        $this->admin();
        $this->freezeTime();

        $id = $this->postJson(self::URL, $this->durationPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.remaining_seconds', 259200)
            ->json('data.id');

        $code = PromotionCode::findOrFail($id);

        $this->assertTrue($code->is_enabled);
        $this->assertSame('TEST10', $code->name);

        $this->assertEquals(
            now()->timestamp,
            $code->activated_at->timestamp
        );

        $this->assertEquals(
            259200,
            $code->ends_at->timestamp - $code->starts_at->timestamp
        );

        $customer = User::factory()->create();

        $quote = app(PromotionEngine::class)->quote(
            $customer,
            'TEST10',
            'social',
            100000,
            60000
        );

        $this->assertEquals(90000, $quote['paid_amount']);
        $this->assertDatabaseCount('promotion_redemptions', 0);

        $this->travel(3)->days();

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.status', 'expired');
    }

    public function test_existing_draft_keeps_manual_activation(): void
    {
        $this->admin();
        $this->freezeTime();

        $id = $this->postJson(self::URL, $this->durationPayload())
            ->assertCreated()->json('data.id');

        PromotionCode::findOrFail($id)->update([
            'is_enabled' => false,
            'activated_at' => null,
        ]);

        $this->travel(10)->days();

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.0.status', 'disabled')
            ->assertJsonPath('data.0.remaining_seconds', null);

        $this->patchJson(self::URL.'/'.$id.'/toggle', [
            'is_enabled' => true,
        ])->assertOk()
          ->assertJsonPath('data.status', 'active')
          ->assertJsonPath('data.remaining_seconds', 259200);
    }

    public function test_unsupported_duration_scope_stays_disabled(): void
    {
        $this->admin();

        $id = $this->postJson(self::URL, $this->durationPayload([
            'scope' => 'topup',
        ]))->assertCreated()
          ->assertJsonPath('data.is_enabled', false)
          ->assertJsonPath('data.status', 'disabled')
          ->json('data.id');

        $this->assertNull(
            PromotionCode::findOrFail($id)->activated_at
        );

        $this->patchJson(self::URL.'/'.$id.'/toggle', [
            'is_enabled' => true,
        ])->assertUnprocessable();
    }

    public function test_reactivation_does_not_extend_duration(): void
    {
        $this->admin();
        $this->freezeTime();

        $id = $this->postJson(self::URL, $this->durationPayload())
            ->assertCreated()->json('data.id');

        $url = self::URL.'/'.$id.'/toggle';

        $this->patchJson($url, ['is_enabled' => true])->assertOk();

        $end = PromotionCode::findOrFail($id)->ends_at->timestamp;

        $this->patchJson($url, ['is_enabled' => false])->assertOk();

        $this->travel(1)->days();

        $this->patchJson($url, ['is_enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.remaining_seconds', 172800);

        $this->assertSame(
            $end,
            PromotionCode::findOrFail($id)->ends_at->timestamp
        );

        $this->travel(2)->days();

        $this->patchJson($url, ['is_enabled' => false])->assertOk();
        $this->patchJson($url, ['is_enabled' => true])
            ->assertUnprocessable();
    }

    public function test_duration_cannot_change_after_creation(): void
    {
        $this->admin();

        $id = $this->postJson(self::URL, $this->durationPayload())
            ->assertCreated()
            ->assertJsonPath('data.is_enabled', true)
            ->json('data.id');

        $url = self::URL.'/'.$id;
        $end = PromotionCode::findOrFail($id)->ends_at->timestamp;

        $this->putJson($url, $this->durationPayload([
            'duration_seconds' => 7200,
        ]))->assertUnprocessable();

        $this->patchJson($url.'/toggle', [
            'is_enabled' => false,
        ])->assertOk();

        $this->putJson($url, $this->durationPayload([
            'duration_seconds' => 86400,
        ]))->assertUnprocessable();

        $code = PromotionCode::findOrFail($id);

        $this->assertSame(259200, $code->duration_seconds);
        $this->assertSame($end, $code->ends_at->timestamp);
    }

    public function test_invalid_duration_is_rejected(): void
    {
        $this->admin();

        foreach ([0, 3599, 3601, 31539600] as $duration) {
            $this->postJson(self::URL, $this->durationPayload([
                'duration_seconds' => $duration,
            ]))->assertUnprocessable();
        }
    }

    public function test_legacy_validity_is_preserved_when_editing(): void
    {
        $this->admin();

        $id = $this->createCode();
        $code = PromotionCode::findOrFail($id);
        $start = $code->starts_at->timestamp;
        $end = $code->ends_at->timestamp;

        $data = $this->durationPayload(['discount_value' => 15]);
        unset($data['duration_seconds']);

        $this->putJson(self::URL.'/'.$id, $data)->assertOk();

        $code->refresh();

        $this->assertSame($start, $code->starts_at->timestamp);
        $this->assertSame($end, $code->ends_at->timestamp);
        $this->assertNull($code->duration_seconds);
    }

}
