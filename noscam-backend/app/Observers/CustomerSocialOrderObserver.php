<?php

namespace App\Observers;

use App\Models\SocialOrder;
use App\Services\CustomerCare\CustomerCareEventService;
use Illuminate\Support\Facades\DB;

class CustomerSocialOrderObserver
{
    public function __construct(
        private CustomerCareEventService $events
    ) {}

    public function created(SocialOrder $order): void
    {
        if (DB::transactionLevel() < 1) {
            return;
        }

        $this->record(
            $order,
            'created',
            'social_order_created',
            'Đã tiếp nhận đơn hàng',
            'Đơn hàng của bạn đã được tiếp nhận.',
            true
        );
    }

    public function updated(SocialOrder $order): void
    {
        if (DB::transactionLevel() < 1) {
            return;
        }

        if (
            $order->wasChanged('submitted_at') &&
            $order->submitted_at !== null
        ) {
            $this->record(
                $order,
                'submitted',
                'social_order_submitted',
                'Đơn hàng đang được xử lý',
                'Đơn hàng đã chuyển sang giai đoạn xử lý.',
                false
            );
        }

        if (!$order->wasChanged('status')) {
            return;
        }

        $status = (string) $order->status;

        $event = match ($status) {
            'processing' => [
                'social_order_processing',
                'Đang xử lý',
                'Đơn hàng đang được xử lý.',
                false,
            ],
            'in_progress' => [
                'social_order_processing',
                'Đang thực hiện',
                'Đơn hàng đang được thực hiện.',
                false,
            ],
            'completed' => [
                'social_order_completed',
                'Đơn hàng hoàn thành',
                'Đơn hàng của bạn đã hoàn thành.',
                true,
            ],
            'partial' => [
                'social_order_partial',
                'Đơn hàng hoàn thành một phần',
                'Vui lòng kiểm tra kết quả và thông tin hoàn tiền trong lịch sử đơn hàng.',
                true,
            ],
            'cancelled', 'canceled' => [
                'social_order_cancelled',
                'Đơn hàng đã hủy',
                'Vui lòng kiểm tra chi tiết đơn hàng để biết thông tin hoàn tiền.',
                true,
            ],
            'failed' => [
                'social_order_failed',
                'Đơn hàng không thành công',
                'Vui lòng kiểm tra chi tiết đơn hàng hoặc liên hệ hỗ trợ.',
                true,
            ],
            default => null,
        };

        if ($event === null) {
            return;
        }

        $key = $status === 'canceled'
            ? 'cancelled'
            : $status;

        $this->record(
            $order,
            $key,
            $event[0],
            $event[1],
            $event[2],
            $event[3]
        );
    }

    private function record(
        SocialOrder $order,
        string $key,
        string $type,
        string $title,
        string $message,
        bool $notification
    ): void {
        // NOSCAM_CARE_FAILURE_ISOLATION
        try {
            DB::transaction(fn () =>
                $this->events->record(
                    (int) $order->user_id,
                    'social-order:'.$order->id.':'.$key,
                    $type,
                    $title,
                    'Đơn '.$order->code.': '.$message,
                    'social_order',
                    (int) $order->id,
                    $notification
                )
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
