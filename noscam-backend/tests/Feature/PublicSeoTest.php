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


    public function test_blog_has_collection_schema(): void
    {
        $this->article([
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->get('/blog')
            ->assertOk()
            ->assertSee('CollectionPage')
            ->assertSee('ItemList')
            ->assertSee('property="og:title"', false)
            ->assertSee('https://noscam.vn/blog');
    }

    public function test_seo_pricing_excludes_unmapped_services(): void
    {
        $this->article([
            'slug' => 'tang-follow-facebook',
            'category' => 'social',
            'status' => 'published',
            'published_at' => now(),
        ]);

        \App\Models\SocialService::create([
            'code' => 'SEO-UNMAPPED-TEST',
            'platform' => 'facebook',
            'category' => 'follow',
            'name' => 'SEO Unmapped Private Test',
            'description' => 'Test service',
            'min_quantity' => 10,
            'max_quantity' => 1000,
            'sell_price_per_1000' => 12345,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->get('/tang-follow-facebook')
            ->assertOk()
            ->assertDontSee('SEO Unmapped Private Test')
            ->assertSee(
                'https://noscam.vn/tang-follow-facebook'
            );
    }

    public function test_seo_pricing_does_not_appear_on_guides(): void
    {
        $this->article([
            'slug' => 'bao-mat-tai-khoan',
            'category' => 'guide',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->get('/bao-mat-tai-khoan')
            ->assertOk()
            ->assertDontSee('class="seo-pricing"', false);
    }

    public function test_seo_breadcrumb_contains_blog(): void
    {
        $this->article([
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->get('/seo-public-test')
            ->assertOk()
            ->assertSee('BreadcrumbList')
            ->assertSee('https://noscam.vn/blog');
    }


    public function test_seo_pricing_tracks_public_service_lifecycle(): void
    {
        \Illuminate\Support\Facades\Http::fake();

        $this->article([
            'slug' => 'tang-follow-facebook',
            'category' => 'social',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $provider = \App\Models\SocialProvider::create([
            'name' => 'SEO Private Provider Test',
            'slug' => 'seo-private-provider-test',
            'driver' => 'bufflikenhanh_v2',
            'api_url' => 'https://example.com/api/v2',
            'api_key' => 'seo-private-api-key-test',
            'status' => 'active',
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
        ]);

        $service = \App\Models\SocialService::create([
            'code' => 'SEO-FB-FOLLOW-TEST',
            'platform' => 'facebook',
            'category' => 'follow',
            'name' => 'SEO Facebook Public Package',
            'sell_price_per_1000' => 123456,
            'min_quantity' => 50,
            'max_quantity' => 10000,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $mapping = \App\Models\SocialProviderService::create([
            'social_provider_id' => $provider->id,
            'social_service_id' => $service->id,
            'provider_service_id' => '501',
            'provider_service_name' => 'SEO Private Mapping Test',
            'cost_price_per_1000' => 98765,
            'min_quantity' => 50,
            'max_quantity' => 10000,
            'is_active' => true,
            'provider_availability' => 'available',
        ]);

        $url = '/tang-follow-facebook';

        $this->get($url)
            ->assertOk()
            ->assertSee('class="seo-price-table"', false)
            ->assertSee('SEO Facebook Public Package')
            ->assertSee('123.456')
            ->assertDontSee('98.765')
            ->assertDontSee('98765')
            ->assertDontSee('SEO Private Provider Test')
            ->assertDontSee('SEO Private Mapping Test')
            ->assertDontSee('seo-private-api-key-test');

        $service->update([
            'sell_price_per_1000' => 234567,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('234.567')
            ->assertDontSee('123.456');

        $service->update(['is_active' => false]);

        $this->get($url)
            ->assertOk()
            ->assertDontSee('SEO Facebook Public Package');

        $service->update(['is_active' => true]);

        $mapping->update(['is_active' => false]);

        $this->get($url)
            ->assertOk()
            ->assertDontSee('SEO Facebook Public Package');

        $mapping->update(['is_active' => true]);

        $provider->update(['status' => 'inactive']);

        $this->get($url)
            ->assertOk()
            ->assertDontSee('SEO Facebook Public Package');

        $provider->update(['status' => 'active']);

        $service->update(['platform' => 'tiktok']);

        $this->get($url)
            ->assertOk()
            ->assertDontSee('SEO Facebook Public Package');

        $service->update([
            'platform' => 'facebook',
            'category' => 'like',
        ]);

        $this->get($url)
            ->assertOk()
            ->assertDontSee('SEO Facebook Public Package');

        $service->update([
            'category' => 'follow',
            'sell_price_per_1000' => 0,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertDontSee('SEO Facebook Public Package');

        $service->update([
            'sell_price_per_1000' => 234567,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('SEO Facebook Public Package')
            ->assertSee('234.567');

        \Illuminate\Support\Facades\Http::assertNothingSent();
    }


    public function test_related_articles_prioritize_topic_cluster(): void
    {
        $article = $this->article([
            'slug' => 'tang-follow-facebook',
            'category' => 'social',
            'status' => 'published',
            'published_at' => now(),
        ]);

        foreach ([
            'tang-like-facebook' => 'social',
            'tang-view-facebook' => 'social',
            'mo-khoa-facebook' => 'guide',
            'tang-follow' => 'social',
        ] as $slug => $category) {
            $this->article([
                'slug' => $slug,
                'category' => $category,
                'status' => 'published',
                'published_at' => now()->subDays(2),
            ]);
        }

        $this->article([
            'slug' => 'lay-lai-facebook-bi-hack',
            'category' => 'guide',
            'status' => 'draft',
        ]);

        $this->article([
            'slug' => 'report-facebook',
            'category' => 'guide',
            'status' => 'published',
            'published_at' => now()->addDay(),
        ]);

        for ($i = 1; $i <= 10; $i++) {
            $this->article([
                'slug' => 'seo-other-'.$i,
                'category' => 'social',
                'status' => 'published',
                'published_at' => now(),
            ]);
        }

        $response = $this->get('/tang-follow-facebook');

        $response->assertOk()
            ->assertSeeInOrder([
                'href="/tang-like-facebook"',
                'href="/tang-view-facebook"',
                'href="/mo-khoa-facebook"',
                'href="/tang-follow"',
            ], false)
            ->assertDontSee(
                'href="/lay-lai-facebook-bi-hack"',
                false
            )
            ->assertDontSee(
                'href="/report-facebook"',
                false
            );

        $related = $response->viewData('related');

        $this->assertCount(8, $related);

        $this->assertCount(
            8,
            $related->pluck('slug')->unique()
        );

        $this->assertFalse(
            $related->contains('slug', $article->slug)
        );
    }


    public function test_custom_service_seo_pricing(): void
    {
        \Illuminate\Support\Facades\Http::fake();

        foreach ([
            'dich-vu-dang-bao',
            'dich-vu-sms',
        ] as $slug) {
            $this->article([
                'slug' => $slug,
                'category' => 'social',
                'status' => 'published',
                'published_at' => now(),
            ]);
        }

        $news = \App\Models\CustomService::create([
            'code' => 'SEO-NEWS-TEST',
            'platform' => 'news',
            'name' => 'SEO News Public Test',
            'website_domain' => 'example.com',
            'cost_price' => 1234567,
            'sell_price' => 2500000,
            'min_quantity' => 1,
            'max_quantity' => 1,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $sms = \App\Models\CustomService::create([
            'code' => 'SEO-SMS-TEST',
            'platform' => 'sms',
            'name' => 'SEO SMS Public Test',
            'cost_price' => 23456,
            'sell_price' => 50000,
            'min_quantity' => 1,
            'max_quantity' => 1,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        for ($i = 1; $i <= 33; $i++) {
            \App\Models\CustomService::create([
                'code' => 'SEO-NEWS-EXTRA-'.$i,
                'platform' => 'news',
                'name' => 'SEO Extra News '.$i,
                'website_domain' => 'news'.$i.'.example.com',
                'cost_price' => 0,
                'sell_price' => 2500000,
                'min_quantity' => 1,
                'max_quantity' => 1,
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }

        $response = $this->get('/dich-vu-dang-bao');

        $response->assertOk()
            ->assertSee('SEO News Public Test')
            ->assertSee('SEO Extra News 33')
            ->assertSee('example.com')
            ->assertSee('2.500.000')
            ->assertSee('Giá / bài')
            ->assertSee('/social-services?platform=news')
            ->assertDontSee('1.234.567')
            ->assertDontSee('1234567')
            ->assertDontSee('SEO SMS Public Test');

        $this->assertCount(
            34,
            $response->viewData('customPrices')
        );

        $this->get('/dich-vu-sms')
            ->assertOk()
            ->assertSee('SEO SMS Public Test')
            ->assertSee('50.000')
            ->assertSee('Giá / gói')
            ->assertSee('/social-services?platform=sms')
            ->assertDontSee('23.456')
            ->assertDontSee('SEO News Public Test');

        $news->update(['sell_price' => 3000000]);

        $this->get('/dich-vu-dang-bao')
            ->assertOk()
            ->assertSee('3.000.000');

        $news->update(['is_active' => false]);

        $this->get('/dich-vu-dang-bao')
            ->assertOk()
            ->assertDontSee('SEO News Public Test');

        $news->update(['is_active' => true]);
        $news->delete();

        $this->get('/dich-vu-dang-bao')
            ->assertOk()
            ->assertDontSee('SEO News Public Test');

        $sms->update(['is_active' => false]);

        $this->get('/dich-vu-sms')
            ->assertOk()
            ->assertDontSee('SEO SMS Public Test')
            ->assertDontSee('id="bang-gia-custom"', false);

        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

}
