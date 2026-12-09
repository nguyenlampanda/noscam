<?php

namespace App\Services\CustomerAnalytics;

use App\Models\SocialOrder;
use App\Models\DigitalOrder;
use App\Models\CustomServiceOrder;
use App\Models\WalletTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SpendingAnalyticsService
{
    public function summary(
        int $userId,
        ?CarbonImmutable $from,
        CarbonImmutable $until
    ): array {
        $periodFrom = $from?->toDateString();
        $periodTo = $until->subDay()->toDateString();

        $from = $from?->utc();
        $until = $until->utc();

        $dateExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "DATE(created_at, '+7 hours')"
            : "DATE(DATE_ADD(created_at, INTERVAL 7 HOUR))";

        $wallet = WalletTransaction::query()
            ->where('wallet_transactions.user_id', $userId)
            ->where('wallet_transactions.created_at', '<', $until);

        if ($from !== null) {
            $wallet->where('wallet_transactions.created_at', '>=', $from);
        }

        $totals = (clone $wallet)
            ->selectRaw("
                COALESCE(SUM(CASE
                    WHEN type = 'deposit'
                    AND direction = 'credit'
                    THEN amount ELSE 0 END), 0) AS deposits,

                COALESCE(SUM(CASE
                    WHEN type = 'order'
                    AND direction = 'debit'
                    THEN amount ELSE 0 END), 0) AS spending,

                COALESCE(SUM(CASE
                    WHEN type = 'refund'
                    AND direction = 'credit'
                    THEN amount ELSE 0 END), 0) AS refunds,

                COALESCE(SUM(CASE
                    WHEN type = 'adjustment'
                    AND direction = 'credit'
                    THEN amount ELSE 0 END), 0) AS adjustments_credit,

                COALESCE(SUM(CASE
                    WHEN type = 'adjustment'
                    AND direction = 'debit'
                    THEN amount ELSE 0 END), 0) AS adjustments_debit
            ")
            ->first();

        $daily = (clone $wallet)
            ->whereIn('type', ['deposit', 'order', 'refund'])
            ->selectRaw("
                {$dateExpression} AS date,

                SUM(CASE WHEN type = 'deposit'
                    AND direction = 'credit'
                    THEN amount ELSE 0 END) AS deposits,

                SUM(CASE WHEN type = 'order'
                    AND direction = 'debit'
                    THEN amount ELSE 0 END) AS spending,

                SUM(CASE WHEN type = 'refund'
                    AND direction = 'credit'
                    THEN amount ELSE 0 END) AS refunds
            ")
            ->groupByRaw($dateExpression)
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date' => $row->date,
                'deposits' => (float) $row->deposits,
                'spending' => (float) $row->spending,
                'refunds' => (float) $row->refunds,
            ])
            ->values();


        // Only confirmed direct bank payments.
        // Wallet payments are already present in wallet_transactions.
        $bank = DB::table('digital_order_payments as p')
            ->join('digital_orders as o', 'o.id', '=', 'p.digital_order_id')
            ->where('o.user_id', $userId)
            ->where('p.method', 'bank_transfer')
            ->where('p.status', 'confirmed')
            ->whereNull('p.wallet_transaction_id')
            ->whereNotNull('p.confirmed_at')
            ->where('p.confirmed_at', '<', $until);

        if ($from !== null) {
            $bank->where('p.confirmed_at', '>=', $from);
        }

        $bankSpending = (float) (clone $bank)->sum('p.amount_vnd');

        $bankDate = DB::connection()->getDriverName() === 'sqlite'
            ? "DATE(p.confirmed_at, '+7 hours')"
            : "DATE(DATE_ADD(p.confirmed_at, INTERVAL 7 HOUR))";

        $bankDaily = (clone $bank)
            ->selectRaw(
                "{$bankDate} AS date, SUM(p.amount_vnd) AS spending"
            )
            ->groupByRaw($bankDate)
            ->get();

        $daily = $daily->keyBy('date')->map(function ($row) {
            $row['bank_spending'] = 0;
            return $row;
        });

        foreach ($bankDaily as $row) {
            $day = $daily->get($row->date, [
                'date' => $row->date,
                'deposits' => 0,
                'spending' => 0,
                'refunds' => 0,
                'bank_spending' => 0,
            ]);

            $day['bank_spending'] = (float) $row->spending;

            $daily->put($row->date, $day);
        }

        $daily = $daily->sortKeys()->values()->map(function ($row) {
            $row['total_spending'] = round(
                $row['spending'] + $row['bank_spending'],
                4
            );

            return $row;
        });

        // Spending by actual wallet debit, not advertised order price.
        $platformTotals = [];

        $sources = [
            [
                'reference' => SocialOrder::class,
                'table' => 'social_orders',
                'catalog' => 'social_services',
                'foreign' => 'social_service_id',
            ],
            [
                'reference' => DigitalOrder::class,
                'table' => 'digital_orders',
                'catalog' => 'digital_services',
                'foreign' => 'digital_service_id',
            ],
            [
                'reference' => 'custom_service_order',
                'table' => 'custom_service_orders',
                'catalog' => 'custom_services',
                'foreign' => 'custom_service_id',
            ],
        ];

        foreach ($sources as $source) {
            $query = (clone $wallet)
                ->where('wallet_transactions.type', 'order')
                ->where('wallet_transactions.direction', 'debit')
                ->where(
                    'wallet_transactions.reference_type',
                    $source['reference']
                )
                ->join(
                    $source['table'].' as linked_order',
                    function ($join) {
                        $join->on(
                            'linked_order.id',
                            '=',
                            'wallet_transactions.reference_id'
                        )->on(
                            'linked_order.user_id',
                            '=',
                            'wallet_transactions.user_id'
                        );
                    }
                )
                ->leftJoin(
                    $source['catalog'].' as catalog',
                    'catalog.id',
                    '=',
                    'linked_order.'.$source['foreign']
                );

            $rows = $query
                ->selectRaw(
                    "COALESCE(catalog.platform, 'other') AS platform,
                     SUM(wallet_transactions.amount) AS total"
                )
                ->groupByRaw("COALESCE(catalog.platform, 'other')")
                ->get();

            foreach ($rows as $row) {
                $key = $row->platform ?: 'other';

                $platformTotals[$key] =
                    ($platformTotals[$key] ?? 0)
                    + (float) $row->total;
            }
        }

        $bankPlatforms = (clone $bank)
            ->leftJoin(
                'digital_services as catalog',
                'catalog.id',
                '=',
                'o.digital_service_id'
            )
            ->selectRaw(
                "COALESCE(catalog.platform, 'other') AS platform,
                 SUM(p.amount_vnd) AS total"
            )
            ->groupByRaw("COALESCE(catalog.platform, 'other')")
            ->get();

        foreach ($bankPlatforms as $row) {
            $key = $row->platform ?: 'other';

            $platformTotals[$key] =
                ($platformTotals[$key] ?? 0)
                + (float) $row->total;
        }

        $unclassified = round(
            (float) $totals->spending
            + $bankSpending
            - array_sum($platformTotals),
            4
        );

        if ($unclassified > 0) {
            $platformTotals['other'] =
                ($platformTotals['other'] ?? 0)
                + $unclassified;
        }

        arsort($platformTotals);

        // Frequently ordered services: order count, not payment count.
        $frequent = DB::table('social_orders as o')
            ->join('social_services as s', 's.id', '=', 'o.social_service_id')
            ->where('o.user_id', $userId)
            ->where('o.created_at', '<', $until);

        if ($from !== null) {
            $frequent->where('o.created_at', '>=', $from);
        }

        $frequentServices = $frequent
            ->selectRaw(
                's.id, s.name, s.platform, s.is_active,
                 COUNT(*) AS total,
                 MAX(o.id) AS latest_order_id'
            )
            ->groupBy('s.id', 's.name', 's.platform', 's.is_active')
            ->orderByDesc('total')
            ->orderBy('s.id')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'platform' => $row->platform,
                'is_active' => (bool) $row->is_active,
                'latest_order_id' => (int) $row->latest_order_id,
                'total' => (int) $row->total,
            ]);


        // Limit long-period chart payloads without dropping amounts.
        $chartGranularity = 'day';

        if ($daily->count() > 31) {
            $chartGranularity = 'month';

            $daily = $daily
                ->groupBy(fn ($row) => substr($row['date'], 0, 7))
                ->map(function ($rows, $month) {
                    return [
                        'date' => $month,
                        'deposits' => round($rows->sum('deposits'), 4),
                        'spending' => round($rows->sum('spending'), 4),
                        'refunds' => round($rows->sum('refunds'), 4),
                        'bank_spending' => round(
                            $rows->sum('bank_spending'), 4
                        ),
                        'total_spending' => round(
                            $rows->sum('total_spending'), 4
                        ),
                    ];
                })
                ->values();
        }

        if ($daily->count() > 60) {
            $chartGranularity = 'year';

            $daily = $daily
                ->groupBy(fn ($row) => substr($row['date'], 0, 4))
                ->map(function ($rows, $year) {
                    return [
                        'date' => (string) $year,
                        'deposits' => round($rows->sum('deposits'), 4),
                        'spending' => round($rows->sum('spending'), 4),
                        'refunds' => round($rows->sum('refunds'), 4),
                        'bank_spending' => round(
                            $rows->sum('bank_spending'), 4
                        ),
                        'total_spending' => round(
                            $rows->sum('total_spending'), 4
                        ),
                    ];
                })
                ->values();
        }

        $orderTypes = [
            'social' => SocialOrder::class,
            'digital' => DigitalOrder::class,
            'custom' => CustomServiceOrder::class,
        ];

        $orderCounts = [];
        $statusCounts = [];

        foreach ($orderTypes as $type => $model) {
            $query = $model::query()
                ->where('user_id', $userId)
                ->where('created_at', '<', $until);

            if ($from !== null) {
                $query->where('created_at', '>=', $from);
            }

            $rows = $query
                ->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')
                ->get();

            $orderCounts[$type] = (int) $rows->sum('total');

            foreach ($rows as $row) {
                $status = $row->status === 'canceled'
                    ? 'cancelled'
                    : $row->status;

                $statusCounts[$status] =
                    ($statusCounts[$status] ?? 0)
                    + (int) $row->total;
            }
        }

        $spending = (float) $totals->spending;
        $refunds = (float) $totals->refunds;

        return [
            'currency' => 'VND',

            'summary' => [
                'deposits' => (float) $totals->deposits,
                'wallet_spending' => $spending,
                'bank_spending' => $bankSpending,
                'total_spending' => round(
                    $spending + $bankSpending,
                    4
                ),
                'net_spending' => round(
                    $spending + $bankSpending - $refunds,
                    4
                ),
                'wallet_refunds' => $refunds,
                'net_wallet_spending' => round(
                    $spending - $refunds,
                    4
                ),
                'adjustments_credit' =>
                    (float) $totals->adjustments_credit,
                'adjustments_debit' =>
                    (float) $totals->adjustments_debit,
                'total_orders' => array_sum($orderCounts),
            ],

            'daily' => $daily,
            'chart_granularity' => $chartGranularity,
            'spending_by_platform' => (object) $platformTotals,
            'frequent_services' => $frequentServices,

            'orders_by_type' => $orderCounts,

            'orders_by_status' => $statusCounts,

            'period' => [
                'from' => $periodFrom,
                'to' => $periodTo,
                'timezone' => 'Asia/Ho_Chi_Minh',
            ],
        ];
    }
}
