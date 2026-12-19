<?php

namespace App\Services\Monitoring;

class LiveDeviceDetector
{
    public function detect(string $agent, array $hints = []): array
    {
        $agent = substr($agent, 0, 1024);

        $brand = null;
        $model = null;
        $os = null;
        $osVersion = null;
        $browser = null;
        $browserVersion = null;

        $device = match (true) {
            (bool) preg_match('/iPad|Tablet/i', $agent) => 'tablet',
            (bool) preg_match('/Android/i', $agent)
                && !preg_match('/Mobile/i', $agent) => 'tablet',
            (bool) preg_match('/Mobile|Android|iPhone/i', $agent) => 'mobile',
            $agent === '' => 'unknown',
            default => 'desktop',
        };

        if (preg_match('/iPhone|iPad|iPod/i', $agent, $m)) {
            $brand = 'Apple';
            $model = $m[0];
            $os = 'iOS';

            if (preg_match('/OS ([0-9_]+)/i', $agent, $v)) {
                $osVersion = str_replace('_', '.', $v[1]);
            }
        } elseif (preg_match('/Android(?: ([0-9.]+))?/i', $agent, $m)) {
            $os = 'Android';
            $osVersion = $m[1] ?? null;

            $hintModel = $hints['model'] ?? null;

            if (
                is_string($hintModel) &&
                preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._+()\/-]{0,79}$/D', $hintModel) &&
                !in_array(strtolower($hintModel), ['k', 'unknown', 'generic'], true)
            ) {
                $model = $hintModel;
            } elseif (preg_match(
                '/Android[^;)]*;\s*([A-Za-z0-9][A-Za-z0-9 ._+()\/-]{1,79}?)\s+Build\//i',
                $agent,
                $m
            )) {
                $model = trim($m[1]);
            }

            $identity = ($model ?? '').' '.$agent;

            $brand = match (true) {
                (bool) preg_match('/Samsung|SM-[A-Z0-9]|Galaxy/i', $identity) => 'Samsung',
                (bool) preg_match('/Pixel/i', $identity) => 'Google',
                (bool) preg_match('/Xiaomi|Redmi|POCO/i', $identity) => 'Xiaomi',
                (bool) preg_match('/OPPO/i', $identity) => 'OPPO',
                (bool) preg_match('/Vivo/i', $identity) => 'Vivo',
                (bool) preg_match('/Realme|RMX[0-9]/i', $identity) => 'Realme',
                (bool) preg_match('/OnePlus/i', $identity) => 'OnePlus',
                (bool) preg_match('/Huawei/i', $identity) => 'Huawei',
                (bool) preg_match('/Honor/i', $identity) => 'Honor',
                default => null,
            };

            $knownModels = [
                'SM-S928B' => 'Galaxy S24 Ultra',
                'SM-S928U' => 'Galaxy S24 Ultra',
                'SM-S928U1' => 'Galaxy S24 Ultra',
                'SM-S938B' => 'Galaxy S25 Ultra',
                'SM-S938U' => 'Galaxy S25 Ultra',
                'SM-S938U1' => 'Galaxy S25 Ultra',
                'SM-S921B' => 'Galaxy S24',
                'SM-S926B' => 'Galaxy S24+',
                'SM-S931B' => 'Galaxy S25',
                'SM-S936B' => 'Galaxy S25+',
            ];

            if ($model !== null) {
                $model = $knownModels[strtoupper($model)] ?? $model;
            }
        } elseif (preg_match('/Windows NT ([0-9.]+)/i', $agent, $m)) {
            $os = 'Windows';
            $model = 'PC';

            $osVersion = match ($m[1]) {
                '6.1' => '7',
                '6.2' => '8',
                '6.3' => '8.1',
                '10.0' => '10/11',
                default => null,
            };
        } elseif (preg_match('/Macintosh|Mac OS X/i', $agent)) {
            $brand = 'Apple';
            $model = 'Mac';
            $os = 'macOS';

            if (preg_match('/Mac OS X ([0-9_.]+)/i', $agent, $m)) {
                $osVersion = str_replace('_', '.', $m[1]);
            }
        } elseif (preg_match('/CrOS/i', $agent)) {
            $os = 'ChromeOS';
            $model = 'Chromebook';
        } elseif (preg_match('/Linux/i', $agent)) {
            $os = 'Linux';
        }

        if (
            ($hints['ipad_like'] ?? false) &&
            $os === 'macOS'
        ) {
            $device = 'tablet';
            $brand = 'Apple';
            $model = 'iPad (ước tính)';
            $os = 'iPadOS';
            $osVersion = null;
        }

        $platformVersion = $hints['platform_version'] ?? null;

        if (
            is_string($platformVersion) &&
            preg_match('/^[0-9]+(?:\.[0-9]+){0,3}$/D', $platformVersion)
        ) {
            if ($os === 'Android' || $os === 'macOS') {
                $osVersion = $platformVersion;
            } elseif ($os === 'Windows') {
                $major = (int) explode('.', $platformVersion)[0];

                if ($major >= 13) {
                    $osVersion = '11';
                } elseif ($major >= 1) {
                    $osVersion = '10';
                }
            }
        }

        $patterns = [
            'Zalo' => '/Zalo(?:\/([0-9.]+))?/i',
            'Facebook' => '/FBAN|FBAV\/([0-9.]+)|FB_IAB/i',
            'Instagram' => '/Instagram(?:[ \/]([0-9.]+))?/i',
            'Edge' => '/(?:EdgA|EdgiOS|Edg)\/([0-9.]+)/i',
            'Samsung Internet' => '/SamsungBrowser\/([0-9.]+)/i',
            'Opera' => '/(?:OPR|Opera)\/([0-9.]+)/i',
            'Firefox' => '/(?:Firefox|FxiOS)\/([0-9.]+)/i',
            'Chrome' => '/(?:Chrome|CriOS)\/([0-9.]+)/i',
            'Safari' => '/Version\/([0-9.]+).*Safari/i',
        ];

        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $agent, $m)) {
                $browser = $name;
                $browserVersion = $m[1] ?? null;
                break;
            }
        }

        if ($browser === null && str_contains($agent, 'Safari/')) {
            $browser = 'Safari';
        }

        return [
            'device' => $device,
            'device_brand' => $brand,
            'device_model' => $model,
            'device_os' => $os,
            'os_version' => $osVersion
                ? substr($osVersion, 0, 30) : null,
            'browser_name' => $browser,
            'browser_version' => $browserVersion
                ? substr($browserVersion, 0, 30) : null,
            'is_pwa' => (bool) ($hints['pwa'] ?? false),
        ];
    }
}
