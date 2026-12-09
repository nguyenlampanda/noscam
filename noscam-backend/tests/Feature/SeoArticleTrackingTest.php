<?php

namespace Tests\Feature;

use App\Models\SeoArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoArticleTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function article(
        string $slug,
        string $status = 'published'
    ): void {
        SeoArticle::create([
            'slug' => $slug,
            'heading' => 'Test article',
            'title' => 'Test article',
            'description' => 'Test description',
            'category' => 'social',
            'sections' => [],
            'faq' => [],
            'status' => $status,
            'published_at' => now()->subDay(),
            'version' => 1,
        ]);
    }

    private function visit(string $page, string $source)
    {
        return $this->postJson('/api/monitoring/visit', [
            'session' => (string) Str::uuid(),
            'page' => $page,
            'source' => $source,
            'event' => 'view',
        ]);
    }

    public function test_published_article_is_tracked(): void
    {
        $this->article('seo-test-article');

        $this->visit(
            '/seo-test-article',
            'google_organic'
        )->assertNoContent();

        $this->assertDatabaseHas('website_page_visits', [
            'page' => '/seo-test-article',
            'source' => 'google_organic',
            'views' => 1,
        ]);
    }

    public function test_unknown_article_is_rejected(): void
    {
        $this->visit(
            '/nonexistent-article',
            'google_organic'
        )->assertUnprocessable();

        $this->assertDatabaseCount('website_page_visits', 0);
    }

    public function test_draft_article_is_rejected(): void
    {
        $this->article('draft-test-article', 'draft');

        $this->visit(
            '/draft-test-article',
            'google_organic'
        )->assertUnprocessable();

        $this->assertDatabaseCount('website_page_visits', 0);
    }

    public function test_legacy_tracking_remains_compatible(): void
    {
        $this->visit('/article', 'google')
            ->assertNoContent();

        $this->assertDatabaseHas('website_page_visits', [
            'page' => '/article',
            'source' => 'google',
        ]);
    }

    public function test_page_length_matches_database(): void
    {
        $valid = str_repeat('a', 119);
        $invalid = str_repeat('b', 120);

        $this->article($valid);
        $this->article($invalid);

        $this->visit('/' . $valid, 'google_organic')
            ->assertNoContent();

        $this->visit('/' . $invalid, 'google_organic')
            ->assertUnprocessable();

        $this->assertDatabaseCount('website_page_visits', 1);
    }

}
