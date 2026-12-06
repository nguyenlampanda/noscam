<?php

namespace App\Console\Commands;

use App\Models\SocialProvider;
use App\Services\Social\ProviderMappedPriceSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncMappedProviderPrices extends Command
{
    protected $signature =
        'social:sync-mapped-prices {--provider=}';

    protected $description =
        'Đồng bộ giá vốn dịch vụ API đã mapping';

    public function handle(
        ProviderMappedPriceSyncService $service
    ): int {
        $providers = SocialProvider::query()
            ->where('status', 'active')
            ->whereIn(
                'driver',
                ProviderMappedPriceSyncService::DRIVERS
            )
            ->where('auto_sync', true)
            ->when(
                $this->option('provider'),
                fn ($q, $id) => $q->where('id', $id)
            )
            ->orderBy('id')
            ->get();

        $failures = 0;

        foreach ($providers as $provider) {
            try {
                $result = $service->sync($provider);

                $this->info(
                    $provider->name.' | '.
                    json_encode($result)
                );

                if (
                    $result['missing'] > 0
                    || $result['invalid'] > 0
                ) {
                    $failures++;
                }
            } catch (Throwable $e) {
                $failures++;

                $this->error(
                    $provider->name.
                    ' | Price sync failed | '.
                    get_class($e)
                );
            }
        }

        return $failures === 0
            ? self::SUCCESS
            : self::FAILURE;
    }
}
