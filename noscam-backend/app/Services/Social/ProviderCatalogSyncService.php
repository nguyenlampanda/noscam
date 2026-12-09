<?php

namespace App\Services\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProviderCatalogSyncService
{
    public function __construct(
        private SocialProviderManager $manager
    ) {
    }

    public function sync(
        SocialProvider $provider,
        bool $automatic = false
    ): array
    {
        $lock = Cache::lock(
            'social-mapped-price-sync-'.$provider->id,
            600
        );

        if (!$lock->get()) {
            throw new RuntimeException(
                'Provider sync is already running.'
            );
        }

        try {
            $provider->refresh();

            if (
                ($automatic && ($provider->status !== 'active' || !$provider->auto_sync))
                || !in_array(
                    $provider->driver,
                    ProviderMappedPriceSyncService::DRIVERS,
                    true
                )
                || empty($provider->api_key)
            ) {
                throw new RuntimeException(
                    'Provider is not eligible.'
                );
            }

            $items = ProviderMappedPriceSyncService::normalizeServices(
                $this->manager->make($provider)->services()
            );

            if (empty($items)) {
                throw new RuntimeException(
                    'Empty service catalog.'
                );
            }

            $counts = [];
            $catalog = [];
            $invalid = 0;

            foreach ($items as $item) {
                if (!is_array($item)) {
                    $invalid++;
                    continue;
                }

                $rawId = $item['service']
                    ?? $item['id']
                    ?? null;

                if (!is_string($rawId) && !is_int($rawId)) {
                    $invalid++;
                    continue;
                }

                $id = trim((string) $rawId);

                if ($id === '' || strlen($id) > 255) {
                    $invalid++;
                    continue;
                }

                $counts[$id] = ($counts[$id] ?? 0) + 1;
                $catalog[$id] = $item;
            }

            $valid = [];

            foreach ($catalog as $id => $item) {
                $rate = $item['rate'] ?? null;
                $min = $item['min'] ?? 1;
                $max = $item['max'] ?? 1;

                $active = filter_var(
                    $item['provider_active']
                        ?? $item['is_active']
                        ?? true,
                    FILTER_VALIDATE_BOOLEAN,
                    FILTER_NULL_ON_FAILURE
                );

                if (
                    $counts[$id] !== 1
                    || $active === null
                    || !is_numeric($rate)
                    || !is_finite((float) $rate)
                    || (float) $rate <= 0
                    || !is_numeric($min)
                    || !is_numeric($max)
                    || !is_finite((float) $min)
                    || !is_finite((float) $max)
                    || (float) $min < 1
                    || (float) $max < (float) $min
                    || (float) $max > 4294967295
                    || floor((float) $min) != (float) $min
                    || floor((float) $max) != (float) $max
                ) {
                    $invalid++;
                    continue;
                }

                $price = match ($provider->driver) {
                    'vietnamfb_v2' =>
                        round((float) $rate * 26000, 5),

                    'bufflikenhanh_v2' =>
                        round((float) $rate, 5),

                    default => (float) $rate,
                };

                if (
                    !is_finite($price)
                    || $price > 99999999999
                    || round($price, 4) <= 0
                ) {
                    $invalid++;
                    continue;
                }

                $name = $item['name']
                    ?? $item['service_name']
                    ?? 'Service '.$id;

                if (!is_scalar($name)) {
                    $invalid++;
                    continue;
                }

                $valid[$id] = [
                    'provider_service_name' =>
                        mb_substr((string) $name, 0, 255),

                    'cost_price_per_1000' => $price,
                    'min_quantity' => (int) $min,
                    'max_quantity' => (int) $max,

                    'provider_availability' =>
                        $active ? 'available' : 'unavailable',

                    'provider_data' => $item,
                    'last_synced_at' => now(),
                ];
            }

            if (empty($valid)) {
                throw new RuntimeException(
                    'No valid services in catalog.'
                );
            }

            return DB::transaction(function () use (
                $provider,
                $valid,
                $catalog,
                $invalid,
                $automatic
            ) {
                $currentProvider = SocialProvider::query()
                    ->lockForUpdate()
                    ->findOrFail($provider->id);

                if (
                    ($automatic && ($currentProvider->status !== 'active' || !$currentProvider->auto_sync))
                    || $currentProvider->driver !== $provider->driver
                    || $currentProvider->api_url !== $provider->api_url
                    || $currentProvider->api_key !== $provider->api_key
                    || $currentProvider->settings !== $provider->settings
                ) {
                    throw new RuntimeException(
                        'Provider configuration changed.'
                    );
                }

                $existing = SocialProviderService::query()
                    ->where('social_provider_id', $provider->id)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('provider_service_id');

                $stats = [
                    'synced' => 0,
                    'created' => 0,
                    'updated' => 0,
                    'missing' => 0,
                    'invalid' => $invalid,
                    'missing_check_skipped' => false,
                ];

                foreach ($valid as $id => $attributes) {
                    $record = $existing->get($id);

                    if (!$record) {
                        $record = new SocialProviderService([
                            'social_provider_id' => $provider->id,
                            'provider_service_id' => (string) $id,
                            'social_service_id' => null,
                            'priority' => 100,
                            'is_active' => true,
                        ]);

                        $stats['created']++;
                    } else {
                        $stats['updated']++;
                    }

                    $record->fill($attributes);

                    $record->price_checked_at =
                        $attributes['provider_availability']
                            === 'available'
                            ? now()
                            : null;

                    $record->save();

                    $stats['synced']++;
                }

                $knownAvailable = $existing->filter(
                    fn ($row) =>
                        $row->provider_availability === 'available'
                );

                $missingAvailable = $knownAvailable->filter(
                    fn ($row) =>
                        !array_key_exists(
                            $row->provider_service_id,
                            $catalog
                        )
                );

                // Avoid mass disabling on malformed or partial catalogs.
                $safeMissingCheck =
                    $invalid === 0
                    && (
                        $knownAvailable->isEmpty()
                        || $missingAvailable->count()
                            <= $knownAvailable->count() * 0.4
                    );

                $stats['missing_check_skipped'] =
                    !$safeMissingCheck;

                foreach ($existing as $id => $record) {
                    if (array_key_exists($id, $valid)) {
                        continue;
                    }

                    if (array_key_exists($id, $catalog)) {
                        // Invalid or duplicate ID: retain old data,
                        // but do not treat its price as verified.
                        $record->price_checked_at = null;
                        $record->save();
                        continue;
                    }

                    $stats['missing']++;

                    if ($safeMissingCheck) {
                        $record->provider_availability =
                            'unavailable';

                        $record->price_checked_at = null;
                        $record->save();
                    }
                }

                $currentProvider->update([
                    'last_synced_at' => now(),

                    'last_error' => $safeMissingCheck
                        ? null
                        : 'Catalog incomplete; missing-service check skipped.',
                ]);

                return $stats;
            }, 3);

        } finally {
            $lock->release();
        }
    }
}
