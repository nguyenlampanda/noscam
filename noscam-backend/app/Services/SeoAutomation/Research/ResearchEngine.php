<?php

namespace App\Services\SeoAutomation\Research;

final class ResearchEngine
{
    public function __construct(
        private readonly KeywordIntelligence $keywords,
        private readonly TopicIntelligence $topics,
        private readonly SourceResearch $sources
    ) {
    }

    public function build(
        array $queryRows,
        array $articles,
        array $candidates = []
    ): array {
        $opportunities = $this->keywords->analyze(
            $queryRows
        );

        $queue = [];

        foreach ($opportunities as $opportunity) {
            if ($opportunity['action'] === 'monitor') {
                continue;
            }

            $key = $opportunity['keyword'];

            if (!isset($queue[$key])) {
                $queue[$key] = [
                    'topic' => $key,
                    'origin' => 'gsc',
                    'priority' =>
                        $opportunity['priority_score'],
                    'evidence' => $opportunity,
                ];
            }
        }

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $title = $candidate['title'] ?? null;

            if (!is_string($title)) {
                continue;
            }

            $key = $this->keywords->normalize($title);

            if (
                $key === '' ||
                mb_strlen($key) > 180 ||
                isset($queue[$key])
            ) {
                continue;
            }

            $queue[$key] = [
                'topic' => $key,
                'origin' => 'content_gap',
                'priority' => 20,
                'evidence' => null,
            ];
        }

        uasort(
            $queue,
            fn ($a, $b) =>
                $b['priority'] <=> $a['priority']
        );

        $queue = array_slice(
            $queue,
            0,
            100,
            true
        );

        $plans = [];

        foreach ($queue as $entry) {
            $evaluation = $this->topics->evaluate(
                $entry['topic'],
                $articles
            );

            $plans[] = [
                'id' => hash(
                    'sha256',
                    $entry['topic']
                ),
                'origin' => $entry['origin'],
                'priority' => $entry['priority'],
                'evidence' => $entry['evidence'],
                'evaluation' => $evaluation,
                'research' => $this->sources->plan(
                    $evaluation
                ),
                'status' => 'pending_research',
            ];
        }

        return [
            'schema' => 1,
            'mode' => 'research_only',
            'article_count' => count($articles),
            'opportunity_count' =>
                count($opportunities),
            'queue_count' => count($plans),
            'queue_limit' => 100,
            'article_generation_enabled' => false,
            'auto_publish_enabled' => false,
            'opportunities' => array_slice(
                $opportunities,
                0,
                200
            ),
            'topics' => $plans,
        ];
    }
}
