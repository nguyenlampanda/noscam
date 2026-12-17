<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Management\AutomationManager;
use App\Services\SeoAutomation\Management\RetentionPlanner;
use Tests\TestCase;

final class AutomationManagerTest extends TestCase
{
    public function test_status_remains_shadow_only(): void
    {
        $result = (new AutomationManager())->status(
            ['article_count' => 49],
            [],
            []
        );

        $this->assertFalse(
            $result['production_generation']
        );

        $this->assertFalse($result['auto_publish']);

        $this->assertSame(0, $result['budget_vnd']);

        $this->assertSame(
            100,
            $result['milestone']['next']
        );
    }

    public function test_update_priority(): void
    {
        $topics = [
            [
                'evaluation' => [
                    'topic' => 'New',
                    'decision' => 'research_candidate',
                ],
            ],
            [
                'evaluation' => [
                    'topic' => 'Update',
                    'decision' => 'review_existing_article',
                ],
            ],
        ];

        $result = (new AutomationManager())
            ->prioritize($topics);

        $this->assertSame(
            'review_update',
            $result[0]['action']
        );

        $this->assertFalse(
            $result[0]['execution_allowed']
        );
    }

    public function test_sensitive_topic_is_held(): void
    {
        $result = (new AutomationManager())
            ->prioritize([[
                'evaluation' => [
                    'topic' => 'Sensitive',
                    'decision' => 'research_candidate',
                    'risk' => 'manual_review',
                ],
            ]]);

        $this->assertSame(
            'manual_review',
            $result[0]['action']
        );

        $this->assertFalse(
            $result[0]['execution_allowed']
        );
    }

    public function test_weighted_search_metrics(): void
    {
        $result = (new AutomationManager())
            ->performance([
                [
                    'impressions' => 100,
                    'clicks' => 5,
                    'position' => 10,
                ],
                [
                    'impressions' => 300,
                    'clicks' => 15,
                    'position' => 20,
                ],
            ]);

        $this->assertEquals(
            400,
            $result['impressions']
        );

        $this->assertEquals(
            5,
            $result['ctr_percent']
        );

        $this->assertEquals(
            17.5,
            $result['weighted_position']
        );

        $this->assertFalse(
            $result['sitewide_totals_verified']
        );
    }

    public function test_missing_metrics_are_unknown(): void
    {
        $result = (new AutomationManager())
            ->performance([]);

        $this->assertFalse(
            $result['data_available']
        );

        $this->assertNull(
            $result['ctr_percent']
        );
    }

    private function record(
        string $type,
        int $age
    ): array {
        return [
            'id' => hash('sha256', $type),
            'type' => $type,
            'created_at' => 1800000000 - $age * 86400,
            'bytes' => 100,
            'managed_by_seo' => true,
            'protected' => false,
            'referenced' => false,
        ];
    }

    public function test_expired_raw_response(): void
    {
        $result = (new RetentionPlanner())->plan(
            [$this->record('raw_response', 8)],
            1800000000
        );

        $this->assertSame(
            1,
            $result['candidate_count']
        );

        $this->assertFalse(
            $result['delete_allowed']
        );
    }

    public function test_recent_research_is_retained(): void
    {
        $result = (new RetentionPlanner())->plan(
            [$this->record('research', 5)],
            1800000000
        );

        $this->assertSame(
            0,
            $result['candidate_count']
        );
    }

    public function test_business_data_is_protected(): void
    {
        $records = [];

        foreach (
            [
                'published_article',
                'customer',
                'order',
                'wallet',
                'finance',
                'backup',
            ] as $type
        ) {
            $records[] = $this->record($type, 100);
        }

        $result = (new RetentionPlanner())->plan(
            $records,
            1800000000
        );

        $this->assertSame(
            0,
            $result['candidate_count']
        );

        $this->assertSame(
            6,
            $result['protected_records']
        );
    }

    public function test_referenced_image_is_protected(): void
    {
        $record = $this->record('unused_image', 60);
        $record['referenced'] = true;

        $result = (new RetentionPlanner())->plan(
            [$record],
            1800000000
        );

        $this->assertSame(
            0,
            $result['candidate_count']
        );
    }

    public function test_duplicate_records_are_not_counted_twice(): void
    {
        $record = $this->record('log', 60);

        $result = (new RetentionPlanner())->plan(
            [$record, $record],
            1800000000
        );

        $this->assertSame(
            1,
            $result['candidate_count']
        );

        $this->assertSame(
            100,
            $result['candidate_bytes']
        );
    }

    public function test_latest_five_versions_are_retained(): void
    {
        $records = [];

        for ($i = 1; $i <= 8; $i++) {
            $records[] = [
                'id' => hash('sha256', (string) $i),
                'article_id' => 1,
                'version' => $i,
                'managed_by_seo' => true,
                'protected' => false,
                'referenced' => false,
                'current' => $i === 8,
            ];
        }

        $result = (new RetentionPlanner())
            ->revisions($records);

        $this->assertCount(
            3,
            $result['candidate_ids']
        );

        $this->assertNotContains(
            hash('sha256', '8'),
            $result['candidate_ids']
        );

        $this->assertFalse(
            $result['delete_allowed']
        );
    }
}
