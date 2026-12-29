<?php

namespace Tests\Feature\Social;

use App\Models\SocialProviderService;
use App\Models\SocialService;
use App\Services\Social\SmartMappingApprovalService;
use App\Services\Social\SmartMappingRuntime;
use App\Services\Social\SocialOrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\TestCase;
use DomainException;
use RuntimeException;
use ReflectionMethod;

class SmartMappingRuntimeIntegrationTest extends TestCase
{
    public function test_complete_lifecycle(): void
    {
        $previousError = set_error_handler(static fn () => false);
        restore_error_handler();

        $previousException = set_exception_handler(
            static function (\Throwable $e): void {}
        );
        restore_exception_handler();

        try {
            $this->runLifecycle();
        } finally {
            for ($i = 0; $i < 16; $i++) {
                $current = set_error_handler(static fn () => false);
                restore_error_handler();
                if ($current === $previousError) {
                    break;
                }
                restore_error_handler();
            }

            for ($i = 0; $i < 16; $i++) {
                $current = set_exception_handler(
                    static function (\Throwable $e): void {}
                );
                restore_exception_handler();
                if ($current === $previousException) {
                    break;
                }
                restore_exception_handler();
            }
        }
    }

    private function runLifecycle(): void
    {
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // Never execute fixtures unless the actual database
        // connection is SQLite in-memory.
        $db = DB::connection();

        self::assertSame('sqlite', $db->getDriverName());
        self::assertSame(':memory:', $db->getDatabaseName());
        \Illuminate\Support\Facades\Http::preventStrayRequests();

        config(['cache.default' => 'array']);

        Cache::setDefaultDriver('array');

        $this->createFixtureSchema();

        $migration = require dirname(__DIR__, 3)
            .'/database/migrations/'
            .'2026_12_25_110100_create_social_smart_mapping_tables.php';

        $migration->up();

        $this->seedFixtures();

        $dashboard = $app->make(
            \App\Services\Social\SmartMappingDashboardService::class
        );

        $dashboardResult = $dashboard->page(1);

        $dashboardRow = collect($dashboardResult['data'])
            ->first(fn ($row) => $row['id'] === 1);

        self::assertNotNull($dashboardRow);
        self::assertSame('suggested', $dashboardRow['status']);
        self::assertSame(2, $dashboardRow['proposal']['id']);

        self::assertArrayNotHasKey(
            'approval_token',
            $dashboardRow['proposal']
        );

        self::assertSame(
            0,
            DB::table('social_smart_mapping_rules')->count()
        );

        self::assertSame([], $dashboardRow['proposal']['manual_limits_diagnostics']);
        $savedPriceCheckedAt = DB::table('social_provider_services')->where('id', 2)->value('price_checked_at');
        DB::table('social_provider_services')->where('id', 2)->update(['price_checked_at' => now()->subMinutes(16)]);
        $staleRow = collect($dashboard->page(1)['data'])->firstWhere('id', 1);
        self::assertSame(0, $staleRow['eligible_count']);
        self::assertContains('Dự phòng: giá vốn chưa xác minh trong 15 phút.', $staleRow['proposal']['manual_limits_diagnostics']);
        DB::table('social_provider_services')->where('id', 2)->update(['price_checked_at' => $savedPriceCheckedAt]);
        self::assertSame('suggested', collect($dashboard->page(1)['data'])->firstWhere('id', 1)['status']);
        echo PHP_EOL."SMART_MAPPING_DIAGNOSTICS=PASS".PHP_EOL;
        echo PHP_EOL."DASHBOARD_PREVIEW_WITHOUT_APPROVAL=PASS".PHP_EOL;


        $approval = $app->make(
            SmartMappingApprovalService::class
        );

        $runtime = $app->make(
            SmartMappingRuntime::class
        );

        $orders = $app->make(
            SocialOrderService::class
        );

        $source = fn () =>
            SocialProviderService::query()->findOrFail(1);

        $service = fn () =>
            SocialService::query()->findOrFail(100);

        $historyBefore = json_encode(
            DB::table('social_orders')
                ->orderBy('id')
                ->get()
        );

        /*
         * 1. Preview and cross-provider safety.
         */
        $review = $approval->review($source());

        self::assertCount(1, $review['data']);
        self::assertSame(2, $review['data'][0]['id']);

        $token = $review['data'][0]['approval_token'];

        self::assertIsString($token);
        self::assertSame(64, strlen($token));

        echo PHP_EOL."SAME_PROVIDER_PREVIEW=PASS".PHP_EOL;

        // V2 approval is exercised only on the in-memory fixture.
        $pricedReview = $approval->review($source())['data'][0];

        self::assertIsString($pricedReview['price_approval_token']);

        $chosenPrice = (float) $pricedReview['cost_per_1000'] + 40000;

        $pricedDraft = $approval->approve(
            $source(),
            2,
            $pricedReview['price_approval_token'],
            1,
            $chosenPrice
        );

        self::assertFalse((bool) $pricedDraft->enabled);

        self::assertEquals(
            $chosenPrice,
            $pricedDraft->pricing['backup_sell_price_per_1000']
        );

        self::assertEquals(
            40000,
            $pricedDraft->pricing['approved_margin_per_1000']
        );

        self::assertNull(
            DB::table('social_provider_services')
                ->where('id', 2)
                ->value('social_service_id')
        );

        $originalPrice = (float) $service()->sell_price_per_1000;

        $originalAvailability = DB::table('social_provider_services')
            ->where('id', 1)
            ->value('provider_availability');

        $runtime->setEnabled($source(), true, 1);

        self::assertNull(
            DB::table('social_provider_services')
                ->where('id', 2)
                ->value('social_service_id')
        );

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update(['provider_availability' => 'unavailable']);

        $quote = $runtime->quote($service());

        self::assertSame(2, (int) $quote['source']->id);
        self::assertEquals($chosenPrice, $quote['sell_price_per_1000']);

        $publicModel = $service();
        $runtime->applyCatalogPrices([$publicModel]);

        self::assertEquals(
            $chosenPrice,
            $publicModel->sell_price_per_1000
        );

        self::assertEquals(
            $originalPrice,
            $service()->sell_price_per_1000
        );

        $pricingMethod = new \ReflectionMethod(
            SocialOrderService::class,
            'resolveOrderPricing'
        );

        $store = $service();

        $qty = max(
            (int) $store->min_quantity,
            min(1000, (int) $store->max_quantity)
        );

        [$selectedSource, $sellAmount, $costAmount] =
            $pricingMethod->invoke(
                $orders,
                $store,
                $qty,
                strtolower((string) $store->platform),
                strtolower((string) $store->category)
            );

        self::assertSame(2, (int) $selectedSource->id);

        self::assertEquals(
            round($chosenPrice * $qty / 1000, 4),
            $sellAmount
        );

        try {
            $runtime->validateOrderSelection(
                $store,
                $selectedSource,
                $qty,
                (float) $costAmount,
                (float) $sellAmount,
                $chosenPrice + 1
            );

            self::fail('Stale customer price was accepted.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString(
                'Giá dịch vụ đã thay đổi',
                $e->getMessage()
            );
        }

        try {
            $runtime->validateOrderSelection(
                $store,
                $selectedSource,
                $qty,
                (float) $costAmount,
                (float) $sellAmount
            );

            self::fail('Missing customer price was accepted.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString(
                'Giá dịch vụ đã thay đổi',
                $e->getMessage()
            );
        }

        $runtime->validateOrderSelection(
            $store,
            $selectedSource,
            $qty,
            (float) $costAmount,
            (float) $sellAmount,
            $chosenPrice
        );

        echo PHP_EOL."V2_BACKUP_EFFECTIVE_PRICE=PASS".PHP_EOL;
        echo "V2_STALE_CUSTOMER_PRICE_BLOCKED=PASS".PHP_EOL;

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update(['provider_availability' => 'available']);

        $restored = $runtime->quote($service());

        self::assertSame(1, (int) $restored['source']->id);
        self::assertEquals(
            $originalPrice,
            $restored['sell_price_per_1000']
        );

        $runtime->setEnabled($source(), false, 1);

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update(['provider_availability' => $originalAvailability]);

        self::assertEquals(
            $originalPrice,
            $service()->sell_price_per_1000
        );

        echo "V2_ORIGINAL_PRICE_AUTO_RESTORE=PASS".PHP_EOL;

        // Remove ONLY isolated test drafts before running legacy lifecycle.
        DB::table('social_smart_mapping_events')->delete();
        DB::table('social_smart_mapping_rules')->delete();

        echo PHP_EOL."V2_PRICED_LIFECYCLE=PASS".PHP_EOL;


        /*
         * 2. Invalid approval must not create a rule.
         */
        try {
            $approval->approve(
                $source(),
                2,
                str_repeat('0', 64),
                1
            );

            self::fail('Invalid token was accepted.');
        } catch (DomainException $e) {
            self::assertSame(
                0,
                DB::table('social_smart_mapping_rules')->count()
            );
        }

        echo "INVALID_APPROVAL_TOKEN=PASS".PHP_EOL;

        /*
         * 3. Price changed after preview.
         */
        DB::table('social_provider_services')
            ->where('id', 2)
            ->update(['cost_price_per_1000' => 23000]);

        try {
            $approval->approve(
                $source(),
                2,
                $token,
                1
            );

            self::fail('Outdated price token was accepted.');
        } catch (DomainException $e) {
            self::assertSame(
                0,
                DB::table('social_smart_mapping_rules')->count()
            );
        }

        echo "STALE_APPROVAL_REJECTED=PASS".PHP_EOL;

        /*
         * 4. Approve fresh data, but keep rule disabled.
         */
        $review = $approval->review($source());

        $rule = $approval->approve(
            $source(),
            2,
            $review['data'][0]['approval_token'],
            1
        );

        self::assertSame(1, (int) $rule->primary_source_id);
        self::assertSame(2, (int) $rule->backup_source_id);
        self::assertFalse((bool) $rule->enabled);

        self::assertNull(
            SocialProviderService::query()
                ->findOrFail(2)
                ->social_service_id
        );

        echo "APPROVAL_DRAFT=PASS".PHP_EOL;

        /*
         * 5. Enable automation.
         */
        $rule = $runtime->setEnabled(
            $source(),
            true,
            1
        );

        self::assertTrue((bool) $rule->enabled);

        self::assertSame(
            100,
            (int) SocialProviderService::query()
                ->findOrFail(2)
                ->social_service_id
        );

        self::assertSame(
            1,
            (int) $runtime->select($service())->id
        );

        echo "ENABLE_AUTOMATION=PASS".PHP_EOL;

        /*
         * 6. Actual order pricing method must select primary.
         * No order creation and no wallet operations.
         */
        $pricing = new ReflectionMethod(
            SocialOrderService::class,
            'resolveOrderPricing'
        );

        $quote = fn () => $pricing->invoke(
            $orders,
            $service(),
            1000,
            'instagram',
            'follow'
        );

        [$selected, $sell, $cost] = $quote();

        self::assertSame(1, (int) $selected->id);
        self::assertEquals(35000, $sell);
        self::assertEquals(20000, $cost);

        echo "PRIMARY_ORDER_PRICING=PASS".PHP_EOL;

        /*
         * 7. Simulate provider disabling primary channel.
         */
        DB::table('social_provider_services')
            ->where('id', 1)
            ->update([
                'provider_availability' => 'unavailable',
                'price_checked_at' => null,
            ]);

        self::assertSame(
            'backup',
            $runtime->evaluate(100)
        );

        [$selected, $sell, $cost] = $quote();

        self::assertSame(2, (int) $selected->id);
        self::assertSame(10, (int) $selected->social_provider_id);
        self::assertEquals(35000, $sell);
        self::assertEquals(23000, $cost);

        echo "FAILOVER_TO_APPROVED_BACKUP=PASS".PHP_EOL;
        echo "BACKUP_SELL_PRICE_UNCHANGED=PASS".PHP_EOL;

        /*
         * 8. A stale source selected before outage must be
         * rejected inside order creation transaction.
         */
        try {
            DB::transaction(function () use (
                $runtime,
                $service,
                $source
            ) {
                $runtime->validateOrderSelection(
                    $service(),
                    $source(),
                    1000,
                    20000
                );
            });

            self::fail('Obsolete order source was accepted.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString(
                'Vui lòng',
                $e->getMessage()
            );
        }

        echo "ORDER_TRANSACTION_SOURCE_GUARD=PASS".PHP_EOL;

        /*
         * 9. Provider reopens original channel with new cost.
         * Retail price must remain exactly 35,000.
         */
        $originalData = [
            'type' => 'Default',
            'refill' => true,
            'description' => 'Stable quality',
            'rate' => 21000,
        ];

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update([
                'provider_availability' => 'available',
                'cost_price_per_1000' => 21000,
                'last_synced_at' => now(),
                'price_checked_at' => now(),
                'provider_data' => json_encode($originalData),
            ]);

        self::assertSame(
            'primary',
            $runtime->evaluate(100)
        );

        [$selected, $sell, $cost] = $quote();

        self::assertSame(1, (int) $selected->id);
        self::assertEquals(35000, $sell);
        self::assertEquals(21000, $cost);

        self::assertTrue(
            DB::table('social_smart_mapping_events')
                ->where('reason', 'primary_restored')
                ->exists()
        );

        echo "AUTO_RESTORE_ORIGINAL_SERVER=PASS".PHP_EOL;
        echo "RESTORED_SELL_PRICE_UNCHANGED=PASS".PHP_EOL;
        echo "RESTORED_COST_UPDATED=PASS".PHP_EOL;

        /*
         * 10. Changed contract must not silently restore.
         */
        DB::table('social_provider_services')
            ->where('id', 1)
            ->update(['provider_availability' => 'unavailable']);

        self::assertSame(
            'backup',
            $runtime->evaluate(100)
        );

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update([
                'provider_availability' => 'available',
                'provider_data' => json_encode(
                    array_replace($originalData, ['refill' => false])
                ),
            ]);

        self::assertSame(
            'backup',
            $runtime->evaluate(100)
        );

        echo "CHANGED_CONTRACT_RESTORE_BLOCKED=PASS".PHP_EOL;

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update([
                'provider_data' => json_encode($originalData),
            ]);

        self::assertSame(
            'primary',
            $runtime->evaluate(100)
        );

        /*
         * 11. Both sources unavailable: no cross-provider route.
         */
        DB::table('social_provider_services')
            ->whereIn('id', [1, 2])
            ->update([
                'provider_availability' => 'unavailable',
            ]);

        self::assertSame(
            'blocked',
            $runtime->evaluate(100)
        );

        try {
            $quote();

            self::fail('Unavailable source was accepted.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString(
                'tạm ngưng',
                $e->getMessage()
            );
        }

        echo "NO_UNAPPROVED_PROVIDER_FALLBACK=PASS".PHP_EOL;

        /*
         * 12. Explicit admin disable must be respected.
         */
        DB::table('social_provider_services')
            ->where('id', 1)
            ->update([
                'provider_availability' => 'available',
                'is_active' => false,
                'price_checked_at' => now(),
            ]);

        self::assertSame(
            'blocked',
            $runtime->evaluate(100)
        );

        echo "MANUAL_DISABLE_RESPECTED=PASS".PHP_EOL;

        DB::table('social_provider_services')
            ->where('id', 1)
            ->update(['is_active' => true]);

        /*
         * 13. Disable automation without deleting backup record.
         */
        $rule = $runtime->setEnabled(
            $source(),
            false,
            1
        );

        self::assertFalse((bool) $rule->enabled);

        self::assertNull(
            SocialProviderService::query()
                ->findOrFail(2)
                ->social_service_id
        );

        self::assertNull(
            $runtime->select($service())
        );

        echo "DISABLE_AUTOMATION=PASS".PHP_EOL;

        /*
         * 14. Historical orders and retail price are untouched.
         */
        self::assertEquals(
            35000,
            $service()->sell_price_per_1000
        );

        self::assertSame(
            $historyBefore,
            json_encode(
                DB::table('social_orders')
                    ->orderBy('id')
                    ->get()
            )
        );

        echo "HISTORICAL_ORDERS_UNCHANGED=PASS".PHP_EOL;
        echo "FINAL_RETAIL_PRICE_UNCHANGED=PASS".PHP_EOL;


        DB::table('social_smart_mapping_events')->delete();
        DB::table('social_smart_mapping_rules')->delete();
        DB::table('social_providers')->where('id', 10)->update([
            'driver' => 'vietnamfb', 'last_synced_at' => now(), 'last_error' => null,
        ]);
        DB::table('social_services')->where('id', 100)->update([
            'name' => 'Facebook Group Member', 'platform' => 'facebook', 'category' => 'member',
            'min_quantity' => 100, 'max_quantity' => 10000, 'sell_price_per_1000' => 60000,
        ]);
        $metadata = json_encode(['type' => 'Default', 'min' => 1, 'max' => 1000000,
            'min_verified' => false, 'max_verified' => false, 'provider_data' => []]);
        foreach ([1 => 12, 2 => 3] as $id => $channel) {
            DB::table('social_provider_services')->where('id', $id)->update([
                'provider_service_id' => 'GROUP_MEMBER:'.$channel,
                'provider_service_name' => 'Facebook Group Member - Channel '.$channel,
                'cost_price_per_1000' => $id === 1 ? 20 : 30,
                'provider_availability' => $id === 1 ? 'unavailable' : 'available',
                'is_active' => true, 'min_quantity' => 1, 'max_quantity' => 1000000,
                'provider_data' => $metadata, 'last_synced_at' => now(), 'price_checked_at' => now(),
            ]);
        }
        $candidate = collect($approval->review($source())['data'])->first(fn($r) => (int)$r['id'] === 2);
        self::assertNotNull($candidate);
        self::assertNull($candidate['price_approval_token']);
        self::assertIsString($candidate['manual_limits_token']);
        self::assertNull($candidate['known_min_quantity']);
        self::assertNull($candidate['known_max_quantity']);
        self::assertEquals(70000, $candidate['suggested_sell_per_1000']);
        foreach ([[0,1000],[200,100],[1,100000001]] as [$min,$max]) {
            try {
                $approval->approve($source(),2,$candidate['manual_limits_token'],1,70000,$min,$max);
                self::fail('Invalid range accepted');
            } catch (DomainException $e) {
                self::assertSame(0, DB::table('social_smart_mapping_rules')->count());
            }
        }
        $draft = $approval->approve($source(),2,$candidate['manual_limits_token'],1,70000,500,30000);
        self::assertFalse((bool)$draft->enabled);
        self::assertSame(['min_quantity'=>500,'max_quantity'=>30000],$draft->manual_limits['backup']);
        self::assertNull($runtime->quote($service()));
        DB::table('social_provider_services')->where('id',2)->update([
            'provider_data'=>json_encode(['type'=>'Default','provider_data'=>['max'=>20000]]),
        ]);
        try {
            $runtime->setEnabled($source(),true,1);
            self::fail('Changed provider limits accepted');
        } catch (DomainException $e) {
            self::assertFalse((bool)$approval->rule(100)->enabled);
        }
        DB::table('social_provider_services')->where('id',2)->update(['provider_data'=>$metadata]);
        $runtime->setEnabled($source(),true,1);
        $q=$runtime->quote($service());
        self::assertSame(2,(int)$q['source']->id);
        self::assertSame(500,$q['min_quantity']);
        self::assertSame(30000,$q['max_quantity']);
        self::assertEquals(70000,$q['sell_price_per_1000']);
        $catalog=$service();
        $runtime->applyCatalogPrices([$catalog]);
        self::assertEquals(500,$catalog->min_quantity);
        self::assertEquals(30000,$catalog->max_quantity);
        self::assertEquals(70000,$catalog->sell_price_per_1000);
        self::assertEquals(10000,$service()->max_quantity);
        self::assertEquals(60000,$service()->sell_price_per_1000);
        $checkout=new \ReflectionMethod(SocialOrderService::class,'resolveOrderPricing');
        foreach ([499,30001] as $qty) {
            try {
                $checkout->invoke($orders,$service(),$qty,'facebook','member');
                self::fail('Invalid checkout quantity accepted');
            } catch (RuntimeException $e) {
                self::assertStringContainsString('Số lượng',$e->getMessage());
            }
        }
        [$selected,$sellAmount,$costAmount]=$checkout->invoke($orders,$service(),15000,'facebook','member');
        self::assertSame(2,(int)$selected->id);
        self::assertEquals(1050000,$sellAmount);
        self::assertEquals(450000,$costAmount);
        $runtime->validateOrderSelection($service(),$selected,15000,(float)$costAmount,(float)$sellAmount,70000);
        try {
            $runtime->validateOrderSelection($service(),$selected,30001,900030,2100070,70000);
            self::fail('Invalid transaction quantity accepted');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Số lượng',$e->getMessage());
        }
        DB::table('social_provider_services')->where('id',1)->update([
            'provider_availability'=>'available','last_synced_at'=>now(),'price_checked_at'=>now(),
        ]);
        $q=$runtime->quote($service());
        self::assertSame(1,(int)$q['source']->id);
        self::assertSame(100,$q['min_quantity']);
        self::assertSame(10000,$q['max_quantity']);
        self::assertEquals(60000,$q['sell_price_per_1000']);
        $runtime->setEnabled($source(),false,1);
        self::assertEquals(1000000,DB::table('social_provider_services')->where('id',2)->value('max_quantity'));
        self::assertSame($historyBefore,json_encode(DB::table('social_orders')->orderBy('id')->get()));
        $known=['provider_driver'=>'standard_smm','limits_verified'=>true,'min_quantity'=>500,'max_quantity'=>20000];
        self::assertNull(\App\Services\Social\SmartMappingLimits::apply($known,['min_quantity'=>100,'max_quantity'=>20000]));
        self::assertNull(\App\Services\Social\SmartMappingLimits::apply($known,['min_quantity'=>500,'max_quantity'=>30000]));
        self::assertNotNull(\App\Services\Social\SmartMappingLimits::apply($known,['min_quantity'=>500,'max_quantity'=>10000]));
        echo "V21_MANUAL_LIMITS_LIFECYCLE=PASS".PHP_EOL;

        echo "COMPLETE_SMART_MAPPING_LIFECYCLE=PASS".PHP_EOL;
    }

