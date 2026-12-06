<?php

namespace App\Console\Commands;

use App\Services\Monitoring\CloudflareAnalytics;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncWebsiteTraffic extends Command
{
    protected $signature = 'monitoring:sync-traffic {--dry-run} {--period-end=}';

    protected $description = 'Đồng bộ thống kê Cloudflare';

    public function handle(CloudflareAnalytics $analytics): int
    {
        $lock = \Illuminate\Support\Facades\Cache::lock(
            'monitoring:cloudflare-sync',
            600
        );

        if (!$lock->get()) {
            $this->warn('Cloudflare sync already running.');

            return self::FAILURE;
        }

        try {
            $data = $analytics->collect($this->option('period-end') ?: null);

            $this->line(json_encode(
                $data,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            ));

            if ($this->option('dry-run')) {
                $this->info('DRY RUN: Không ghi database.');
                return self::SUCCESS;
            }

            DB::table('website_traffic_snapshots')->upsert([
                [
                    ...$data,
                    'countries' => json_encode($data['countries']),
                    'http_statuses' => json_encode($data['http_statuses']),
                    'dimensions' => json_encode($data['dimensions']),
                    'filtered_traffic' => $data['filtered_traffic'] === null
                        ? null
                        : json_encode($data['filtered_traffic']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ], ['period_end'], [
                'period_start',
                'requests',
                'visits',
                'bandwidth_bytes',
                'countries',
                'http_statuses',
                'dimensions',
                'filtered_traffic',
                'exclusion_version',
                'updated_at',
            ]);

            $this->info('Traffic snapshot saved.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Không thể đồng bộ Cloudflare.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
