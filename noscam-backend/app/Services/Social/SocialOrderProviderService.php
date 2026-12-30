<?php

namespace App\Services\Social;

use App\Models\SocialOrder;
use App\Services\Social\ProviderOrderRejectedException;
use App\Services\Social\SocialOrderErrorClassifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

// NOSCAM_SOCIAL_SAFE_V1
class SocialOrderProviderService
{
    public const ADMIN_RETRY_MARKER = '[admin_retry_requested]';

    public function __construct(
        private SocialProviderManager $providers,
        private SocialOrderService $orders
    ) {
    }

    public function submit(
        SocialOrder $order
    ): SocialOrder {
        $lock = Cache::lock(
            'social-order-operation-'.$order->id,
            600
        );

        if (!$lock->get()) {
            throw new RuntimeException(
                'Đơn đang được tiến trình khác xử lý.'
            );
        }

        $fundingLock = null;
        $submissionPriceLock = null;

        try {
            /*
             * Luôn đọc lại DB sau khi có lock.
             */
            $order = SocialOrder::query()
                ->with([
                    'provider',
                    'providerService',
                ])
                ->findOrFail(
                    $order->id
                );

            if ($order->provider_order_id) {
                return $order;
            }

            if ($order->status !== 'pending') {
                throw new RuntimeException(
                    'Đơn không còn ở trạng thái chờ xử lý.'
                );
            }

            if (!$order->provider) {
                throw new RuntimeException(
                    'Đơn chưa có nhà cung cấp.'
                );
            }

            if ($order->provider->status !== 'active') {
                throw new RuntimeException(
                    'Provider hien khong hoat dong.'
                );
            }

            if (!$order->providerService) {
                throw new RuntimeException(
                    'Đơn chưa có dịch vụ API.'
                );
            }

            // NOSCAM_SAFE_BALANCE_RETRY_V1
            if (
                (float) $order->refunded_amount > 0
                || $order->admin_no_refund
            ) {
                throw new RuntimeException(
                    'Don da hoan tien hoac da dong.'
                );
            }

            $confirmedBalanceRejection = str_starts_with(
                (string) $order->provider_error,
                '[confirmed_insufficient_balance]'
            );

            $adminRetryRequested = str_starts_with(
                (string) $order->provider_error,
                self::ADMIN_RETRY_MARKER
            );

            if ($adminRetryRequested && $order->submitted_at) {
                throw new RuntimeException('Đơn đã được gửi API.');
            }

            if (
                (int) $order->attempts >= 1
                && !$confirmedBalanceRejection
                && !$adminRetryRequested
            ) {
                throw new RuntimeException(
                    'Đơn đã vượt quá số lần thử gửi API.'
                );
            }

            

            if (
                !in_array(
                    $order->provider->driver,
                    [
                        'subs24h',
                        'hacklike17',
                        'vietnamfb',
                        'vietnamfb_v2',
                        'bufflikenhanh_v2',
                    ],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Provider chưa hỗ trợ gửi đơn tự động.'
                );
            }

            if (
                config('social_funding.preflight_enabled')
            ) {
                $candidateLock = Cache::lock(
                    'social-wallet-submit-'
                    .SocialOrderFundingService::walletGroup($order),
                    600
                );

                if (!$candidateLock->get()) {
                    throw new RuntimeException(
                        'Ví API đang xử lý đơn khác.'
                    );
                }

                $fundingLock = $candidateLock;

                $priceLock = Cache::lock(
                    'social-mapped-price-sync-'
                    .$order->social_provider_id,
                    600
                );

                if (!$priceLock->get()) {
                    throw new RuntimeException(
                        'Giá API đang được đồng bộ.'
                    );
                }

                $submissionPriceLock = $priceLock;
            }

            $order = app(
                PendingSocialOrderPricingService::class
            )->refresh($order);

            if (
                config('social_funding.preflight_enabled')
            ) {
                if (
                    $order->status !== 'pending'
                    || $order->provider_order_id
                    || $order->submitted_at
                    || (float) $order->refunded_amount > 0
                    || $order->admin_no_refund
                ) {
                    throw new RuntimeException(
                        'Đơn không còn đủ điều kiện gửi.'
                    );
                }

                app(
                    SocialOrderFundingService::class
                )->verify($order);
            }

            /*
             * Đánh dấu attempt TRƯỚC khi gọi provider.
             */
            $order->attempts =
                (int) $order->attempts + 1;

            $order->provider_error = null;
            $order->save();

            $submissionStartedAt = hrtime(true);
            $submissionContext = [
                'social_order_id' => $order->id,
                'code' => $order->code,
                'provider_id' => $order->social_provider_id,
                'driver' => $order->provider->driver,
                'attempt' => (int) $order->attempts,
            ];

            $this->recordSubmissionEvent(
                'social_order_submission_started',
                $submissionContext
            );

            try {
                $api =
                    $this->providers->make(
                        $order->provider
                    );

                $response =
                    $api->createOrder(
                        (string)
                            $order
                                ->providerService
                                ->provider_service_id,
                        (string)
                            $order->target,
                        (int)
                            $order->quantity,
                        (array) ($order->order_options ?? [])
                    );

                $providerOrderId =
                    $response['order']
                    ?? $response['order_id']
                    ?? $response['id']
                    ?? null;

                if (
                    $providerOrderId === null ||
                    $providerOrderId === ''
                ) {
                    throw new RuntimeException(
                        'Giao dịch chưa xác định kết quả: Provider không trả về mã đơn.'
                    );
                }

                DB::transaction(
                    function () use (
                        $order,
                        $response,
                        $providerOrderId
                    ) {
                        $locked =
                            SocialOrder::query()
                                ->lockForUpdate()
                                ->findOrFail(
                                    $order->id
                                );

                        if (
                            $locked
                                ->provider_order_id
                        ) {
                            return;
                        }

                        $locked
                            ->provider_order_id =
                            (string)
                                $providerOrderId;

                        $locked->provider_response =
                            $response;

                        $locked->provider_error =
                            null;

                        $locked->submitted_at =
                            now();

                        $locked->last_synced_at =
                            null;

                        $locked->status =
                            'processing';

                        $locked->save();
                    },
                    3
                );

                $this->recordSubmissionEvent(
                    'social_order_submission_succeeded',
                    $submissionContext + [
                        'duration_ms' => (int) (
                            (hrtime(true) - $submissionStartedAt) / 1_000_000
                        ),
                        'provider_order_id' => (string) $providerOrderId,
                    ]
                );
            } catch (Throwable $e) {
                $this->recordSubmissionEvent(
                    'social_order_submission_failed',
                    $submissionContext + [
                        'duration_ms' => (int) (
                            (hrtime(true) - $submissionStartedAt) / 1_000_000
                        ),
                        'error_category' =>
                            SocialOrderErrorClassifier::classifyThrowable(
                                $e,
                                true
                            ),
                        'exception_type' => get_class($e),
                    ]
                );

                // NOSCAM_CONFIRMED_BALANCE_RETRY_V1
                if ($e instanceof ProviderInsufficientBalanceException) {
                    DB::transaction(function () use ($order, $e) {
                        $locked = SocialOrder::query()
                            ->lockForUpdate()
                            ->findOrFail($order->id);

                        if (
                            $locked->status !== 'pending'
                            || $locked->provider_order_id
                            || (float) $locked->refunded_amount > 0
                            || $locked->admin_no_refund
                        ) {
                            return;
                        }

                        $locked->provider_error = mb_substr(
                            '[confirmed_insufficient_balance] '
                            .$e->getMessage(),
                            0,
                            2000
                        );

                        $locked->save();
                    }, 3);

                    Log::notice('social_order_waiting_provider_balance', [
                        'social_order_id' => $order->id,
                        'code' => $order->code,
                        'attempts' => $order->attempts,
                    ]);

                    throw $e;
                }

                // NOSCAM_PROVIDER_REJECTION_V2
                if ($e instanceof ProviderOrderRejectedException) {
                    DB::transaction(function () use ($order, $e) {
                        $locked = SocialOrder::query()
                            ->lockForUpdate()
                            ->findOrFail($order->id);

                        if (
                            $locked->status !== 'pending' ||
                            $locked->provider_order_id
                        ) {
                            throw new RuntimeException(
                                'Trạng thái đơn đã thay đổi, cần đối soát.'
                            );
                        }

                        $locked->provider_error = mb_substr(
                            $e->getMessage(), 0, 2000
                        );

                        $locked->status = 'cancelled';
                        $locked->save();

                        $this->orders->refund($locked);
                    }, 3);

                    Log::notice('social_order_auto_refund_definitive_rejection', [
                        'social_order_id' => $order->id,
                        'code' => $order->code,
                        'reason' => $e->getMessage(),
                    ]);
                }

                if (!($e instanceof ProviderOrderRejectedException)) {
                    Log::warning('social_order_requires_reconciliation', [
                        'social_order_id' => $order->id,
                        'code' => $order->code,
                        'reason' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                }

                $failed =
                    SocialOrder::query()
                        ->find(
                            $order->id
                        );

                if (
                    $failed &&
                    !$failed->provider_order_id
                ) {
                    $errorCategory = SocialOrderErrorClassifier::classifyThrowable(
                        $e,
                        (int) $failed->attempts >= 1
                    );

                    if (
                        in_array(
                            $errorCategory,
                            [
                                SocialOrderErrorClassifier::TIMEOUT,
                                SocialOrderErrorClassifier::UNCONFIRMED_RESULT,
                            ],
                            true
                        )
                    ) {
                        $failed->status = 'pending';
                    }

                    $failed->provider_error =
                        SocialOrderErrorClassifier::formatError(
                            $errorCategory,
                            $e->getMessage()
                        );

                    $failed->save();
                }

                throw $e;
            }

            return SocialOrder::query()
                ->with([
                    'service',
                    'provider',
                    'providerService',
                ])
                ->findOrFail(
                    $order->id
                );
        } finally {
            try {
                try {
                    $submissionPriceLock?->release();
                } finally {
                    $fundingLock?->release();
                }
            } finally {
                $lock->release();
            }
        }
    }

    private function recordSubmissionEvent(
        string $event,
        array $context
    ): void {
        try {
            Log::info($event, $context);
        } catch (Throwable) {
            // Telemetry failure must never change order processing.
        }
    }

    public function sync(
        SocialOrder $order
    ): SocialOrder {
        $lock = Cache::lock(
            'social-order-operation-'.$order->id,
            45
        );

        if (!$lock->get()) {
            return $order->fresh();
        }

        try {
            $order =
                SocialOrder::query()
                    ->with([
                        'provider',
                        'providerService',
                    ])
                    ->findOrFail(
                        $order->id
                    );

            if (
                !$order->provider ||
                !$order->provider_order_id
            ) {
                return $order;
            }

            if (
                !in_array(
                    $order->status,
                    [
                        'processing',
                        'in_progress',
                    ],
                    true
                )
            ) {
                return $order;
            }

            // NOSCAM_VIETNAMFB_AUTO_SYNC_V1
            // VietnamFB is synced using its actual service group.

            $api =
                $this->providers->make(
                    $order->provider
                );

            $response =
                $order->provider->driver === 'vietnamfb'
                    ? $api->orderStatusForService(
                        (string) $order->provider_order_id,
                        (string) ($order->providerService?->provider_service_id ?? '')
                    )
                    : $api->orderStatus(
                        (string) $order->provider_order_id
                    );

            $providerStatus =
                strtolower(
                    trim(
                        (string) (
                            $response['status']
                            ?? ''
                        )
                    )
                );

            $status =
                $this->mapStatus(
                    $providerStatus
                );

            $remains =
                isset(
                    $response['remains']
                )
                    ? max(
                        0,
                        (int)
                            $response[
                                'remains'
                            ]
                    )
                    : null;

            $startCount =
                isset(
                    $response['start_count']
                )
                    ? max(
                        0,
                        (int)
                            $response[
                                'start_count'
                            ]
                    )
                    : null;

            $order =
                DB::transaction(
                    function () use (
                        $order,
                        $response,
                        $status,
                        $remains,
                        $startCount
                    ) {
                        $locked =
                            SocialOrder::query()
                                ->lockForUpdate()
                                ->findOrFail(
                                    $order->id
                                );

                        if (
                            !in_array($locked->status, [
                                'processing',
                                'in_progress',
                            ], true) ||
                            $locked->admin_no_refund
                        ) {
                            return $locked;
                        }

                        $locked
                            ->provider_response =
                            $response;

                        $locked
                            ->provider_error =
                            null;

                        $locked
                            ->last_synced_at =
                            now();

                        if ($status) {
                            $locked->status =
                                $status;
                        }

                        if (
                            $remains !== null
                        ) {
                            $locked->remains =
                                min(
                                    (int)
                                        $locked
                                            ->quantity,
                                    $remains
                                );
                        }

                        if (
                            $startCount !==
                            null
                        ) {
                            $locked->start_count =
                                $startCount;
                        }

                        if (
                            $status ===
                            'completed'
                        ) {
                            $locked->remains = 0;

                            $locked
                                ->completed_at =
                                $locked
                                    ->completed_at
                                ?? now();
                        }

                        $locked->save();

                        /*
                         * Keep terminal status and wallet refund atomic.
                         * A failed refund must roll back the status.
                         */
                        if (in_array(
                            $locked->status,
                            ['failed', 'cancelled'],
                            true
                        )) {
                            return $this->orders->refund($locked);
                        }

                        if ($locked->status === 'partial') {
                            return $this->orders->refundPartial($locked);
                        }

                        return $locked->fresh();
                    },
                    3
                );

            return $order
                ->fresh()
                ->load([
                    'service',
                    'provider',
                    'providerService',
                ]);
        } finally {
            $lock->release();
        }
    }

    public function cancel(
        SocialOrder $order,
        ?int $createdBy = null,
        ?string $refundReason = null
    ): SocialOrder {
        $lock = Cache::lock(
            'social-order-operation-'.$order->id,
            60
        );

        if (!$lock->get()) {
            throw new RuntimeException(
                'Đơn đang được xử lý.'
            );
        }

        try {
            $order =
                SocialOrder::query()
                    ->with([
                        'provider',
                        'providerService',
                    ])
                    ->findOrFail(
                        $order->id
                    );

            if (
                in_array(
                    $order->status,
                    [
                        'completed',
                        'partial',
                        'cancelled',
                        'failed',
                    ],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Đơn này không thể hủy.'
                );
            }

            /*
             * Chưa gửi provider:
             * hủy + hoàn tiền ngay.
             */
            if (
                !$order->provider_order_id
            ) {
                if (
                    (int) $order->attempts >= 1
                    && !str_starts_with(
                        (string) $order->provider_error,
                        '[confirmed_insufficient_balance]'
                    )
                ) {
                    throw new RuntimeException(
                        'Đơn đã gửi yêu cầu tới Provider nhưng chưa xác định kết quả. '
                        .'Vui lòng đối soát trước khi hủy hoặc hoàn tiền.'
                    );
                }

                return DB::transaction(function () use (
                    $order,
                    $createdBy,
                    $refundReason
                ) {
                    $locked = SocialOrder::query()
                        ->lockForUpdate()
                        ->findOrFail($order->id);

                    if (
                        $locked->status !== 'pending'
                        || $locked->provider_order_id
                        || $locked->admin_no_refund
                    ) {
                        throw new RuntimeException(
                            'Trang thai don da thay doi.'
                        );
                    }

                    if (
                        (int) $locked->attempts >= 1
                        && !str_starts_with(
                            (string) $locked->provider_error,
                            '[confirmed_insufficient_balance]'
                        )
                    ) {
                        throw new RuntimeException(
                            'Don can doi soat truoc khi huy.'
                        );
                    }

                    $locked->status = 'cancelled';
                    $locked->provider_error = null;
                    $locked->save();

                    return $this->orders->refund(
                        $locked,
                        $createdBy,
                        $refundReason
                    );
                }, 3);
            }

            if (!$order->provider) {
                throw new RuntimeException(
                    'Không tìm thấy provider.'
                );
            }

            if (
                $order->provider->driver ===
                'vietnamfb'
            ) {
                throw new RuntimeException(
                    'VietnamFB chưa hỗ trợ hủy tự động.'
                );
            }

            /*
             * Đơn đã gửi:
             * chỉ yêu cầu provider hủy.
             * KHÔNG hoàn tiền ngay.
             */
            $api =
                $this->providers->make(
                    $order->provider
                );

            $response =
                $api->cancel(
                    (string)
                        $order
                            ->provider_order_id
                );

            $order->provider_response =
                $response;

            $order->provider_error = null;

            /*
             * Giữ processing/in_progress.
             * Scheduler sẽ sync và chỉ hoàn tiền
             * khi provider xác nhận cancelled.
             */
            $order->last_synced_at =
                now();

            $order->save();

            return $order->fresh();
        } finally {
            $lock->release();
        }
    }

    private function mapStatus(
        string $status
    ): ?string {
        return match ($status) {
            'pending',
            'awaiting',
            'waiting' =>
                'processing',

            'processing',
            'in progress',
            'in_progress',
            'progress' =>
                'in_progress',

            'completed',
            'complete',
            'done',
            'success',
            'successful' =>
                'completed',

            'partial',
            'partially completed' =>
                'partial',

            'canceled',
            'cancelled' =>
                'cancelled',

            'failed',
            'error' =>
                'failed',

            default => null,
        };
    }
}
