<?php

namespace Tests\Feature;

use App\Models\SeoArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    private function article(array $overrides = []): SeoArticle
    {
        return SeoArticle::create(array_merge([
            'slug' => 'seo-public-test',
            'heading' => 'Bài viết SEO kiểm thử',
            'title' => 'Kiểm thử | NoScam.vn',
            'description' => 'Mô tả bài viết kiểm thử.',
            'category' => 'blog',
            'keywords' => 'seo',
            'sections' => [['Tiêu đề H2', 'Nội dung bài viết']],
            'faq' => [['Câu hỏi', 'Câu trả lời']],
            'status' => 'draft',
            'version' => 1,
        ], $overrides));
    }

    public function test_drafts_and_unknown_articles_are_404(): void
    {
        $this->article();

        foreach (['seo-public-test', 'missing-article'] as $slug) {
            $this->get('/'.$slug)
                ->assertNotFound()
                ->assertHeader('X-Robots-Tag', 'noindex, follow')
                ->assertSee('noindex, follow');
        }

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('seo-public-test');

        $this->get('/blog')
            ->assertOk()
            ->assertDontSee('seo-public-test');
    }

    public function test_publication_updates_html_blog_and_sitemap(): void
    {
        config(['seo.publication_enabled' => true]);

        $article = $this->article();

        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $url = '/api/admin/seo/articles/'.$article->id;

        $this->postJson($url.'/publish', ['version' => 1])
            ->assertOk();

        $this->get('/seo-public-test')
            ->assertOk()
            ->assertSee('Bài viết SEO kiểm thử')
            ->assertSee('Nội dung bài viết')
            ->assertSee('0909.172.556')
            ->assertSee('https://zalo.me/0909172556')
            ->assertSee('https://noscam.vn/seo-public-test')
            ->assertSee('application/ld+json')
            ->assertSee('index, follow');

        $this->get('/blog')
            ->assertOk()
            ->assertSee('seo-public-test');

        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('https://noscam.vn/seo-public-test');

        $xml = simplexml_load_string($response->getContent());

        $this->assertNotFalse($xml);

        $this->postJson($url.'/unpublish', ['version' => 2])
            ->assertOk();

        $this->get('/seo-public-test')
            ->assertNotFound();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('seo-public-test');

        $this->get('/blog')
            ->assertOk()
            ->assertDontSee('seo-public-test');
    }

    public function test_future_articles_are_not_public(): void
    {
        $this->article([
            'status' => 'published',
            'published_at' => now()->addDay(),
        ]);

        $this->get('/seo-public-test')
            ->assertNotFound();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('seo-public-test');
    }

    public function test_article_content_is_html_escaped(): void
    {
        $this->article([
            'status' => 'published',
            'published_at' => now(),
            'sections' => [
                ['Tiêu đề', '<script>alert(123)</script>'],
            ],
        ]);

        $this->get('/seo-public-test')
            ->assertOk()
            ->assertDontSee('<script>alert(123)</script>', false)
            ->assertSee('<script>alert(123)</script>');
    }

    public function test_empty_blog_is_not_indexable(): void
    {
        $this->get('/blog')
            ->assertOk()
            ->assertSee('noindex, follow');

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertDontSee('https://noscam.vn/blog');
    }

    public function test_invalid_blog_page_returns_404(): void
    {
        $this->get('/blog?page=99999')
            ->assertNotFound()
            ->assertHeader(
                'X-Robots-Tag',
                'noindex, follow'
            );
    }

    public function test_blog_pagination(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->article([
                'slug' => 'seo-pagination-'.$i,
                'status' => 'published',
                'published_at' => now(),
            ]);
        }

        $this->get('/blog')
            ->assertOk()
            ->assertSee('index, follow')
            ->assertSee('/blog?page=2');

        $this->get('/blog?page=2')
            ->assertOk()
            ->assertSee(
                'https://noscam.vn/blog?page=2'
            );

        $this->get('/blog?page=3')
            ->assertNotFound();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('https://noscam.vn/blog');
    }

    public function test_title_and_schema_are_escaped(): void
    {
        $payload = '</title><script>alert(456)</script>';

        $this->article([
            'title' => $payload,
            'heading' => $payload,
            'description' => $payload,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->get('/seo-public-test')
            ->assertOk()
            ->assertDontSee(
                '<script>alert(456)</script>',
                false
            );
    }

}
