<?php

namespace App\Console\Commands;

use App\Services\Monitoring\GoogleSearchConsole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncSearchConsole extends Command
{
    protected $signature =
        'monitoring:sync-gsc {--days=}';

    protected $description =
        'Refresh Google Search Console monitoring cache';

    public function handle(GoogleSearchConsole $gsc): int
    {
        $option = $this->option('days');

        if (
            $option !== null &&
            !in_array((string) $option, ['7', '28', '90'], true)
        ) {
            $this->error('Invalid date range');

            return self::FAILURE;
        }

        $lock = Cache::lock('monitoring:gsc-sync', 1800);

        if (!$lock->get()) {
            $this->info('GSC sync already running');

            return self::SUCCESS;
        }

        try {
            $checks = [
                'monitoring:gsc-sitemaps' => [
                    3600,
                    fn () => $gsc->sitemaps(),
                ],
                'monitoring:gsc-homepage' => [
                    21600,
                    fn () => $gsc->inspectHomepage(),
                ],
            ];

            foreach (
                $option === null
                    ? [7, 28, 90]
                    : [(int) $option]
                as $days
            ) {
                $checks['monitoring:gsc-performance:'.$days] = [
                    21600,
                    fn () => $gsc->performance($days),
                ];
            }

            $failed = 0;

            foreach ($checks as $key => [$interval, $callback]) {
                $previous = Cache::get($key);

                if (
                    is_array($previous) &&
                    isset($previous['checked_at']) &&
                    strtotime($previous['checked_at']) >
                        time() - $interval
                ) {
                    $this->info($key.': FRESH');
                    continue;
                }

                try {
                    $result = $callback();

                    Cache::put($key, [
                        'checked_at' => now()->toIso8601String(),
                        'result' => $result,
                    ], 604800);

                    $this->info($key.': PASS');
                } catch (\Throwable $e) {
                    $failed++;

                    $this->warn(
                        $key.': FAILED - previous cache preserved'
                    );
                }
            }

            return $failed === 0
                ? self::SUCCESS
                : self::FAILURE;

        } finally {
            $lock->release();
        }
    }
}
