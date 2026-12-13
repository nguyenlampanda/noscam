<?php

namespace App\Services\Monitoring;

final class SeoIntelligenceReport
{
    public function __construct(
        private SeoIntelligence $engine
    ) {
    }

    private function rows(mixed $group): array
    {
        if (
            !is_array($group)
            || ($group['available'] ?? false) !== true
            || !is_array($group['data'] ?? null)
        ) {
            return [];
        }

        return array_values(
            array_filter(
                $group['data'],
                'is_array'
            )
        );
    }

    private function comparable(array $result): bool
    {
        $previous = $result['previous_period'] ?? [];

        if (
            ($result['has_finalized_data'] ?? false) !== true
            || ($previous['available'] ?? false) !== true
            || !is_array($previous['data']['totals'] ?? null)
        ) {
            return false;
        }

        $dates = [
            $result['start_date'] ?? null,
            $result['end_date'] ?? null,
            $previous['data']['start_date'] ?? null,
            $previous['data']['end_date'] ?? null,
        ];

        foreach ($dates as $date) {
            if (
                !is_string($date)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            ) {
                return false;
            }

            [$year, $month, $day] = array_map(
                'intval',
                explode('-', $date)
            );

            if (!checkdate($month, $day, $year)) {
                return false;
            }
        }

        [$start, $end, $oldStart, $oldEnd] = array_map(
            fn ($date) => new \DateTimeImmutable(
                $date,
                new \DateTimeZone('UTC')
            ),
            $dates
        );

        $days = (int) ($result['days'] ?? 0);

        return in_array($days, [7, 28, 90], true)
            && $end >= $start
            && $oldEnd >= $oldStart
            && $start->diff($end)->days + 1 === $days
            && $oldStart->diff($oldEnd)->days + 1 === $days
            && $oldEnd->modify('+1 day') == $start;
    }

    public function summarize(
        ?array $result,
        bool $stale = false
    ): array {
        if (
            $result === null
            || ($result['has_finalized_data'] ?? false) !== true
        ) {
            return [
                'available' => false,
                'status' => 'insufficient_data',
                'stale' => $stale,
                'summary' => null,
                'keywords' => [],
                'cannibalization' => [
                    'status' => 'insufficient_data',
                    'candidates' => [],
                ],
                'content_decay' => [
                    'status' => 'insufficient_data',
                    'candidates' => [],
                ],
            ];
        }

        $queries = $this->rows(
            $result['groups']['query'] ?? null
        );

        $queryPages = $this->rows(
            $result['groups']['query_page'] ?? null
        );

        $currentPages = $this->rows(
            $result['current_pages'] ?? null
        );

        $previousPages = $this->rows(
            $result['previous_pages'] ?? null
        );

        $keywords = $this->engine->opportunities($queries);

        $cannibalization =
            $this->engine->cannibalization($queryPages);

        $decay = $this->engine->decay(
            $currentPages,
            $previousPages,
            $this->comparable($result)
        );

        $summary = [
            'keywords' => count($keywords),
            'quick_wins' => 0,
            'ranking_opportunities' => 0,
            'ctr_opportunities' => 0,
            'insufficient_sample' => 0,
            'cannibalization_candidates' =>
                count($cannibalization['candidates']),
            'decay_candidates' =>
                count($decay['candidates']),
        ];

        $intents = [
            'informational' => 0,
            'commercial' => 0,
            'transactional' => 0,
            'navigational' => 0,
            'unknown' => 0,
        ];

        foreach ($keywords as $keyword) {
            $intent = $keyword['intent']['type'];

            $intents[$intent] =
                ($intents[$intent] ?? 0) + 1;

            if ($keyword['confidence'] === 'insufficient') {
                $summary['insufficient_sample']++;
                continue;
            }

            foreach ([
                'quick_win' => 'quick_wins',
                'ranking_opportunity' => 'ranking_opportunities',
                'ctr_review' => 'ctr_opportunities',
            ] as $signal => $key) {
                if (in_array(
                    $signal,
                    $keyword['signals'],
                    true
                )) {
                    $summary[$key]++;
                }
            }
        }

        return [
            'available' => true,
            'status' => $stale ? 'stale' : 'available',
            'stale' => $stale,
            'days' => $result['days'] ?? null,
            'start_date' => $result['start_date'] ?? null,
            'end_date' => $result['end_date'] ?? null,
            'checked_at' => $result['checked_at'] ?? null,
            'data_state' => 'final',
            'summary' => $summary,
            'intent_distribution' => $intents,
            'keywords' => $keywords,
            'cannibalization' => $cannibalization,
            'content_decay' => $decay,
            'coverage' => [
                'query_rows' => count($queries),
                'query_page_rows' => count($queryPages),
                'current_page_rows' => count($currentPages),
                'previous_page_rows' => count($previousPages),
                'query_limit' => 100,
                'advanced_row_limit' => 1000,
                'query_limit_reached' => count($queries) >= 100,
                'advanced_limit_reached' =>
                    count($queryPages) >= 1000
                    || count($currentPages) >= 1000
                    || count($previousPages) >= 1000,
                'complete_dataset_guaranteed' => false,
            ],
            'limitations' => [
                'Search intent uses keyword heuristics.',
                'GSC may omit anonymized and low-volume queries.',
                'Candidates require manual review.',
                'Missing rows are not treated as zero traffic.',
                'GSC data is separate from customer attribution.',
            ],
        ];
    }
}
