<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Content\ContentPipeline;
use RuntimeException;
use Tests\TestCase;

final class ContentPipelineTest extends TestCase
{
    private function pipeline(): ContentPipeline
    {
        return app(ContentPipeline::class);
    }

    private function task(): array
    {
        return [
            'evaluation' => [
                'topic' => 'Instagram marketing',
                'cluster' => 'instagram',
                'risk' => 'unassessed',
                'decision' => 'research_candidate',
            ],
            'research' => [
                'ready_for_generation' => false,
                'source_candidates' => [[
                    'url' => 'https://help.instagram.com/',
                    'verified' => false,
                ]],
            ],
        ];
    }

    private function draft(): array
    {
        return [
            'title' => 'Instagram marketing',
            'heading' => 'Instagram marketing',
            'description' => 'Hướng dẫn lập kế hoạch.',
            'sections' => [
                ['Mục tiêu', 'Nội dung kiểm thử.'],
                ['Kế hoạch', 'Nội dung kiểm thử.'],
                ['Thực hiện', 'Nội dung kiểm thử.'],
                ['Đánh giá', 'Nội dung kiểm thử.'],
            ],
            'faq' => [],
            'claims' => [],
        ];
    }

    public function test_unverified_research_is_blocked(): void
    {
        $brief = $this->pipeline()->brief($this->task());

        $this->assertFalse(
            $brief['ready_for_generation']
        );

        $this->assertSame([], $brief['sources']);

        $this->expectException(RuntimeException::class);

        $this->pipeline()->prompt($brief);
    }

    public function test_verified_source_requires_evidence(): void
    {
        $task = $this->task();

        $task['research']['source_candidates'][0]
            ['verified'] = true;

        $brief = $this->pipeline()->brief($task);

        $this->assertSame([], $brief['sources']);
    }

    public function test_thin_content_is_flagged(): void
    {
        $result = $this->pipeline()->inspect(
            $this->draft(),
            [],
            $this->pipeline()->brief($this->task())
        );

        $this->assertContains(
            'thin_content_review',
            $result['issues']
        );

        $this->assertFalse(
            $result['automatic_publish_allowed']
        );
    }

    public function test_unsafe_markup_is_flagged(): void
    {
        $draft = $this->draft();

        $draft['sections'][0][1] =
            '<script>alert(1)</script>';

        $result = $this->pipeline()->inspect(
            $draft, [], []
        );

        $this->assertContains(
            'unsafe_markup',
            $result['issues']
        );
    }

    public function test_unsupported_guarantee_is_flagged(): void
    {
        $draft = $this->draft();

        $draft['sections'][0][1] =
            'Cam kết lên top Google.';

        $result = $this->pipeline()->inspect(
            $draft, [], []
        );

        $this->assertContains(
            'unsupported_guarantee',
            $result['issues']
        );
    }

    public function test_existing_slug_is_blocked(): void
    {
        $result = $this->pipeline()->inspect(
            $this->draft(),
            [[
                'slug' => 'instagram-marketing',
                'title' => 'Instagram marketing',
            ]],
            []
        );

        $this->assertContains(
            'existing_slug',
            $result['issues']
        );

        $this->assertContains(
            'content_overlap_review',
            $result['issues']
        );
    }

    public function test_reserved_slug_is_blocked(): void
    {
        $draft = $this->draft();
        $draft['title'] = 'Instagram';

        $result = $this->pipeline()->inspect(
            $draft, [], []
        );

        $this->assertContains(
            'reserved_slug',
            $result['issues']
        );
    }

    public function test_unverified_claim_is_flagged(): void
    {
        $draft = $this->draft();

        $draft['claims'] = [[
            'Unsupported claim',
            'https://example.com/',
        ]];

        $result = $this->pipeline()->inspect(
            $draft, [], []
        );

        $this->assertContains(
            'unsupported_claim_source',
            $result['issues']
        );
    }

    public function test_invalid_section_is_flagged(): void
    {
        $draft = $this->draft();
        $draft['sections'][0] = ['Invalid'];

        $result = $this->pipeline()->inspect(
            $draft, [], []
        );

        $this->assertContains(
            'invalid_section',
            $result['issues']
        );
    }

    public function test_topic_hub_is_suggested(): void
    {
        $result = $this->pipeline()->links(
            'Instagram marketing',
            []
        );

        $this->assertSame(
            '/instagram',
            $result['suggestions'][0]['path']
        );

        $this->assertFalse($result['applied']);
    }

    public function test_publication_always_held(): void
    {
        $result = $this->pipeline()->publicationPlan([
            'slug' => 'example',
            'issues' => [],
            'structural_checks_passed' => true,
            'automatic_publish_allowed' => true,
        ]);

        $this->assertSame('held', $result['status']);
        $this->assertFalse($result['database_write']);
        $this->assertFalse(
            $result['automatic_publish_allowed']
        );
    }
}
