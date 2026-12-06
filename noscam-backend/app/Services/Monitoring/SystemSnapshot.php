<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Carbon;

class SystemSnapshot
{
    public function read(
        string $path = '/var/lib/noscam-monitoring/system.json'
    ): array {
        $unavailable = [
            'available' => false,
            'stale' => true,
            'snapshot' => null,
        ];

        if (!is_file($path) || !is_readable($path)) {
            return $unavailable;
        }

        try {
            $raw = file_get_contents(
                $path,
                false,
                null,
                0,
                65536
            );

            if ($raw === false) {
                return $unavailable;
            }

            $data = json_decode(
                $raw,
                true,
                32,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($data) ||
                !is_string($data['checked_at'] ?? null) ||
                !is_array($data['services'] ?? null)
            ) {
                return $unavailable;
            }

            $checked = Carbon::parse(
                $data['checked_at']
            );

            $age = now()->timestamp - $checked->timestamp;

            return [
                'available' => true,
                'stale' => $age > 180 || $age < -60,
                'snapshot' => $data,
            ];
        } catch (\Throwable $e) {
            return $unavailable;
        }
    }
}
