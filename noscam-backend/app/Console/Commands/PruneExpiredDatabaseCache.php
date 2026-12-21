<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneExpiredDatabaseCache extends Command
{
    protected $signature = 'noscam:prune-expired-cache
        {--dry-run : Count expired entries without deleting}';

    protected $description = 'Remove expired database cache entries in bounded batches';

    public function handle(): int
    {
        if (config('cache.default') !== 'database') {
            $this->info('Database cache is not the default store.');

            return self::SUCCESS;
        }

        $store = config('cache.stores.database');

        $connection = DB::connection($store['connection'] ?? null);
        $table = $store['table'] ?? 'cache';

        if ($table === ($store['lock_table'] ?? 'cache_locks')) {
            $this->error('Cache table cannot be the lock table.');

            return self::FAILURE;
        }

        $cutoff = now()->timestamp - 300;

        if ($this->option('dry-run')) {
            $count = $connection->table($table)
                ->where('expiration', '<=', $cutoff)
                ->count();

            $this->info("Expired cache entries: {$count}");

            return self::SUCCESS;
        }

        $deleted = 0;

        for ($batch = 0; $batch < 20; $batch++) {
            $keys = $connection->table($table)
                ->where('expiration', '<=', $cutoff)
                ->orderBy('expiration')
                ->limit(500)
                ->pluck('key');

            if ($keys->isEmpty()) {
                break;
            }

            $deleted += $connection->table($table)
                ->whereIn('key', $keys)
                ->where('expiration', '<=', $cutoff)
                ->delete();
        }

        $this->info("Deleted expired cache entries: {$deleted}");

        return self::SUCCESS;
    }
}
