<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\SeoArticle;
use Database\Seeders\SeoArticleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSeoArticleTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );
    }

    private function payload(): array
    {
        return [
            'slug' => 'bai-viet-kiem-thu',
            'heading' => 'Bài viết kiểm thử',
            'title' => 'Bài viết kiểm thử | NoScam.vn',
            'description' => 'Nội dung kiểm thử SEO.',
            'category' => 'blog',
            'keywords' => 'seo',
            'sections' => [['Tiêu đề', 'Nội dung']],
            'faq' => [['Câu hỏi', 'Trả lời']],
        ];
    }

    public function test_guest_is_denied(): void
    {
        $this->getJson('/api/admin/seo/articles')
            ->assertUnauthorized();
    }

    public function test_moderator_is_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'moderator'])
        );

        $this->getJson('/api/admin/seo/articles')
            ->assertForbidden();

        $this->postJson('/api/admin/seo/articles', $this->payload())
            ->assertForbidden();
    }

    public function test_customer_is_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'customer'])
        );

        $this->getJson('/api/admin/seo/articles')
            ->assertForbidden();
    }

    public function test_import_is_idempotent_and_draft_only(): void
    {
        $this->seed(SeoArticleSeeder::class);
        $this->seed(SeoArticleSeeder::class);

        $this->assertDatabaseCount('seo_articles', 24);

        $this->assertSame(
            24,
            SeoArticle::where('status', 'draft')->count()
        );

        $this->assertSame(
            0,
            SeoArticle::whereNotNull('published_at')->count()
        );
    }

    public function test_admin_can_manage_drafts(): void
    {
        $this->admin();

        $payload = $this->payload();

        $id = $this->postJson('/api/admin/seo/articles', [
            ...$payload,
            'status' => 'published',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->json('data.id');

        $url = '/api/admin/seo/articles/'.$id;

        $this->getJson($url)->assertOk();

        $this->getJson('/api/admin/seo/articles?q=kiem-thu')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->putJson($url, [
            ...$payload,
            'heading' => 'Đã cập nhật',
            'version' => 1,
        ])->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->putJson($url, [
            ...$payload,
            'version' => 1,
        ])->assertStatus(409);

        $this->deleteJson($url, ['version' => 1])
            ->assertStatus(409);

        $this->deleteJson($url, ['version' => 2])
            ->assertOk();

        $this->assertDatabaseMissing('seo_articles', ['id' => $id]);
    }

    public function test_invalid_and_reserved_slugs_are_rejected(): void
    {
        $this->admin();

        foreach (['admin', 'wallet', '../test', 'a/b'] as $slug) {
            $this->postJson('/api/admin/seo/articles', [
                ...$this->payload(),
                'slug' => $slug,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('slug');
        }
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        $this->admin();

        $this->postJson('/api/admin/seo/articles', $this->payload())
            ->assertCreated();

        $this->postJson('/api/admin/seo/articles', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_import_does_not_overwrite_existing_edits(): void
    {
        $this->seed(SeoArticleSeeder::class);

        $article = SeoArticle::firstOrFail();
        $article->update(['heading' => 'Nội dung đã chỉnh sửa']);

        $this->seed(SeoArticleSeeder::class);

        $this->assertSame(
            'Nội dung đã chỉnh sửa',
            $article->fresh()->heading
        );
    }

    public function test_publication_is_disabled_by_default(): void
    {
        $this->admin();

        config(['seo.publication_enabled' => false]);

        $article = SeoArticle::create([
            ...$this->payload(),
            'status' => 'draft',
            'version' => 1,
        ]);

        $this->postJson(
            '/api/admin/seo/articles/'.$article->id.'/publish',
            ['version' => 1]
        )->assertStatus(503);

        $this->assertSame(
            'draft',
            $article->fresh()->status
        );
    }

    public function test_admin_can_publish_and_unpublish(): void
    {
        $this->admin();

        config(['seo.publication_enabled' => true]);

        $article = SeoArticle::create([
            ...$this->payload(),
            'status' => 'draft',
            'version' => 1,
        ]);

        $url = '/api/admin/seo/articles/'.$article->id;

        $this->postJson($url.'/publish', ['version' => 1])
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.version', 2);

        $this->assertNotNull(
            $article->fresh()->published_at
        );

        $this->putJson($url, [
            ...$this->payload(),
            'slug' => 'url-khong-duoc-doi',
            'version' => 2,
        ])->assertStatus(409);

        $this->deleteJson($url, ['version' => 2])
            ->assertStatus(409);

        $this->postJson($url.'/unpublish', ['version' => 1])
            ->assertStatus(409);

        $this->postJson($url.'/unpublish', ['version' => 2])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.version', 3);

        $this->assertNull(
            $article->fresh()->published_at
        );
    }

    public function test_moderator_cannot_publish(): void
    {
        config(['seo.publication_enabled' => true]);

        $article = SeoArticle::create([
            ...$this->payload(),
            'status' => 'draft',
            'version' => 1,
        ]);

        Sanctum::actingAs(
            User::factory()->create(['role' => 'moderator'])
        );

        $this->postJson(
            '/api/admin/seo/articles/'.$article->id.'/publish',
            ['version' => 1]
        )->assertForbidden();

        $this->postJson(
            '/api/admin/seo/articles/'.$article->id.'/unpublish',
            ['version' => 1]
        )->assertForbidden();

        $this->assertSame(
            'draft',
            $article->fresh()->status
        );
    }


    public function test_published_article_can_be_updated_without_unpublishing(): void
    {
        $this->admin();

        config(['seo.publication_enabled' => true]);

        $article = SeoArticle::create([
            ...$this->payload(),
            'status' => 'draft',
            'version' => 1,
        ]);

        $url = '/api/admin/seo/articles/'.$article->id;

        $this->postJson($url.'/publish', ['version' => 1])
            ->assertOk();

        $firstPublished = $article->fresh()->first_published_at;

        $this->assertNotNull($firstPublished);

        $this->putJson($url, [
            ...$this->payload(),
            'heading' => 'Nội dung SEO mới',
            'version' => 2,
        ])->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.version', 3);

        $this->get('/'.$article->slug)
            ->assertOk()
            ->assertSee('Nội dung SEO mới');

        $this->postJson($url.'/unpublish', ['version' => 3])
            ->assertOk();

        $this->putJson($url, [
            ...$this->payload(),
            'slug' => 'url-moi',
            'version' => 4,
        ])->assertStatus(409);

        $this->deleteJson($url, ['version' => 4])
            ->assertStatus(409);

        $this->postJson($url.'/publish', ['version' => 4])
            ->assertOk();

        $this->assertTrue(
            $firstPublished->equalTo(
                $article->fresh()->first_published_at
            )
        );
    }

    public function test_import_does_not_restore_deleted_articles(): void
    {
        $this->seed(SeoArticleSeeder::class);

        $article = SeoArticle::firstOrFail();
        $slug = $article->slug;
        $article->delete();

        $this->seed(SeoArticleSeeder::class);

        $this->assertDatabaseCount('seo_articles', 23);

        $this->assertDatabaseMissing('seo_articles', [
            'slug' => $slug,
        ]);
    }

}
