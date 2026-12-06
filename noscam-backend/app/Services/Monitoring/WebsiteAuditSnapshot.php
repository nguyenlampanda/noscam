<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Carbon;

class WebsiteAuditSnapshot
{
    public function read(
        string $path = '/var/lib/noscam-monitoring/website.json'
    ): array {
        $unavailable = [
            'available' => false,
            'stale' => true,
            'snapshot' => null,
        ];

        try {
            if (!is_file($path) || !is_readable($path)) {
                return $unavailable;
            }

            $data = json_decode(
                file_get_contents($path, false, null, 0, 65536),
                true,
                32,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($data) ||
                !is_string($data['checked_at'] ?? null) ||
                !is_array($data['checks'] ?? null)
            ) {
                return $unavailable;
            }

            $age = now()->timestamp
                - Carbon::parse($data['checked_at'])->timestamp;

            return [
                'available' => true,
                'stale' => $age > 1800 || $age < -60,
                'snapshot' => $data,
            ];
        } catch (\Throwable $e) {
            return $unavailable;
        }
    }
}
