<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\Request;

class InternalBrowser
{
    public const COOKIE = 'noscam_internal_browser';

    public function issue(): string
    {
        return Crypt::encryptString(json_encode([
            'purpose' => 'internal_analytics',
            'expires_at' => now()->addDays(365)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public function matches(Request $request): bool
    {
        $token = $request->cookie(self::COOKIE);

        if (!is_string($token) || strlen($token) > 4096) {
            return false;
        }

        try {
            $data = json_decode(
                Crypt::decryptString($token),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            return ($data['purpose'] ?? null)
                === 'internal_analytics'
                && ($data['expires_at'] ?? 0) > now()->timestamp;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
