<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneLivePresence extends Command
{
    protected $signature = 'monitoring:prune-live-presence';

    protected $description =
        'Remove expired live presence records';

    public function handle(): int
    {
        $deleted = DB::table('website_live_presence')
            ->where('last_seen_at', '<', now()->subMinutes(10))
            ->delete();

        $this->info('Expired presence removed: '.$deleted);

        return self::SUCCESS;
    }
}
