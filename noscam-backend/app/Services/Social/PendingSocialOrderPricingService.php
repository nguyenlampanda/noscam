<?php

namespace App\Services\Social;

use App\Models\SocialOrder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PendingSocialOrderPricingService
{
    public function refresh(SocialOrder $order): SocialOrder
    {
        return DB::transaction(function () use ($order) {
            $locked = SocialOrder::query()
                ->with(['provider', 'providerService'])
                ->lockForUpdate()
                ->findOrFail($order->id);

            $confirmedBalanceRejection = str_starts_with(
                (string) $locked->provider_error,
                '[confirmed_insufficient_balance]'
            );

            if (
                $locked->status !== 'pending'
                || $locked->provider_order_id
                || $locked->submitted_at
                || (float) $locked->refunded_amount > 0
                || $locked->admin_no_refund
                || (
                    (int) $locked->attempts > 0
                    && !$confirmedBalanceRejection
                    && !str_starts_with(
                        (string) $locked->provider_error,
                        SocialOrderProviderService::ADMIN_RETRY_MARKER
                    )
                )
            ) {
                return $locked;
            }

            $source = $locked->providerService;
            $provider = $locked->provider;

            if (
                !$source
                || !$provider
                || $provider->status !== 'active'
                || (int) $source->social_provider_id
                    !== (int) $provider->id
                || (int) $source->social_service_id
                    !== (int) $locked->social_service_id
            ) {
                throw new RuntimeException(
                    'Nguồn API của đơn không còn hợp lệ.'
                );
            }

            if (
                !$source->price_checked_at
                || $source->price_checked_at->lt(
                    now()->subMinutes(
                    (int) config(
                        'social_funding.price_max_age_minutes',
                        10
                    )
                )
                )
                || $source->price_checked_at->gt(now())
            ) {
                return $locked;
            }

            $costPer1000 = $source->costPriceVnd()
                * ($provider->driver === 'vietnamfb' ? 1000 : 1);

            $cost = round(
                $costPer1000 * (int) $locked->quantity / 1000,
                4
            );

            if (
                !is_finite($cost)
                || $cost <= 0
                || $cost > 99999999999
            ) {
                throw new RuntimeException(
                    'Giá vốn API không hợp lệ.'
                );
            }

            $locked->cost_amount = $cost;

            $locked->profit_amount = round(
                (float) $locked->sell_amount - $cost,
                4
            );

            if ($locked->isDirty()) {
                $locked->save();
            }

            return $locked;
        }, 3);
    }
}
