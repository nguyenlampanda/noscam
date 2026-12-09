<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminSearchConsoleController extends Controller
{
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
