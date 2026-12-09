<?php

namespace App\Console\Commands;

use App\Models\SocialProvider;
use App\Services\Social\ProviderCatalogSyncService;
use App\Services\Social\ProviderMappedPriceSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncSocialProviderCatalogs extends Command
{
    protected $signature =
        'social:sync-provider-catalogs {--provider=}';

    protected $description =
        'Automatically discover and synchronize provider services';

    public function handle(
        ProviderCatalogSyncService $sync
    ): int {
        $query = SocialProvider::query()
            ->where('status', 'active')
            ->where('auto_sync', true)
            ->whereIn(
                'driver',
                ProviderMappedPriceSyncService::DRIVERS
            )
            ->orderBy('id');

        if ($this->option('provider') !== null) {
            $id = $this->option('provider');

            if (!ctype_digit((string) $id) || (int) $id < 1) {
                $this->error('Invalid provider ID.');
                return self::FAILURE;
            }

            $query->whereKey((int) $id);
        }

        $providers = $query->get();

        if ($providers->isEmpty()) {
            $this->warn('No eligible providers.');
            return self::FAILURE;
        }

        $failed = 0;

        foreach ($providers as $provider) {
            try {
                $stats = $sync->sync($provider, automatic: true);

                $this->line(
                    $provider->name.' | '.
                    json_encode($stats, JSON_UNESCAPED_UNICODE)
                );

                if ($stats['missing_check_skipped']) {
                    $this->warn(
                        'Incomplete catalog: old services preserved.'
                    );
                }

            } catch (Throwable $e) {
                $failed++;

                Log::warning(
                    'Automatic provider catalog sync failed',
                    [
                        'provider_id' => $provider->id,
                        'exception' => get_class($e),
                    ]
                );

                $this->error(
                    $provider->name.' | FAILED | '.
                    get_class($e)
                );
            }
        }

        $this->info(
            'Providers: '.$providers->count().
            ' | Failed: '.$failed
        );

        return $failed === 0
            ? self::SUCCESS
            : self::FAILURE;
    }
}
