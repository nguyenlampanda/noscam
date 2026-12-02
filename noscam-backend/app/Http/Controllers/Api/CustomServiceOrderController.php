<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomService;
use App\Models\CustomServiceOrder;
use App\Models\User;
use App\Services\Social\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomServiceOrderController extends Controller
{
    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/[\s().-]+/', '', trim($raw));

        if (preg_match('/^0([35789][0-9]{8})$/', $digits, $m)) {
            return '0'.$m[1];
        }

        if (preg_match('/^\+?84([35789][0-9]{8})$/', $digits, $m)) {
            return '0'.$m[1];
        }

        return '';
    }

    private function phoneVariants(string $normalizedPhone): array
    {
        if (!preg_match('/^0([35789][0-9]{8})$/', $normalizedPhone, $m)) {
            return [$normalizedPhone];
        }

        $rest = $m[1];

        return [
            '0'.$rest,
            '84'.$rest,
            '+84'.$rest,
        ];
    }

    private function publicOrder(CustomServiceOrder $order): array
    {
        return array_merge(
            $order->only([
                'id',
                'code',
                'platform',
                'service_name',
                'website_domain',
                'published_url',
                'target',
                'quantity',
                'unit_price',
                'sell_amount',
                'refunded_amount',
                'status',
                'recipient_consent_at',
                'created_at',
                'completed_at',
                'cancelled_at',
            ]),
            [
                'recipient_consent_verified' => $order->recipient_consent_at !== null,
            ]
        );
    }

    public function index(Request $request): JsonResponse
    {
        $orders = CustomServiceOrder::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->paginate(30)
            ->through(fn ($order) => $this->publicOrder($order));

        return response()->json($orders);
    }

    public function show(
        Request $request,
        CustomServiceOrder $customOrder
    ): JsonResponse {
        abort_unless(
            (int) $customOrder->user_id ===
            (int) $request->user()->id,
            404
        );

        return response()->json([
            'data' => $this->publicOrder($customOrder),
        ]);
    }

    public function store(
        Request $request,
        WalletService $walletService
    ): JsonResponse {
        $data = $request->validate([
            'service_id' => 'required|integer|min:1',
            'target' => 'required|string|max:30',
            'quantity' => 'required|integer|min:1|max:10000',
            'idempotency_key' => 'required|string|min:16|max:100',
            'recipient_consent' => 'sometimes|boolean',
        ]);

        $normalizedPhone = $this->normalizePhone($data['target']);

        if ($normalizedPhone === '') {
            throw ValidationException::withMessages([
                'target' => ['Số điện thoại không hợp lệ.'],
            ]);
        }

        $quantity = (int) $data['quantity'];
        $consent = (bool) ($data['recipient_consent'] ?? false);

        $hash = hash('sha256', json_encode([
            (int) $data['service_id'],
            $normalizedPhone,
            $quantity,
            $consent,
        ]));

        $user = $request->user();

        [$order, $created] = DB::transaction(function () use (
            $user,
            $data,
            $normalizedPhone,
            $quantity,
            $consent,
            $hash,
            $walletService
        ) {
            User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = CustomServiceOrder::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                if (!hash_equals($existing->request_hash, $hash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => [
                            'Mã yêu cầu đã được sử dụng.'
                        ],
                    ]);
                }

                return [$existing, false];
            }

            $service = CustomService::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($data['service_id']);

            if (
                $service->platform === 'news' &&
                empty($service->website_domain)
            ) {
                throw ValidationException::withMessages([
                    'service_id' => [
                        'Dịch vụ chưa được cấu hình tên miền.'
                    ],
                ]);
            }

            if ($service->platform === 'news' && $quantity !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => [
                        'Dịch vụ lên báo chỉ được đặt 1 bài mỗi đơn.'
                    ],
                ]);
            }

            if ($service->platform === 'sms') {
                if ($quantity !== 1) {
                    throw ValidationException::withMessages([
                        'quantity' => [
                            'Gói SMS chỉ được đặt số lượng cố định là 1 mỗi đơn.'
                        ],
                    ]);
                }

                if (!$consent) {
                    throw ValidationException::withMessages([
                        'recipient_consent' => [
                            'Vui lòng xác nhận người nhận đã đồng ý nhận tin nhắn.'
                        ],
                    ]);
                }

                $variants = $this->phoneVariants($normalizedPhone);

                $activeRecipientOrder = CustomServiceOrder::query()
                    ->where('platform', 'sms')
                    ->whereIn('target', $variants)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->lockForUpdate()
                    ->exists();

                if ($activeRecipientOrder) {
                    throw ValidationException::withMessages([
                        'target' => [
                            'Số điện thoại này đang có đơn SMS chờ xử lý hoặc đang thực hiện.'
                        ],
                    ]);
                }

                $activeUserSmsOrder = CustomServiceOrder::query()
                    ->where('user_id', $user->id)
                    ->where('platform', 'sms')
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->lockForUpdate()
                    ->exists();

                if ($activeUserSmsOrder) {
                    throw ValidationException::withMessages([
                        'service_id' => [
                            'Bạn đang có đơn SMS chưa hoàn tất. Vui lòng chờ xử lý xong trước khi đặt tiếp.'
                        ],
                    ]);
                }

                $recentRecipientCount = CustomServiceOrder::query()
                    ->where('platform', 'sms')
                    ->whereIn('target', $variants)
                    ->where('status', '!=', 'cancelled')
                    ->where('created_at', '>=', now()->subHours(24))
                    ->count();

                if ($recentRecipientCount >= 2) {
                    throw ValidationException::withMessages([
                        'target' => [
                            'Số điện thoại này đã đạt giới hạn tối đa 2 đơn SMS trong 24 giờ.'
                        ],
                    ]);
                }

                $recentUserCount = CustomServiceOrder::query()
                    ->where('user_id', $user->id)
                    ->where('platform', 'sms')
                    ->where('status', '!=', 'cancelled')
                    ->where('created_at', '>=', now()->subHours(24))
                    ->count();

                if ($recentUserCount >= 5) {
                    throw ValidationException::withMessages([
                        'service_id' => [
                            'Bạn đã đạt giới hạn tối đa 5 đơn SMS trong 24 giờ.'
                        ],
                    ]);
                }
            }

            if (
                $quantity < $service->min_quantity ||
                $quantity > $service->max_quantity
            ) {
                throw ValidationException::withMessages([
                    'quantity' => ['Số lượng ngoài giới hạn dịch vụ.'],
                ]);
            }

            $sell = round(
                (float) $service->sell_price * $quantity,
                4
            );

            $cost = round(
                (float) $service->cost_price * $quantity,
                4
            );

            if ($sell <= 0) {
                throw ValidationException::withMessages([
                    'service_id' => ['Giá dịch vụ không hợp lệ.'],
                ]);
            }

            $walletService->getOrCreate($user);

            // SMS orders stay in `pending` until admin verifies consent & activates (`in_progress`).
            $deferWalletDebit = $service->platform === 'sms';

            $order = CustomServiceOrder::create([
                'code' => 'CS-'.Str::upper(Str::random(20)),
                'user_id' => $user->id,
                'custom_service_id' => $service->id,
                'platform' => $service->platform,
                'service_name' => $service->name,
                'website_domain' => $service->website_domain,
                'target' => $normalizedPhone,
                'quantity' => $quantity,
                'unit_price' => $service->sell_price,
                'unit_cost' => $service->cost_price,
                'sell_amount' => $sell,
                'cost_amount' => $cost,
                'profit_amount' => round($sell - $cost, 4),
                'refunded_amount' => 0,
                'status' => 'pending',
                'idempotency_key' => $data['idempotency_key'],
                'request_hash' => $hash,
                'recipient_consent_at' => $consent ? now() : null,
            ]);

            if (!$deferWalletDebit) {
                try {
                    $walletService->debit(
                        $user,
                        $sell,
                        'order',
                        'custom_service_order',
                        $order->id,
                        'Thanh toán dịch vụ '.$service->name.' ('.$order->code.')'
                    );
                } catch (\Throwable $e) {
                    $order->delete();

                    throw ValidationException::withMessages([
                        'balance' => [$e->getMessage() ?: 'Số dư không đủ.'],
                    ]);
                }
            }

            return [$order, true];
        }, 3);

        return response()->json([
            'message' => $order->platform === 'sms'
                ? 'Đã tạo đơn SMS chờ xác minh. Ví sẽ được trừ khi admin kích hoạt đơn.'
                : 'Tạo đơn thành công.',
            'data' => $this->publicOrder($order),
        ], $created ? 201 : 200);
    }
}
