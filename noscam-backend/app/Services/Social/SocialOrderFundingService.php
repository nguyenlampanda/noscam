<?php

namespace App\Services\Social;

use App\Models\SocialOrder;
use RuntimeException;

class SocialOrderFundingService
{
    public function __construct(
        private ProviderWalletBalanceService $wallets
    ) {}

    public static function walletGroup(
        SocialOrder $order
    ): string {
        return in_array(
            $order->provider->driver,
            ['vietnamfb', 'vietnamfb_v2'],
            true
        )
            ? 'vietnamfb'
            : 'provider-'.$order->social_provider_id;
    }

    public function verify(SocialOrder $order): void
    {
        $source = $order->providerService;

        if (
            !$source
            || !$source->price_checked_at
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
            $this->defer(
                $order,
                '[awaiting_price_sync] Giá API chưa được cập nhật.'
            );
        }

        $cost = (float) $order->cost_amount;

        if (!is_finite($cost) || $cost <= 0) {
            $this->defer(
                $order,
                '[awaiting_price_sync] Giá vốn không hợp lệ.'
            );
        }

        $group = self::walletGroup($order);

        $results = $this->wallets->sync(
            (int) $order->social_provider_id
        );

        $result = $results[$group] ?? null;

        if (
            !$result
            || ($result['success'] ?? false) !== true
            || !is_numeric($result['balance_vnd'] ?? null)
            || !is_finite((float) $result['balance_vnd'])
            || (float) $result['balance_vnd'] < 0
        ) {
            $this->defer(
                $order,
                '[awaiting_wallet_sync] Chưa xác minh được số dư API.'
            );
        }

        $balance = (float) $result['balance_vnd'];

        if ($balance < $cost) {
            $this->defer(
                $order,
                '[awaiting_provider_balance] Thiếu '
                .number_format(
                    $cost - $balance,
                    4,
                    '.',
                    ''
                )
                .' VND.'
            );
        }
    }

    private function defer(
        SocialOrder $order,
        string $message
    ): never {
        // Preserve the original confirmed rejection marker.
        // Orders with uncertain outcomes must never reach here.
        if ((int) $order->attempts === 0) {
            $order->provider_error = $message;
        }

        // Rotate waiting orders to avoid starving later orders.
        $order->updated_at = now();
        $order->save();

        throw new RuntimeException($message);
    }
}
