<?php

namespace App\Services\Social;

use App\Models\SocialProviderService;
use App\Models\SocialService;

class SmartMappingSourceFacts
{
    public function service(SocialService $service): array
    {
        return [
            'id' => (int) $service->id,
            'name' => (string) $service->name,
            'platform' => (string) $service->platform,
            'category' => (string) $service->category,
            'is_active' => (bool) $service->is_active,
            'min_quantity' => (int) $service->min_quantity,
            'max_quantity' => (int) $service->max_quantity,
            'sell_price_per_1000' =>
                (float) $service->sell_price_per_1000,
        ];
    }

    public function source(SocialProviderService $row): array
    {
        $row->loadMissing('provider');

        $provider = $row->provider;
        $driver = strtolower((string) ($provider?->driver ?? ''));

        $data = $row->provider_data ?? [];
        $data = is_array($data) ? $data : [];

        $min = (int) $row->min_quantity;
        $max = (int) $row->max_quantity;

        $limitsVerified = $min > 0 && $max >= $min;

        if ($driver === 'vietnamfb') {
            $raw = $data['provider_data'] ?? [];
            $raw = is_array($raw) ? $raw : [];

            $valid = static fn ($v): bool =>
                is_numeric($v)
                && is_finite((float) $v)
                && (float) $v >= 1
                && floor((float) $v) === (float) $v;

            $minVerified =
                $valid($raw['min'] ?? null)
                || (
                    ($data['min_verified'] ?? false) === true
                    && $valid($data['min'] ?? null)
                );

            $maxVerified =
                $valid($raw['max'] ?? null)
                || (
                    ($data['max_verified'] ?? false) === true
                    && $valid($data['max'] ?? null)
                );

            $verifiedMin = $raw['min'] ?? $data['min'] ?? null;
            $verifiedMax = $raw['max'] ?? $data['max'] ?? null;

            $limitsVerified =
                $limitsVerified &&
                $minVerified &&
                $maxVerified &&
                (int) $verifiedMin === $min &&
                (int) $verifiedMax === $max;
        }

        $catalogFresh =
            $row->last_synced_at !== null
            && $row->last_synced_at->gte(
                now()->subMinutes(30)
            );

        $providerCatalogFresh =
            $provider?->last_synced_at !== null
            && $provider->last_synced_at->gte(
                now()->subMinutes(30)
            )
            && empty($provider->last_error);

        $priceFresh =
            $row->price_checked_at !== null
            && $row->price_checked_at->gte(
                now()->subMinutes(15)
            );

        return [
            'id' => (int) $row->id,
            'social_service_id' => $row->social_service_id,
            'social_provider_id' => (int) $row->social_provider_id,

            'provider_service_id' =>
                (string) $row->provider_service_id,

            'provider_service_name' =>
                (string) $row->provider_service_name,

            'provider_driver' => $driver,
            'provider_status' => $provider?->status ?? 'inactive',

            'provider_auto_sync' =>
                (bool) ($provider?->auto_sync ?? false),

            'provider_availability' =>
                (string) $row->provider_availability,

            'is_active' => (bool) $row->is_active,

            'availability_verified' =>
                $providerCatalogFresh
                && (
                    $row->provider_availability === 'unavailable'
                    || $catalogFresh
                ),

            'catalog_fresh' => $catalogFresh,
            'price_fresh' => $priceFresh,
            'limits_verified' => $limitsVerified,

            'min_quantity' => $min,
            'max_quantity' => $max,

            'cost_per_1000' => round(
                $row->costPriceVnd()
                * ($driver === 'vietnamfb' ? 1000 : 1),
                4
            ),

            'provider_data' => $data,
        ];
    }

    public function snapshot(
        array $facts,
        ?string $fingerprint
    ): array {
        $snapshot = $facts;

        unset($snapshot['provider_data']);

        $snapshot['contract_fingerprint'] = $fingerprint;

        return $snapshot;
    }
}
