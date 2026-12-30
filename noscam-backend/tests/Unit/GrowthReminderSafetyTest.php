<?php

namespace Tests\Unit;

use App\Services\CustomerCare\GrowthReminderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GrowthReminderSafetyTest extends TestCase
{
    public function test_consent_cooldown_and_duplicate_prevention(): void
    {
        config([
            'database.default' => 'growth_safety_test',
            'database.connections.growth_safety_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('growth_safety_test');
        DB::setDefaultConnection('growth_safety_test');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Event::fake();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('role');
        });

        $care = require database_path(
            'migrations/2026_12_09_114000_create_customer_care_events_table.php'
        );

        $care->up();

        $preferences = require database_path(
            'migrations/2026_12_31_010000_create_growth_care_preferences.php'
        );

        $preferences->up();

        foreach ([1, 2, 3, 4] as $id) {
            DB::table('users')->insert([
                'id' => $id,
                'role' => $id === 4 ? 'admin' : 'user',
            ]);

            DB::table('customer_care_events')->insert([
                'user_id' => $id,
                'event_key' => $id.':test-completed',
                'event_type' => 'social_order_completed',
                'subject_type' => 'social_order',
                'subject_id' => $id,
                'title' => 'Test',
                'message' => 'Test fixture',
                'is_notification' => false,
                'occurred_at' => now()->subDays(45),
                'created_at' => now()->subDays(45),
                'updated_at' => now()->subDays(45),
            ]);

            DB::table('growth_care_preferences')->insert([
                'user_id' => $id,
                'enabled' => $id !== 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('customer_care_events')->insert([
            'user_id' => 3,
            'event_key' => '3:test-recent',
            'event_type' => 'social_order_created',
            'subject_type' => 'social_order',
            'subject_id' => 3,
            'title' => 'Test recent',
            'message' => 'Test fixture',
            'is_notification' => false,
            'occurred_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(GrowthReminderService::class);

        $preview = $service->run(true);
        $this->assertSame(1, $preview['eligible_batch']);
        $this->assertSame(0, $preview['sent']);

        $first = $service->run(false);
        $this->assertSame(1, $first['sent']);

        $second = $service->run(false);
        $this->assertSame(0, $second['sent']);

        $this->assertSame(
            1,
            DB::table('customer_care_events')
                ->where('event_type', 'growth_return_reminder')
                ->count()
        );

        $this->assertSame(
            1,
            (int) DB::table('customer_care_events')
                ->where('event_type', 'growth_return_reminder')
                ->value('user_id')
        );
    }
}
