<?php

namespace App\Services\SeoAutomation\Research;

use RuntimeException;

final class GscIntegration
{
    public function __construct(
        private readonly KeywordIntelligence $keywords,
        private readonly ResearchEngine $research
    ) {
    }

    public function build(
        array $snapshot,
        array $candidates = [],
        int $days = 28
    ): array {
        if (!in_array($days, [7, 28, 90], true)) {
            throw new RuntimeException(
                'Invalid GSC period.'
            );
        }

        $articles = $snapshot['articles'] ?? null;

        if (!is_array($articles) || !array_is_list($articles)) {
            throw new RuntimeException(
                'Invalid article inventory.'
            );
        }

        $dataset = $snapshot['gsc'][(string) $days] ?? null;
        $result = $dataset['result'] ?? null;

        if (
            !is_array($result) ||
            ($result['days'] ?? null) !== $days ||
            ($result['has_finalized_data'] ?? false) !== true
        ) {
            throw new RuntimeException(
                'Finalized GSC data unavailable.'
            );
        }

        $queries = $this->rows($result, 'query');
        $pairs = $this->rows($result, 'query_page');

        $inventory = [];

        foreach ($articles as $article) {
            $slug = $article['slug'] ?? null;

            if (
                !is_string($slug) ||
                !preg_match(
                    '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                    $slug
                )
            ) {
                throw new RuntimeException(
                    'Invalid article slug.'
                );
            }

            if (isset($inventory[$slug])) {
                throw new RuntimeException(
                    'Duplicate article slug.'
                );
            }

            $inventory[$slug] = $article;
        }

        $mapping = [];

        foreach ($pairs as $row) {
            $keys = $row['keys'] ?? [];

            if (
                !is_array($keys) ||
                count($keys) !== 2 ||
                !is_string($keys[0] ?? null) ||
                !is_string($keys[1] ?? null)
            ) {
                continue;
            }

            $url = parse_url($keys[1]);

            if (
                !is_array($url) ||
                ($url['scheme'] ?? null) !== 'https' ||
                ($url['host'] ?? null) !== 'noscam.vn' ||
                isset($url['user']) ||
                isset($url['pass']) ||
                isset($url['port']) ||
                isset($url['query']) ||
                isset($url['fragment'])
            ) {
                continue;
            }

            $path = $url['path'] ?? '/';

            $slug = trim($path, '/');

            $keyword = $this->keywords->normalize(
                $keys[0]
            );

            $impressions = $row['impressions'] ?? null;
            $clicks = $row['clicks'] ?? null;
            $position = $row['position'] ?? null;

            if (
                $keyword === '' ||
                !is_numeric($impressions) ||
                !is_numeric($clicks) ||
                !is_numeric($position) ||
                !is_finite((float) $impressions) ||
                !is_finite((float) $clicks) ||
                !is_finite((float) $position) ||
                $impressions <= 0 ||
                $clicks < 0 ||
                $clicks > $impressions ||
                $position <= 0
            ) {
                continue;
            }

            $article = $inventory[$slug] ?? null;

            $mapping[$keyword][] = [
                'url' => $keys[1],
                'slug' => $slug,
                'impressions' => $impressions,
                'clicks' => $clicks,
                'position' => $position,
                'article_exists' => $article !== null,
                'published' =>
                    ($article['status'] ?? null)
                    === 'published',
                'article_version' =>
                    $article['version'] ?? null,
            ];
        }

        $report = $this->research->build(
            $queries,
            $articles,
            $candidates
        );

        foreach ($report['opportunities'] as &$item) {
            $matches = $mapping[$item['keyword']] ?? [];

            usort(
                $matches,
                fn ($a, $b) =>
                    $b['impressions'] <=> $a['impressions']
            );

            $item['observed_pages'] = $matches;

            $item['targeting'] = match (true) {
                count($matches) > 1 =>
                    'review_multiple_pages',
                count($matches) === 1 &&
                    $matches[0]['published'] =>
                    'review_existing_article',
                count($matches) === 1 =>
                    'review_existing_public_url',
                default =>
                    'unmapped_query_review',
            };
        }

        unset($item);

        foreach ($report['topics'] as &$task) {
            $keyword = $this->keywords->normalize(
                $task['evaluation']['topic'] ?? ''
            );

            $task['observed_pages'] =
                $mapping[$keyword] ?? [];

            $task['automatic_publish_allowed'] = false;
        }

        unset($task);

        $report['gsc'] = [
            'period_days' => $days,
            'start_date' => $result['start_date'] ?? null,
            'end_date' => $result['end_date'] ?? null,
            'checked_at' => $dataset['checked_at'] ?? null,
            'query_rows' => count($queries),
            'query_page_rows' => count($pairs),
            'mapped_keywords' => count($mapping),
            'source' => 'cached_google_search_console',
            'overlapping_periods_combined' => false,
            'search_volume_verified' => false,
        ];

        return $report;
    }

    private function rows(
        array $result,
        string $group
    ): array {
        $data = $result['groups'][$group] ?? null;

        if (
            !is_array($data) ||
            ($data['available'] ?? false) !== true ||
            !is_array($data['data'] ?? null) ||
            !array_is_list($data['data'])
        ) {
            throw new RuntimeException(
                'GSC group unavailable: '.$group
            );
        }

        return $data['data'];
    }
}
