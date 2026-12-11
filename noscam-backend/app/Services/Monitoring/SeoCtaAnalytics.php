<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SeoCtaAnalytics
{
    public function summarize(int $days): array
    {
        if (!in_array($days, [7, 28, 90], true)) {
            throw new \InvalidArgumentException('Invalid period');
        }

        $effectiveDays = min($days, 30);

        $end = now();
        $start = $end->copy()->subDays($effectiveDays);

        if (!Schema::hasTable('seo_cta_events')) {
            return [
                'available' => false,
                'requested_days' => $days,
                'effective_days' => $effectiveDays,
            ];
        }

        $base = DB::table('seo_cta_events')
            ->whereBetween('created_at', [$start, $end]);

        $google = (clone $base)
            ->where('source', 'google_organic');

        $types = ['service', 'zalo', 'phone'];

        $totals = array_fill_keys($types, 0);
        $googleTotals = array_fill_keys($types, 0);

        foreach ($types as $type) {
            $totals[$type] = (clone $base)
                ->where('cta', $type)
                ->count();

            $googleTotals[$type] = (clone $google)
                ->where('cta', $type)
                ->count();
        }

        $pages = (clone $base)
            ->select('page')
            ->selectRaw('COUNT(*) as clicks')
            ->selectRaw(
                "SUM(CASE WHEN cta = 'service' THEN 1 ELSE 0 END) as service"
            )
            ->selectRaw(
                "SUM(CASE WHEN cta = 'zalo' THEN 1 ELSE 0 END) as zalo"
            )
            ->selectRaw(
                "SUM(CASE WHEN cta = 'phone' THEN 1 ELSE 0 END) as phone"
            )
            ->selectRaw(
                "SUM(CASE WHEN source = 'google_organic' THEN 1 ELSE 0 END) as google_organic"
            )
            ->groupBy('page')
            ->orderByDesc('clicks')
            ->orderBy('page')
            ->limit(100)
            ->get();

        $positions = (clone $base)
            ->select('position', 'cta')
            ->selectRaw('COUNT(*) as clicks')
            ->groupBy('position', 'cta')
            ->get();

        return [
            'available' => true,
            'requested_days' => $days,
            'effective_days' => $effectiveDays,
            'retention_days' => 30,
            'start_at' => $start->toIso8601String(),
            'end_at' => $end->toIso8601String(),
            'first_recorded_at' => DB::table('seo_cta_events')
                ->min('created_at'),
            'total_clicks' => array_sum($totals),
            'google_organic_clicks' => array_sum($googleTotals),
            'clicked_sessions' => (clone $base)
                ->distinct()
                ->count('session_hash'),
            'google_clicked_sessions' => (clone $google)
                ->distinct()
                ->count('session_hash'),
            'totals' => $totals,
            'google_totals' => $googleTotals,
            'pages' => $pages,
            'positions' => $positions,
        ];
    }
}
