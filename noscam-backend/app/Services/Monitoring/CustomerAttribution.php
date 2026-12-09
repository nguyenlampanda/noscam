<?php

namespace App\Services\Monitoring;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerAttribution
{
    public function record(Request $request, User $user): void
    {
        if ($user->canModerate()) {
            return;
        }

        if (app(InternalTraffic::class)->isInternal($request)) {
            return;
        }

        $session = $request->input('analytics_session');

        if (!is_string($session) || !Str::isUuid($session)) {
            return;
        }

        $hash = hash_hmac(
            'sha256',
            $session,
            config('app.key')
        );

        $visit = DB::table('website_page_visits')
            ->where('session_hash', $hash)
            ->where('views', '>', 0)
            ->orderBy('first_seen_at')
            ->orderBy('id')
            ->first();

        if (!$visit) {
            return;
        }

        $lastSeen = DB::table('website_page_visits')
            ->where('session_hash', $hash)
            ->max('last_seen_at');

        if (
            !$lastSeen ||
            strtotime($lastSeen) < now()->subMinutes(30)->timestamp ||
            strtotime($lastSeen) > now()->timestamp
        ) {
            return;
        }

        DB::table('customer_attributions')->insertOrIgnore([
            'user_id' => $user->id,
            'session_hash' => $hash,
            'source' => $visit->source,
            'landing_page' => $visit->page,
            'first_seen_at' => $visit->first_seen_at,
            'registered_at' => $user->created_at,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
