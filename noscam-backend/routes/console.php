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
    ->withoutOverlapping(15)
    ->runInBackground();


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

Schedule::command('social:evaluate-smart-mappings')
    ->everyMinute()
    ->withoutOverlapping(5);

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
)->cron('6,21,36,51 * * * *')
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
    ->cron('8,38 * * * *')
    ->withoutOverlapping(35)
    ->runInBackground();


// NOSCAM_GSC_RECENT_V1
Schedule::command('monitoring:sync-gsc-recent')
    ->cron('13,43 * * * *')
    ->withoutOverlapping(5)
    ->runInBackground();



// NOSCAM_LIVE_USERS_RETENTION_V1
Schedule::command('monitoring:prune-live-presence')
    ->cron('4-59/5 * * * *')
    ->withoutOverlapping(10);


\Illuminate\Support\Facades\Schedule::command('noscam:prune-expired-cache')
    ->cron('23 * * * *')
    ->withoutOverlapping(10);

// NOSCAM_AUTO_INTELLIGENCE_V1
Artisan::command('intelligence:sync', function () {
    $service = app(\App\Services\IntelligenceService::class);
    $failed = false;

    foreach ($service->sources() as $source) {
        if (!$source['enabled']) {
            continue;
        }

        $result = $service->sync($source['key']);

        $this->info($source['key'] . ': ' . json_encode($result));

        $failed = $failed || $result['result'] === 'error';
    }

    return $failed ? 1 : 0;
});

Schedule::command('intelligence:sync')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();


// NOSCAM_INTELLIGENCE_BACKFILL_V11
Artisan::command(
    'intelligence:backfill {--start=1} {--pages=15}',
    function () {
        $start = filter_var($this->option('start'), FILTER_VALIDATE_INT);
        $pages = filter_var($this->option('pages'), FILTER_VALIDATE_INT);

        if (!$start || !$pages || $pages > 20
            || $start < 1 || $start + $pages - 1 > 182) {
            $this->error('Invalid page range.');
            return 1;
        }

        $service = app(\App\Services\IntelligenceService::class);
        $total = 0;

        for ($page = $start; $page < $start + $pages; $page++) {
            $result = $service->sync('cantho', $page);
            $total += $result['added'];

            $this->info(
                'PAGE ' . $page . ' | '
                . $result['result'] . ' | NEW=' . $result['added']
            );

            if (in_array($result['result'], ['error', 'disabled', 'busy'], true)) {
                $this->warn('Backfill stopped.');
                $this->info('TOTAL_NEW=' . $total);
                return 1;
            }

            if ($page < $start + $pages - 1) {
                sleep(2);
            }
        }

        $this->info('TOTAL_NEW=' . $total);
        return 0;
    }
);

// NOSCAM_INTELLIGENCE_V2_WORKER
Artisan::command('intelligence:work {--limit=1}', function () {
    $limit = max(1, min(20, (int) $this->option('limit')));
    $service = app(\App\Services\IntelligenceV2Service::class);
    $processed = 0;

    while ($processed < $limit && $service->processOne()) {
        $processed++;

        if ($processed < $limit) {
            sleep(2);
        }
    }

    $this->info('PROCESSED=' . $processed);
});

Schedule::command('intelligence:work --limit=1')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();


// NOSCAM_INTELLIGENCE_AUTO_PUBLISH_V3
Artisan::command('intelligence:publish-official {--dry-run}', function () {
    $service = app(\App\Services\IntelligenceService::class);

    $result = $service->publishPending(
        (bool) $this->option('dry-run')
    );

    foreach ($result as $key => $value) {
        $this->info(strtoupper($key) . '=' . $value);
    }

    return 0;
});

Schedule::command('intelligence:publish-official')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();

// NOSCAM_GROWTH_CARE_V1
Artisan::command('growth:care-remind {--send} {--limit=50}', function () {
    $result = app(\App\Services\CustomerCare\GrowthReminderService::class)
        ->run(!$this->option('send'), (int) $this->option('limit'));

    $this->line(json_encode($result));
});

Schedule::command('growth:care-remind --send --limit=50')
    ->dailyAt('10:00')
    ->timezone('Asia/Ho_Chi_Minh')
    ->withoutOverlapping(30)
    ->runInBackground();


Artisan::command('digital:sync-resources', function () {
    if (! app(\App\Services\DigitalResourceProvider::class)->configured()) {
        $this->warn('TrungTamMMO chưa cấu hình.');
        return 0;
    }
    try {
        $this->info('SYNCED='.app(\App\Services\DigitalResourceCatalog::class)->sync());
        return 0;
    } catch (\RuntimeException $e) {
        $this->error($e->getMessage());
        return 1;
    }
});

Schedule::command('digital:sync-resources')->everyFiveMinutes()->withoutOverlapping(2)->runInBackground();

Artisan::command('digital:fulfill-resources', function () {
    $ids = \App\Models\DigitalOrder::query()->whereNotNull('provider_resource_id')->where('status', 'processing')->where('payment_status', 'paid')
        ->whereIn('resource_state', ['queued', 'submitting', 'processing', 'unknown'])->orderBy('resource_checked_at')->orderBy('id')->limit(5)->pluck('id');
    foreach ($ids as $id) {
        try { app(\App\Services\DigitalResourceCheckout::class)->process($id); }
        catch (\Throwable) { $this->warn('RESOURCE_ORDER_REVIEW='.$id); }
    }
});
Schedule::command('digital:fulfill-resources')->everyMinute()->withoutOverlapping(20)->runInBackground();
