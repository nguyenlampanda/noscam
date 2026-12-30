<?php

namespace App\Console\Commands;

use App\Models\SocialOrder;
use App\Services\Social\SocialOrderProviderService;
use Illuminate\Console\Command;
use Throwable;

class ProcessSocialOrders extends Command
{
    protected $signature =
        'social:process-orders
        {--limit=50 : Số đơn tối đa mỗi lượt}';

    protected $description =
        'Gửi đơn social và đồng bộ trạng thái provider';

    public function handle(
        SocialOrderProviderService $providerService
    ): int {
        $limit = max(
            1,
            min(
                200,
                (int) $this->option('limit')
            )
        );

        /*
- SUBMIT
         *
- Retry khi provider xac nhan thieu so du.
- Chỉ provider đã xác nhận chuẩn SMM V2.
         */
        $pendingOrders =
            SocialOrder::query()
                ->with([
                    'provider',
                    'providerService',
                ])
                ->where(
                    'status',
                    'pending'
                )
                ->whereNull(
                    'provider_order_id'
                )
                ->where('refunded_amount', '<=', 0)
                ->where('admin_no_refund', false)
                ->where(function ($query) {
                    $query->where('attempts', 0)
                        ->orWhere(function ($retry) {
                            $retry->where('attempts', '>=', 1)
                                ->whereRaw(
                                    'SUBSTR(provider_error, 1, ?) = ?',
                                    [
                                        strlen('[confirmed_insufficient_balance]'),
                                        '[confirmed_insufficient_balance]',
                                    ]
                                );
                        })
                        ->orWhere(function ($manual) {
                            $marker = SocialOrderProviderService::ADMIN_RETRY_MARKER;

                            $manual->where('attempts', '>=', 1)
                                ->whereNull('submitted_at')
                                ->whereRaw(
                                    'SUBSTR(provider_error, 1, ?) = ?',
                                    [strlen($marker), $marker]
                                );
                        });
                })
                ->whereHas(
                    'provider',
                    function ($query) {
                        $query
                            ->where(
                                'status',
                                'active'
                            )
                            ->whereIn(
                                'driver',
                                [
                                    'subs24h',
                                    'hacklike17',
                                    'vietnamfb',
                                    'vietnamfb_v2',
                                    'bufflikenhanh_v2',
                                ]
                            );
                    }
                )
                ->orderBy('updated_at')
                ->orderBy('id')
                ->limit($limit)
                ->get();

        $submissionStartedAt = hrtime(true);

        foreach ($pendingOrders as $order) {
            if (hrtime(true) - $submissionStartedAt >= 45_000_000_000) {
                $this->info('Reached phase time budget; remaining orders deferred.');
                break;
            }

            try {
                $result =
                    $providerService->submit(
                        $order
                    );

                $this->info(
                    $result->code
                    .' -> submitted'
                    .' -> '
                    .$result->provider_order_id
                );
            } catch (Throwable $e) {
                $this->error(
                    $order->code
                    .' -> submit error: '
                    .$e->getMessage()
                );
            }
        }

        /*
- SYNC
         *
- Chỉ sync đơn đang chạy.
- Không đụng completed/partial/
- cancelled/failed.
         */
        $syncOrders =
            SocialOrder::query()
                ->with([
                    'provider',
                    'providerService',
                ])
                ->whereNotNull(
                    'provider_order_id'
                )
                ->whereIn(
                    'status',
                    [
                        'processing',
                        'in_progress',
                    ]
                )
                ->where(
                    function ($query) {
                        $query
                            ->whereNull(
                                'last_synced_at'
                            )
                            ->orWhere(
                                'last_synced_at',
                                '<=',
                                now()->subSeconds(45)
                            );
                    }
                )
                ->whereHas(
                    'provider',
                    function ($query) {
                        $query
                            ->where(function ($statusQuery) {
                                $statusQuery
                                    ->where('status', 'active')
                                    ->orWhere('driver', 'bufflikenhanh_v2');
                            })
                            ->whereIn(
                                'driver',
                                [
                                    'subs24h',
                                    'hacklike17',
                                    'vietnamfb',
                                    'vietnamfb_v2',
                                    'bufflikenhanh_v2',
                                ]
                            );
                    }
                )
                ->orderByRaw(
                    'COALESCE(last_synced_at, created_at) ASC'
                )
                ->limit($limit)
                ->get();

        $syncStartedAt = hrtime(true);

        foreach ($syncOrders as $order) {
            if (hrtime(true) - $syncStartedAt >= 45_000_000_000) {
                $this->info('Reached phase time budget; remaining orders deferred.');
                break;
            }

            try {
                $result =
                    $providerService->sync(
                        $order
                    );

                $this->line(
                    $result->code
                    .' -> '
                    .$result->status
                );
            } catch (Throwable $e) {
                $this->error(
                    $order->code
                    .' -> sync error: '
                    .$e->getMessage()
                );
            }
        }

        return self::SUCCESS;
    }
}
