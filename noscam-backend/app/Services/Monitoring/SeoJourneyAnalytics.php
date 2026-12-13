<?php

namespace App\Services\Monitoring;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SeoJourneyAnalytics
{
    private function percentage(
        int $numerator,
        int $denominator
    ): ?float {
        return $denominator > 0
            ? round($numerator * 100 / $denominator, 2)
            : null;
    }

    public function summarize(
        CarbonInterface $start,
        CarbonInterface $end
    ): array {
        if ($start->greaterThan($end)) {
            throw new \InvalidArgumentException(
                'Invalid analytics period.'
            );
        }

        $events = DB::table('seo_cta_events')
            ->whereBetween('created_at', [$start, $end]);

        $eventCount = (clone $events)->count();

        $sessions = (clone $events)
            ->distinct()
            ->count('session_hash');

        $googleEvents = (clone $events)
            ->where('source', 'google_organic');

        $googleClicks = (clone $googleEvents)->count();

        $googleSessions = (clone $googleEvents)
            ->distinct()
            ->count('session_hash');

        $registrations = DB::table(
            'customer_attributions as a'
        )
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('u.role', 'user')
            ->whereBetween(
                'a.registered_at',
                [$start, $end]
            );

        $attributedRegistrations = (clone $registrations)
            ->count('a.user_id');

        $googleRegistrations = (clone $registrations)
            ->where('a.source', 'google_organic')
            ->count('a.user_id');

        $linked = (clone $registrations)
            ->whereExists(function ($query) use ($start, $end) {
                $query->selectRaw('1')
                    ->from('seo_cta_events as e')
                    ->whereColumn(
                        'e.session_hash',
                        'a.session_hash'
                    )
                    ->whereColumn(
                        'e.source',
                        'a.source'
                    )
                    ->whereBetween(
                        'e.created_at',
                        [$start, $end]
                    )
                    ->whereColumn(
                        'e.created_at',
                        '>=',
                        'a.first_seen_at'
                    )
                    ->whereColumn(
                        'e.created_at',
                        '<',
                        'a.registered_at'
                    );
            });

        $linkedRegistrations = (clone $linked)
            ->count('a.user_id');

        $linkedGoogleRegistrations = (clone $linked)
            ->where('a.source', 'google_organic')
            ->count('a.user_id');

        $sameSessionAnyTime = (clone $registrations)
            ->whereExists(function ($query) use ($start, $end) {
                $query->selectRaw('1')
                    ->from('seo_cta_events as e')
                    ->whereColumn(
                        'e.session_hash',
                        'a.session_hash'
                    )
                    ->whereColumn(
                        'e.source',
                        'a.source'
                    )
                    ->whereBetween(
                        'e.created_at',
                        [$start, $end]
                    );
            })
            ->count('a.user_id');

        $customerAccounts = DB::table('users')
            ->where('role', 'user')
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $pages = (clone $events)
            ->select('page')
            ->selectRaw('COUNT(*) AS clicks')
            ->selectRaw(
                'COUNT(DISTINCT session_hash) AS sessions'
            )
            ->groupBy('page')
            ->orderByDesc('clicks')
            ->orderBy('page')
            ->limit(50)
            ->get()
            ->map(fn ($row) => [
                'page' => $row->page,
                'clicks' => (int) $row->clicks,
                'sessions' => (int) $row->sessions,
            ])
            ->values()
            ->all();

        $sources = (clone $events)
            ->select('source')
            ->selectRaw('COUNT(*) AS clicks')
            ->selectRaw(
                'COUNT(DISTINCT session_hash) AS sessions'
            )
            ->groupBy('source')
            ->orderByDesc('clicks')
            ->orderBy('source')
            ->get()
            ->map(fn ($row) => [
                'source' => $row->source,
                'clicks' => (int) $row->clicks,
                'sessions' => (int) $row->sessions,
            ])
            ->values()
            ->all();

        $positions = (clone $events)
            ->select('cta', 'position')
            ->selectRaw('COUNT(*) AS clicks')
            ->selectRaw(
                'COUNT(DISTINCT session_hash) AS sessions'
            )
            ->groupBy('cta', 'position')
            ->orderBy('cta')
            ->orderBy('position')
            ->get()
            ->map(fn ($row) => [
                'cta' => $row->cta,
                'position' => $row->position,
                'clicks' => (int) $row->clicks,
                'sessions' => (int) $row->sessions,
            ])
            ->values()
            ->all();

        return [
            'available' => true,
            'model' => 'observed_same_session_v1',

            'start_at' => $start->toIso8601String(),
            'end_at' => $end->toIso8601String(),

            'status' => $sessions === 0
                ? 'no_observed_cta'
                : ($sessions < 30
                    ? 'limited_sample'
                    : 'observed'),

            'all_sources' => [
                'cta_clicks' => $eventCount,
                'cta_sessions' => $sessions,

                'linked_registrations' =>
                    $linkedRegistrations,

                'same_session_registrations' =>
                    $sameSessionAnyTime,

                'registration_conversion_pct' =>
                    $this->percentage(
                        $linkedRegistrations,
                        $sessions
                    ),
            ],

            'google_organic' => [
                'cta_clicks' => $googleClicks,
                'cta_sessions' => $googleSessions,

                'attributed_registrations' =>
                    $googleRegistrations,

                'linked_registrations' =>
                    $linkedGoogleRegistrations,

                'registration_conversion_pct' =>
                    $this->percentage(
                        $linkedGoogleRegistrations,
                        $googleSessions
                    ),
            ],

            'coverage' => [
                'customer_accounts_created' =>
                    $customerAccounts,

                'attributed_registrations' =>
                    $attributedRegistrations,

                'attribution_coverage_pct' =>
                    $this->percentage(
                        $attributedRegistrations,
                        $customerAccounts
                    ),

                'google_sample_status' =>
                    $googleSessions === 0
                        ? 'no_observed_cta'
                        : ($googleSessions < 30
                            ? 'limited_sample'
                            : 'observed'),

                'historical_internal_filtering' =>
                    'collection_time_only',

                'cross_device_tracking' => false,
                'causal_attribution' => false,
                'raw_cloudflare_included' => false,
            ],

            'pages' => $pages,
            'sources' => $sources,
            'positions' => $positions,
            'page_row_limit' => 50,
        ];
    }
}
