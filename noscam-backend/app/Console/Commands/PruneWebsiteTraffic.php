<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneWebsiteTraffic extends Command
{
    protected $signature =
        'monitoring:prune-traffic {--dry-run}';

    protected $description =
        'Remove Cloudflare snapshots older than 90 days';

    public function handle(): int
    {
        $cutoff = now('UTC')
            ->subDays(90)
            ->toDateTimeString();

        $query = DB::table('website_traffic_snapshots')
            ->where('period_end', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info(
                'Eligible snapshots: '.$query->count()
            );

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $ids = (clone $query)
                ->orderBy('id')
                ->limit(500)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DB::table('website_traffic_snapshots')
                ->whereIn('id', $ids)
                ->delete();

        } while ($ids->count() === 500);

        $this->info('Deleted snapshots: '.$deleted);

        return self::SUCCESS;
    }
}
