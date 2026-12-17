<?php

namespace App\Services\SeoAutomation\Research;

final class KeywordIntelligence
{
    public function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));

        $value = preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            $value
        ) ?? '';

        return trim(
            preg_replace('/\s+/u', ' ', $value) ?? ''
        );
    }

    public function analyze(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $query = $row['query']
                ?? $row['keys'][0]
                ?? null;

            if (!is_string($query)) {
                continue;
            }

            $keyword = $this->normalize($query);

            if (
                $keyword === '' ||
                mb_strlen($keyword) > 180
            ) {
                continue;
            }

            $impressions = $row['impressions'] ?? null;
            $clicks = $row['clicks'] ?? null;
            $position = $row['position'] ?? null;

            if (
                !is_numeric($impressions) ||
                !is_numeric($clicks) ||
                !is_numeric($position)
            ) {
                continue;
            }

            $impressions = (float) $impressions;
            $clicks = (float) $clicks;
            $position = (float) $position;

            if (
                !is_finite($impressions) ||
                !is_finite($clicks) ||
                !is_finite($position) ||
                $impressions <= 0 ||
                $clicks < 0 ||
                $clicks > $impressions ||
                $position <= 0
            ) {
                continue;
            }

            $ctr = $clicks / $impressions;

            $confidence = match (true) {
                $impressions >= 100 => 'higher',
                $impressions >= 30 => 'moderate',
                default => 'limited',
            };

            $action = match (true) {
                $impressions < 30 =>
                    'monitor',

                $position >= 4 &&
                $position <= 20 =>
                    'review_existing_content',

                $position <= 3 &&
                $ctr < 0.03 =>
                    'review_search_snippet',

                $position > 20 =>
                    'review_search_intent',

                default => 'monitor',
            };

            $score = min(
                100,
                round(
                    log10(1 + $impressions) * 20
                    + (
                        $position >= 4 &&
                        $position <= 20
                        ? 25 : 0
                    )
                    + (1 - $ctr) * 10,
                    2
                )
            );

            $result[] = [
                'keyword' => $keyword,
                'impressions' => $impressions,
                'clicks' => $clicks,
                'position' => $position,
                'ctr_percent' => round($ctr * 100, 2),
                'confidence' => $confidence,
                'action' => $action,
                'priority_score' => $score,
                'search_volume_verified' => false,
                'automatic_publish_allowed' => false,
            ];
        }

        usort(
            $result,
            fn ($a, $b) =>
                $b['priority_score']
                <=> $a['priority_score']
        );

        return $result;
    }
}
