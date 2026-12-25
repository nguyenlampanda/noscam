<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerSocialOrderResource;
use App\Models\SocialOrder;
use App\Models\SocialService;
use App\Services\Social\SocialOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocialOrderController extends Controller
{
    public function index(
        Request $request
    ): JsonResponse {
        $orders = SocialOrder::query()
            ->where(
                'user_id',
                $request->user()->id
            )
            ->with([
                'service:id,code,name,platform,category',
                'promotionRedemption',
            ])
            ->latest()
            ->paginate(30);

        $orders->through(
            fn ($order) => (new CustomerSocialOrderResource($order))
                ->resolve($request)
        );

        return response()->json($orders);
    }

    public function show(
        Request $request,
        SocialOrder $order
    ): JsonResponse {
        abort_unless(
            (int) $order->user_id ===
            (int) $request->user()->id,
            404
        );

        $order->load([
            'service:id,code,name,platform,category',
                'promotionRedemption',
        ]);

        return response()->json([
            'data' => (new CustomerSocialOrderResource($order))->resolve($request),
        ]);
    }


    public function cancel(
        Request $request,
        SocialOrder $order,
        \App\Services\Social\SocialOrderProviderService $providerService
    ): JsonResponse {
        abort_unless(
            (int) $order->user_id === (int) $request->user()->id,
            404
        );

        try {
            $order = $providerService->cancel($order);

            return response()->json([
                'message' => $order->status === 'cancelled'
                    ? 'Đơn đã được hủy và xử lý hoàn tiền.'
                    : 'Đã gửi yêu cầu hủy tới nhà cung cấp. '
                      .'Vui lòng chờ xác nhận.',
                'data' => (new CustomerSocialOrderResource($order))->resolve($request),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => 'Chưa thể hủy đơn. Vui lòng thử lại sau hoặc liên hệ hỗ trợ.',
            ], 409);
        }
    }


    public function quotePromotion(
        Request $request,
        SocialOrderService $orderService
    ): JsonResponse {
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'exists:social_services,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'promotion_code' => ['required', 'string', 'max:64'],
        ]);

        try {
            $quote = $orderService->quotePromotion(
                $request->user(),
                SocialService::findOrFail($data['service_id']),
                (int) $data['quantity'],
                $data['promotion_code']
            );

            return response()->json(['data' => $quote]);
        } catch (\RuntimeException $e) {
            $allowed = [
                'Dịch vụ hiện đang tạm ngưng.',
                'Số lượng không nằm trong giới hạn dịch vụ.',
                'Mã khuyến mãi không hợp lệ.',
                'Mã đang tạm ngưng.',
                'Mã chưa đến thời gian sử dụng.',
                'Mã đã hết hạn.',
                'Mã không áp dụng cho giao dịch này.',
                'Mã không áp dụng cho dịch vụ này.',
                'Giá trị giao dịch không đủ điều kiện.',
                'Mã đã hết lượt sử dụng.',
                'Bạn đã hết lượt sử dụng mã này.',
                'Mã không áp dụng được cho giá trị đơn hiện tại.',
                'Giao dịch không đủ điều kiện khuyến mãi.',
                'Đối tượng khuyến mãi chưa được hỗ trợ.',
            ];

            return response()->json([
                'message' => in_array($e->getMessage(), $allowed, true)
                    ? $e->getMessage()
                    : 'Không thể áp dụng mã cho dịch vụ hiện tại.',
            ], 422);
        }
    }

    public function store(
        Request $request,
        SocialOrderService $orderService
    ): JsonResponse {
        $data = $request->validate([
            'service_id' => [
                'required',
                'integer',
                'exists:social_services,id',
            ],
            'target' => [
                'required',
                'string',
                'max:2000',
            ],
            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:100000000',
            ],
            'reaction' => [
                'sometimes',
                'string',
                'in:LIKE,LOVE,CARE,HAHA,WOW,SAD,ANGRY',
            ],
            'comments' => [
                'sometimes',
                'string',
                'max:100000',
            ],
            'promotion_code' => [
                'sometimes',
                'nullable',
                'string',
                'max:64',
            ],
            'expected_sell_price_per_1000' => [
                'sometimes',
                'required',
                'numeric',
                'gt:0',
                'max:99999999999',
                'decimal:0,4',
            ],
            'expected_paid_amount' => [
                'required_with:promotion_code',
                'nullable',
                'numeric',
                'gt:0',
                'max:99999999999',
                'decimal:0,4',
            ],
            'idempotency_key' => [
                'required',
                'string',
                'min:16',
                'max:100',
            ],
        ]);

        $service =
            SocialService::findOrFail(
                $data['service_id']
            );

        // NOSCAM_SAFE_CREATE_ERROR_V1
        try {
            $order = $orderService->create(
                user: $request->user(),
                service: $service,
                target: $data['target'],
                quantity: (int) $data['quantity'],
                idempotencyKey:
                    $data['idempotency_key'],
                options: array_filter([
                    'reaction' => $data['reaction'] ?? null,
                    'comments' => $data['comments'] ?? null,
                ], fn ($value) => $value !== null),
                promotionCode: $data['promotion_code'] ?? null,
                expectedPaidAmount: isset($data['expected_paid_amount'])
                    ? (float) $data['expected_paid_amount']
                    : null,
                expectedSellPer1000: isset($data['expected_sell_price_per_1000'])
                    ? (float) $data['expected_sell_price_per_1000']
                    : null
            );
        } catch (\RuntimeException $e) {
            $message = $e->getMessage();

            $allowed = [
                'Dịch vụ hiện đang tạm ngưng.',
                'Số lượng không nằm trong giới hạn dịch vụ.',
                'Vui lòng nhập nội dung bình luận hợp lệ.',
                'Số dòng bình luận phải bằng số lượng đặt.',
                'Tùy chọn Reaction không hợp lệ.',
                'Cảm xúc Facebook không hợp lệ.',
                'Dịch vụ này không hỗ trợ Comment/Reaction.',
                'Khóa đặt đơn đã được sử dụng cho nội dung khác.',
                'Mã khuyến mãi không hợp lệ.',
                'Mã đang tạm ngưng.',
                'Mã chưa đến thời gian sử dụng.',
                'Mã đã hết hạn.',
                'Mã không áp dụng cho giao dịch này.',
                'Mã không áp dụng cho dịch vụ này.',
                'Giá trị giao dịch không đủ điều kiện.',
                'Mã đã hết lượt sử dụng.',
                'Bạn đã hết lượt sử dụng mã này.',
                'Mã không áp dụng được cho giá trị đơn hiện tại.',
                'Giao dịch không đủ điều kiện khuyến mãi.',
                'Đối tượng khuyến mãi chưa được hỗ trợ.',
                'Giao dịch đã sử dụng mã khuyến mãi khác.',
                'Giá thanh toán đã thay đổi. Vui lòng áp dụng lại mã khuyến mãi.',
                'Giá dịch vụ đã thay đổi. Vui lòng tải lại trang và xác nhận giá mới.',
                'Dịch vụ đang tạm ngưng do chưa có nguồn API an toàn.',
            ];

            if (in_array($message, $allowed, true)) {
                return response()->json([
                    'message' => $message,
                ], 422);
            }

            report($e);

            return response()->json([
                'message' => 'Chưa xác định được kết quả đặt đơn. Vui lòng kiểm tra lịch sử đơn hàng hoặc liên hệ hỗ trợ trước khi thử lại.',
            ], 503);
        }


        return response()->json([
            'message' =>
                'Đặt đơn thành công.',
            'data' =>
                (new CustomerSocialOrderResource($order))->resolve($request),
        ], 201);
    }
}
