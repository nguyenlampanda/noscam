<?php

namespace App\Services\SeoAutomation\Management;

use RuntimeException;

final class AutomationManager
{
    public function status(
        array $research,
        array $content,
        array $resources
    ): array {
        $topics = $research['topics'] ?? [];
        $plans = $content['plans'] ?? [];

        $clusters = [];
        $decisions = [];
        $manualReview = 0;
        $ready = 0;

        foreach ($topics as $topic) {
            $evaluation = $topic['evaluation'] ?? [];

            $cluster = $evaluation['cluster']
                ?? 'general';

            $decision = $evaluation['decision']
                ?? 'unknown';

            $clusters[$cluster] =
                ($clusters[$cluster] ?? 0) + 1;

            $decisions[$decision] =
                ($decisions[$decision] ?? 0) + 1;

            if (
                ($evaluation['risk'] ?? null)
                === 'manual_review'
            ) {
                $manualReview++;
            }
        }

        foreach ($plans as $plan) {
            if (
                ($plan['brief']['ready_for_generation']
                    ?? false) === true
            ) {
                $ready++;
            }
        }

        arsort($clusters);
        arsort($decisions);

        $articleCount = (int) (
            $research['article_count'] ?? 0
        );

        return [
            'schema' => 1,
            'mode' => 'shadow',
            'production_generation' => false,
            'auto_publish' => false,
            'budget_vnd' => 0,
            'published_inventory' => $articleCount,
            'queued_topics' => count($topics),
            'content_plans' => count($plans),
            'research_ready_plans' => $ready,
            'manual_review_topics' => $manualReview,
            'clusters' => $clusters,
            'decisions' => $decisions,
            'resources' => [
                'status' => $resources['status']
                    ?? 'unknown',
                'generation_allowed' =>
                    ($resources['generation_allowed']
                        ?? false) === true,
                'writes_allowed' =>
                    ($resources['writes_allowed']
                        ?? false) === true,
            ],
            'limits' => [
                'requests_per_day' => 30,
                'tokens_per_day' => 60000,
                'new_articles_per_day' => 3,
                'updates_per_day' => 5,
                'concurrency' => 1,
                'retained_versions' => 5,
            ],
            'milestone' => [
                'next' => $articleCount < 100
                    ? 100
                    : (
                        $articleCount < 200
                        ? 200
                        : null
                    ),
                'mandatory_growth' => false,
            ],
            'pending' => [
                'production_gsc_adapter',
                'verified_source_research',
                'independent_fact_check',
                'semantic_overlap_review',
                'production_credentials',
                'production_publisher',
                'admin_integration',
            ],
        ];
    }

    public function prioritize(array $topics): array
    {
        $tasks = [];

        foreach ($topics as $topic) {
            $evaluation = $topic['evaluation'] ?? [];

            $decision = $evaluation['decision']
                ?? 'unknown';

            $risk = $evaluation['risk']
                ?? 'unassessed';

            $action = match ($decision) {
                'review_existing_article' =>
                    'review_update',

                'review_overlap' =>
                    'resolve_overlap',

                'research_candidate' =>
                    'research_new',

                default => 'hold',
            };

            $weight = match ($action) {
                'review_update' => 300,
                'resolve_overlap' => 200,
                'research_new' => 100,
                default => 0,
            };

            if ($risk === 'manual_review') {
                $action = 'manual_review';
                $weight = 0;
            }

            $priority = $topic['priority'] ?? 0;

            if (
                !is_numeric($priority) ||
                !is_finite((float) $priority)
            ) {
                $priority = 0;
            }

            $tasks[] = [
                'id' => $topic['id'] ?? null,
                'topic' => $evaluation['topic'] ?? '',
                'action' => $action,
                'priority' => $weight + min(
                    100,
                    max(0, (float) $priority)
                ),
                'execution_allowed' => false,
            ];
        }

        usort(
            $tasks,
            fn ($a, $b) =>
                $b['priority'] <=> $a['priority']
        );

        return array_slice($tasks, 0, 100);
    }

    public function performance(array $rows): array
    {
        $impressions = 0.0;
        $clicks = 0.0;
        $weightedPosition = 0.0;
        $accepted = 0;

        foreach ($rows as $row) {
            $i = $row['impressions'] ?? null;
            $c = $row['clicks'] ?? null;
            $p = $row['position'] ?? null;

            if (
                !is_numeric($i) ||
                !is_numeric($c) ||
                !is_numeric($p)
            ) {
                continue;
            }

            $i = (float) $i;
            $c = (float) $c;
            $p = (float) $p;

            if (
                !is_finite($i) ||
                !is_finite($c) ||
                !is_finite($p) ||
                $i <= 0 ||
                $c < 0 ||
                $c > $i ||
                $p <= 0
            ) {
                continue;
            }

            $impressions += $i;
            $clicks += $c;
            $weightedPosition += $i * $p;
            $accepted++;
        }

        return [
            'accepted_rows' => $accepted,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr_percent' => $impressions > 0
                ? round($clicks / $impressions * 100, 2)
                : null,
            'weighted_position' => $impressions > 0
                ? round(
                    $weightedPosition / $impressions,
                    2
                )
                : null,
            'data_available' => $accepted > 0,
            'sitewide_totals_verified' => false,
            'causal_growth_verified' => false,
        ];
    }
}
