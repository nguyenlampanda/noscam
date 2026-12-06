<?php

namespace App\Console\Commands;

use App\Services\Monitoring\InternalTraffic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class BackfillWebsiteTraffic extends Command
{
    protected $signature = 'monitoring:backfill-traffic
        {--hours=6}
        {--limit=2}
        {--dry-run}';

    protected $description =
        'Fill missing Cloudflare traffic snapshots';

    public function handle(InternalTraffic $internal): int
    {
        $hours = filter_var(
            $this->option('hours'),
            FILTER_VALIDATE_INT
        );

        $limit = filter_var(
            $this->option('limit'),
            FILTER_VALIDATE_INT
        );

        if (
            $hours === false ||
            $hours < 1 ||
            $hours > 24 ||
            $limit === false ||
            $limit < 1 ||
            $limit > 6
        ) {
            $this->error('Invalid hours or limit.');

            return self::FAILURE;
        }

        $lock = Cache::lock(
            'monitoring:backfill-traffic',
            1800
        );

        if (!$lock->get()) {
            $this->warn('Backfill already running.');

            return self::SUCCESS;
        }

        try {
            return $this->backfill(
                $internal,
                $hours,
                $limit
            );
        } finally {
            $lock->release();
        }
    }

    private function backfill(
        InternalTraffic $internal,
        int $hours,
        int $limit
    ): int {
        $end = now('UTC')
            ->subMinutes(15)
            ->startOfMinute();

        $end->subMinutes($end->minute % 5);

        $start = $end->copy()->subHours($hours);

        $ips = $internal->excludedIps();

        sort($ips, SORT_STRING);

        $version = hash(
            'sha256',
            json_encode($ips, JSON_THROW_ON_ERROR)
        );

        $rows = DB::table('website_traffic_snapshots')
            ->where(
                'period_end',
                '>',
                $start->toDateTimeString()
            )
            ->where(
                'period_end',
                '<=',
                $end->toDateTimeString()
            )
            ->get([
                'period_end',
                'filtered_traffic',
                'exclusion_version',
                'updated_at',
            ])
            ->keyBy('period_end');

        $missing = [];
        $outdated = [];

        for (
            $cursor = $end->copy();
            $cursor->gt($start);
            $cursor->subMinutes(5)
        ) {
            $key = $cursor->toDateTimeString();

            $row = $rows->get($key);

            if (!$row) {
                $missing[] = $key;

                continue;
            }

            if (
                $ips &&
                (
                    $row->exclusion_version !== $version ||
                    $row->filtered_traffic === null
                )
            ) {
                $outdated[] = $key;
            }
        }

        $selected = [];

        // Reserve capacity for both missing and outdated data.
        while (
            count($selected) < $limit &&
            ($missing || $outdated)
        ) {
            if ($missing) {
                $selected[] = array_shift($missing);
            }

            if (
                count($selected) < $limit &&
                $outdated
            ) {
                $selected[] = array_shift($outdated);
            }
        }

        // Refresh a recent snapshot when capacity remains.
        $recent = $end->toDateTimeString();

        if (
            count($selected) < $limit &&
            !in_array($recent, $selected, true)
        ) {
            $selected[] = $recent;
        }

        $this->info(
            'Selected periods: '.count($selected)
        );

        $failed = 0;

        foreach ($selected as $periodEnd) {
            $this->line('Period end UTC: '.$periodEnd);

            if ($this->option('dry-run')) {
                continue;
            }

            $status = $this->call(
                'monitoring:sync-traffic',
                [
                    '--period-end' => $periodEnd,
                ]
            );

            if ($status !== self::SUCCESS) {
                $failed++;
            }
        }

        $this->info('Failed periods: '.$failed);

        return $failed
            ? self::FAILURE
            : self::SUCCESS;
    }
}
