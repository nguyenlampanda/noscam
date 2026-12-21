<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExpiredDatabaseCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_preserves_active_cache_and_locks(): void
    {
        config([
            'cache.default' => 'database',
            'cache.stores.database.connection' => null,
            'cache.stores.database.table' => 'cache',
            'cache.stores.database.lock_table' => 'cache_locks',
        ]);

        $now = now()->timestamp;

        DB::table('cache')->insert([
            [
                'key' => 'test-expired',
                'value' => 'expired',
                'expiration' => $now - 600,
            ],
            [
                'key' => 'test-active',
                'value' => 'active',
                'expiration' => $now + 600,
            ],
            [
                'key' => 'test-recent',
                'value' => 'recent',
                'expiration' => $now - 10,
            ],
        ]);

        DB::table('cache_locks')->insert([
            'key' => 'test-scheduler-lock',
            'owner' => 'test-owner',
            'expiration' => $now + 600,
        ]);

        $this->artisan('noscam:prune-expired-cache', [
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('cache', [
            'key' => 'test-expired',
        ]);

        $this->artisan('noscam:prune-expired-cache')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('cache', [
            'key' => 'test-expired',
        ]);

        $this->assertDatabaseHas('cache', [
            'key' => 'test-active',
        ]);

        $this->assertDatabaseHas('cache', [
            'key' => 'test-recent',
        ]);

        $this->assertDatabaseHas('cache_locks', [
            'key' => 'test-scheduler-lock',
        ]);

        $this->artisan('noscam:prune-expired-cache')
            ->assertExitCode(0);
    }
}
