<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SeoAuthorityIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private array $catalog = [];

    protected function beforeRefreshingDatabase()
    {
        if (
            config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException(
                'SEO Authority tests require in-memory SQLite.'
            );
        }
    }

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

        config([
            'seo.publication_enabled' => true,
            'seo.site_url' => 'https://noscam.vn',
        ]);

        $path = dirname(__DIR__)
            .'/Fixtures/seo-authority-catalog.json';

        $this->assertFileExists($path);

        $this->catalog = json_decode(
            file_get_contents($path),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertCount(41, $this->catalog);

        foreach ($this->catalog as $row) {

            foreach (['sections', 'faq', 'keywords'] as $field) {

                if (isset($row[$field])
                    && !is_string($row[$field])) {

                    $row[$field] = json_encode(
                        $row[$field],
                        JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                        | JSON_THROW_ON_ERROR
                    );
                }
            }

            DB::table('seo_articles')->insert($row);
        }
    }

    private function publishedRows(): array
    {
        return array_values(array_filter(
            $this->catalog,
            fn ($row) => $row['status'] === 'published'
        ));
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();

        $previous = libxml_use_internal_errors(true);

        try {
            $dom->loadHTML(
                '<?xml encoding="UTF-8">'.$html
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($dom);
    }

    public function test_all_published_articles_have_visible_authority_content(): void
    {
        $published = $this->publishedRows();

        $this->assertCount(39, $published);

        $slugs = array_column($published, 'slug');

        $incoming = [];

        $topicLinks = 0;

        $report = [];

        foreach ($published as $row) {

            $slug = $row['slug'];

            $response = $this->get(
                'https://noscam.vn/'.$slug
            );

            $response->assertOk();

            $xpath = $this->xpath(
                $response->getContent()
            );

            $this->assertSame(
                1,
                $xpath->query('//h1')->length,
                $slug
            );

            $this->assertSame(
                1,
                $xpath->query('//title')->length,
                $slug
            );

            $authority = $xpath->query(
                '//*[@data-seo-authority="v6"]'
            );

            $this->assertSame(
                1,
                $authority->length,
                $slug
            );

            $summary = $xpath->query(
                '//*[@data-seo-answer-summary]'
            );

            $this->assertSame(
                1,
                $summary->length,
                $slug
            );

            $this->assertSame(
                trim($row['description']),
                trim($summary->item(0)->textContent),
                $slug
            );

            $notice = $xpath->query(
                '//*[@data-seo-service-notice]'
            );

            $this->assertSame(
                1,
                $notice->length,
                $slug
            );

            $noticeText = trim(
                $notice->item(0)->textContent
            );

            $expected = match (true) {

                str_starts_with($slug, 'tang-') =>
                    'vi phạm chính sách',

                str_starts_with($slug, 'report-') =>
                    'Không báo cáo sai sự thật',

                $slug === 'dich-vu-sms' =>
                    'tin nhắn rác',

                $slug === 'dich-vu-dang-bao' =>
                    'Liên kết trả phí',

                default =>
                    'mã OTP',
            };

            $this->assertStringContainsString(
                $expected,
                $noticeText,
                $slug
            );

            $publisher = $xpath->query(
                '//*[@data-seo-publisher]'
            );

            $this->assertSame(
                1,
                $publisher->length,
                $slug
            );

            $this->assertStringContainsString(
                'NoScam.vn',
                $publisher->item(0)->textContent
            );

            foreach (['/about', '/guide'] as $href) {

                $this->assertSame(
                    1,
                    $xpath->query(
                        './/a[@href="'.$href.'"]',
                        $authority->item(0)
                    )->length,
                    $slug
                );
            }

            $canonical = $xpath->query(
                '//link[@rel="canonical"]'
            );

            $this->assertSame(
                1,
                $canonical->length,
                $slug
            );

            $this->assertSame(
                'https://noscam.vn/'.$slug,
                $canonical->item(0)->getAttribute('href')
            );

            $schemas = $xpath->query(
                '//script[@type="application/ld+json"]'
            );

            $this->assertGreaterThan(
                0,
                $schemas->length,
                $slug
            );

            foreach ($schemas as $schema) {

                $this->assertIsArray(
                    json_decode(
                        $schema->textContent,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    )
                );
            }

            $links = $xpath->query(
                '//a[@data-seo-topic-link]'
            );

            $this->assertGreaterThan(
                0,
                $links->length,
                $slug
            );

            $seen = [];

            foreach ($links as $link) {

                $target = $link->getAttribute(
                    'data-seo-topic-link'
                );

                $this->assertContains(
                    $target,
                    $slugs
                );

                $this->assertNotSame(
                    $slug,
                    $target
                );

                $this->assertNotContains(
                    $target,
                    $seen
                );

                $this->assertSame(
                    '/'.$target,
                    $link->getAttribute('href')
                );

                $seen[] = $target;

                $incoming[$target] = true;

                $topicLinks++;
            }

            $cta = $xpath->query(
                '//a[@data-seo-cta and @data-seo-position]'
            );

            $this->assertGreaterThan(
                0,
                $cta->length,
                $slug
            );

            $report[] = [
                'slug' => $slug,
                'authority' => true,
                'summary' => true,
                'notice' => true,
                'publisher' => true,
                'canonical' => true,
                'topic_links' => $links->length,
                'cta_links' => $cta->length,
            ];

            echo "PASS: {$slug}"
                ." | authority=1"
                ." | links={$links->length}"
                ." | CTA={$cta->length}\n";
        }

        $this->assertCount(39, $incoming);

        $this->assertSame(151, $topicLinks);

        $audit = getenv('SEO_AUDIT');

        if (is_string($audit) && $audit !== '') {
            file_put_contents(
                $audit
                    .'/authority-acceptance.json',
                json_encode([
                    'status' => 'PASS',
                    'articles' => $report,
                    'published' => 39,
                    'incoming_coverage' => 39,
                    'topic_links' => 151,
                ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
            );
        }
    }

    public function test_discovery_contains_exact_published_catalog(): void
    {
        $response = $this->get('/llms.txt');

        $response->assertOk();

        $this->assertStringStartsWith(
            'text/plain',
            $response->headers->get('Content-Type')
        );

        $text = $response->getContent();

        $this->assertStringStartsWith(
            '# NoScam.vn',
            $text
        );

        $this->assertStringContainsString(
            'robots.txt',
            $text
        );

        preg_match_all(
            '~\]\(https://noscam\.vn/([a-z0-9-]+)\)~',
            $text,
            $matches
        );

        $expected = array_column(
            $this->publishedRows(),
            'slug'
        );

        $actual = array_values(array_intersect(
            $matches[1],
            $expected
        ));

        sort($expected);
        sort($actual);

        $this->assertSame($expected, $actual);

        $this->assertCount(39, $actual);

        foreach ($this->catalog as $row) {

            if ($row['status'] === 'draft') {

                $this->assertStringNotContainsString(
                    'https://noscam.vn/'.$row['slug'].')',
                    $text
                );
            }
        }

        $this->assertStringNotContainsString(
            '/admin/',
            $text
        );

        $this->assertStringNotContainsString(
            '/api/',
            $text
        );

        $this->assertStringNotContainsString(
            '/wallet',
            $text
        );

        echo "Discovery catalog: 39/39 PASS\n";
    }

    public function test_future_articles_are_excluded(): void
    {
        $slug = $this->publishedRows()[0]['slug'];

        DB::table('seo_articles')
            ->where('slug', $slug)
            ->update([
                'published_at' => now()->addDay(),
            ]);

        $response = $this->get('/llms.txt');

        $response->assertOk();

        $this->assertStringNotContainsString(
            'https://noscam.vn/'.$slug.')',
            $response->getContent()
        );

        $this->get('/'.$slug)->assertNotFound();
    }

    public function test_discovery_respects_publication_switch(): void
    {
        config(['seo.publication_enabled' => false]);

        $this->get('/llms.txt')->assertNotFound();
    }

    public function test_discovery_updates_after_unpublishing(): void
    {
        $slug = $this->publishedRows()[0]['slug'];

        DB::table('seo_articles')
            ->where('slug', $slug)
            ->update(['status' => 'draft']);

        $response = $this->get('/llms.txt');

        $response->assertOk();

        $this->assertStringNotContainsString(
            'https://noscam.vn/'.$slug.')',
            $response->getContent()
        );
    }

    public function test_drafts_remain_unavailable(): void
    {
        foreach ($this->catalog as $row) {

            if ($row['status'] === 'draft') {

                $this->get(
                    '/'.$row['slug']
                )->assertNotFound();
            }
        }

        $this->get(
            '/noscam-unknown-seo-test'
        )->assertNotFound();
    }

    public function test_sitemap_preserves_catalog(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();

        $xml = simplexml_load_string(
            $response->getContent()
        );

        $this->assertNotFalse($xml);

        $locations = [];

        foreach ($xml->url as $url) {

            $locations[] = (string) $url->loc;
        }

        // Public pages, free tools and topic hubs.
        $expectedPaths = [
            '/',
            '/about',
            '/alerts',
            '/blog',
            '/checklist-mua-hang-online',
            '/checklist-xu-ly-lua-dao',
            '/chong-lua-dao',
            '/community',
            '/cong-cu',
            '/facebook',
            '/guide',
            '/instagram',
            '/kiem-tra-bao-mat-tai-khoan',
            '/kiem-tra-rui-ro-giao-dich',
            '/mediators',
            '/report',
            '/search',
            '/social-services',
            '/tiktok',
            '/tinh-tang-truong-follower',
            '/tinh-ty-le-tuong-tac',
        ];

        $expectedLocations = array_map(
            fn ($path) => 'https://noscam.vn'.$path,
            $expectedPaths
        );

        foreach ($this->publishedRows() as $row) {
            $expectedLocations[] =
                'https://noscam.vn/'.$row['slug'];
        }

        $this->assertCount(21, $expectedPaths);

        $this->assertCount(39, $this->publishedRows());

        $this->assertCount(
            count($expectedLocations),
            $locations
        );

        $this->assertCount(
            count($expectedLocations),
            array_unique($locations)
        );

        $this->assertEqualsCanonicalizing(
            $expectedLocations,
            $locations
        );

        foreach ($this->catalog as $row) {

            $url = 'https://noscam.vn/'.$row['slug'];

            if ($row['status'] === 'published') {

                $this->assertContains(
                    $url,
                    $locations
                );

            } else {

                $this->assertNotContains(
                    $url,
                    $locations
                );
            }
        }
    }

    public function test_discovery_metadata_cannot_inject_new_lines(): void
    {
        $slug = $this->publishedRows()[0]['slug'];

        DB::table('seo_articles')
            ->where('slug', $slug)
            ->update([
                'heading' =>
                    "Heading\n## Injected heading",

                'description' =>
                    "Description\n- Injected entry",
            ]);

        $response = $this->get('/llms.txt');

        $response->assertOk();

        $text = $response->getContent();

        $this->assertStringNotContainsString(
            "\n## Injected heading",
            $text
        );

        $this->assertStringNotContainsString(
            "\n- Injected entry",
            $text
        );
    }
}
