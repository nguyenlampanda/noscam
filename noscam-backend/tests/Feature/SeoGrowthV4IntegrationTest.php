<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use DOMDocument;
use DOMXPath;
use Tests\TestCase;

class SeoGrowthV4IntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'sqlite',
            config('database.default')
        );

        $this->assertSame(
            ':memory:',
            config('database.connections.sqlite.database')
        );

        $this->seed(
            \Database\Seeders\SeoArticleSeeder::class
        );

        DB::table('seo_articles')->update([
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
    }

    private function xpath(string $html): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument();

            $dom->loadHTML(
                '<?xml encoding="UTF-8">'.$html,
                LIBXML_NONET
            );

            return new DOMXPath($dom);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function test_all_24_articles_render_successfully(): void
    {
        $articles = DB::table('seo_articles')->get();

        $this->assertCount(24, $articles);

        foreach ($articles as $article) {
            $response = $this->get('/'.$article->slug);

            $response->assertOk();

            $xpath = $this->xpath(
                $response->getContent()
            );

            $nodes = $xpath->query(
                '//article[@data-seo-slug="'.$article->slug.'"]'
            );

            $this->assertSame(
                1,
                $nodes->length,
                $article->slug
            );

            $this->assertSame(
                1,
                $xpath->query('//h1')->length,
                $article->slug
            );

            $canonical = $xpath->query(
                '//link[@rel="canonical"]'
            );

            $this->assertSame(
                1,
                $canonical->length,
                $article->slug
            );

            $this->assertSame(
                'https://noscam.vn/'.$article->slug,
                $canonical->item(0)->getAttribute('href'),
                $article->slug
            );

            $scripts = $xpath->query(
                '//script[contains(@src,"seo-analytics.js")]'
            );

            $this->assertGreaterThanOrEqual(
                1,
                $scripts->length,
                $article->slug
            );
        }
    }

    public function test_all_articles_have_valid_cta_markup(): void
    {
        foreach (
            DB::table('seo_articles')->get()
            as $article
        ) {
            $response = $this->get('/'.$article->slug);

            $response->assertOk();

            $xpath = $this->xpath(
                $response->getContent()
            );

            $ctas = $xpath->query(
                '//article[@data-seo-slug]//a[@data-seo-cta]'
            );

            $this->assertGreaterThanOrEqual(
                2,
                $ctas->length,
                $article->slug
            );

            $types = [];

            foreach ($ctas as $cta) {
                $type = $cta->getAttribute('data-seo-cta');

                $position = $cta->getAttribute(
                    'data-seo-position'
                );

                $href = $cta->getAttribute('href');

                $types[] = $type;

                $this->assertContains(
                    $type,
                    ['service', 'zalo', 'phone']
                );

                $this->assertContains(
                    $position,
                    ['top', 'pricing', 'bottom']
                );

                if ($type === 'zalo') {
                    $this->assertStringContainsString(
                        'zalo.me/0909172556',
                        $href
                    );
                }

                if ($type === 'phone') {
                    $this->assertSame(
                        'tel:0909172556',
                        $href
                    );
                }

                if ($type === 'service') {
                    $this->assertNotSame(
                        'guide',
                        $article->category
                    );

                    $expected = $article->category === 'digital'
                        ? '/digital-services'
                        : '/social-services';

                    $this->assertSame(
                        $expected,
                        parse_url($href, PHP_URL_PATH)
                    );
                }
            }

            $this->assertContains(
                'zalo',
                $types,
                $article->slug
            );

            $this->assertContains(
                'phone',
                $types,
                $article->slug
            );

            if ($article->category !== 'guide') {
                $this->assertContains(
                    'service',
                    $types,
                    $article->slug
                );
            }
        }
    }

    public function test_digital_articles_have_correct_service_filters(): void
    {
        foreach ([
            'dich-vu-sms' => 'sms',
            'dich-vu-dang-bao' => 'news',
        ] as $slug => $platform) {
            $response = $this->get('/'.$slug);

            $response->assertOk();

            $xpath = $this->xpath(
                $response->getContent()
            );

            $links = $xpath->query(
                '//article//a[@data-seo-cta="service"]'
            );

            $this->assertGreaterThan(
                0,
                $links->length
            );

            foreach ($links as $link) {
                $href = $link->getAttribute('href');

                $this->assertSame(
                    '/digital-services',
                    parse_url($href, PHP_URL_PATH)
                );

                parse_str(
                    parse_url($href, PHP_URL_QUERY) ?? '',
                    $query
                );

                $this->assertSame(
                    $platform,
                    $query['platform'] ?? null
                );
            }
        }
    }

    public function test_related_articles_respect_publication(): void
    {
        $controller = app(
            \App\Http\Controllers\Api\PublicSeoController::class
        );

        $method = new \ReflectionMethod(
            $controller,
            'relatedArticles'
        );

        $articles = \App\Models\SeoArticle::query()->get();

        $this->assertCount(24, $articles);

        foreach ($articles as $article) {
            $related = $method->invoke(
                $controller,
                $article
            );

            $slugs = $related->pluck('slug')->all();

            $this->assertNotEmpty(
                $slugs,
                $article->slug
            );

            $this->assertLessThanOrEqual(
                8,
                count($slugs)
            );

            $this->assertNotContains(
                $article->slug,
                $slugs
            );

            $this->assertSame(
                count($slugs),
                count(array_unique($slugs))
            );

            foreach ($slugs as $slug) {
                $this->assertDatabaseHas(
                    'seo_articles',
                    [
                        'slug' => $slug,
                        'status' => 'published',
                    ]
                );
            }
        }

        DB::table('seo_articles')
            ->where('slug', 'tang-follow-facebook')
            ->update(['status' => 'draft']);

        DB::table('seo_articles')
            ->where('slug', 'tang-follow-tiktok')
            ->update([
                'published_at' => now()->addDay(),
            ]);

        $article = \App\Models\SeoArticle::query()
            ->where('slug', 'tang-follow')
            ->firstOrFail();

        $related = $method->invoke(
            $controller,
            $article
        )->pluck('slug')->all();

        $this->assertNotContains(
            'tang-follow-facebook',
            $related
        );

        $this->assertNotContains(
            'tang-follow-tiktok',
            $related
        );
    }

    public function test_prune_removes_only_expired_cta_events(): void
    {
        foreach ([31, 29, 1] as $age) {
            DB::table('seo_cta_events')->insert([
                'event_hash' => hash(
                    'sha256',
                    (string) Str::uuid()
                ),
                'session_hash' => hash(
                    'sha256',
                    (string) Str::uuid()
                ),
                'page' => '/tang-follow-instagram',
                'source' => 'google_organic',
                'cta' => 'zalo',
                'position' => 'bottom',
                'created_at' => now()->subDays($age),
            ]);
        }

        $this->assertDatabaseCount(
            'seo_cta_events',
            3
        );

        $this->artisan('monitoring:prune-visits')
            ->assertSuccessful();

        $this->assertDatabaseCount(
            'seo_cta_events',
            2
        );

        $this->assertSame(
            0,
            DB::table('seo_cta_events')
                ->where(
                    'created_at',
                    '<',
                    now()->subDays(30)
                )
                ->count()
        );
    }
}
