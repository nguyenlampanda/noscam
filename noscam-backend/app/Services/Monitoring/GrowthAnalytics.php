<?php

namespace App\Services\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GrowthAnalytics
{
    private function rate(int $numerator, int $denominator): ?float
    {
        return $denominator > 0
            ? round($numerator * 100 / $denominator, 2)
            : null;
    }

    public function summarize(string $period = '7'): array
    {
        $timezone = 'Asia/Ho_Chi_Minh';

        $now = CarbonImmutable::now($timezone);

        if (!in_array(
            $period,
            ['today', 'yesterday', '7', '30', '90'],
            true
        )) {
            throw new InvalidArgumentException('Invalid period');
        }

        $start = match ($period) {
            'today' => $now->startOfDay(),
            'yesterday' => $now->subDay()->startOfDay(),
            default => $now->startOfDay()
                ->subDays((int) $period - 1),
        };

        $end = $period === 'yesterday'
            ? $now->startOfDay()
            : $now;

        $from = $start->utc();
        $until = $end->utc();

        $visits = DB::table('website_page_visits')
            ->where('views', '>', 0);

        // Use the first retained page of each session.
        // Never count one session once for every page.

        $firstVisits = DB::table('website_page_visits as candidate')
            ->where('candidate.views', '>', 0)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('website_page_visits as earlier')
                    ->whereColumn(
                        'earlier.session_hash',
                        'candidate.session_hash'
                    )
                    ->where('earlier.views', '>', 0)
                    ->where(function ($order) {
                        $order->whereColumn(
                            'earlier.first_seen_at',
                            '<',
                            'candidate.first_seen_at'
                        )->orWhere(function ($tie) {
                            $tie->whereColumn(
                                'earlier.first_seen_at',
                                'candidate.first_seen_at'
                            )->whereColumn(
                                'earlier.id',
                                '<',
                                'candidate.id'
                            );
                        });
                    });
            })
            ->selectRaw('candidate.id AS first_id');

        $sessions = DB::table('website_page_visits as v')
            ->joinSub($firstVisits, 'f', function ($join) {
                $join->on('v.id', '=', 'f.first_id');
            })
            ->where('v.first_seen_at', '>=', $from)
            ->where('v.first_seen_at', '<', $until);

        $sessionCount = (clone $sessions)->count();

        // Observed registrations linked to a tracked session.
        // Do not divide all registrations by tracked sessions.

        $converted = (clone $sessions)
            ->join(
                'customer_attributions as conversion',
                'conversion.session_hash',
                '=',
                'v.session_hash'
            )
            ->join(
                'users as converted_user',
                'converted_user.id',
                '=',
                'conversion.user_id'
            )
            ->where('converted_user.role', 'user')
            ->whereColumn(
                'conversion.source',
                'v.source'
            )
            ->whereColumn(
                'conversion.registered_at',
                '>=',
                'v.first_seen_at'
            )
            ->where('conversion.registered_at', '>=', $from)
            ->where('conversion.registered_at', '<', $until)
            ->where('converted_user.created_at', '>=', $from)
            ->where('converted_user.created_at', '<', $until);

        $convertedSessions = (clone $converted)
            ->distinct()
            ->count('v.session_hash');

        $convertedBySource = (clone $converted)
            ->select('v.source')
            ->selectRaw(
                'COUNT(DISTINCT v.session_hash) AS converted_sessions'
            )
            ->groupBy('v.source')
            ->get();

        $sourceSessions = (clone $sessions)
            ->select('v.source')
            ->selectRaw('COUNT(*) AS sessions')
            ->groupBy('v.source')
            ->orderByDesc('sessions')
            ->get();

        $landingPages = (clone $sessions)
            ->select('v.page')
            ->selectRaw('COUNT(*) AS sessions')
            ->groupBy('v.page')
            ->orderByDesc('sessions')
            ->limit(30)
            ->get();

        $customers = DB::table('users')
            ->where('users.role', 'user')
            ->where('users.created_at', '>=', $from)
            ->where('users.created_at', '<', $until);

        $registered = (clone $customers)->count();

        $attributed = (clone $customers)
            ->join(
                'customer_attributions as a',
                'a.user_id',
                '=',
                'users.id'
            )
            ->count();

        $cohort = DB::table('wallet_transactions as t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->where('u.role', 'user')
            ->where('u.created_at', '>=', $from)
            ->where('u.created_at', '<', $until)
            ->whereColumn('t.created_at', '>=', 'u.created_at')
            ->where('t.created_at', '<', $until);

        $deposited = (clone $cohort)
            ->where('t.type', 'deposit')
            ->where('t.direction', 'credit')
            ->distinct()
            ->count('t.user_id');

        $buyers = (clone $cohort)
            ->where('t.type', 'order')
            ->where('t.direction', 'debit')
            ->distinct()
            ->count('t.user_id');

        $registrationsBySource = (clone $customers)
            ->leftJoin(
                'customer_attributions as a',
                'a.user_id',
                '=',
                'users.id'
            )
            ->selectRaw(
                "COALESCE(a.source, 'unattributed') AS source"
            )
            ->selectRaw('COUNT(*) AS registrations')
            ->groupByRaw(
                "COALESCE(a.source, 'unattributed')"
            )
            ->get();

        $transactions = DB::table('wallet_transactions as t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->where('u.role', 'user')
            ->where('t.created_at', '>=', $from)
            ->where('t.created_at', '<', $until);

        $financial = [
            'deposit_vnd' => (float) (clone $transactions)
                ->where('t.type', 'deposit')
                ->where('t.direction', 'credit')
                ->sum('t.amount'),

            'gross_vnd' => (float) (clone $transactions)
                ->where('t.type', 'order')
                ->where('t.direction', 'debit')
                ->sum('t.amount'),

            'refund_vnd' => (float) (clone $transactions)
                ->where('t.type', 'refund')
                ->where('t.direction', 'credit')
                ->sum('t.amount'),
        ];

        $financial['net_vnd'] =
            $financial['gross_vnd']
            - $financial['refund_vnd'];

        $sources = [];

        foreach ($sourceSessions as $row) {
            $sources[$row->source] = true;
        }

        foreach ($registrationsBySource as $row) {
            $sources[$row->source] = true;
        }

        $financialSources = (clone $transactions)
            ->leftJoin(
                'customer_attributions as a',
                'a.user_id',
                '=',
                't.user_id'
            )
            ->selectRaw(
                "COALESCE(a.source, 'unattributed') AS source"
            )
            ->distinct()
            ->get();

        foreach ($financialSources as $row) {
            $sources[$row->source] = true;
        }

        $sourceRows = [];

        foreach (array_keys($sources) as $source) {
            $base = (clone $cohort)->leftJoin(
                'customer_attributions as a',
                'a.user_id',
                '=',
                't.user_id'
            );

            $money = (clone $transactions)->leftJoin(
                'customer_attributions as a',
                'a.user_id',
                '=',
                't.user_id'
            );

            if ($source === 'unattributed') {
                $base->whereNull('a.user_id');
                $money->whereNull('a.user_id');
            } else {
                $base->where('a.source', $source);
                $money->where('a.source', $source);
            }

            $registrations = (int) (
                $registrationsBySource
                    ->firstWhere('source', $source)
                    ->registrations ?? 0
            );

            $sourceBuyers = (clone $base)
                ->where('t.type', 'order')
                ->where('t.direction', 'debit')
                ->distinct()
                ->count('t.user_id');

            $sourceGross = (float) (clone $money)
                ->where('t.type', 'order')
                ->where('t.direction', 'debit')
                ->sum('t.amount');

            $sourceRefund = (float) (clone $money)
                ->where('t.type', 'refund')
                ->where('t.direction', 'credit')
                ->sum('t.amount');

            $sourceRows[] = [
                'source' => $source,
                'sessions' => (int) (
                    $sourceSessions
                        ->firstWhere('source', $source)
                        ->sessions ?? 0
                ),
                'converted_sessions' => (int) (
                    $convertedBySource
                        ->firstWhere('source', $source)
                        ->converted_sessions ?? 0
                ),
                'session_conversion_pct' => $this->rate(
                    (int) (
                        $convertedBySource
                            ->firstWhere('source', $source)
                            ->converted_sessions ?? 0
                    ),
                    (int) (
                        $sourceSessions
                            ->firstWhere('source', $source)
                            ->sessions ?? 0
                    )
                ),
                'registrations' => $registrations,
                'depositors' => (clone $base)
                    ->where('t.type', 'deposit')
                    ->where('t.direction', 'credit')
                    ->distinct()
                    ->count('t.user_id'),
                'buyers' => $sourceBuyers,
                'buyer_rate' => $this->rate(
                    $sourceBuyers,
                    $registrations
                ),
                'gross_vnd' => $sourceGross,
                'refund_vnd' => $sourceRefund,
                'net_vnd' => $sourceGross - $sourceRefund,
            ];
        }

        usort(
            $sourceRows,
            fn ($a, $b) => $b['sessions'] <=> $a['sessions']
        );

        $completed = DB::table('social_orders as o')
            ->join('users as u', 'u.id', '=', 'o.user_id')
            ->where('u.role', 'user')
            ->where('o.status', 'completed')
            ->where('o.completed_at', '>=', $from)
            ->where('o.completed_at', '<', $until);

        $completedBuyers = (clone $completed)
            ->distinct()
            ->count('o.user_id');

        $repeatBuyers = DB::query()->fromSub(
            (clone $completed)
                ->select('o.user_id')
                ->groupBy('o.user_id')
                ->havingRaw('COUNT(*) >= 2'),
            'repeat_buyers'
        )->count();

        $returningBuyers = (clone $completed)
            ->whereExists(function ($query) use ($from) {
                $query->selectRaw('1')
                    ->from('social_orders as previous')
                    ->whereColumn(
                        'previous.user_id',
                        'o.user_id'
                    )
                    ->where('previous.status', 'completed')
                    ->where('previous.completed_at', '<', $from);
            })
            ->distinct()
            ->count('o.user_id');

        $landingRegistrations = (clone $customers)
            ->join(
                'customer_attributions as a',
                'a.user_id',
                '=',
                'users.id'
            )
            ->select('a.landing_page')
            ->selectRaw('COUNT(*) AS registrations')
            ->groupBy('a.landing_page')
            ->orderByDesc('registrations')
            ->limit(30)
            ->get();

        return [
            'period' => $period,
            'timezone' => $timezone,
            'start_at' => $start->toIso8601String(),
            'end_at' => $end->toIso8601String(),

            'traffic' => [
                'sessions' => $sessionCount,
                'converted_sessions' => $convertedSessions,
                'session_conversion_pct' => $this->rate(
                    $convertedSessions,
                    $sessionCount
                ),
                'retention_days' => 30,
                'earliest_retained_at' => (clone $visits)
                    ->min('first_seen_at'),
                'partial_history' => $start->lt(
                    $now->subDays(30)
                ),
                'model' => 'first_retained_page',
            ],

            'cohort' => [
                'registered' => $registered,
                'attributed' => $attributed,
                'unattributed' => $registered - $attributed,
                'coverage_pct' => $this->rate(
                    $attributed,
                    $registered
                ),
                'depositors' => $deposited,
                'buyers' => $buyers,
                'deposit_rate' => $this->rate(
                    $deposited,
                    $registered
                ),
                'buyer_rate' => $this->rate(
                    $buyers,
                    $registered
                ),
            ],

            'financial' => $financial,

            'retention' => [
                'completed_social_buyers' => $completedBuyers,
                'repeat_buyers' => $repeatBuyers,
                'returning_buyers' => $returningBuyers,
                'returning_pct' => $this->rate(
                    $returningBuyers,
                    $completedBuyers
                ),
            ],

            'sources' => $sourceRows,
            'landing_pages' => $landingPages,
            'landing_registrations' => $landingRegistrations,

            'limitations' => [
                'wallet_transactions_only',
                'registration_source_attribution',
                'sessions_not_unique_people',
                'conversion_observed_linked_sessions_only',
                'internal_filter_at_collection',
                'cloudflare_not_included',
                'net_wallet_sales_not_accounting_profit',
            ],
        ];
    }
}
