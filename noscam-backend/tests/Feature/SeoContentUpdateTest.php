<?php

namespace Tests\Feature;

use App\Models\SeoArticle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SeoContentUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function prepareArticles(): array
    {
        $rows = json_decode(
            file_get_contents(database_path(
                'seeders/data/seo-articles.json'
            )),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        foreach ($rows as $row) {
            $article = new SeoArticle();

            $article->forceFill([
                ...$row,
                'title' => 'Previous title: '.$row['slug'],
                'status' => 'published',
                'published_at' => now()->subDays(2),
                'first_published_at' => now()->subDays(5),
                'version' => 3,
            ]);

            $article->saveOrFail();
        }

        return $rows;
    }

    private function preview(): string
    {
        $this->assertSame(
            0,
            Artisan::call('seo:update-content')
        );

        $output = Artisan::output();

        $this->assertSame(
            1,
            preg_match(
                '/Fingerprint: ([a-f0-9]{64})/',
                $output,
                $matches
            )
        );

        return $matches[1];
    }

    private function snapshot(): array
    {
        return SeoArticle::query()
            ->orderBy('id')
            ->get()
            ->map(fn ($article) =>
                $article->getRawOriginal()
            )
            ->all();
    }

    public function test_preview_does_not_write_database(): void
    {
        $this->prepareArticles();

        $before = $this->snapshot();

        $this->preview();

        $this->assertSame(
            $before,
            $this->snapshot()
        );
    }

    public function test_apply_preserves_identity_and_publication(): void
    {
        $rows = $this->prepareArticles();

        $before = SeoArticle::all()->keyBy('slug');

        $fingerprint = $this->preview();

        $this->assertSame(
            0,
            Artisan::call('seo:update-content', [
                '--apply' => true,
                '--expect' => $fingerprint,
            ])
        );

        foreach ($rows as $row) {
            $article = SeoArticle::where(
                'slug',
                $row['slug']
            )->firstOrFail();

            $old = $before[$row['slug']];

            foreach ([
                'heading',
                'title',
                'description',
                'keywords',
                'sections',
                'faq',
            ] as $field) {
                $this->assertSame(
                    $row[$field],
                    $article->$field
                );
            }

            foreach ([
                'id',
                'slug',
                'category',
                'status',
                'published_at',
                'first_published_at',
                'created_at',
            ] as $field) {
                $this->assertSame(
                    $old->getRawOriginal($field),
                    $article->getRawOriginal($field)
                );
            }

            $this->assertSame(4, $article->version);
        }

        $this->assertSame(24, SeoArticle::count());

        $after = $this->snapshot();

        $fingerprint = $this->preview();

        $this->assertSame(
            0,
            Artisan::call('seo:update-content', [
                '--apply' => true,
                '--expect' => $fingerprint,
            ])
        );

        $this->assertSame(
            $after,
            $this->snapshot()
        );
    }

    public function test_stale_preview_is_rejected(): void
    {
        $this->prepareArticles();

        $fingerprint = $this->preview();

        $article = SeoArticle::firstOrFail();

        $article->title = 'Concurrent admin edit';
        $article->version++;
        $article->saveOrFail();

        $before = $this->snapshot();

        $this->assertSame(
            1,
            Artisan::call('seo:update-content', [
                '--apply' => true,
                '--expect' => $fingerprint,
            ])
        );

        $this->assertSame(
            $before,
            $this->snapshot()
        );
    }

    public function test_apply_without_preview_is_rejected(): void
    {
        $this->prepareArticles();

        $before = $this->snapshot();

        $this->assertSame(
            1,
            Artisan::call('seo:update-content', [
                '--apply' => true,
            ])
        );

        $this->assertSame(
            $before,
            $this->snapshot()
        );
    }

    public function test_missing_article_prevents_update(): void
    {
        $this->prepareArticles();

        $fingerprint = $this->preview();

        SeoArticle::firstOrFail()->delete();

        $before = $this->snapshot();

        $this->assertSame(
            1,
            Artisan::call('seo:update-content', [
                '--apply' => true,
                '--expect' => $fingerprint,
            ])
        );

        $this->assertSame(
            $before,
            $this->snapshot()
        );
    }
}