    private function createFixtureSchema(): void
    {
        Schema::create('social_providers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('driver');
            $t->string('status');
            $t->boolean('auto_sync');
            $t->decimal('exchange_rate_to_vnd', 18, 4);
            $t->decimal('price_multiplier', 18, 6);
            $t->timestamp('last_synced_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('social_services', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('platform');
            $t->string('category');
            $t->boolean('is_active');
            $t->unsignedInteger('min_quantity');
            $t->unsignedInteger('max_quantity');
            $t->decimal('sell_price_per_1000', 18, 4);
            $t->timestamps();
        });

        Schema::create(
            'social_provider_services',
            function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('social_provider_id');
                $t->unsignedBigInteger('social_service_id')->nullable();
                $t->string('provider_service_id');
                $t->string('provider_service_name');
                $t->decimal('cost_price_per_1000', 18, 4);
                $t->unsignedInteger('min_quantity');
                $t->unsignedInteger('max_quantity');
                $t->unsignedInteger('priority');
                $t->boolean('is_active');
                $t->string('provider_availability');
                $t->json('provider_data');
                $t->timestamp('last_synced_at')->nullable();
                $t->timestamp('price_checked_at')->nullable();
                $t->timestamps();
            }
        );

        Schema::create('social_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('social_provider_id');
            $t->unsignedBigInteger('social_provider_service_id');
            $t->decimal('sell_amount', 18, 4);
            $t->decimal('cost_amount', 18, 4);
            $t->string('status');
        });
    }

    private function seedFixtures(): void
    {
        $provider = [
            'name' => 'Fixture Provider',
            'driver' => 'bufflikenhanh_v2',
            'status' => 'active',
            'auto_sync' => true,
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
            'last_synced_at' => now(),
            'last_error' => null,
        ];

        DB::table('social_providers')->insert([
            array_merge($provider, ['id' => 10]),
            array_merge($provider, [
                'id' => 11,
                'name' => 'Other Fixture Provider',
            ]),
        ]);

        DB::table('social_services')->insert([
            'id' => 100,
            'name' => 'Instagram Followers',
            'platform' => 'instagram',
            'category' => 'follow',
            'is_active' => true,
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 35000,
        ]);

        $row = [
            'social_provider_id' => 10,
            'social_service_id' => null,
            'provider_service_id' => 'B',
            'provider_service_name' =>
                'Instagram Followers Server 2',
            'cost_price_per_1000' => 22000,
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'priority' => 100,
            'is_active' => true,
            'provider_availability' => 'available',
            'last_synced_at' => now(),
            'price_checked_at' => now(),
            'provider_data' => json_encode([
                'type' => 'Default',
                'refill' => true,
                'description' => 'Stable quality',
                'rate' => 20000,
            ]),
        ];

        DB::table('social_provider_services')->insert([
            array_replace($row, [
                'id' => 1,
                'social_service_id' => 100,
                'provider_service_id' => 'A',
                'provider_service_name' =>
                    'Instagram Followers Server 1',
                'cost_price_per_1000' => 20000,
            ]),
            array_replace($row, [
                'id' => 2,
            ]),
            array_replace($row, [
                'id' => 3,
                'social_provider_id' => 11,
                'provider_service_id' => 'C',
            ]),
        ]);

        DB::table('social_orders')->insert([
            'id' => 999,
            'social_provider_id' => 10,
            'social_provider_service_id' => 1,
            'sell_amount' => 35000,
            'cost_amount' => 20000,
            'status' => 'completed',
        ]);
    }
}
