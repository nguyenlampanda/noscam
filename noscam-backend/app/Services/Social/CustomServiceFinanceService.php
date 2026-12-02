<?php

namespace App\Services\Social;

use Illuminate\Support\Facades\DB;

class CustomServiceFinanceService
{
    public function summary(
        ?string $from = null,
        ?string $to = null
    ): array {
        $query = DB::table('custom_service_orders');

        if ($from !== null) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to !== null) {
            $query->whereDate('created_at', '<=', $to);
        }

        // Paid/charged condition: news orders are debited on creation;
        // SMS orders are debited when activated into `in_progress` (or refunded after debit).
        $chargedExpr = "(
            platform = 'news'
            OR status IN ('in_progress', 'completed')
            OR (status = 'cancelled' AND refunded_amount > 0)
        )";

        $rows = $query
            ->selectRaw("
                platform,
                COUNT(*) AS total_orders,

                SUM(CASE WHEN status = 'pending'
                    THEN 1 ELSE 0 END) AS pending_orders,

                SUM(CASE WHEN status = 'in_progress'
                    THEN 1 ELSE 0 END) AS processing_orders,

                SUM(CASE WHEN status = 'completed'
                    THEN 1 ELSE 0 END) AS completed_orders,

                SUM(CASE WHEN status = 'cancelled'
                    THEN 1 ELSE 0 END) AS cancelled_orders,

                COALESCE(SUM(CASE WHEN {$chargedExpr}
                    THEN sell_amount ELSE 0 END), 0)
                    AS gross_payments,

                COALESCE(SUM(refunded_amount), 0)
                    AS refunded_amount,

                COALESCE(SUM(CASE WHEN {$chargedExpr}
                    THEN GREATEST(0, sell_amount - refunded_amount)
                    ELSE 0 END), 0)
                    AS net_payments,

                COALESCE(SUM(CASE
                    WHEN status = 'completed'
                    THEN GREATEST(0, sell_amount - refunded_amount)
                    ELSE 0 END), 0)
                    AS completed_revenue,

                COALESCE(SUM(CASE
                    WHEN status = 'completed'
                    THEN cost_amount
                    ELSE 0 END), 0)
                    AS completed_recorded_cost,

                COALESCE(SUM(CASE
                    WHEN status = 'completed'
                    THEN GREATEST(0, sell_amount - refunded_amount) - cost_amount
                    ELSE 0 END), 0)
                    AS completed_estimated_profit,

                COALESCE(SUM(CASE
                    WHEN status IN ('pending', 'in_progress') AND {$chargedExpr}
                    THEN GREATEST(0, sell_amount - refunded_amount)
                    ELSE 0 END), 0)
                    AS outstanding_payments,

                COALESCE(SUM(CASE
                    WHEN status IN ('pending', 'in_progress')
                    THEN cost_amount
                    ELSE 0 END), 0)
                    AS outstanding_estimated_cost,

                COALESCE(SUM(CASE
                    WHEN status IN ('pending', 'in_progress')
                    THEN (CASE WHEN {$chargedExpr} THEN GREATEST(0, sell_amount - refunded_amount) ELSE 0 END) - cost_amount
                    ELSE 0 END), 0)
                    AS outstanding_estimated_profit
            ")
            ->groupBy('platform')
            ->get()
            ->keyBy('platform');

        $empty = [
            'total_orders' => 0,
            'pending_orders' => 0,
            'processing_orders' => 0,
            'completed_orders' => 0,
            'cancelled_orders' => 0,
            'gross_payments' => 0,
            'refunded_amount' => 0,
            'net_payments' => 0,
            'completed_revenue' => 0,
            'completed_recorded_cost' => 0,
            'completed_estimated_profit' => 0,
            'outstanding_payments' => 0,
            'outstanding_estimated_cost' => 0,
            'outstanding_estimated_profit' => 0,
        ];

        $total = $empty;
        $platforms = [];

        foreach (['sms', 'news'] as $platform) {
            $row = $rows->get($platform);
            $values = $empty;

            foreach ($empty as $key => $default) {
                $value = $row?->{$key} ?? 0;

                $values[$key] = str_ends_with($key, '_orders')
                    ? (int) $value
                    : round((float) $value, 4);

                $total[$key] += $values[$key];
            }

            $platforms[$platform] = $values;
        }

        foreach ($total as $key => $value) {
            if (!str_ends_with($key, '_orders')) {
                $total[$key] = round($value, 4);
            }
        }

        return [
            'period' => [
                'from' => $from,
                'to' => $to,
                'basis' => 'created_at',
            ],
            'total' => $total,
            'platforms' => $platforms,
            'cost_basis' => 'configured_order_snapshot',
        ];
    }
}
