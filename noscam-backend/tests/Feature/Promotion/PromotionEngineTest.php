<?php

namespace Tests\Feature\Promotion;

use App\Models\PromotionCode;
use App\Models\PromotionRedemption;
use App\Models\User;
use App\Services\Promotion\PromotionEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class PromotionEngineTest extends TestCase
{
    use RefreshDatabase;

    private function promotion(array $overrides = []): PromotionCode
    {
        return PromotionCode::create(array_merge([
            'code' => 'TEST10',
            'name' => 'Local test only',
            'scope' => 'social',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'min_amount' => 10000,
            'max_discount' => 20000,
            'max_total_uses' => 100,
            'max_uses_per_user' => 1,
            'audience' => 'all',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'is_enabled' => true,
        ], $overrides));
    }

    public function test_quote_does_not_consume_usage(): void
    {
        $this->promotion();
        $user = User::factory()->create();

        $quote = app(PromotionEngine::class)->quote(
            $user, 'test10', 'social', 100000, 60000
        );

        $this->assertEquals(10000, $quote['discount_amount']);
        $this->assertEquals(90000, $quote['paid_amount']);
        $this->assertDatabaseCount('promotion_redemptions', 0);
    }

    public function test_discount_cap(): void
    {
        $this->promotion();

        $quote = app(PromotionEngine::class)->quote(
            User::factory()->create(),
            'TEST10', 'social', 500000, 300000
        );

        $this->assertEquals(20000, $quote['discount_amount']);
        $this->assertEquals(480000, $quote['paid_amount']);
    }

    public function test_fixed_discount(): void
    {
        $this->promotion([
            'discount_type' => 'fixed',
            'discount_value' => 15000,
        ]);

        $quote = app(PromotionEngine::class)->quote(
            User::factory()->create(),
            'TEST10', 'social', 100000, 60000
        );

        $this->assertEquals(85000, $quote['paid_amount']);
    }

    public function test_expired_code_is_rejected(): void
    {
        $this->promotion([
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
        ]);

        $this->expectException(RuntimeException::class);

        app(PromotionEngine::class)->quote(
            User::factory()->create(),
            'TEST10', 'social', 100000, 60000
        );
    }

    public function test_future_code_is_rejected(): void
    {
        $this->promotion([
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(2),
        ]);

        $this->expectException(RuntimeException::class);

        app(PromotionEngine::class)->quote(
            User::factory()->create(),
            'TEST10', 'social', 100000, 60000
        );
    }

    public function test_discount_cannot_create_loss(): void
    {
        $this->promotion();

        $this->expectException(RuntimeException::class);

        app(PromotionEngine::class)->quote(
            User::factory()->create(),
            'TEST10', 'social', 100000, 95000
        );
    }

    public function test_history_survives_code_edit(): void
    {
        $promotion = $this->promotion();
        $user = User::factory()->create();
        $engine = app(PromotionEngine::class);

        $record = DB::transaction(fn () => $engine->consume(
            $user, 'TEST10', 'social',
            100000, 60000, null, 'test_order', 1
        ));

        $promotion->update([
            'discount_value' => 20,
            'is_enabled' => false,
        ]);

        $this->assertEquals('TEST10', $record->fresh()->code_snapshot);
        $this->assertEquals(10000, $record->fresh()->discount_amount);
        $this->assertEquals(90000, $record->fresh()->paid_amount);
        $this->assertEquals(
            10,
            $record->fresh()->rule_snapshot['discount_value']
        );
    }

    public function test_retry_does_not_consume_twice(): void
    {
        $this->promotion();
        $user = User::factory()->create();
        $engine = app(PromotionEngine::class);

        $consume = fn () => DB::transaction(
            fn () => $engine->consume(
                $user, 'TEST10', 'social',
                100000, 60000, null, 'test_order', 1
            )
        );

        $first = $consume();
        $second = $consume();

        $this->assertEquals($first->id, $second->id);
        $this->assertDatabaseCount('promotion_redemptions', 1);
    }

    public function test_user_usage_limit(): void
    {
        $this->promotion();
        $user = User::factory()->create();
        $engine = app(PromotionEngine::class);

        DB::transaction(fn () => $engine->consume(
            $user, 'TEST10', 'social',
            100000, 60000, null, 'test_order', 1
        ));

        $this->expectException(RuntimeException::class);

        DB::transaction(fn () => $engine->consume(
            $user, 'TEST10', 'social',
            100000, 60000, null, 'test_order', 2
        ));
    }

    public function test_total_usage_limit(): void
    {
        $this->promotion(['max_total_uses' => 1]);

        $engine = app(PromotionEngine::class);

        DB::transaction(fn () => $engine->consume(
            User::factory()->create(),
            'TEST10', 'social',
            100000, 60000, null, 'test_order', 1
        ));

        $this->expectException(RuntimeException::class);

        DB::transaction(fn () => $engine->consume(
            User::factory()->create(),
            'TEST10', 'social',
            100000, 60000, null, 'test_order', 2
        ));
    }

    public function test_failed_payment_rolls_back_usage(): void
    {
        $this->promotion();
        $user = User::factory()->create();

        try {
            DB::transaction(function () use ($user) {
                app(PromotionEngine::class)->consume(
                    $user, 'TEST10', 'social',
                    100000, 60000, null, 'test_order', 1
                );

                throw new RuntimeException('Simulated payment failure');
            });

            $this->fail('Expected payment failure');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Simulated payment failure',
                $e->getMessage()
            );
        }

        $this->assertDatabaseCount('promotion_redemptions', 0);
    }

    public function test_topup_bonus_is_separate_from_principal(): void
    {
        $this->promotion(['scope' => 'topup']);

        $quote = app(PromotionEngine::class)->quote(
            User::factory()->create(),
            'TEST10', 'topup', 100000
        );

        $this->assertEquals(100000, $quote['paid_amount']);
        $this->assertEquals(10000, $quote['bonus_amount']);
        $this->assertEquals(0, $quote['discount_amount']);
    }
}
