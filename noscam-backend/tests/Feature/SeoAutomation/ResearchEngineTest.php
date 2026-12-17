<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Research\KeywordIntelligence;
use App\Services\SeoAutomation\Research\TopicIntelligence;
use App\Services\SeoAutomation\Research\SourceResearch;
use App\Services\SeoAutomation\Research\ResearchEngine;
use App\Services\SeoAutomation\Research\TopicStore;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

final class ResearchEngineTest extends TestCase
{
    private function engine(): ResearchEngine
    {
        $keywords = new KeywordIntelligence();

        return new ResearchEngine(
            $keywords,
            new TopicIntelligence($keywords),
            new SourceResearch()
        );
    }

    private function row(
        string $query,
        int $impressions = 100
    ): array {
        return [
            'query' => $query,
            'impressions' => $impressions,
            'clicks' => 2,
            'position' => 12,
        ];
    }

    public function test_keyword_normalization(): void
    {
        $this->assertSame(
            'tăng follow instagram',
            (new KeywordIntelligence())->normalize(
                ' TĂNG  FOLLOW Instagram! '
            )
        );
    }

    public function test_small_sample_is_monitored(): void
    {
        $result = (new KeywordIntelligence())->analyze([
            $this->row('tăng follow instagram', 10),
        ]);

        $this->assertSame(
            'monitor',
            $result[0]['action']
        );

        $this->assertSame(
            'limited',
            $result[0]['confidence']
        );
    }

    public function test_existing_article_is_prioritized(): void
    {
        $result = $this->engine()->build(
            [$this->row('tăng follow instagram')],
            [[
                'slug' => 'tang-follow-instagram',
                'title' => 'Tăng follow Instagram',
            ]]
        );

        $this->assertSame(
            'review_existing_article',
            $result['topics'][0]
                ['evaluation']['decision']
        );
    }

    public function test_invalid_metrics_are_rejected(): void
    {
        $result = (new KeywordIntelligence())->analyze([
            [
                'query' => 'instagram',
                'impressions' => 5,
                'clicks' => 10,
                'position' => 2,
            ],
        ]);

        $this->assertSame([], $result);
    }

    public function test_duplicate_topics_are_removed(): void
    {
        $result = $this->engine()->build(
            [
                $this->row('Instagram marketing'),
                $this->row('INSTAGRAM MARKETING'),
            ],
            [],
            [
                ['title' => 'Instagram marketing'],
            ]
        );

        $this->assertSame(
            1,
            $result['queue_count']
        );
    }

    public function test_sensitive_topics_require_review(): void
    {
        $topics = new TopicIntelligence(
            new KeywordIntelligence()
        );

        $result = $topics->evaluate(
            'Kiểm tra tài khoản ngân hàng lừa đảo',
            []
        );

        $this->assertSame(
            'manual_review',
            $result['risk']
        );

        $this->assertFalse(
            $result['automatic_publish_allowed']
        );
    }

    public function test_source_candidates_are_not_verified(): void
    {
        $result = (new SourceResearch())->plan([
            'topic' => 'Instagram marketing',
            'cluster' => 'instagram',
        ]);

        $this->assertNotEmpty(
            $result['source_candidates']
        );

        $this->assertFalse(
            $result['source_candidates'][0]['verified']
        );

        $this->assertFalse(
            $result['ready_for_generation']
        );
    }

    public function test_empty_opportunities_create_no_tasks(): void
    {
        $result = $this->engine()->build([], []);

        $this->assertSame(
            0,
            $result['queue_count']
        );

        $this->assertFalse(
            $result['auto_publish_enabled']
        );
    }

    public function test_queue_is_bounded(): void
    {
        $candidates = [];

        for ($i = 0; $i < 150; $i++) {
            $candidates[] = [
                'title' => 'Instagram topic '.$i,
            ];
        }

        $result = $this->engine()->build(
            [],
            [],
            $candidates
        );

        $this->assertSame(
            100,
            $result['queue_count']
        );
    }

    public function test_store_replaces_previous_snapshot(): void
    {
        $directory = sys_get_temp_dir()
            .'/noscam-research-test-'
            .bin2hex(random_bytes(8));

        try {
            $store = new TopicStore($directory);

            $store->save(
                $this->engine()->build(
                    [],
                    [],
                    [['title' => 'Instagram marketing']]
                )
            );

            $this->assertCount(
                1,
                $store->load()['topics']
            );

            $store->save(
                $this->engine()->build([], [])
            );

            $this->assertCount(
                0,
                $store->load()['topics']
            );

            $this->assertCount(
                2,
                glob($directory.'/*')
            );
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_store_rejects_publish_enabled(): void
    {
        $report = $this->engine()->build([], []);

        $report['auto_publish_enabled'] = true;

        $this->expectException(RuntimeException::class);

        (new TopicStore(
            sys_get_temp_dir()
            .'/noscam-invalid-research-'
            .bin2hex(random_bytes(8))
        ))->save($report);
    }
}
