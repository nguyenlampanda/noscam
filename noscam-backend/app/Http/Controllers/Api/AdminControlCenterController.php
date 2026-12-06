<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminControlCenterController extends Controller
{
    public function traffic(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->isAdmin(),
            403,
            'Chỉ Admin mới có quyền xem Control Center.'
        );

        $validated = $request->validate([
            'hours' => 'nullable|integer|in:1,6,24,168,720',
        ]);

        $hours = (int) ($validated['hours'] ?? 24);

        $end = now('UTC')->subMinutes(10)->startOfMinute();
        $end->subMinutes($end->minute % 5);

        $start = $end->copy()->subHours($hours);

        $query = DB::table('website_traffic_snapshots')
            ->where('period_start', '>=', $start->toDateTimeString())
            ->where('period_end', '<=', $end->toDateTimeString());

        $rows = $query->orderBy('period_start')->get();

        $totals = [
            'requests' => 0,
            'visits' => 0,
            'bandwidth_bytes' => 0,
        ];

        $groups = [
            'countries' => [],
            'http_statuses' => [],
            'devices' => [],
            'browsers' => [],
            'operating_systems' => [],
            'verified_bot_categories' => [],
            'cache_statuses' => [],
            'content_types' => [],
        ];

        $coverage = array_fill_keys(array_keys($groups), 0);

        $merge = function (string $key, $values) use (&$groups, &$coverage) {
            if (!is_array($values)) {
                return;
            }

            $coverage[$key]++;

            foreach ($values as $name => $count) {
                $groups[$key][$name] =
                    ($groups[$key][$name] ?? 0) + (int) $count;
            }
        };

        $series = [];

        $excludedIps = app(
            \App\Services\Monitoring\InternalTraffic::class
        )->excludedIps();

        sort($excludedIps, SORT_STRING);

        $exclusionVersion = hash(
            'sha256',
            json_encode($excludedIps, JSON_THROW_ON_ERROR)
        );

        $filteredTotals = [
            'requests' => 0,
            'visits' => 0,
            'bandwidth_bytes' => 0,
        ];

        $filteredSnapshots = 0;


        foreach ($rows as $row) {
            $filtered = json_decode(
                $row->filtered_traffic ?? 'null',
                true
            );

            if (
                is_array($filtered) &&
                $row->exclusion_version === $exclusionVersion
            ) {
                $filteredSnapshots++;

                foreach ($filteredTotals as $key => $value) {
                    $filteredTotals[$key] += (int) ($filtered[$key] ?? 0);
                }
            }

            foreach ($totals as $key => $value) {
                $totals[$key] += (int) $row->$key;
            }

            $merge('countries', json_decode($row->countries, true));
            $merge('http_statuses', json_decode($row->http_statuses, true));

            $dimensions = json_decode($row->dimensions ?? 'null', true);

            foreach ($groups as $key => $values) {
                if (in_array($key, ['countries', 'http_statuses'], true)) {
                    continue;
                }

                $merge($key, $dimensions[$key] ?? null);
            }

            $bucket = $hours <= 6
                ? $row->period_start
                : substr($row->period_start, 0, 13).':00:00';

            $series[$bucket] = ($series[$bucket] ?? 0)
                + (int) $row->requests;
        }

        foreach ($groups as $key => &$values) {
            arsort($values);

            if ($coverage[$key] === 0) {
                $values = null;
            }
        }

        unset($values);

        $latest = DB::table('website_traffic_snapshots')
            ->orderByDesc('period_end')
            ->first();

        $expected = $hours * 12;

        return response()->json([
            'data' => [
                'source' => 'Cloudflare Adaptive Analytics',
                'estimated' => true,
                'timezone' => 'UTC',
                'hours' => $hours,
                'period_start' => $start->toIso8601String(),
                'period_end' => $end->toIso8601String(),
                'latest_snapshot' => $latest?->period_end,
                'snapshots' => $rows->count(),
                'expected_snapshots' => $expected,
                'coverage_percent' => round(
                    min(100, $rows->count() / $expected * 100),
                    2
                ),
                'totals' => $rows->isEmpty() ? null : $totals,
                'groups' => $groups,
                'group_coverage' => $coverage,
                'series' => $series,
                'filtered_totals' => $filteredSnapshots > 0
                    ? $filteredTotals
                    : null,
                'filtered_snapshots' => $filteredSnapshots,
                'excluded_ip_count' => count($excludedIps),
                'filtered_coverage_percent' => round(
                    $filteredSnapshots / $expected * 100,
                    2
                ),
                'human_visitors' => null,
                'bot_score_available' => false,
                'firewall_events_available' => false,
                'referrer_available' => false,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
