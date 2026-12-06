<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialOrder;
use App\Models\SocialOrderAudit;
use App\Models\SocialOrderResolution;
use Illuminate\Http\JsonResponse;

class AdminSocialOrderReconciliationPreviewController extends Controller
{
    public function show(SocialOrder $order): JsonResponse
    {
        $order = $order->fresh();

        $audit = SocialOrderAudit::query()
            ->where('social_order_id', $order->id)
            ->latest('id')
            ->first();

        $resolved = SocialOrderResolution::query()
            ->where('social_order_id', $order->id)
            ->exists();

        $eligible =
            $order->status === 'pending' &&
            !$order->provider_order_id &&
            (int) $order->attempts >= 1 &&
            (float) $order->refunded_amount <= 0 &&
            !$order->admin_no_refund &&
            !str_starts_with(
                (string) $order->provider_error,
                '[confirmed_insufficient_balance]'
            ) &&
            !$resolved &&
            $audit !== null &&
            in_array($audit->result, [
                'provider_received',
                'provider_not_received',
            ], true);

        $action = match ($audit?->result) {
            'provider_received' => 'provider_order_recovered',
            'provider_not_received' => 'refund_after_reconciliation',
            default => null,
        };

        $estimatedRefund = $eligible &&
            $action === 'refund_after_reconciliation'
                ? max(
                    0,
                    (float) $order->sell_amount -
                    (float) $order->refunded_amount
                )
                : 0;

        return response()->json([
            'data' => [
                'order_id' => $order->id,
                'order_code' => $order->code,
                'eligible' => $eligible,
                'already_resolved' => $resolved,
                'status' => $order->status,
                'attempts' => (int) $order->attempts,
                'audit_id' => $audit?->id,
                'audit_result' => $audit?->result,
                'action' => $eligible ? $action : null,
                'provider_order_id' => $audit?->provider_order_id,
                'estimated_refund' => $estimatedRefund,
                'execution_enabled' => $eligible,
                'message' => $eligible
                    ? 'Đủ điều kiện dữ liệu. Hãy kiểm tra bằng chứng Provider trước khi xác nhận thực thi.'
                    : 'Đơn chưa đủ điều kiện xử lý đối soát.',
            ],
        ]);
    }
}
