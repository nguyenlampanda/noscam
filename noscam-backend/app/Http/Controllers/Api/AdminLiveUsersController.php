<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminLiveUsersController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $now = now();

        $active = DB::table('website_live_presence as p')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.last_seen_at', '>=', $now->copy()->subSeconds(120))
            ->where(function ($query) {
                $query->whereNull('p.user_id')
                    ->orWhere(function ($query) {
                        $query->whereNotNull('u.id')
                            ->whereNotIn('u.role', ['admin', 'moderator']);
                    });
            });

        $ranked = (clone $active)->selectRaw("
            p.id,
            p.user_id,
            p.page,
            p.device,
            p.device_brand,
            p.device_model,
            p.device_os,
            p.os_version,
            p.browser_name,
            p.browser_version,
            p.is_pwa,
            p.last_seen_at,
            u.name,
            u.username,
            ROW_NUMBER() OVER (
                PARTITION BY CASE
                    WHEN p.user_id IS NULL
                    THEN CONCAT('guest:', p.id)
                    ELSE CONCAT('user:', p.user_id)
                END
                ORDER BY p.last_seen_at DESC, p.id DESC
            ) AS presence_rank
        ");

        // SQLite uses || rather than CONCAT on older versions.
        if (DB::connection()->getDriverName() === 'sqlite') {
            $ranked = (clone $active)->selectRaw("
                p.id,
                p.user_id,
                p.page,
                p.device,
                p.device_brand,
                p.device_model,
                p.device_os,
                p.os_version,
                p.browser_name,
                p.browser_version,
                p.is_pwa,
                p.last_seen_at,
                u.name,
                u.username,
                ROW_NUMBER() OVER (
                    PARTITION BY CASE
                        WHEN p.user_id IS NULL
                        THEN 'guest:' || p.id
                        ELSE 'user:' || p.user_id
                    END
                    ORDER BY p.last_seen_at DESC, p.id DESC
                ) AS presence_rank
            ");
        }

        $unique = DB::query()
            ->fromSub($ranked, 'presence')
            ->where('presence_rank', 1);

        $customers = (clone $unique)
            ->whereNotNull('user_id')
            ->count();

        $guests = (clone $unique)
            ->whereNull('user_id')
            ->count();

        $rows = (clone $unique)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $users = $rows->map(fn ($row) => [
            'key' => $row->user_id
                ? 'user-'.$row->user_id
                : 'guest-'.$row->id,
            'user_id' => $row->user_id,
            'name' => $row->user_id
                ? $row->name
                : 'Khách vãng lai',
            'username' => $row->username,
            'type' => $row->user_id ? 'customer' : 'guest',
            'page' => $row->page,
            'device' => $row->device,
            'device_brand' => $row->device_brand,
            'device_model' => $row->device_model,
            'device_os' => $row->device_os,
            'os_version' => $row->os_version,
            'browser_name' => $row->browser_name,
            'browser_version' => $row->browser_version,
            'is_pwa' => (bool) $row->is_pwa,
            'last_seen_at' => \Illuminate\Support\Carbon::parse(
                $row->last_seen_at
            )->toIso8601String(),
        ])->values();

        return response()->json([
            'data' => [
                'online_total' => $customers + $guests,
                'online_customers' => $customers,
                'online_guests' => $guests,
                'window_seconds' => 120,
                'server_time' => $now->toIso8601String(),
                'users' => $users,
                'list_limit' => 100,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
