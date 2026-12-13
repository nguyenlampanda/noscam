<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminSearchConsoleController extends Controller
{
    public function recent(Request $request)
    {
        abort_unless(
            $request->user()?->isAdmin(),
            403
        );

        $cached = Cache::get(
            'monitoring:gsc-recent-v1'
        );

        $available = is_array($cached)
            && isset($cached['checked_at'])
            && isset($cached['result']);

        $today = now('America/Los_Angeles')
            ->toDateString();

        return response()->json([
            'data' => [
                'available' => $available,
                'timezone' => 'America/Los_Angeles',
                'current_date' => $today,
                'checked_at' => $available
                    ? $cached['checked_at']
                    : null,
                'stale' => $available && (
                    strtotime($cached['checked_at'])
                        <= time() - 3600
                    || (
                        $cached['result']['end_date'] ?? null
                    ) !== $today
                ),
                'last_failure_at' => Cache::get(
                    'monitoring:gsc-recent-error'
                ),
                'result' => $available
                    ? $cached['result']
                    : null,
            ],
        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }

    public function index(
        Request $request
    ) {
        abort_unless(
            $request->user()?->isAdmin(),
            403
        );

        $request->validate([
            'days' => 'sometimes|integer|in:7,28,90',
        ]);

        $days = (int) $request->input('days', 28);

        $data = [];

        $checks = [
            'performance' => [
                'monitoring:gsc-performance:' . $days,
                21600,
            ],
            'sitemaps' => [
                'monitoring:gsc-sitemaps',
                3600,
            ],
            'homepage_inspection' => [
                'monitoring:gsc-homepage',
                21600,
            ],
        ];

        foreach ($checks as $name => [$key, $interval]) {
            $cached = Cache::get($key);

            $available = is_array($cached)
                && isset($cached['checked_at'])
                && array_key_exists('result', $cached);

            $data[$name] = [
                'available' => $available,
                'data' => $available ? $cached : null,
                'stale' => $available
                    && strtotime($cached['checked_at'])
                        <= time() - $interval,
            ];
        }

        // NOSCAM_SEO_INTELLIGENCE_V6
        $performance = $data['performance']['data']['result']
            ?? null;

        try {
            $data['intelligence'] = app(
                \App\Services\Monitoring\SeoIntelligenceReport::class
            )->summarize(
                is_array($performance) ? $performance : null,
                (bool) ($data['performance']['stale'] ?? false)
            );
        } catch (\Throwable $e) {
            report($e);

            $data['intelligence'] = [
                'available' => false,
                'status' => 'analysis_error',
                'summary' => null,
            ];
        }

        $index = Cache::get('monitoring:seo-index-v2');

        $data['url_inspection'] = [
            'available' => is_array($index),
            'data' => is_array($index) ? $index : null,
        ];

        try {
            $data['attribution'] = [
                'available' => true,
                'data' => app(
                    \App\Services\Monitoring\SeoRevenueAnalytics::class
                )->summarize($days),
            ];
        } catch (\Throwable $e) {
            report($e);

            $data['attribution'] = [
                'available' => false,
                'data' => null,
            ];
        }

        return response()->json([
            'data' => $data,
        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }
}
