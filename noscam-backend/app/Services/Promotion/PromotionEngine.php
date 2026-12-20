<?php

namespace App\Services\Promotion;

use App\Models\PromotionCode;
use App\Models\PromotionRedemption;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PromotionEngine
{
    public function quote(
        User $user,
        string $code,
        string $scope,
        float $amount,
        ?float $cost = null,
        ?int $serviceId = null
    ): array {
        $promotion = $this->findCode($code, false);

        return $this->calculate(
            $promotion,
            $user,
            $scope,
            $amount,
            $cost,
            $serviceId
        );
    }

    public function consume(
        User $user,
        string $code,
        string $scope,
        float $amount,
        ?float $cost,
        ?int $serviceId,
        string $referenceType,
        int $referenceId
    ): PromotionRedemption {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException(
                'Promotion requires an outer payment transaction.'
            );
        }

        $normalized = strtoupper(trim($code));

        $promotion = $this->findCode($normalized, true);

        $existing = PromotionRedemption::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if (
                (int) $existing->user_id !== (int) $user->id
                || $existing->code_snapshot !== $normalized
                || $existing->scope !== $scope
                || round((float) $existing->original_amount, 4)
                    !== round($amount, 4)
                || ($existing->rule_snapshot['service_id'] ?? null)
                    !== $serviceId
            ) {
                throw new RuntimeException(
                    'Giao dịch đã sử dụng mã khuyến mãi khác.'
                );
            }

            return $existing;
        }

        $quote = $this->calculate(
            $promotion,
            $user,
            $scope,
            $amount,
            $cost,
            $serviceId,
            true
        );

        return PromotionRedemption::create([
            'promotion_code_id' => $promotion->id,
            'user_id' => $user->id,
            'code_snapshot' => $promotion->code,
            'scope' => $scope,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'original_amount' => $quote['original_amount'],
            'discount_amount' => $quote['discount_amount'],
            'bonus_amount' => $quote['bonus_amount'],
            'paid_amount' => $quote['paid_amount'],
            'rule_snapshot' => [
                'name' => $promotion->name,
                'discount_type' => $promotion->discount_type,
                'discount_value' => $promotion->discount_value,
                'min_amount' => $promotion->min_amount,
                'max_discount' => $promotion->max_discount,
                'starts_at' => $promotion->starts_at->toIso8601String(),
                'ends_at' => $promotion->ends_at->toIso8601String(),
                'service_id' => $serviceId,
                'cost_at_purchase' => $cost,
            ],
        ]);
    }

    private function findCode(
        string $code,
        bool $lock
    ): PromotionCode {
        $code = strtoupper(trim($code));

        if (!preg_match('/^[A-Z0-9_-]{3,64}$/D', $code)) {
            throw new RuntimeException(
                'Mã khuyến mãi không hợp lệ.'
            );
        }

        $query = PromotionCode::query()->where('code', $code);

        if ($lock) {
            $query->lockForUpdate();
        }

        $promotion = $query->first();

        if (!$promotion) {
            throw new RuntimeException(
                'Mã khuyến mãi không hợp lệ.'
            );
        }

        return $promotion;
    }

    private function calculate(
        PromotionCode $promotion,
        User $user,
        string $scope,
        float $amount,
        ?float $cost,
        ?int $serviceId,
        bool $lockedUsage = false
    ): array {
        $now = now();

        if (!$promotion->is_enabled
            || ($promotion->duration_seconds !== null
                && $promotion->activated_at === null)) {
            throw new RuntimeException('Mã đang tạm ngưng.');
        }

        if ($now->lt($promotion->starts_at)) {
            throw new RuntimeException('Mã chưa đến thời gian sử dụng.');
        }

        if ($now->gte($promotion->ends_at)) {
            throw new RuntimeException('Mã đã hết hạn.');
        }

        if (
            !in_array($scope, ['social', 'digital', 'custom', 'topup'], true)
            || !in_array($promotion->scope, [$scope, 'order'], true)
            || ($scope === 'topup' && $promotion->scope !== 'topup')
        ) {
            throw new RuntimeException(
                'Mã không áp dụng cho giao dịch này.'
            );
        }

        // Audience integration must be implemented before
        // restricted promotions can be enabled.
        if ($promotion->audience !== 'all') {
            throw new RuntimeException(
                'Đối tượng khuyến mãi chưa được hỗ trợ.'
            );
        }

        if ($promotion->service_ids !== null) {
            if (
                $promotion->scope === 'order'
                || $scope === 'topup'
                || !$serviceId
                || !in_array(
                    $serviceId,
                    array_map('intval', $promotion->service_ids),
                    true
                )
            ) {
                throw new RuntimeException(
                    'Mã không áp dụng cho dịch vụ này.'
                );
            }
        }

        $amount = round($amount, 4);

        if (
            !is_finite($amount)
            || $amount <= 0
            || $amount > 99999999999
            || $amount < (float) $promotion->min_amount
        ) {
            throw new RuntimeException(
                'Giá trị giao dịch không đủ điều kiện.'
            );
        }

        $totalQuery = $promotion->redemptions();

        // Locking reads avoid stale transaction snapshots on MariaDB.
        $totalUses = $lockedUsage
            ? $totalQuery->lockForUpdate()->get(['id'])->count()
            : $totalQuery->count();

        if (
            $promotion->max_total_uses !== null
            && $totalUses >= $promotion->max_total_uses
        ) {
            throw new RuntimeException(
                'Mã đã hết lượt sử dụng.'
            );
        }

        $userQuery = $promotion->redemptions()
            ->where('user_id', $user->id);

        $userUses = $lockedUsage
            ? $userQuery->lockForUpdate()->get(['id'])->count()
            : $userQuery->count();

        if ($userUses >= $promotion->max_uses_per_user) {
            throw new RuntimeException(
                'Bạn đã hết lượt sử dụng mã này.'
            );
        }

        $value = (float) $promotion->discount_value;

        if (!is_finite($value) || $value <= 0) {
            throw new RuntimeException(
                'Cấu hình khuyến mãi không hợp lệ.'
            );
        }

        if ($promotion->discount_type === 'percent') {
            if ($value >= 100) {
                throw new RuntimeException(
                    'Phần trăm khuyến mãi không hợp lệ.'
                );
            }

            $benefit = $amount * $value / 100;
        } elseif ($promotion->discount_type === 'fixed') {
            $benefit = $value;
        } else {
            throw new RuntimeException(
                'Loại khuyến mãi không hợp lệ.'
            );
        }

        if ($promotion->max_discount !== null) {
            $benefit = min(
                $benefit,
                (float) $promotion->max_discount
            );
        }

        $benefit = round($benefit, 4);

        if ($benefit <= 0) {
            throw new RuntimeException(
                'Giao dịch không đủ điều kiện khuyến mãi.'
            );
        }

        $discount = $scope === 'topup' ? 0 : $benefit;
        $bonus = $scope === 'topup' ? $benefit : 0;
        $paid = round($amount - $discount, 4);

        if ($scope !== 'topup') {
            if (
                $cost === null
                || !is_finite($cost)
                || $cost <= 0
                || $paid <= 0
                || $paid < round($cost, 4)
            ) {
                throw new RuntimeException(
                    'Mã không áp dụng được cho giá trị đơn hiện tại.'
                );
            }
        }

        return [
            'code' => $promotion->code,
            'scope' => $scope,
            'original_amount' => $amount,
            'discount_amount' => $discount,
            'bonus_amount' => $bonus,
            'paid_amount' => $paid,
            'ends_at' => $promotion->ends_at->toIso8601String(),
        ];
    }
}
