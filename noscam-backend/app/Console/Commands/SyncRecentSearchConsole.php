<?php

namespace App\Console\Commands;

use App\Services\Monitoring\GoogleSearchConsole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncRecentSearchConsole extends Command
{
    protected $signature = 'monitoring:sync-gsc-recent';

    protected $description =
        'Collect recent Google Search Console performance';

    public function handle(
        GoogleSearchConsole $google
    ): int {
        $lock = Cache::lock(
            'monitoring:gsc-recent-sync-lock',
            120
        );

        if (!$lock->get()) {
            $this->info('Recent GSC sync already running.');

            return self::SUCCESS;
        }

        try {
            $result = $google->recentPerformance();

            Cache::put(
                'monitoring:gsc-recent-v1',
                [
                    'checked_at' => now()->toIso8601String(),
                    'result' => $result,
                ],
                604800
            );

            Cache::forget(
                'monitoring:gsc-recent-error'
            );

            $this->info('Recent GSC sync: PASS');

            foreach (['today', 'yesterday'] as $key) {
                $day = $result[$key];

                $this->line(
                    $key . ': ' . json_encode(
                        $day,
                        JSON_UNESCAPED_UNICODE
                    )
                );
            }

            return self::SUCCESS;

        } catch (\Throwable $e) {
            Cache::put(
                'monitoring:gsc-recent-error',
                now()->toIso8601String(),
                604800
            );

            $this->error(
                'Recent GSC sync failed. Previous cache preserved.'
            );

            return self::FAILURE;

        } finally {
            $lock->release();
        }
    }
}
