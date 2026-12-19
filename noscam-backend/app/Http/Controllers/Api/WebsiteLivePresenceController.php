<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\InternalTraffic;
use App\Services\Monitoring\LiveDeviceDetector;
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
            'device_hints' => ['sometimes', 'array:model,platform_version,ipad_like,pwa'],
            'device_hints.model' => ['nullable', 'string', 'max:80'],
            'device_hints.platform_version' => ['nullable', 'string', 'max:30'],
            'device_hints.ipad_like' => ['sometimes', 'boolean'],
            'device_hints.pwa' => ['sometimes', 'boolean'],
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

        $details = app(LiveDeviceDetector::class)->detect(
            $request->userAgent() ?? '',
            $data['device_hints'] ?? []
        );

        $now = now();

        DB::table('website_live_presence')->upsert([
            [
                'browser_hash' => $hash,
                'user_id' => $user?->id,
                'page' => $data['page'],
                ...$details,
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['browser_hash'], [
            'user_id',
            'page',
            'device',
            'device_brand',
            'device_model',
            'device_os',
            'os_version',
            'browser_name',
            'browser_version',
            'is_pwa',
            'last_seen_at',
            'updated_at',
        ]);

        return response()->noContent();
    }
}
