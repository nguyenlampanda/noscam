<?php

namespace Tests\Feature;

use App\Models\SeoArticle;
use App\Services\Seo\SeoTopicArchitecture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeoTopicArchitectureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'sqlite',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            ':memory:',
            DB::connection()->getDatabaseName()
        );

        config(['seo.publication_enabled' => true]);
    }

    private function createArticle(
        string $slug,
        string $status = 'published',
        $publishedAt = null
    ): SeoArticle {
        return SeoArticle::query()->create([
            'slug' => $slug,
            'heading' => 'Nội dung '.$slug,
            'title' => 'Tiêu đề '.$slug,
            'description' => 'Mô tả kiểm thử SEO '.$slug,
            'category' => 'social',
            'keywords' => $slug,
            'sections' => [
                ['Thông tin', 'Nội dung kiểm thử độc lập.'],
            ],
            'faq' => [
                ['Câu hỏi kiểm thử?', 'Câu trả lời kiểm thử.'],
            ],
            'status' => $status,
            'published_at' => $publishedAt
                ?? ($status === 'published'
                    ? now()->subDay()
                    : null),
            'version' => 1,
        ]);
    }

    public function test_all_published_topics_have_valid_links(): void
    {
        $membership = config('seo_topics.membership');

        $this->assertCount(39, $membership);

        foreach (array_keys($membership) as $slug) {
            $this->createArticle($slug);
        }

        $service = app(SeoTopicArchitecture::class);

        $incoming = [];

        foreach ($membership as $slug => $cluster) {
            $result = $service->describe($slug);

            $this->assertSame(
                $cluster,
                $result['cluster']
            );

            $this->assertNotEmpty($result['links']);

            $this->assertLessThanOrEqual(
                7,
                count($result['links'])
            );

            $seen = [];

            foreach ($result['links'] as $link) {
                $this->assertNotSame(
                    $slug,
                    $link['slug']
                );

                $this->assertArrayHasKey(
                    $link['slug'],
                    $membership
                );

                $this->assertSame(
                    '/'.$link['slug'],
                    $link['url']
                );

                $this->assertArrayNotHasKey(
                    $link['slug'],
                    $seen
                );

                $seen[$link['slug']] = true;
                $incoming[$link['slug']] = true;
            }
        }

        $this->assertCount(39, $incoming);
    }

    public function test_draft_future_and_missing_targets_are_excluded(): void
    {
        config([
            'seo_topics.links.tang-follow' => [
                'tang-follow',
                'tang-follow-facebook',
                'tang-follow-instagram',
                'tang-follow-tiktok',
                'tang-comment-youtube',
                'missing-test-article',
                'tang-follow-facebook',
            ],
        ]);

        $this->createArticle('tang-follow');

        $this->createArticle(
            'tang-follow-facebook'
        );

        $this->createArticle(
            'tang-follow-instagram',
            'draft'
        );

        $this->createArticle(
            'tang-follow-tiktok',
            'published',
            now()->addDay()
        );

        $this->createArticle(
            'tang-comment-youtube',
            'draft'
        );

        $result = app(SeoTopicArchitecture::class)
            ->describe('tang-follow');

        $this->assertSame(
            ['tang-follow-facebook'],
            array_column(
                $result['links'],
                'slug'
            )
        );
    }

    public function test_unknown_topic_returns_no_links(): void
    {
        $result = app(SeoTopicArchitecture::class)
            ->describe('unknown-test-slug');

        $this->assertNull($result['cluster']);
        $this->assertFalse($result['is_pillar']);
        $this->assertSame([], $result['links']);
    }

    public function test_topic_links_are_rendered_in_public_html(): void
    {
        $this->createArticle('tang-follow');

        $this->createArticle(
            'tang-follow-facebook'
        );

        $this->createArticle(
            'tang-follow-instagram',
            'draft'
        );

        $response = $this->get('/tang-follow');

        $response->assertOk();

        $response->assertSee(
            'data-seo-topic-cluster="social-growth"',
            false
        );

        $response->assertSee(
            'data-seo-topic-link="tang-follow-facebook"',
            false
        );

        $response->assertDontSee(
            'data-seo-topic-link="tang-follow-instagram"',
            false
        );
    }
}
