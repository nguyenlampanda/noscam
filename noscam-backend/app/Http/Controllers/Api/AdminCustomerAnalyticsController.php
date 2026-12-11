<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminCustomerAnalyticsController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $from = now()->subDay();

        $today = now('Asia/Ho_Chi_Minh');
        $todayStart = $today->copy()
            ->startOfDay()
            ->setTimezone(config('app.timezone'));

        $todayEnd = $today->copy()
            ->addDay()
            ->startOfDay()
            ->setTimezone(config('app.timezone'));

        $todaySessions = DB::table('website_page_visits')
            ->where('last_seen_at', '>=', $todayStart)
            ->where('last_seen_at', '<', $todayEnd)
            ->distinct()
            ->count('session_hash');


        $recent = DB::table('website_page_visits')
            ->where('last_seen_at', '>=', $from);

        $new = DB::table('website_page_visits')
            ->where('first_seen_at', '>=', $from);

        return response()->json([
            'data' => [
                'checked_at' => now()->toIso8601String(),

                'today_date' => $today->toDateString(),
                'today_timezone' => 'Asia/Ho_Chi_Minh',
                'sessions_today' => $todaySessions,

                'active_sessions' =>
                    DB::table('website_page_visits')
                        ->where(
                            'last_seen_at',
                            '>=',
                            now()->subMinutes(5)
                        )
                        ->distinct()
                        ->count('session_hash'),

                'sessions_24h' =>
                    (clone $recent)
                        ->distinct()
                        ->count('session_hash'),

                'new_session_page_views' =>
                    (clone $new)->sum('views'),

                'pages' => (clone $recent)
                    ->select('page')
                    ->selectRaw(
                        'COUNT(DISTINCT session_hash) as sessions'
                    )
                    ->groupBy('page')
                    ->orderByDesc('sessions')
                    ->get(),

                'sources' => (clone $recent)
                    ->select('source')
                    ->selectRaw(
                        'COUNT(DISTINCT session_hash) as sessions'
                    )
                    ->groupBy('source')
                    ->orderByDesc('sessions')
                    ->get(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
