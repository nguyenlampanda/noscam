<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\SystemSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminSystemMonitoringController extends Controller
{
    public function index(
        Request $request,
        SystemSnapshot $system
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        $latest = DB::table('website_traffic_snapshots')
            ->orderByDesc('period_end')
            ->first(['period_end', 'updated_at']);

        $statuses = [];

        $rows = DB::table('website_traffic_snapshots')
            ->where(
                'period_start',
                '>=',
                now('UTC')->subDay()->toDateTimeString()
            )
            ->get(['http_statuses']);

        foreach ($rows as $row) {
            $values = json_decode(
                $row->http_statuses,
                true
            );

            if (!is_array($values)) {
                continue;
            }

            foreach ($values as $status => $count) {
                $statuses[$status] =
                    ($statuses[$status] ?? 0)
                    + (int) $count;
            }
        }

        ksort($statuses);

        $latestAge = $latest
            ? now()->timestamp
                - \Illuminate\Support\Carbon::parse(
                    $latest->period_end,
                    'UTC'
                )->timestamp
            : null;

        return response()->json([
            'data' => [
                'system' => $system->read(),
                'website_audit' => app(
                    \App\Services\Monitoring\WebsiteAuditSnapshot::class
                )->read(),
                'security' => [
                    'source' => 'Cloudflare Adaptive Analytics',
                    'estimated' => true,
                    'http_statuses' => $rows->isEmpty()
                        ? null
                        : $statuses,
                    'snapshots' => $rows->count(),
                    'firewall_events_available' => false,
                ],
                'audit' => [
                    'latest_traffic_snapshot' =>
                        $latest?->period_end,
                    'traffic_stale' => $latestAge === null
                        || $latestAge > 1800,
                    'cloudflare_configured' =>
                        filled(config('services.cloudflare.token'))
                        && filled(config('services.cloudflare.zone_id')),
                ],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
