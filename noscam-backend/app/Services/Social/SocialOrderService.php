<?php

namespace App\Services\Social;

use App\Models\SocialOrder;
use App\Models\PromotionRedemption;
use App\Services\Promotion\PromotionEngine;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SocialOrderService
{
    public function __construct(
        private WalletService $walletService
    ) {
    }


    public function quotePromotion(
        User $user,
        SocialService $service,
        int $quantity,
        string $code
    ): array {
        if (!$service->is_active) {
            throw new RuntimeException('Dịch vụ hiện đang tạm ngưng.');
        }

        if (
            $quantity < 1 ||
            $quantity > SmartMappingLimits::MAX
        ) {
            throw new RuntimeException('Số lượng không nằm trong giới hạn dịch vụ.');
        }

        $platform = strtolower(trim((string) $service->platform));
        $category = strtolower(trim((string) $service->category));

        if (
            $platform === 'facebook' &&
            in_array($category, ['comment', 'reaction'], true)
        ) {
            throw new RuntimeException('Dịch vụ hiện đang tạm ngưng.');
        }

        if ((float) $service->sell_price_per_1000 <= 0) {
            throw new RuntimeException('Dịch vụ hiện đang tạm ngưng.');
        }

        [$providerService, $sellAmount, $costAmount] =
            $this->resolveOrderPricing($service, $quantity, $platform, $category);

        return app(PromotionEngine::class)->quote(
            $user,
            $code,
            'social',
            $sellAmount,
            $costAmount,
            (int) $service->id
        );
    }

    private function resolveOrderPricing(
        SocialService $service,
        int $quantity,
        string $platform,
        string $category
    ): array {
        $quote = app(SmartMappingRuntime::class)->quote($service);

        if ($quote !== null && !$quote['source']) {
            throw new RuntimeException(
                'Dịch vụ đang tạm ngưng do chưa có nguồn API an toàn.'
            );
        }


        $limits = $quote === null
            ? ['min_quantity' => $service->min_quantity, 'max_quantity' => $service->max_quantity]
            : $quote;
        if (!SmartMappingLimits::contains($limits, $quantity)) {
            throw new RuntimeException('Số lượng không nằm trong giới hạn dịch vụ.');
        }

        $managedSource = $quote['source'] ?? null;

        $effectivePrice = (float) (
            $quote['sell_price_per_1000']
                ?? $service->sell_price_per_1000
        );

        $requiresConfirmation =
            (bool) ($quote['requires_price_confirmation'] ?? false);

        $providerService =
            $managedSource ?? SocialProviderService::query()
                ->with('provider')
                ->where(
                    'social_service_id',
                    $service->id
                )
                ->where('is_active', true)
                ->where('provider_availability', 'available')
                ->whereHas(
                    'provider',
                    fn ($query) =>
                        $query->where(
                            'status',
                            'active'
                        )
                )
                ->orderBy('priority')
                ->orderBy('id')
                ->first();

        if (!$providerService) {
            throw new RuntimeException(
                'Dịch vụ chưa có nguồn API khả dụng.'
            );
        }

        /*
         * Check the actual provider before charging.
         */
        if (
            $platform === 'facebook'
            && in_array($category, ['comment', 'reaction'], true)
        ) {
            $driver = strtolower(
                (string) ($providerService->provider?->driver ?? '')
            );

            if ($driver === 'vietnamfb_v2') {
                $metadata = $providerService->provider_data ?? [];
                $metadata = is_array($metadata) ? $metadata : [];

                $sourcePlatform = strtolower(trim(
                    (string) ($metadata['platform'] ?? '')
                ));

                $sourceType = strtolower(trim(
                    (string) ($metadata['type'] ?? '')
                ));

                $sourceCategory = strtolower(trim(
                    (string) ($metadata['category'] ?? '')
                ));

                $expectedKeyword = $category === 'comment'
                    ? 'comment'
                    : 'reaction';

                if (
                    $sourcePlatform !== 'facebook'
                    || (
                        !str_contains($sourceType, $expectedKeyword)
                        && !str_contains($sourceCategory, $expectedKeyword)
                    )
                ) {
                    throw new RuntimeException(
                        'Dich vu Facebook V2 chua duoc xac minh dung loai.'
                    );
                }
            } else {
            $providerCode = strtoupper(
                (string) $providerService->provider_service_id
            );

            $group = explode(':', $providerCode, 2)[0];

            $expectedGroup = $category === 'comment'
                ? 'BUFF_COMMENT'
                : 'BUFF_LIKE';

            if (
                $driver !== 'vietnamfb'
                || $group !== $expectedGroup
            ) {
                throw new RuntimeException(
                    'Dịch vụ chưa được cấu hình đúng API VietnamFB.'
                );
            }
            }
        }

        /*
         * Validate actual provider limits before charging wallet.
         * VietnamFB legacy channels may not publish numeric limits.
         * Never treat their fallback 1/1000000 as verified.
         */
        $providerData = $providerService->provider_data ?? [];
        $providerData = is_array($providerData) ? $providerData : [];
        $rawChannel = $providerData['provider_data'] ?? [];
        $rawChannel = is_array($rawChannel) ? $rawChannel : [];

        $isVietnamFb =
            in_array(
                strtolower((string) ($providerService->provider?->driver ?? '')),
                ['vietnamfb', 'vietnamfb_v2'],
                true
            );

        $isVietnamFbLegacy =
            strtolower((string) ($providerService->provider?->driver ?? ''))
            === 'vietnamfb';

        $validLimit = static fn ($value): bool =>
            is_numeric($value) && (int) $value > 0;

        $minVerified = !$isVietnamFbLegacy
            || $validLimit($rawChannel['min'] ?? null);

        $maxVerified = !$isVietnamFbLegacy
            || $validLimit($rawChannel['max'] ?? null);

        if ($isVietnamFbLegacy) {
            $minVerified = $minVerified
                || (
                    ($providerData['min_verified'] ?? false) === true
                    && $validLimit($providerData['min'] ?? null)
                );

            $maxVerified = $maxVerified
                || (
                    ($providerData['max_verified'] ?? false) === true
                    && $validLimit($providerData['max'] ?? null)
                );
        }

        $providerMin = $isVietnamFbLegacy
            ? ($rawChannel['min'] ?? $providerData['min'] ?? null)
            : $providerService->min_quantity;

        $providerMax = $isVietnamFbLegacy
            ? ($rawChannel['max'] ?? $providerData['max'] ?? null)
            : $providerService->max_quantity;

        if (
            $minVerified
            && $validLimit($providerMin)
            && $quantity < (int) $providerMin
        ) {
            throw new RuntimeException(
                'Số lượng tối thiểu của nhà cung cấp là '
                .number_format((int) $providerMin, 0, ',', '.')
                .'.'
            );
        }

        if (
            $maxVerified
            && $validLimit($providerMax)
            && $quantity > (int) $providerMax
        ) {
            throw new RuntimeException(
                'Số lượng tối đa của nhà cung cấp là '
                .number_format((int) $providerMax, 0, ',', '.')
                .'.'
            );
        }

        // NOSCAM_ACCEPT_ORDERS_WITHOUT_PROVIDER_BALANCE_V1
        // Provider balance must not block customer orders.
        // Accept orders even when provider cost exceeds selling price.
        // Preserve cost calculation for accounting.
        $costPer1000 = ($providerService->costPriceVnd() * ($isVietnamFbLegacy ? 1000 : 1));

        $sellAmount = round(
            $effectivePrice * $quantity / 1000,
            4
        );

        $costAmount = round(
            $costPer1000
            * $quantity /
            1000,
            4
        );

        return [
            $providerService,
            $sellAmount,
            $costAmount,
            $effectivePrice,
            $requiresConfirmation,
        ];
    }

    public function create(
        User $user,
        SocialService $service,
        string $target,
        int $quantity,
        string $idempotencyKey,
        array $options = [],
        ?string $promotionCode = null,
        ?float $expectedPaidAmount = null,
        ?float $expectedSellPer1000 = null
    ): SocialOrder {
        $promotionCode = strtoupper(trim((string) $promotionCode));
        $promotionCode = $promotionCode !== '' ? $promotionCode : null;

        if (!$service->is_active) {
            throw new RuntimeException(
                'Dịch vụ hiện đang tạm ngưng.'
            );
        }

        if (
            $quantity < 1 ||
            $quantity > SmartMappingLimits::MAX
        ) {
            throw new RuntimeException(
                'Số lượng không nằm trong giới hạn dịch vụ.'
            );
        }

        /*
         * Normalize options before idempotency comparison.
         * Reject invalid combinations before wallet debit.
         */
        $platform = strtolower(trim((string) $service->platform));
        $category = strtolower(trim((string) $service->category));

        // NOSCAM_INSTAGRAM_COMMENT_OPTIONS_V1
        if (
            in_array($platform, ['facebook', 'instagram', 'tiktok'], true)
            && $category === 'comment'
        ) {
            if (
                !isset($options['comments'])
                || array_key_exists('reaction', $options)
                || array_diff(array_keys($options), ['comments'])
            ) {
                throw new RuntimeException(
                    'Vui lòng nhập nội dung bình luận hợp lệ.'
                );
            }

            $comments = str_replace(
                ["\r\n", "\r"],
                "\n",
                (string) $options['comments']
            );

            $lines = explode("\n", trim($comments));

            if (
                count($lines) !== $quantity
                || count(array_filter(
                    $lines,
                    fn ($line) => trim($line) !== ''
                )) !== $quantity
            ) {
                throw new RuntimeException(
                    'Số dòng bình luận phải bằng số lượng đặt.'
                );
            }

            $options = [
                'comments' => implode(
                    "\n",
                    array_map('trim', $lines)
                ),
            ];
        } elseif (
            $platform === 'facebook'
            && (
                $category === 'reaction'
                || (
                    $category === 'like'
                    && (string) $service->code === 'FACEBOOK_LIKE_BUFF_LIKE_KENH_1'
                )
            )
        ) {
            if (
                array_key_exists('comments', $options)
                || array_diff(array_keys($options), ['reaction'])
            ) {
                throw new RuntimeException(
                    'Tùy chọn Reaction không hợp lệ.'
                );
            }

            $reaction = strtoupper(
                trim((string) ($options['reaction'] ?? 'LIKE'))
            );

            if (!in_array($reaction, [
                'LIKE', 'LOVE', 'CARE', 'HAHA',
                'WOW', 'SAD', 'ANGRY'
            ], true)) {
                throw new RuntimeException(
                    'Cảm xúc Facebook không hợp lệ.'
                );
            }

            $options = ['reaction' => $reaction];
        } elseif ($options !== []) {
            throw new RuntimeException(
                'Dịch vụ này không hỗ trợ Comment/Reaction.'
            );
        }

        // Temporary safety gate until VietnamFB URL support is verified.
        if (
            $platform === 'facebook'
            && in_array($category, ['comment', 'reaction'], true)
        ) {
            throw new RuntimeException(
                'Dịch vụ đang được kiểm tra kết nối API. Vui lòng thử lại sau.'
            );
        }

        $existing = SocialOrder::query()
            ->where(
                'idempotency_key',
                $idempotencyKey
            )
            ->first();

        if ($existing) {
            if (
                (int) $existing->user_id !==
                (int) $user->id
            ) {
                throw new RuntimeException(
                    'Idempotency key không hợp lệ.'
                );
            }

            if (
                (int) $existing->social_service_id !== (int) $service->id
                || trim((string) $existing->target) !== trim($target)
                || (int) $existing->quantity !== $quantity
                || (array) ($existing->order_options ?? []) !== $options
                || $this->usedPromotionCode($existing) !== $promotionCode
                || (
                    $promotionCode !== null
                    && $expectedPaidAmount !== null
                    && round((float) $existing->sell_amount, 4)
                        !== round($expectedPaidAmount, 4)
                )
            ) {
                throw new RuntimeException(
                    'Khóa đặt đơn đã được sử dụng cho nội dung khác.'
                );
            }

            return $existing;
        }

        /*
         * Admin chưa thiết lập giá:
         * không tạo đơn, không trừ ví.
         * Khách chỉ nhận thông báo chung.
         */
        if (
            $service->sell_price_per_1000 === null ||
            (float) $service->sell_price_per_1000 <= 0
        ) {
            throw new RuntimeException(
                'Liên hệ Admin'
            );
        }

        [
            $providerService,
            $sellAmount,
            $costAmount,
            $effectivePrice,
            $requiresConfirmation,
        ] = $this->resolveOrderPricing(
            $service, $quantity, $platform, $category
        );

        if (
            ($requiresConfirmation && $expectedSellPer1000 === null) ||
            (
                $expectedSellPer1000 !== null &&
                abs($expectedSellPer1000 - $effectivePrice) > 0.00005
            )
        ) {
            throw new RuntimeException(
                'Giá dịch vụ đã thay đổi. Vui lòng tải lại trang và xác nhận giá mới.'
            );
        }

        return DB::transaction(
            function () use (
                $user,
                $service,
                $providerService,
                $target,
                $quantity,
                $idempotencyKey,
                $options,
                $promotionCode,
                $expectedPaidAmount,
                $expectedSellPer1000,
                $sellAmount,
                $costAmount
            ) {
                $existing =
                    SocialOrder::query()
                        ->where(
                            'idempotency_key',
                            $idempotencyKey
                        )
                        ->lockForUpdate()
                        ->first();

                if ($existing) {
                    if (
                        (int) $existing->user_id !== (int) $user->id
                        || (int) $existing->social_service_id !== (int) $service->id
                        || trim((string) $existing->target) !== trim($target)
                        || (int) $existing->quantity !== $quantity
                        || (array) ($existing->order_options ?? []) !== $options
                || $this->usedPromotionCode($existing) !== $promotionCode
                || (
                    $promotionCode !== null
                    && $expectedPaidAmount !== null
                    && round((float) $existing->sell_amount, 4)
                        !== round($expectedPaidAmount, 4)
                )
                    ) {
                        throw new RuntimeException(
                            'Khóa đặt đơn đã được sử dụng cho nội dung khác.'
                        );
                    }

                    return $existing;
                }

                // Revalidate approved routing inside order transaction.
                app(SmartMappingRuntime::class)
                    ->validateOrderSelection(
                        $service,
                        $providerService,
                        $quantity,
                        (float) $costAmount,
                        (float) $sellAmount,
                        $expectedSellPer1000
                    );

                // Capture the latest recorded wallet balance once.
                // Never overwrite historical snapshots during later syncs.
                $walletSnapshot = DB::table('social_providers')
                    ->where('id', $providerService->social_provider_id)
                    ->first([
                        'wallet_balance_vnd',
                        'wallet_checked_at',
                    ]);

                $snapshotBalance = $walletSnapshot?->wallet_balance_vnd;
                $snapshotAt = $walletSnapshot?->wallet_checked_at;

                if (
                    !is_numeric($snapshotBalance)
                    || !is_finite((float) $snapshotBalance)
                    || (float) $snapshotBalance < 0
                    || !$snapshotAt
                ) {
                    $snapshotBalance = null;
                    $snapshotAt = null;
                }

                $order = SocialOrder::create([
                    'provider_balance_snapshot_vnd' => $snapshotBalance,
                    'provider_balance_snapshot_at' => $snapshotAt,

                    'code' =>
                        $this->orderCode(),

                    'user_id' =>
                        $user->id,

                    'social_service_id' =>
                        $service->id,

                    'social_provider_id' =>
                        $providerService
                            ->social_provider_id,

                    'social_provider_service_id' =>
                        $providerService->id,

                    'target' =>
                        trim($target),

                    'quantity' =>
                        $quantity,

                    'sell_amount' =>
                        $sellAmount,

                    'cost_amount' =>
                        $costAmount,

                    'profit_amount' =>
                        round(
                            $sellAmount -
                            $costAmount,
                            4
                        ),

                    'status' =>
                        'pending',

                    'remains' =>
                        $quantity,

                    'refunded_amount' =>
                        0,

                    'idempotency_key' =>
                        $idempotencyKey,

                    'order_options' =>
                        $options,

                    'attempts' =>
                        0,
                ]);

                $order->code =
                    'NS-' . str_pad(
                        (string) $order->id,
                        6,
                        '0',
                        STR_PAD_LEFT
                    );

                $order->save();

                // NOSCAM_PROMOTION_SOCIAL_PAYMENT_V1
                // Redemption and wallet debit share the outer transaction.
                $paidAmount = $sellAmount;
                $promotion = null;

                if ($promotionCode !== null) {
                    $promotion = app(PromotionEngine::class)->consume(
                        user: $user,
                        code: $promotionCode,
                        scope: 'social',
                        amount: $sellAmount,
                        cost: $costAmount,
                        serviceId: (int) $service->id,
                        referenceType: SocialOrder::class,
                        referenceId: (int) $order->id
                    );

                    $paidAmount = (float) $promotion->paid_amount;

                    if (
                        $expectedPaidAmount !== null
                        && round($expectedPaidAmount, 4) !== round($paidAmount, 4)
                    ) {
                        throw new RuntimeException(
                            'Giá thanh toán đã thay đổi. Vui lòng áp dụng lại mã khuyến mãi.'
                        );
                    }

                    $order->sell_amount = $paidAmount;
                    $order->profit_amount = round(
                        $paidAmount - $costAmount, 4
                    );
                    $order->save();
                }

                $this->walletService->debit(
                    user: $user,
                    amount: $paidAmount,
                    type: 'order',
                    referenceType:
                        SocialOrder::class,
                    referenceId:
                        $order->id,
                    description:
                        'Thanh toán đơn '
                        .$order->code,
                    meta: [
                        'order_code' =>
                            $order->code,
                        'service_id' =>
                            $service->id,
                        'quantity' =>
                            $quantity,
                        ...($promotion ? [
                            'promotion_code' => $promotion->code_snapshot,
                            'original_amount' => $promotion->original_amount,
                            'discount_amount' => $promotion->discount_amount,
                            'paid_amount' => $promotion->paid_amount,
                        ] : []),
                    ]
                );

                return $order
                    ->fresh()
                    ->load([
                        'service',
                        'provider',
                        'providerService',
                    ]);
            },
            3
        );
    }

    private function usedPromotionCode(SocialOrder $order): ?string
    {
        $query = PromotionRedemption::query()
            ->where('reference_type', SocialOrder::class)
            ->where('reference_id', $order->id);

        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        return $query->value('code_snapshot');
    }

    public function refund(
        SocialOrder $order,
        ?int $createdBy = null,
        ?string $refundReason = null
    ): SocialOrder {
        if (!$order->user_id) {
            throw new RuntimeException(
                'Đơn hàng không có tài khoản để hoàn tiền.'
            );
        }

        return DB::transaction(
            function () use (
                $order,
                $createdBy,
                $refundReason
            ) {
                $locked = SocialOrder::query()
                    ->lockForUpdate()
                    ->findOrFail($order->id);
                if ($locked->admin_no_refund) {
                    throw new \RuntimeException('Đơn đã đóng không hoàn tiền.');
                }


                $sellAmount =
                    (float) $locked->sell_amount;

                $alreadyRefunded =
                    (float) $locked->refunded_amount;

                $refund =
                    max(
                        0,
                        $sellAmount -
                        $alreadyRefunded
                    );

                if ($refund <= 0) {
                    return $locked;
                }

                $this->walletService->credit(
                    user:
                        $locked->user,
                    amount:
                        $refund,
                    type:
                        'refund',
                    referenceType:
                        SocialOrder::class,
                    referenceId:
                        $locked->id,
                    description:
                        'Hoàn tiền đơn '
                        .$locked->code
                        .($refundReason ? ' - '.$refundReason : ''),
                    createdBy:
                        $createdBy,
                    meta: [
                        'order_code' =>
                            $locked->code,
                        'refund_reason' => $refundReason,
                    ]
                );

                $locked->refunded_amount =
                    $alreadyRefunded +
                    $refund;

                $locked->save();

                return $locked->fresh();
            },
            3
        );
    }

    public function refundPartial(
        SocialOrder $order
    ): SocialOrder {
        if (!$order->user_id) {
            throw new RuntimeException(
                'Đơn hàng không có tài khoản để hoàn tiền.'
            );
        }

        return DB::transaction(
            function () use ($order) {
                $locked =
                    SocialOrder::query()
                        ->lockForUpdate()
                        ->findOrFail(
                            $order->id
                        );
                if ($locked->admin_no_refund) {
                    throw new \RuntimeException('Đơn đã đóng không hoàn tiền.');
                }


                $quantity =
                    max(
                        1,
                        (int) $locked->quantity
                    );

                $remains =
                    max(
                        0,
                        min(
                            $quantity,
                            (int) $locked->remains
                        )
                    );

                $sellAmount =
                    (float)
                        $locked->sell_amount;

                /*
                 * Tiền tương ứng phần chưa chạy.
                 */
                $shouldRefund =
                    round(
                        $sellAmount
                        * $remains
                        / $quantity,
                        4
                    );

                $alreadyRefunded =
                    (float)
                        $locked->refunded_amount;

                $refund =
                    max(
                        0,
                        $shouldRefund
                        - $alreadyRefunded
                    );

                if ($refund <= 0) {
                    return $locked;
                }

                $this->walletService->credit(
                    user:
                        $locked->user,
                    amount:
                        $refund,
                    type:
                        'refund',
                    referenceType:
                        SocialOrder::class,
                    referenceId:
                        $locked->id,
                    description:
                        'Hoàn phần còn lại đơn '
                        .$locked->code,
                    meta: [
                        'order_code' =>
                            $locked->code,
                        'quantity' =>
                            $quantity,
                        'remains' =>
                            $remains,
                    ]
                );

                $locked->refunded_amount =
                    $alreadyRefunded
                    + $refund;

                $locked->save();

                return $locked->fresh();
            },
            3
        );
    }

    private function orderCode(): string
    {
        return 'TMP-' . Str::uuid();
    }
}
