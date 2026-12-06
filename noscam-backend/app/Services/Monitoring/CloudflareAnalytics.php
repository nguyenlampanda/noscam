<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class CloudflareAnalytics
{
    public function query(
        string $fields,
        string $from,
        string $to,
        array $excludedIps = []
    ): array
    {
        $token = config('services.cloudflare.token');
        $zone = config('services.cloudflare.zone_id');

        if (!$token || !$zone) {
            throw new RuntimeException('Cloudflare chưa được cấu hình.');
        }

        $query = <<<'GRAPHQL'
query Analytics($zone: string, $from: Time, $to: Time) {
  viewer {
    zones(filter: {zoneTag: $zone}) {
      httpRequestsAdaptiveGroups(
        limit: 1000
        filter: {datetime_geq: $from, datetime_lt: $to IP_FILTER}
      ) {
        FIELDS
      }
    }
  }
}
GRAPHQL;

        $query = str_replace('FIELDS', $fields, $query);

        $excludedIps = array_values(array_unique($excludedIps));

        foreach ($excludedIps as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                throw new RuntimeException('Invalid exclusion IP.');
            }
        }

        $ipFilter = $excludedIps
            ? 'clientIP_notin: '.json_encode($excludedIps, JSON_THROW_ON_ERROR)
            : '';

        $query = str_replace('IP_FILTER', $ipFilter, $query);

        $response = Http::withToken($token)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20)
            ->post('https://api.cloudflare.com/client/v4/graphql', [
                'query' => $query,
                'variables' => [
                    'zone' => $zone,
                    'from' => $from,
                    'to' => $to,
                ],
            ]);

        if (!$response->successful()) {
            throw new RuntimeException(
                'Cloudflare HTTP '.$response->status()
            );
        }

        $body = $response->json();

        if (!empty($body['errors'])) {
            throw new RuntimeException('Cloudflare GraphQL query failed.');
        }

        $rows = data_get(
            $body,
            'data.viewer.zones.0.httpRequestsAdaptiveGroups'
        );

        if (!is_array($rows)) {
            throw new RuntimeException('Cloudflare không trả dữ liệu hợp lệ.');
        }

        return $rows;
    }

    public function collect(?string $periodEnd = null): array
    {
        $end = $periodEnd !== null
            ? \Illuminate\Support\Carbon::parse($periodEnd, 'UTC')
                ->utc()->startOfMinute()
            : now('UTC')->subMinutes(10)->startOfMinute();
        $end->subMinutes($end->minute % 5);
        $start = $end->copy()->subMinutes(5);

        $from = $start->toIso8601String();
        $to = $end->toIso8601String();

        $traffic = $this->query(
            'count sum { visits edgeResponseBytes }',
            $from,
            $to
        );

        $countries = $this->query(
            'count dimensions { clientCountryName }',
            $from,
            $to
        );

        $statuses = $this->query(
            'count dimensions { edgeResponseStatus }',
            $from,
            $to
        );

        $countryCounts = [];
        foreach ($countries as $row) {
            $key = $row['dimensions']['clientCountryName'];
            $countryCounts[$key] =
                ($countryCounts[$key] ?? 0) + $row['count'];
        }

        $statusCounts = [];
        foreach ($statuses as $row) {
            $key = $row['dimensions']['edgeResponseStatus'];
            $statusCounts[$key] =
                ($statusCounts[$key] ?? 0) + $row['count'];
        }

        $dimensions = [];

        foreach ([
            'devices' => 'clientDeviceType',
            'browsers' => 'userAgentBrowser',
            'operating_systems' => 'userAgentOS',
            'verified_bot_categories' => 'verifiedBotCategory',
            'cache_statuses' => 'cacheStatus',
            'content_types' => 'edgeResponseContentTypeName',
        ] as $name => $field) {
            try {
                $rows = $this->query(
                    "count dimensions { $field }",
                    $from,
                    $to
                );

                $counts = [];

                foreach ($rows as $row) {
                    $key = $row['dimensions'][$field] ?? '';

                    if ($key === '') {
                        $key = 'Unclassified';
                    }

                    $counts[$key] =
                        ($counts[$key] ?? 0) + $row['count'];
                }

                arsort($counts);
                $dimensions[$name] = $counts;
            } catch (\Throwable $e) {
                $dimensions[$name] = null;
            }
        }

        $excludedIps = app(InternalTraffic::class)->excludedIps();
        sort($excludedIps, SORT_STRING);

        $exclusionVersion = hash(
            'sha256',
            json_encode($excludedIps, JSON_THROW_ON_ERROR)
        );

        $filteredTraffic = null;

        if ($excludedIps) {
            try {
                $filteredRows = $this->query(
                    'count sum { visits edgeResponseBytes }',
                    $from,
                    $to,
                    $excludedIps
                );

                $filteredTraffic = [
                    'requests' => array_sum(
                        array_column($filteredRows, 'count')
                    ),
                    'visits' => array_sum(array_map(
                        fn ($row) => $row['sum']['visits'] ?? 0,
                        $filteredRows
                    )),
                    'bandwidth_bytes' => array_sum(array_map(
                        fn ($row) => $row['sum']['edgeResponseBytes'] ?? 0,
                        $filteredRows
                    )),
                    'excluded_ip_count' => count($excludedIps),
                ];
            } catch (\Throwable $e) {
                $filteredTraffic = null;
            }
        }

        arsort($countryCounts);

        return [
            'period_start' => $start->toDateTimeString(),
            'period_end' => $end->toDateTimeString(),
            'requests' => array_sum(array_column($traffic, 'count')),
            'visits' => array_sum(array_map(
                fn ($row) => $row['sum']['visits'] ?? 0,
                $traffic
            )),
            'bandwidth_bytes' => array_sum(array_map(
                fn ($row) => $row['sum']['edgeResponseBytes'] ?? 0,
                $traffic
            )),
            'countries' => $countryCounts,
            'http_statuses' => $statusCounts,
            'dimensions' => $dimensions,
            'filtered_traffic' => $filteredTraffic,
            'exclusion_version' => $exclusionVersion,
        ];
    }
}
