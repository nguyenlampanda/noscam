<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleSearchConsole
{
    private const BASE =
        'https://www.googleapis.com/webmasters/v3';

    private function property(): string
    {
        $property = config('services.gsc.property');

        if ($property !== 'sc-domain:noscam.vn') {
            throw new RuntimeException(
                'GSC property is not configured.'
            );
        }

        return $property;
    }

    private function encode(string $value): string
    {
        return rtrim(
            strtr(base64_encode($value), '+/', '-_'),
            '='
        );
    }

    public function token(): string
    {
        $path = config('services.gsc.credentials_path');

        if (
            !is_string($path) ||
            !is_file($path) ||
            !is_readable($path)
        ) {
            throw new RuntimeException(
                'GSC credentials unavailable.'
            );
        }

        $data = json_decode(
            file_get_contents($path),
            true,
            32,
            JSON_THROW_ON_ERROR
        );

        if (
            ($data['type'] ?? null) !== 'service_account' ||
            ($data['project_id'] ?? null) !== 'noscam-control-center' ||
            ($data['client_email'] ?? null) !==
                'noscam-seo-monitoring@noscam-control-center.iam.gserviceaccount.com' ||
            empty($data['private_key'])
        ) {
            throw new RuntimeException(
                'Invalid GSC credentials.'
            );
        }

        $cacheKey = 'monitoring:gsc-token:' .
            hash('sha256', $data['client_email']);

        return Cache::remember(
            $cacheKey,
            3000,
            function () use ($data) {
                $now = time();

                $header = $this->encode(json_encode([
                    'alg' => 'RS256',
                    'typ' => 'JWT',
                ], JSON_THROW_ON_ERROR));

                $claims = $this->encode(json_encode([
                    'iss' => $data['client_email'],
                    'scope' =>
                        'https://www.googleapis.com/auth/webmasters.readonly',
                    'aud' =>
                        'https://oauth2.googleapis.com/token',
                    'iat' => $now,
                    'exp' => $now + 3600,
                ], JSON_THROW_ON_ERROR));

                $message = $header . '.' . $claims;

                if (!openssl_sign(
                    $message,
                    $signature,
                    $data['private_key'],
                    OPENSSL_ALGO_SHA256
                )) {
                    throw new RuntimeException(
                        'GSC authentication signing failed.'
                    );
                }

                $response = Http::asForm()
                    ->connectTimeout(5)
                    ->timeout(20)
                    ->post(
                        'https://oauth2.googleapis.com/token',
                        [
                            'grant_type' =>
                                'urn:ietf:params:oauth:grant-type:jwt-bearer',
                            'assertion' =>
                                $message . '.' .
                                $this->encode($signature),
                        ]
                    );

                $token = $response->json('access_token');

                if (
                    !$response->successful() ||
                    !is_string($token) ||
                    $token === ''
                ) {
                    throw new RuntimeException(
                        'GSC authentication failed: HTTP ' .
                        $response->status()
                    );
                }

                return $token;
            }
        );
    }

    private function request(
        string $url,
        ?array $payload = null
    ): array {
        $client = Http::withToken($this->token())
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20);

        $response = $payload === null
            ? $client->get($url)
            : $client->post($url, $payload);

        if (!$response->successful()) {
            throw new RuntimeException(
                'GSC request failed: HTTP ' .
                $response->status()
            );
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new RuntimeException(
                'Invalid GSC response.'
            );
        }

        return $data;
    }

    private function optional(callable $callback): array
    {
        try {
            return [
                'available' => true,
                'data' => $callback(),
            ];
        } catch (\Throwable $e) {
            return [
                'available' => false,
                'data' => null,
            ];
        }
    }

    public function performance(int $days = 28): array
    {
        if (!in_array($days, [7, 28, 90], true)) {
            throw new RuntimeException(
                'Invalid GSC date range.'
            );
        }

        $property = $this->property();

        $end = now('America/Los_Angeles')
            ->subDays(3)
            ->startOfDay();

        $start = $end->copy()->subDays($days - 1);

        $payload = [
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'type' => 'web',
            'dataState' => 'final',
            'rowLimit' => 100,
        ];

        $url = self::BASE . '/sites/' .
            rawurlencode($property) .
            '/searchAnalytics/query';

        $totals = $this->request($url, $payload);

        $result = [
            'property' => $property,
            'days' => $days,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'checked_at' => now()->toIso8601String(),
            'totals' => $totals['rows'][0] ?? null,
            'has_finalized_data' =>
                !empty($totals['rows']),
            'groups' => [],
        ];

        foreach ([
            'date',
            'query',
            'page',
            'country',
            'device',
        ] as $dimension) {
            $result['groups'][$dimension] =
                $this->optional(
                    fn () => $this->request(
                        $url,
                        array_merge($payload, [
                            'dimensions' => [$dimension],
                        ])
                    )['rows'] ?? []
                );
        }

        // NOSCAM_SEO_INTELLIGENCE_V6
        $result['groups']['query_page'] = $this->optional(
            fn () => $this->request(
                $url,
                array_merge($payload, [
                    'dimensions' => ['query', 'page'],
                    'rowLimit' => 1000,
                ])
            )['rows'] ?? []
        );

        $result['intelligence_data_version'] = 1;

        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1);

        $result['previous_period'] = $this->optional(
            function () use (
                $url, $payload, $previousStart, $previousEnd
            ) {
                $response = $this->request(
                    $url,
                    array_merge($payload, [
                        'startDate' => $previousStart->toDateString(),
                        'endDate' => $previousEnd->toDateString(),
                    ])
                );

                return [
                    'start_date' => $previousStart->toDateString(),
                    'end_date' => $previousEnd->toDateString(),
                    'totals' => $response['rows'][0] ?? null,
                ];
            }
        );

        $result['previous_pages'] = $this->optional(
            fn () => $this->request(
                $url,
                array_merge($payload, [
                    'startDate' => $previousStart->toDateString(),
                    'endDate' => $previousEnd->toDateString(),
                    'dimensions' => ['page'],
                    'rowLimit' => 1000,
                ])
            )['rows'] ?? []
        );

        $result['current_pages'] = $this->optional(
            fn () => $this->request(
                $url,
                array_merge($payload, [
                    'dimensions' => ['page'],
                    'rowLimit' => 1000,
                ])
            )['rows'] ?? []
        );

        return $result;
    }

    public function recentPerformance(): array
    {
        $today = now('America/Los_Angeles')->startOfDay();
        $start = $today->copy()->subDays(13);

        $response = $this->request(
            self::BASE . '/sites/' .
            rawurlencode($this->property()) .
            '/searchAnalytics/query',
            [
                'startDate' => $start->toDateString(),
                'endDate' => $today->toDateString(),
                'type' => 'web',
                'dataState' => 'all',
                'dimensions' => ['date'],
                'rowLimit' => 100,
            ]
        );

        $firstIncomplete =
            $response['metadata']['firstIncompleteDate']
            ?? null;

        $indexed = [];

        foreach ($response['rows'] ?? [] as $row) {
            $date = $row['keys'][0] ?? null;

            if (
                !is_string($date) ||
                $date < $start->toDateString() ||
                $date > $today->toDateString()
            ) {
                continue;
            }

            $indexed[$date] = [
                'clicks' => (int) $row['clicks'],
                'impressions' => (int) $row['impressions'],
                'ctr' => (float) $row['ctr'],
                'position' => (float) $row['position'],
            ];
        }

        $dates = [];

        for ($i = 0; $i < 14; $i++) {
            $date = $start->copy()
                ->addDays($i)
                ->toDateString();

            $metrics = $indexed[$date] ?? null;

            $dates[] = [
                'date' => $date,
                'status' => $metrics === null
                    ? 'unavailable'
                    : (
                        $date === $today->toDateString()
                        || (
                            $firstIncomplete !== null
                            && $date >= $firstIncomplete
                        )
                            ? 'provisional'
                            : (
                                $firstIncomplete !== null
                                    ? 'final'
                                    : 'unknown'
                            )
                    ),
                'metrics' => $metrics,
            ];
        }

        return [
            'timezone' => 'America/Los_Angeles',
            'checked_at' => now()->toIso8601String(),
            'start_date' => $start->toDateString(),
            'end_date' => $today->toDateString(),
            'first_incomplete_date' => $firstIncomplete,
            'today' => $dates[13],
            'yesterday' => $dates[12],
            'latest_available' => collect($dates)
                ->reverse()
                ->first(fn ($day) => $day['metrics'] !== null),
            'dates' => $dates,
        ];
    }

    public function sitemaps(): array
    {
        return $this->request(
            self::BASE . '/sites/' .
            rawurlencode($this->property()) .
            '/sitemaps'
        )['sitemap'] ?? [];
    }

    public function inspectHomepage(): array
    {
        return $this->inspectUrl('https://noscam.vn/');
    }

    public function inspectUrl(string $url): array
    {
        $parts = parse_url($url);

        if (
            !is_array($parts) ||
            ($parts['scheme'] ?? '') !== 'https' ||
            ($parts['host'] ?? '') !== 'noscam.vn' ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['port']) ||
            isset($parts['query']) ||
            isset($parts['fragment'])
        ) {
            throw new RuntimeException('Invalid inspection URL.');
        }

        $result = $this->request(
            'https://searchconsole.googleapis.com/v1/' .
            'urlInspection/index:inspect',
            [
                'inspectionUrl' => $url,
                'siteUrl' => $this->property(),
                'languageCode' => 'vi-VN',
            ]
        );

        return $result['inspectionResult']
            ['indexStatusResult'] ?? [];
    }
}
