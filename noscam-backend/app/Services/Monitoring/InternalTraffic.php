<?php

namespace App\Services\Monitoring;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InternalTraffic
{
    public function normalize(?string $ip): ?string
    {
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        $packed = inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        if (
            strlen($packed) === 16 &&
            substr($packed, 0, 12) ===
                str_repeat(chr(0), 10).chr(255).chr(255)
        ) {
            $packed = substr($packed, 12);
        }

        return inet_ntop($packed) ?: null;
    }

    public function excludedIps(): array
    {
        return DB::table('monitoring_excluded_ips')
            ->orderBy('id')
            ->pluck('ip')
            ->all();
    }

    public function isInternal(Request $request): bool
    {
        if (app(InternalBrowser::class)->matches($request)) {
            return true;
        }

        $user = $request->user();

        if ($user && $user->canModerate()) {
            return true;
        }

        $ip = $this->normalize($request->ip());

        if (!$ip) {
            return false;
        }

        return DB::table('monitoring_excluded_ips')
            ->where('ip', $ip)
            ->exists();
    }
}
