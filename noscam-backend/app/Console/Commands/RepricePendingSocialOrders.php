<?php

namespace App\Console\Commands;

use App\Models\SocialOrder;
use App\Services\Social\PendingSocialOrderPricingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RepricePendingSocialOrders extends Command
{
    protected $signature =
        'social:reprice-pending-orders';

    protected $description =
        'Cập nhật giá vốn đơn chưa gửi API';

    public function handle(
        PendingSocialOrderPricingService $pricing
    ): int {
        $checked = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;

        $marker = '[confirmed_insufficient_balance]';

        SocialOrder::query()
            ->where('status', 'pending')
            ->whereNull('provider_order_id')
            ->whereNull('submitted_at')
            ->where('refunded_amount', '<=', 0)
            ->where('admin_no_refund', false)
            ->where(function ($query) use ($marker) {
                $query->where('attempts', 0)
                    ->orWhere(function ($retry) use ($marker) {
                        $retry->where('attempts', '>=', 1)
                            ->whereRaw(
                                'SUBSTR(provider_error, 1, ?) = ?',
                                [strlen($marker), $marker]
                            );
                    });
            })
            ->whereHas(
                'provider',
                fn ($q) => $q->where('status', 'active')
            )
            ->select(['id', 'code'])
            ->chunkById(100, function ($orders) use (
                $pricing,
                &$checked,
                &$updated,
                &$skipped,
                &$failed
            ) {
                foreach ($orders as $order) {
                    $lock = Cache::lock(
                        'social-order-operation-'.$order->id,
                        180
                    );

                    if (!$lock->get()) {
                        $skipped++;
                        continue;
                    }

                    try {
                        $checked++;

                        $before = (float) $order->newQuery()
                            ->whereKey($order->getKey())
                            ->firstOrFail(['cost_amount'])
                            ->cost_amount;

                        $result = $pricing->refresh($order);

                        if (
                            abs(
                                (float) $result->cost_amount
                                - $before
                            ) > 0.000001
                        ) {
                            $updated++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        $this->warn(
                            $order->code
                            .' | Reprice failed | '
                            .get_class($e)
                        );
                    } finally {
                        $lock->release();
                    }
                }
            });

        $this->info(json_encode([
            'checked' => $checked,
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
        ]));

        return $failed === 0
            ? self::SUCCESS
            : self::FAILURE;
    }
}
