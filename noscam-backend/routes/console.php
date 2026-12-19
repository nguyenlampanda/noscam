<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| NoScam Social Orders
|--------------------------------------------------------------------------
|
| Tự gửi đơn mới và đồng bộ trạng thái provider.
|
*/

use Illuminate\Support\Facades\Schedule;

Schedule::command('social:process-orders --limit=50')
    ->everyMinute()
    ->withoutOverlapping(5);


/*
|--------------------------------------------------------------------------
| NoScam Exchange Auto Settlement
|--------------------------------------------------------------------------
|
| Tự động duyệt nhiệm vụ sau 48 giờ hoặc hoàn xu hết hạn kháng nghị.
|
*/

Schedule::command('exchange:process-expired --limit=50')
    ->everyMinute()
    ->withoutOverlapping(5);


/*
|--------------------------------------------------------------------------
| NoScam Provider Wallet Balances
|--------------------------------------------------------------------------
*/

Schedule::command('social:sync-provider-catalogs')
    ->cron('2,17,32,47 * * * *')
    ->withoutOverlapping(15)
    ->runInBackground();

Schedule::command('social:sync-mapped-prices')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('social:reprice-pending-orders')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

Schedule::command('social:sync-wallet-balances')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();


/*
|--------------------------------------------------------------------------
| NoScam Website Monitoring
|--------------------------------------------------------------------------
*/

Schedule::command('monitoring:sync-traffic')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->runInBackground();


// NOSCAM_TRAFFIC_BACKFILL_V1
Schedule::command(
    'monitoring:backfill-traffic --hours=6 --limit=2'
)->everyFifteenMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

// NOSCAM_VISIT_RETENTION_V1
Schedule::command('monitoring:prune-visits')
    ->dailyAt('03:20')
    ->withoutOverlapping(30);


// NOSCAM_TRAFFIC_RETENTION_V1
Schedule::command('monitoring:prune-traffic')
    ->dailyAt('03:30')
    ->withoutOverlapping(30);


// NOSCAM_GSC_BACKGROUND_V1
Schedule::command('monitoring:sync-gsc')
    ->everyThirtyMinutes()
    ->withoutOverlapping(35)
    ->runInBackground();


// NOSCAM_SEO_INDEX_V2
Schedule::command('monitoring:sync-seo-index --limit=10')
    ->everyThirtyMinutes()
    ->withoutOverlapping(35)
    ->runInBackground();


// NOSCAM_GSC_RECENT_V1
Schedule::command('monitoring:sync-gsc-recent')
    ->everyThirtyMinutes()
    ->withoutOverlapping(5)
    ->runInBackground();

Artisan::command('seo:automation', function (\App\Services\SeoAutomation\AutomationRuntime $runtime) {
    try {
        $event = $runtime->run();
        $this->line($event);
        return str_starts_with($event, 'error_') ? 1 : 0;
    } catch (\Throwable) {
        $this->error('SEO automation unavailable or busy.');
        return 1;
    }
})->purpose('Refresh cached research and process at most one SEO draft stage');

if (config('seo_automation.enabled') === true) {
    Schedule::command('seo:automation')->everyFiveMinutes()->withoutOverlapping(10);
}


// NOSCAM_LIVE_USERS_RETENTION_V1
Schedule::command('monitoring:prune-live-presence')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
