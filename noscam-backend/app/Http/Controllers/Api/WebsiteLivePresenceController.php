<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WebsiteLivePresenceController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'browser' => ['required', 'uuid'],
            'page' => [
                'required',
                'in:home,social,digital,wallet,orders,digital_orders,profile,spending,search,community,report,alerts,mediators,exchange,guide,about,seo,login,register,other',
            ],
            'event' => ['required', 'in:heartbeat,leave'],
        ]);

        $hash = hash_hmac(
            'sha256',
            strtolower($data['browser']),
            config('app.key')
        );

        $user = Auth::guard('sanctum')->user();

        if ($request->bearerToken() && !$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $request->setUserResolver(fn () => $user);

        if (
            app(InternalTraffic::class)->isInternal($request) ||
            $user?->canModerate() ||
            preg_match(
                '/bot|crawler|spider|headless|lighthouse|curl|wget|python-requests/i',
                $request->userAgent() ?? ''
            ) ||
            $data['event'] === 'leave'
        ) {
            DB::table('website_live_presence')
                ->where('browser_hash', $hash)
                ->delete();

            return response()->noContent();
        }

        $agent = $request->userAgent() ?? '';

        $device = match (true) {
            (bool) preg_match('/iPad|Tablet/i', $agent) => 'tablet',
            (bool) preg_match('/Mobile|Android|iPhone/i', $agent) => 'mobile',
            $agent === '' => 'unknown',
            default => 'desktop',
        };

        $now = now();

        DB::table('website_live_presence')->upsert([
            [
                'browser_hash' => $hash,
                'user_id' => $user?->id,
                'page' => $data['page'],
                'device' => $device,
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['browser_hash'], [
            'user_id',
            'page',
            'device',
            'last_seen_at',
            'updated_at',
        ]);

        return response()->noContent();
    }
}
