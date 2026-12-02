<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomServiceOrder;
use App\Models\WalletTransaction;
use App\Services\Social\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminCustomServiceOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'sometimes|in:sms,news',
            'status' => 'sometimes|in:pending,in_progress,completed,cancelled',
            'search' => 'nullable|string|max:100',
            'per_page' => 'sometimes|integer|min:10|max:100',
        ]);

        $query = CustomServiceOrder::query()
            ->with([
                'user:id,name,username',
                'processor:id,name,username',
            ]);

        if (!empty($data['platform'])) {
            $query->where('platform', $data['platform']);
        }

        if (!empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (!empty($data['search'])) {
            $search = trim($data['search']);

            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('target', 'like', "%{$search}%")
                    ->orWhere('service_name', 'like', "%{$search}%")
                    ->orWhere('website_domain', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($user) use ($search) {
                        $user->where('username', 'like', "%{$search}%");
                    });
            });
        }

        return response()->json(
            $query->latest('id')
                ->paginate($data['per_page'] ?? 30)
        );
    }

    public function show(
        CustomServiceOrder $customOrder
    ): JsonResponse {
        return response()->json([
            'data' => $customOrder->load([
                'user:id,name,username',
                'processor:id,name,username',
            ]),
        ]);
    }

    private function debitedAmountForOrder(int $orderId): float
    {
        return round(
            (float) WalletTransaction::query()
                ->where('reference_type', 'custom_service_order')
                ->where('reference_id', $orderId)
                ->where('type', 'order')
                ->where('direction', 'debit')
                ->sum('amount'),
            4
        );
    }

    public function updateStatus(
        Request $request,
        CustomServiceOrder $customOrder,
        WalletService $walletService
    ): JsonResponse {
        $data = $request->validate([
            'status' => 'required|in:in_progress,completed,cancelled',
            'admin_note' => 'nullable|string|max:5000',
            'published_url' => 'nullable|string|max:2048|url:http,https',
        ]);

        $order = DB::transaction(function () use (
            $request,
            $customOrder,
            $walletService,
            $data
        ) {
            $locked = CustomServiceOrder::query()
                ->lockForUpdate()
                ->findOrFail($customOrder->id);

            $next = $data['status'];

            if ($locked->status === $next) {
                return $locked;
            }

            if (in_array(
                $locked->status,
                ['completed', 'cancelled'],
                true
            )) {
                throw ValidationException::withMessages([
                    'status' => [
                        'Đơn đã kết thúc, không thể đổi trạng thái.'
                    ],
                ]);
            }

            $allowed = [
                'pending' => ['in_progress', 'cancelled'],
                'in_progress' => ['completed', 'cancelled'],
            ];

            if (!in_array(
                $next,
                $allowed[$locked->status] ?? [],
                true
            )) {
                throw ValidationException::withMessages([
                    'status' => [
                        'Chuyển trạng thái không hợp lệ.'
                    ],
                ]);
            }

            if ($locked->platform === 'sms' && $next === 'in_progress') {
                if ($locked->recipient_consent_at === null) {
                    throw ValidationException::withMessages([
                        'status' => [
                            'Đơn SMS chưa có xác nhận đồng ý của người nhận.'
                        ],
                    ]);
                }

                $alreadyDebited = $this->debitedAmountForOrder($locked->id);

                if ($alreadyDebited <= 0) {
                    $debitAmount = round((float) $locked->sell_amount, 4);

                    if ($debitAmount <= 0) {
                        throw ValidationException::withMessages([
                            'status' => ['Giá trị đơn SMS không hợp lệ.'],
                        ]);
                    }

                    try {
                        $walletService->debit(
                            $locked->user,
                            $debitAmount,
                            'order',
                            'custom_service_order',
                            $locked->id,
                            'Kích hoạt dịch vụ '.$locked->service_name.' ('.$locked->code.')'
                        );
                    } catch (\Throwable $e) {
                        throw ValidationException::withMessages([
                            'balance' => [
                                $e->getMessage() ?: 'Số dư ví khách hàng không đủ để kích hoạt đơn SMS.'
                            ],
                        ]);
                    }
                }
            }

            if ($next === 'cancelled') {
                $debited = $this->debitedAmountForOrder($locked->id);
                $maxRefundable = max(0, round($debited - (float) $locked->refunded_amount, 4));
                $refund = min(
                    $maxRefundable,
                    max(0, round((float) $locked->sell_amount - (float) $locked->refunded_amount, 4))
                );

                if ($refund > 0) {
                    $walletService->credit(
                        $locked->user,
                        $refund,
                        'refund',
                        'custom_service_order',
                        $locked->id,
                        'Hoàn tiền đơn '.$locked->code,
                        $request->user()->id
                    );

                    $locked->refunded_amount = round(
                        (float) $locked->refunded_amount + $refund,
                        4
                    );
                }

                $locked->cancelled_at = now();
                $locked->profit_amount = 0;
            }

            if ($next === 'completed') {
                if ($locked->platform === 'news') {
                    $url = trim($data['published_url'] ?? '');
                    $domain = strtolower($locked->website_domain ?? '');
                    $host = strtolower(
                        (string) parse_url($url, PHP_URL_HOST)
                    );

                    if (
                        $url === '' ||
                        $domain === '' ||
                        $host === '' ||
                        (
                            $host !== $domain &&
                            !str_ends_with($host, '.'.$domain)
                        ) ||
                        parse_url($url, PHP_URL_USER) !== null ||
                        parse_url($url, PHP_URL_PASS) !== null
                    ) {
                        throw ValidationException::withMessages([
                            'published_url' => [
                                'Cần nhập link bài báo đúng tên miền '.$domain
                            ],
                        ]);
                    }

                    $locked->published_url = $url;
                }

                $locked->completed_at = now();
            }

            if (array_key_exists('admin_note', $data)) {
                $locked->admin_note = $data['admin_note'];
            }

            $locked->status = $next;
            $locked->processed_by = $request->user()->id;
            $locked->save();

            return $locked->fresh();
        }, 3);

        $message = match ($order->status) {
            'cancelled' => (float) $order->refunded_amount > 0
                ? 'Đã hủy đơn và hoàn tiền.'
                : 'Đã hủy đơn (chưa phát sinh trừ ví).',
            'in_progress' => $order->platform === 'sms'
                ? 'Đã xác minh, trừ ví và chuyển đơn SMS sang đang xử lý.'
                : 'Cập nhật trạng thái thành công.',
            default => 'Cập nhật trạng thái thành công.',
        };

        return response()->json([
            'message' => $message,
            'data' => $order,
        ]);
    }
}
