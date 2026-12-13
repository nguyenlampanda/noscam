<?php

namespace App\Services\Monitoring;

use App\Models\DigitalOrder;
use App\Models\SocialOrder;
use App\Models\WalletTopup;
use Illuminate\Support\Facades\DB;

class SeoRevenueAnalytics
{
    public function summarize(int $days): array
    {
        if (!in_array($days, [7, 28, 90], true)) {
            throw new \InvalidArgumentException('Invalid period');
        }

        $end = now();
        $start = $end->copy()->subDays($days);

        $cohort = DB::table('customer_attributions as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('u.role', 'user')
            ->where('a.source', 'google_organic')
            ->whereBetween('a.registered_at', [$start, $end]);

        $customers = (clone $cohort)->count();

        $transactions = DB::table('wallet_transactions as t')
            ->joinSub(
                (clone $cohort)->select(
                    'a.user_id',
                    'a.registered_at'
                ),
                'attribution',
                'attribution.user_id',
                '=',
                't.user_id'
            )
            ->whereColumn(
                't.created_at',
                '>=',
                'attribution.registered_at'
            )
            ->where('t.created_at', '<=', $end);

        $deposits = (clone $transactions)
            ->where('t.type', 'deposit')
            ->where('t.direction', 'credit')
            ->where('t.reference_type', WalletTopup::class);

        $depositedCustomers = (clone $deposits)
            ->distinct()
            ->count('t.user_id');

        $depositAmount = (clone $deposits)->sum('t.amount');

        $categories = [
            'social' => SocialOrder::class,
            'digital' => DigitalOrder::class,
            'custom' => 'custom_service_order',
        ];

        $breakdown = [];
        $gross = 0;
        $refunds = 0;

        foreach ($categories as $category => $reference) {
            $base = (clone $transactions)
                ->where('t.reference_type', $reference);

            $sales = (clone $base)
                ->where('t.type', 'order')
                ->where('t.direction', 'debit')
                ->sum('t.amount');

            $returned = (clone $base)
                ->where('t.type', 'refund')
                ->where('t.direction', 'credit')
                ->sum('t.amount');

            $breakdown[$category] = [
                'gross_vnd' => round((float) $sales, 4),
                'refund_vnd' => round((float) $returned, 4),
                'net_vnd' => round(
                    (float) $sales - (float) $returned,
                    4
                ),
            ];

            $gross += (float) $sales;
            $refunds += (float) $returned;
        }

        $bank = DB::table('digital_order_payments as p')
            ->join(
                'digital_orders as o',
                'o.id',
                '=',
                'p.digital_order_id'
            )
            ->joinSub(
                (clone $cohort)->select(
                    'a.user_id',
                    'a.registered_at'
                ),
                'attribution',
                'attribution.user_id',
                '=',
                'o.user_id'
            )
            ->where('p.method', 'bank_transfer')
            ->where('p.status', 'confirmed')
            ->whereNull('p.wallet_transaction_id')
            ->where('o.payment_status', 'paid')
            ->whereColumn(
                'p.confirmed_at',
                '>=',
                'attribution.registered_at'
            )
            ->where('p.confirmed_at', '<=', $end)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('wallet_transactions as w')
                    ->whereColumn('w.reference_id', 'o.id')
                    ->whereColumn('w.user_id', 'o.user_id')
                    ->where(
                        'w.reference_type',
                        DigitalOrder::class
                    )
                    ->where('w.type', 'order')
                    ->where('w.direction', 'debit');
            });

        $bankAmount = (float) (clone $bank)->sum('p.amount_vnd');

        $breakdown['digital']['gross_vnd'] = round(
            $breakdown['digital']['gross_vnd'] + $bankAmount,
            4
        );

        $breakdown['digital']['net_vnd'] = round(
            $breakdown['digital']['gross_vnd']
                - $breakdown['digital']['refund_vnd'],
            4
        );

        $gross += $bankAmount;

        $walletBuyers = (clone $transactions)
            ->where('t.type', 'order')
            ->where('t.direction', 'debit')
            ->whereIn(
                't.reference_type',
                array_values($categories)
            )
            ->select('t.user_id as user_id');

        $bankBuyers = (clone $bank)
            ->select('o.user_id as user_id');

        $buyers = DB::query()
            ->fromSub(
                $walletBuyers->union($bankBuyers),
                'buyers'
            )
            ->count();

        $sessions = DB::table('website_page_visits')
            ->where('source', 'google_organic')
            ->where('views', '>', 0)
            ->whereBetween('first_seen_at', [$start, $end])
            ->distinct()
            ->count('session_hash');

        $landingPages = (clone $cohort)
            ->select('a.landing_page')
            ->selectRaw('COUNT(*) as registrations')
            ->groupBy('a.landing_page')
            ->orderByDesc('registrations')
            ->limit(20)
            ->get();

        try {
            $cta = app(SeoCtaAnalytics::class)->summarize($days);
        } catch (\Throwable $e) {
            report($e);

            $cta = ['available' => false];
        }

        // NOSCAM_SEO_JOURNEY_V6
        try {
            $journey = app(
                SeoJourneyAnalytics::class
            )->summarize($start, $end);
        } catch (\Throwable $e) {
            report($e);

            $journey = [
                'available' => false,
                'status' => 'unavailable',
            ];
        }

        return [
            'journey' => $journey,
            'cta' => $cta,
            'days' => $days,
            'start_at' => $start->toIso8601String(),
            'end_at' => $end->toIso8601String(),
            'source' => 'google_organic',
            'model' => 'registration_session_cohort',
            'observed_google_sessions' => $sessions,
            'registered_customers' => $customers,
            'deposited_customers' => $depositedCustomers,
            'paying_customers' => $buyers,
            'deposit_vnd' => round((float) $depositAmount, 4),
            'gross_vnd' => round($gross, 4),
            'refund_vnd' => round($refunds, 4),
            'net_vnd' => round($gross - $refunds, 4),
            'digital_bank_vnd' => round($bankAmount, 4),
            'buyer_conversion_pct' => $customers > 0
                ? round($buyers * 100 / $customers, 2)
                : null,
            'deposit_conversion_pct' => $customers > 0
                ? round($depositedCustomers * 100 / $customers, 2)
                : null,
            'breakdown' => $breakdown,
            'landing_pages' => $landingPages,
        ];
    }
}
