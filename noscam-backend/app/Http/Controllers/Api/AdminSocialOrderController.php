<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialOrder;
use App\Services\Social\SocialOrderProviderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminSocialOrderController extends Controller
{
    public function index(
        Request $request
    ): JsonResponse {
        $query = SocialOrder::query()
            ->with([
                'user:id,name,email',
                'promotionRedemption:id,reference_type,reference_id,code_snapshot,original_amount,discount_amount,paid_amount',
                'service:id,code,name,platform,category',
                'provider:id,name,slug,status,balance,currency,exchange_rate_to_vnd,last_checked_at,wallet_balance_vnd,wallet_checked_at,wallet_group,wallet_error',
                'providerService:id,social_provider_id,provider_service_id,provider_service_name,cost_price_per_1000,priority,is_active',
            ]);

        $filter = $request->validate([
            'order_id' => ['nullable', 'integer', 'min:1'],
            'promotion' => ['nullable', 'in:used,unused'],
        ]);

        if (isset($filter['order_id'])) {
            $query->whereKey((int) $filter['order_id']);
        }

        if (($filter['promotion'] ?? null) === 'used') {
            $query->whereHas('promotionRedemption');
        } elseif (($filter['promotion'] ?? null) === 'unused') {
            $query->whereDoesntHave('promotionRedemption');
        }

        // NOSCAM_SOCIAL_ORDER_FILTER_V3
        $status = trim((string) $request->input('status', ''));

        $balanceMarker = '[confirmed_insufficient_balance]';

        if ($status === 'waiting_balance') {
            $preflightMarker = '[awaiting_provider_balance]';

            $query->where('status', 'pending')
                ->whereNull('provider_order_id')
                ->whereNull('submitted_at')
                ->where('refunded_amount', '<=', 0)
                ->where('admin_no_refund', false)
                ->where(function ($q) use ($balanceMarker, $preflightMarker) {
                    $q->where(function ($retry) use ($balanceMarker) {
                        $retry->where('attempts', '>=', 1)
                            ->whereRaw(
                                'SUBSTR(provider_error, 1, ?) = ?',
                                [strlen($balanceMarker), $balanceMarker]
                            );
                    })->orWhere(function ($waiting) use ($preflightMarker) {
                        $waiting->where('attempts', 0)
                            ->whereRaw(
                                'SUBSTR(provider_error, 1, ?) = ?',
                                [strlen($preflightMarker), $preflightMarker]
                            );
                    });
                });
        } elseif ($status === 'api_reconciliation') {
            $query->where('status', 'pending')
                ->whereNull('provider_order_id')
                ->where('attempts', '>=', 1)
                ->where(function ($q) use ($balanceMarker) {
                    $q->whereNull('provider_error')
                        ->orWhereRaw(
                            'SUBSTR(provider_error, 1, ?) <> ?',
                            [strlen($balanceMarker), $balanceMarker]
                        );
                });
        } elseif ($status === 'pending') {
            $preflightMarker = '[awaiting_provider_balance]';

            $query->where('status', 'pending')
                ->whereNull('provider_order_id')
                ->where('attempts', 0)
                ->where(function ($q) use ($preflightMarker) {
                    $q->whereNull('provider_error')
                        ->orWhereRaw(
                            'SUBSTR(provider_error, 1, ?) <> ?',
                            [strlen($preflightMarker), $preflightMarker]
                        );
                });
        } elseif ($status !== '') {
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $search = trim(
                (string) $request->input('search')
            );

            $query->where(function ($q) use ($search) {
                $q->where(
                    'code',
                    'like',
                    "%{$search}%"
                )->orWhere(
                    'target',
                    'like',
                    "%{$search}%"
                )->orWhere(
                    'provider_order_id',
                    'like',
                    "%{$search}%"
                );
            });
        }

        $orders = $query->latest()->paginate(50);

        $orders->getCollection()->each(
            fn (SocialOrder $order) => $order->makeVisible([
                'provider_balance_snapshot_vnd',
                'provider_balance_snapshot_at',
            ])
        );

        return response()->json($orders);
    }


    public function audit(): JsonResponse
    {
        $orders = SocialOrder::query()
            ->with([
                'user:id,name,email',
                'promotionRedemption:id,reference_type,reference_id,code_snapshot,original_amount,discount_amount,paid_amount',
                'service:id,name,platform',
                'provider:id,name,slug,status,balance,currency,exchange_rate_to_vnd,last_checked_at,wallet_balance_vnd,wallet_checked_at,wallet_group,wallet_error',
            ])
            ->where('status', 'pending')
            ->whereNull('provider_order_id')
            ->where('attempts', '>=', 1)
            ->where(function ($q) {
                $marker = '[confirmed_insufficient_balance]';

                $q->whereNull('provider_error')
                    ->orWhereRaw(
                        'SUBSTR(provider_error, 1, ?) <> ?',
                        [strlen($marker), $marker]
                    );
            })
            ->orderBy('id')
            ->paginate(50);

        $orders->getCollection()->each(
            fn (SocialOrder $order) => $order->makeVisible([
                'provider_balance_snapshot_vnd',
                'provider_balance_snapshot_at',
            ])
        );

        return response()->json($orders);
    }

    public function show(
        SocialOrder $order
    ): JsonResponse {
        $order->load([
            'user:id,name,email',
            'promotionRedemption:id,reference_type,reference_id,code_snapshot,original_amount,discount_amount,paid_amount',
            'service',
            'provider:id,name,slug,status,balance,currency,exchange_rate_to_vnd,last_checked_at,wallet_balance_vnd,wallet_checked_at,wallet_group,wallet_error',
            'providerService',
        ]);

        return response()->json([
            'data' => $order->makeVisible([
                'provider_balance_snapshot_vnd',
                'provider_balance_snapshot_at',
            ]),
        ]);
    }

    public function retryApi(
        Request $request,
        SocialOrder $order
    ): JsonResponse {
        if ($request->user()?->role !== 'admin') {
            return response()->json([
                'message' => 'Chỉ admin được phép gửi lại API.',
            ], 403);
        }

        $data = $request->validate([
            'target' => 'required|string|max:2048',
            'expected_attempts' => 'required|integer|min:0',
            'expected_error' => 'present|nullable|string|max:2000',
        ]);

        $target = trim($data['target']);
        $marker = SocialOrderProviderService::ADMIN_RETRY_MARKER;
        $lock = Cache::lock('social-order-operation-'.$order->id, 120);

        if (!$lock->get()) {
            return response()->json([
                'message' => 'Đơn đang được xử lý.',
            ], 409);
        }

        try {
            $result = DB::transaction(function () use (
                $request, $order, $data, $target, $marker
            ) {
                $locked = SocialOrder::query()
                    ->with(['provider', 'providerService'])
                    ->lockForUpdate()
                    ->findOrFail($order->id);

                $error = (string) $locked->provider_error;

                if (
                    $locked->status !== 'pending'
                    || $locked->provider_order_id
                    || $locked->submitted_at
                    || $locked->admin_no_refund
                    || (float) $locked->refunded_amount !== 0.0
                    || !empty($locked->provider_response)
                    || (int) $locked->attempts < 0
                    || ((int) $locked->attempts > 0 && trim($error) === '')
                    || str_starts_with($error, $marker)
                    || (int) $locked->attempts !== (int) $data['expected_attempts']
                    || $error !== (string) ($data['expected_error'] ?? '')
                    || !$locked->providerService
                    || $locked->provider?->status !== 'active'
                    || !in_array($locked->provider?->driver, [
                        'subs24h',
                        'hacklike17',
                        'vietnamfb',
                        'vietnamfb_v2',
                        'bufflikenhanh_v2',
                    ], true)
                ) {
                    throw new \RuntimeException(
                        'Đơn không còn đủ điều kiện gửi lại. Vui lòng tải lại trang.'
                    );
                }

                if ($target === '') {
                    throw new \RuntimeException('Liên kết không được để trống.');
                }

                if ($target !== (string) $locked->target) {
                    $parts = parse_url($target);

                    if (
                        !filter_var($target, FILTER_VALIDATE_URL)
                        || !is_array($parts)
                        || !in_array(
                            strtolower($parts['scheme'] ?? ''),
                            ['http', 'https'],
                            true
                        )
                        || isset($parts['user'])
                        || isset($parts['pass'])
                    ) {
                        throw new \RuntimeException('Liên kết mới không hợp lệ.');
                    }

                    if (array_key_exists('link', (array) $locked->order_options)) {
                        throw new \RuntimeException(
                            'Đơn có cấu hình liên kết đặc biệt, cần kiểm tra thủ công.'
                        );
                    }
                }

                \Illuminate\Support\Facades\Log::notice(
                    'social_order_admin_retry_requested',
                    [
                        'social_order_id' => $locked->id,
                        'code' => $locked->code,
                        'admin_id' => $request->user()->id,
                        'previous_attempts' => $locked->attempts,
                        'old_target' => $locked->target,
                        'new_target' => $target,
                        'previous_error' => $error,
                    ]
                );

                $locked->target = $target;
                $locked->provider_error = $marker;
                $locked->save();

                return $locked->fresh();
            }, 3);

            return response()->json([
                'message' => 'Đã lưu liên kết và xếp hàng gửi lại API.',
                'data' => $result,
            ], 202);

        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        } finally {
            $lock->release();
        }
    }

    public function cancel(
        Request $request,
        SocialOrder $order,
        SocialOrderProviderService $providerService
    ): JsonResponse {
        $data = $request->validate([
            'reason' => 'nullable|string|max:1000',
        ]);

        try {
            if (!$order->provider_order_id) {
                $reason = trim((string) ($data['reason'] ?? ''));

                if ($reason === '') {
                    throw new \RuntimeException('Vui lòng nhập lý do hoàn tiền.');
                }

                $lock = Cache::lock('social-order-operation-'.$order->id, 120);

                if (!$lock->get()) {
                    throw new \RuntimeException('Đơn đang được xử lý.');
                }

                try {
                    $order = DB::transaction(function () use ($order, $request, $reason) {
                        $locked = SocialOrder::query()->lockForUpdate()->findOrFail($order->id);

                        if (
                            $locked->status !== 'pending' ||
                            $locked->provider_order_id ||
                            $locked->submitted_at ||
                            $locked->admin_no_refund
                        ) {
                            throw new \RuntimeException('Trạng thái đơn đã thay đổi hoặc không thể hoàn tiền trực tiếp.');
                        }

                        $locked->status = 'cancelled';
                        $locked->save();

                        return app(\App\Services\Social\SocialOrderService::class)->refund(
                            $locked,
                            $request->user()->id,
                            'Admin hoàn tiền nội bộ: '.$reason
                        );
                    }, 3);
                } finally {
                    $lock->release();
                }
            } else {
                $order = $providerService->cancel(
                    $order,
                    $request->user()?->id,
                    trim((string) ($data['reason'] ?? ''))
                );
            }
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'message' => $order->status === 'cancelled'
                ? 'Đã hủy đơn và xử lý hoàn tiền.'
                : 'Đã gửi yêu cầu hủy đến nhà cung cấp.',
            'data' => $order,
        ]);
    }


    public function cancelManually(
        Request $request,
        SocialOrder $order
    ): JsonResponse {
        $data = $request->validate([
            'reason' => 'required|string|min:10|max:2000',
            'confirmation' => 'required|in:CONFIRM_MANUAL_REFUND',
        ]);

        $reason = trim($data['reason']);

        if (mb_strlen($reason) < 10) {
            return response()->json([
                'message' => 'Vui lòng nhập lý do đầy đủ.'
            ], 422);
        }

        if (!Schema::hasTable('social_order_admin_closures')) {
            return response()->json([
                'message' => 'Thiếu bảng nhật ký quản trị.'
            ], 503);
        }

        $lock = Cache::lock(
            'social-order-operation-'.$order->id,
            120
        );

        if (!$lock->get()) {
            return response()->json([
                'message' => 'Đơn đang được xử lý.'
            ], 409);
        }

        try {
            $result = DB::transaction(function () use (
                $order, $request, $reason
            ) {
                $locked = SocialOrder::query()
                    ->lockForUpdate()
                    ->findOrFail($order->id);

                if (
                    !in_array($locked->status, [
                        'pending',
                        'processing',
                        'in_progress',
                    ], true) ||
                    $locked->admin_no_refund ||
                    (float) $locked->sell_amount <= 0 ||
                    (float) $locked->refunded_amount >=
                        (float) $locked->sell_amount
                ) {
                    throw new \RuntimeException(
                        'Đơn không đủ điều kiện hủy hoàn thủ công.'
                    );
                }

                if (DB::table('social_order_admin_closures')
                    ->where('social_order_id', $locked->id)
                    ->exists()) {
                    throw new \RuntimeException(
                        'Đơn đã được đóng thủ công.'
                    );
                }

                DB::table('social_order_admin_closures')->insert([
                    'social_order_id' => $locked->id,
                    'admin_id' => $request->user()->id,
                    'status_before' => $locked->status,
                    'status_after' => 'cancelled',
                    'refunded_before' => $locked->refunded_amount,
                    'reason' => 'Hủy hoàn thủ công: '.$reason,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $locked->status = 'cancelled';
                $locked->save();

                return app(
                    \App\Services\Social\SocialOrderService::class
                )->refund(
                    $locked,
                    $request->user()->id,
                    'Admin hủy hoàn thủ công: '.$reason
                );
            }, 3);

            return response()->json([
                'message' => 'Đã hủy và hoàn tiền thủ công.',
                'data' => $result,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        } finally {
            $lock->release();
        }
    }

    public function cancelWithoutRefund(Request $request, SocialOrder $order): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:10|max:2000',
            'confirmation' => 'required|in:CANCEL_NO_REFUND',
        ]);
        if (!Schema::hasColumn('social_orders', 'admin_no_refund') ||
            !Schema::hasTable('social_order_admin_closures')) {
            return response()->json(['message' => 'Chưa chạy migration.'], 503);
        }
        $lock = Cache::lock('social-order-operation-'.$order->id, 120);
        if (!$lock->get()) {
            return response()->json(['message' => 'Đơn đang được xử lý. Vui lòng thử lại.'], 409);
        }
        try {
            $result = DB::transaction(function () use ($order, $request, $data) {
                $locked = SocialOrder::query()->lockForUpdate()->findOrFail($order->id);
                if ($locked->admin_no_refund) {
                    return $locked;
                }
                DB::table('social_order_admin_closures')->insert([
                    'social_order_id' => $locked->id,
                    'admin_id' => $request->user()->id,
                    'status_before' => $locked->status,
                    'status_after' => 'cancelled',
                    'refunded_before' => $locked->refunded_amount,
                    'reason' => trim($data['reason']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $locked->admin_no_refund = true;
                $locked->status = 'cancelled';
                $locked->save();
                return $locked->fresh();
            }, 3);
            return response()->json([
                'message' => 'Đã đóng đơn nội bộ, không hoàn tiền và không gọi Provider.',
                'data' => $result,
            ]);
        } finally {
            $lock->release();
        }
    }

    public function updateStatus(
        Request $request,
        SocialOrder $order
    ): JsonResponse {
        $data = $request->validate([
            'status' => 'required|in:completed',
            'reason' => 'required|string|min:10|max:2000',
            'confirmation' => 'required|in:CONFIRM_COMPLETED',
        ]);

        if (!Schema::hasTable('social_order_admin_closures')) {
            return response()->json([
                'message' => 'Thiếu bảng nhật ký quản trị.'
            ], 503);
        }

        $lock = Cache::lock('social-order-operation-'.$order->id, 120);

        if (!$lock->get()) {
            return response()->json([
                'message' => 'Đơn đang được xử lý. Vui lòng thử lại.'
            ], 409);
        }

        try {
            $result = DB::transaction(function () use ($request, $order, $data) {
                $locked = SocialOrder::query()
                    ->lockForUpdate()
                    ->findOrFail($order->id);

                if (
                    $locked->status !== 'pending' ||
                    $locked->provider_order_id ||
                    $locked->submitted_at ||
                    $locked->admin_no_refund ||
                    (float) $locked->refunded_amount !== 0.0
                ) {
                    throw new \RuntimeException(
                        'Đơn không đủ điều kiện hoàn thành thủ công.'
                    );
                }

                DB::table('social_order_admin_closures')->insert([
                    'social_order_id' => $locked->id,
                    'admin_id' => $request->user()->id,
                    'status_before' => $locked->status,
                    'status_after' => 'completed',
                    'refunded_before' => $locked->refunded_amount,
                    'reason' => trim($data['reason']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $locked->status = 'completed';
                $locked->remains = 0;
                $locked->completed_at = now();
                $locked->provider_error = null;
                $locked->save();

                return $locked->fresh();
            }, 3);

            return response()->json([
                'message' => 'Đã hoàn thành đơn thủ công.',
                'data' => $result,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        } finally {
            $lock->release();
        }
    }
}
