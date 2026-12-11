<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneWebsiteVisits extends Command
{
    protected $signature = 'monitoring:prune-visits';

    protected $description =
        'Remove inactive analytics records older than 30 days';

    public function handle(): int
    {
        $deleted = DB::table('website_page_visits')
            ->where('last_seen_at', '<', now()->subDays(30))
            ->delete();

        $this->info('Deleted analytics records: '.$deleted);

        if (
            \Illuminate\Support\Facades\Schema::hasTable(
                'seo_cta_events'
            )
        ) {
            $ctaDeleted = DB::table('seo_cta_events')
                ->where('created_at', '<', now()->subDays(30))
                ->delete();

            $this->info('Deleted CTA events: '.$ctaDeleted);
        }

        return self::SUCCESS;
    }
}
