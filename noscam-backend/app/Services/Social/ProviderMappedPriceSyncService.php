<?php

namespace App\Services\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProviderMappedPriceSyncService
{
    public const DRIVERS = [
        'vietnamfb',
        'vietnamfb_v2',
        'subs24h',
        'hacklike17',
        'bufflikenhanh_v2',
    ];

    public function __construct(
        private SocialProviderManager $manager
    ) {
    }

    public static function normalizeServices(array $result): array
    {
        if (array_is_list($result)) {
            return $result;
        }

        foreach (['data', 'services', 'data.services'] as $path) {
            $value = data_get($result, $path);

            if (is_array($value) && array_is_list($value)) {
                return $value;
            }
        }

        return [];
    }

    public function sync(SocialProvider $provider): array
    {
        $lock = Cache::lock(
            'social-mapped-price-sync-'.$provider->id,
            600
        );

        if (!$lock->get()) {
            throw new RuntimeException('Price sync is already running.');
        }

        try {
            $provider->refresh();

            if (
                $provider->status !== 'active'
                || !in_array($provider->driver, self::DRIVERS, true)
                || empty($provider->api_key)
            ) {
                throw new RuntimeException('Provider is not eligible.');
            }

            // Keep historical prices, but require fresh verification.
            SocialProviderService::query()
                ->where('social_provider_id', $provider->id)
                ->whereNotNull('social_service_id')
                ->update(['price_checked_at' => null]);

            $mapped = SocialProviderService::query()
                ->where('social_provider_id', $provider->id)
                ->whereNotNull('social_service_id')
                ->get([
                    'id',
                    'provider_service_id',
                    'social_service_id',
                    'updated_at',
                ]);

            if ($mapped->isEmpty()) {
                return [
                    'updated' => 0,
                    'unchanged' => 0,
                    'missing' => 0,
                    'invalid' => 0,
                ];
            }

            $response = $this->manager
                ->make($provider)
                ->services();

            $items = self::normalizeServices($response);

            if (!is_array($items) || empty($items)) {
                throw new RuntimeException('Empty service catalog.');
            }

            $catalog = [];
            $duplicates = [];

            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $id = (string) (
                    $item['service']
                    ?? $item['id']
                    ?? ''
                );

                if ($id === '') {
                    continue;
                }

                if (isset($catalog[$id])) {
                    $duplicates[$id] = true;
                }

                $catalog[$id] = $item;
            }

            if (empty($catalog)) {
                throw new RuntimeException(
                    'Unrecognized service catalog format.'
                );
            }

            return DB::transaction(function () use (
                $provider,
                $mapped,
                $catalog,
                $duplicates
            ) {
                $stats = [
                    'updated' => 0,
                    'unchanged' => 0,
                    'missing' => 0,
                    'invalid' => 0,
                ];

                foreach ($mapped as $source) {
                    $id = (string) $source->provider_service_id;

                    if (!isset($catalog[$id])) {
                        $stats['missing']++;
                        continue;
                    }

                    $item = $catalog[$id];
                    $rate = $item['rate'] ?? null;

                    $activeValue = $item['provider_active']
                        ?? $item['is_active']
                        ?? true;

                    $providerActive = filter_var(
                        $activeValue,
                        FILTER_VALIDATE_BOOLEAN,
                        FILTER_NULL_ON_FAILURE
                    );

                    if (
                        isset($duplicates[$id])
                        || $providerActive !== true
                        || !is_numeric($rate)
                        || !is_finite((float) $rate)
                        || (float) $rate <= 0
                    ) {
                        $stats['invalid']++;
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
                        || $price <= 0
                        || $price > 99999999999
                    ) {
                        $stats['invalid']++;
                        continue;
                    }

                    $locked = SocialProviderService::query()
                        ->where('social_provider_id', $provider->id)
                        ->whereNotNull('social_service_id')
                        ->lockForUpdate()
                        ->find($source->id);

                    if (
                        !$locked
                        || (string) $locked->provider_service_id !== $id
                        || $locked->social_service_id !==
                            $source->social_service_id
                        || (string) $locked->updated_at !==
                            (string) $source->updated_at
                    ) {
                        $stats['invalid']++;
                        continue;
                    }

                    $changed = abs(
                        (float) $locked->cost_price_per_1000
                        - $price
                    ) > 0.000001;

                    $locked->cost_price_per_1000 = $price;
                    $locked->price_checked_at = now();
                    $locked->save();

                    $stats[
                        $changed ? 'updated' : 'unchanged'
                    ]++;
                }

                return $stats;
            }, 3);

        } finally {
            $lock->release();
        }
    }
}
