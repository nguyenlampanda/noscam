<?php

namespace App\Services\Monitoring;

final class SeoIntelligence
{
    public function intent(string $query): array
    {
        $query = mb_strtolower(trim($query));

        if ($query === '') {
            return [
                'type' => 'unknown',
                'method' => 'heuristic',
            ];
        }

        $patterns = [
            'informational' => '/cách|hướng dẫn|là gì|tại sao|làm sao|thế nào|bao lâu|khắc phục|bảo mật|khôi phục|bị hack|bị khóa/u',
            'commercial' => '/giá|bảng giá|chi phí|uy tín|tốt nhất|so sánh|review|đánh giá|ở đâu/u',
            'transactional' => '/mua|đặt|thuê|dịch vụ|tăng follow|tăng like|tăng view|tăng sub|tăng comment|tăng share/u',
            'navigational' => '/noscam|no scam/u',
        ];

        $matches = [];

        foreach ($patterns as $type => $pattern) {
            if (preg_match($pattern, $query)) {
                $matches[] = $type;
            }
        }

        return [
            'type' => $matches[0] ?? 'unknown',
            'matched_types' => $matches,
            'ambiguous' => count($matches) > 1,
            'method' => 'heuristic',
        ];
    }

    private function metrics(array $row): array
    {
        $impressions = max(
            0,
            (int) ($row['impressions'] ?? 0)
        );

        $clicks = max(
            0,
            (int) ($row['clicks'] ?? 0)
        );

        $position = (float) ($row['position'] ?? 0);

        return [
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $impressions > 0
                ? $clicks / $impressions
                : 0.0,
            'position' => $position,
        ];
    }

    public function opportunities(array $rows): array
    {
        $results = [];

        foreach ($rows as $row) {
            $query = trim(
                (string) (
                    $row['query']
                    ?? $row['keys'][0]
                    ?? ''
                )
            );

            if ($query === '') {
                continue;
            }

            $metrics = $this->metrics($row);

            $impressions = $metrics['impressions'];
            $position = $metrics['position'];
            $ctr = $metrics['ctr'];

            if ($impressions === 0 || $position <= 0) {
                continue;
            }

            $signals = [];

            if ($position >= 4 && $position <= 15) {
                $signals[] = 'quick_win';
            }

            if ($position > 15 && $position <= 30) {
                $signals[] = 'ranking_opportunity';
            }

            if (
                $impressions >= 30
                && $position <= 10
                && $ctr < 0.03
            ) {
                $signals[] = 'ctr_review';
            }

            if ($impressions < 30) {
                $signals[] = 'insufficient_sample';
            }

            $results[] = [
                'query' => $query,
                ...$metrics,
                'intent' => $this->intent($query),
                'signals' => $signals,
                'confidence' => match (true) {
                    $impressions >= 100 => 'higher_sample',
                    $impressions >= 30 => 'limited',
                    default => 'insufficient',
                },
            ];
        }

        usort(
            $results,
            fn ($a, $b) =>
                $b['impressions'] <=> $a['impressions']
        );

        return $results;
    }

    public function cannibalization(array $rows): array
    {
        if ($rows === []) {
            return [
                'status' => 'insufficient_data',
                'candidates' => [],
            ];
        }

        $groups = [];

        foreach ($rows as $row) {
            $query = trim(
                (string) (
                    $row['query']
                    ?? $row['keys'][0]
                    ?? ''
                )
            );

            $page = trim(
                (string) (
                    $row['page']
                    ?? $row['keys'][1]
                    ?? ''
                )
            );

            if ($query === '' || $page === '') {
                continue;
            }

            $metrics = $this->metrics($row);

            if ($metrics['impressions'] < 10) {
                continue;
            }

            $groups[$query][$page] = [
                'page' => $page,
                ...$metrics,
            ];
        }

        $candidates = [];

        foreach ($groups as $query => $pages) {
            if (count($pages) < 2) {
                continue;
            }

            $pages = array_values($pages);

            usort(
                $pages,
                fn ($a, $b) =>
                    $b['impressions'] <=> $a['impressions']
            );

            $total = array_sum(
                array_column($pages, 'impressions')
            );

            if ($total < 50) {
                continue;
            }

            $secondaryShare =
                $pages[1]['impressions'] / $total;

            if ($secondaryShare < 0.2) {
                continue;
            }

            $candidates[] = [
                'query' => $query,
                'pages' => $pages,
                'impressions' => $total,
                'secondary_share' => $secondaryShare,
                'status' => 'review_required',
            ];
        }

        return [
            'status' => 'screened',
            'candidates' => $candidates,
        ];
    }

    public function decay(
        array $current,
        array $previous,
        bool $comparablePeriods = false
    ): array {
        if (
            !$comparablePeriods
            || $current === []
            || $previous === []
        ) {
            return [
                'status' => 'insufficient_data',
                'candidates' => [],
            ];
        }

        $old = [];

        foreach ($previous as $row) {
            $page = (string) (
                $row['page']
                ?? $row['keys'][0]
                ?? ''
            );

            if ($page !== '') {
                $old[$page] = $this->metrics($row);
            }
        }

        $results = [];

        foreach ($current as $row) {
            $page = (string) (
                $row['page']
                ?? $row['keys'][0]
                ?? ''
            );

            if (!isset($old[$page])) {
                continue;
            }

            $before = $old[$page];
            $after = $this->metrics($row);

            if ($before['impressions'] < 100) {
                continue;
            }

            $impressionChange = (
                $after['impressions']
                - $before['impressions']
            ) / $before['impressions'];

            $clickChange = $before['clicks'] >= 10
                ? (
                    $after['clicks']
                    - $before['clicks']
                ) / $before['clicks']
                : null;

            if (
                $impressionChange > -0.3
                && (
                    $clickChange === null
                    || $clickChange > -0.3
                )
            ) {
                continue;
            }

            $results[] = [
                'page' => $page,
                'previous' => $before,
                'current' => $after,
                'impression_change' => $impressionChange,
                'click_change' => $clickChange,
                'status' => 'review_required',
            ];
        }

        return [
            'status' => 'screened',
            'candidates' => $results,
        ];
    }
}
