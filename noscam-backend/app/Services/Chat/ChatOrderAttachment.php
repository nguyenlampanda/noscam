<?php

namespace App\Services\Chat;

use App\Models\SocialOrder;
use Illuminate\Validation\ValidationException;

final class ChatOrderAttachment
{
    public static function ownedOrder(
        int $orderId,
        int $customerId,
        bool $lock = false
    ): SocialOrder {
        $query = SocialOrder::query()
            ->whereKey($orderId)
            ->where('user_id', $customerId)
            ->with('service:id,name,platform,category');

        if ($lock) {
            $query->lockForUpdate();
        }

        $order = $query->first();

        if (!$order) {
            throw ValidationException::withMessages([
                'social_order_id' => [
                    'Không tìm thấy đơn hàng hợp lệ.',
                ],
            ]);
        }

        return $order;
    }

    public static function snapshot(SocialOrder $order): array
    {
        return [
            'id' => (int) $order->id,
            'code' => (string) $order->code,
            'service_name' => (string) (
                $order->service?->name ?? 'Dịch vụ mạng xã hội'
            ),
            'platform' => (string) (
                $order->service?->platform ?? ''
            ),
            'quantity' => (int) $order->quantity,
            'sell_amount' => (float) $order->sell_amount,
            'status' => (string) $order->status,
            'captured_at' => now()->toISOString(),
        ];
    }
}
