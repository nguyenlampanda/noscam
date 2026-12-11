<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SeoArticle;
use App\Models\SocialService;
use App\Models\CustomService;

class PublicSeoController extends Controller
{
    private function published()
    {
        return SeoArticle::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    private function site(): string
    {
        return rtrim(config('seo.site_url'), '/');
    }

    private function html(string $view, array $data, int $status = 200)
    {
        return response()
            ->view($view, $data, $status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store');
    }

    private function socialPrices(
        string $slug,
        array $filters
    ) {
        $query = SocialService::query()
            ->where('is_active', true)
            ->whereNotNull('sell_price_per_1000')
            ->where('sell_price_per_1000', '>', 0)
            ->whereHas('providerServices', function ($q) {
                $q->where('is_active', true)
                    ->whereHas('provider', function ($provider) {
                        $provider->where('status', 'active');
                    });
            });

        if ($slug === 'tang-follow') {
            $query->where('category', 'follow');
        } elseif (
            isset($filters[$slug]) &&
            $slug !== 'dich-vu-sms'
        ) {
            [$platform, $category] = $filters[$slug];

            $query->where('platform', $platform)
                ->where('category', $category);
        } else {
            return collect();
        }

        return $query
            ->orderBy('sell_price_per_1000')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(30)
            ->get([
                'name',
                'platform',
                'category',
                'min_quantity',
                'max_quantity',
                'sell_price_per_1000',
            ]);
    }

    private function relatedArticles(SeoArticle $article)
    {
        $groups = [
            'facebook' => [
                'tang-follow-facebook',
                'tang-like-facebook',
                'tang-view-facebook',
                'mo-khoa-facebook',
                'lay-lai-facebook-bi-hack',
                'report-facebook',
            ],
            'tiktok' => [
                'tang-follow-tiktok',
                'tang-like-tiktok',
                'tang-view-tiktok',
                'mo-khoa-tiktok',
                'report-tiktok',
            ],
            'instagram' => [
                'tang-follow-instagram',
                'tang-like-instagram',
                'tang-view-instagram',
                'mo-khoa-instagram',
                'report-instagram',
            ],
        ];

        $followPages = [
            'tang-follow-facebook',
            'tang-follow-tiktok',
            'tang-follow-instagram',
            'tang-sub-youtube',
            'tang-follow-threads',
            'tang-follow-twitter',
        ];

        $supportPages = [
            'khoi-phuc-tai-khoan',
            'bao-mat-tai-khoan',
        ];

        $priority = [];

        if ($article->slug === 'tang-follow') {
            $priority = $followPages;
        } elseif ($article->category === 'social') {
            foreach ($groups as $slugs) {
                if (in_array($article->slug, $slugs, true)) {
                    $priority = array_values(array_filter(
                        $slugs,
                        fn ($slug) => str_starts_with($slug, 'tang-')
                    ));
                    break;
                }
            }

            $priority = array_merge(
                $priority,
                ['tang-follow'],
                $followPages
            );
        } elseif ($article->category === 'guide') {
            foreach ($groups as $slugs) {
                if (in_array($article->slug, $slugs, true)) {
                    $priority = array_values(array_filter(
                        $slugs,
                        fn ($slug) => !str_starts_with($slug, 'tang-')
                    ));
                    break;
                }
            }

            $priority = array_merge(
                $priority,
                $supportPages,
                [
                    'lay-lai-facebook-bi-hack',
                    'mo-khoa-facebook',
                    'mo-khoa-instagram',
                    'mo-khoa-tiktok',
                    'report-facebook',
                    'report-instagram',
                    'report-tiktok',
                ]
            );
        } elseif ($article->category === 'digital') {
            $priority = [
                'dich-vu-dang-bao',
                'dich-vu-sms',
            ];
        }

        $priority = array_values(array_unique(
            array_filter(
                $priority,
                fn ($slug) => $slug !== $article->slug
            )
        ));

        $related = collect();

        if ($priority !== []) {
            $related = $this->published()
                ->whereIn('slug', $priority)
                ->get(['slug', 'heading'])
                ->sortBy(fn ($item) =>
                    array_search($item->slug, $priority, true)
                )
                ->values()
                ->take(8);
        }

        if ($related->count() < 8) {
            $fallback = $this->published()
                ->where('id', '!=', $article->id)
                ->where('category', $article->category)
                ->whereNotIn(
                    'slug',
                    $related->pluck('slug')->all()
                )
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit(8 - $related->count())
                ->get(['slug', 'heading']);

            $related = $related->concat($fallback);
        }

        return $related;
    }

    private function customPrices(string $slug)
    {
        $platform = match ($slug) {
            'dich-vu-sms' => 'sms',
            'dich-vu-dang-bao' => 'news',
            default => null,
        };

        if ($platform === null) {
            return collect();
        }

        return CustomService::query()
            ->where('platform', $platform)
            ->where('is_active', true)
            ->where('sell_price', '>', 0)
            ->where('min_quantity', '<=', 1)
            ->where('max_quantity', '>=', 1)
            ->when(
                $platform === 'news',
                fn ($query) => $query
                    ->whereNotNull('website_domain')
                    ->where('website_domain', '!=', '')
            )
            ->orderBy('sort_order')
            ->orderBy('sell_price')
            ->orderBy('id')
            ->get([
                'name',
                'platform',
                'website_domain',
                'sell_price',
            ]);
    }

    public function article(string $slug)
    {
        $article = $this->published()
            ->where('slug', $slug)
            ->first();

        if (!$article) {
            return $this->html('seo.not-found', [], 404)
                ->header('X-Robots-Tag', 'noindex, follow');
        }

        $related = $this->relatedArticles($article);

        $site = $this->site();
        $canonical = $site.'/'.$article->slug;

        $schema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $site.'/#organization',
                    'name' => 'NoScam.vn',
                    'url' => $site.'/',
                ],
                [
                    '@type' => 'Article',
                    '@id' => $canonical.'#article',
                    'headline' => $article->heading,
                    'description' => $article->description,
                    'inLanguage' => 'vi-VN',
                    'datePublished' => (
                        $article->first_published_at
                        ?? $article->published_at
                    )->toAtomString(),
                    'dateModified' => $article->updated_at->toAtomString(),
                    'mainEntityOfPage' => [
                        '@type' => 'WebPage',
                        '@id' => $canonical,
                    ],
                    'author' => [
                        '@id' => $site.'/#organization',
                    ],
                    'publisher' => [
                        '@id' => $site.'/#organization',
                    ],
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Trang chủ',
                            'item' => $site.'/',
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => 'Blog',
                            'item' => $site.'/blog',
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 3,
                            'name' => $article->heading,
                            'item' => $canonical,
                        ],
                    ],
                ],
            ],
        ];

        $filters = [
            'tang-follow-facebook' => ['facebook', 'follow'],
            'tang-follow-tiktok' => ['tiktok', 'follow'],
            'tang-follow-instagram' => ['instagram', 'follow'],
            'tang-like-facebook' => ['facebook', 'like'],
            'tang-like-tiktok' => ['tiktok', 'like'],
            'tang-like-instagram' => ['instagram', 'like'],
            'tang-view-facebook' => ['facebook', 'view'],
            'tang-view-tiktok' => ['tiktok', 'view'],
            'tang-view-instagram' => ['instagram', 'view'],
            'tang-sub-youtube' => ['youtube', 'follow'],
            'tang-follow-threads' => ['threads', 'follow'],
            'tang-follow-twitter' => ['twitter', 'follow'],
            'dich-vu-sms' => ['sms', ''],
            'dich-vu-dang-bao' => ['news', ''],
        ];

        $serviceLink = match ($article->category) {
            'guide' => '/guide',
            'digital' => '/digital-services',
            default => '/social-services',
        };

        if (isset($filters[$article->slug])) {
            [$platform, $category] = $filters[$article->slug];

            $params = ['platform' => $platform];

            if ($category !== '') {
                $params['category'] = $category;
            }

            $servicePath = $article->category === 'digital'
                ? '/digital-services'
                : '/social-services';

            $serviceLink = $servicePath.'?'.http_build_query($params);
        }

        $socialPrices = $this->socialPrices(
            $article->slug,
            $filters
        );

        $customPrices = $this->customPrices(
            $article->slug
        );

        return $this->html('seo.article', compact(
            'article',
            'related',
            'site',
            'canonical',
            'schema',
            'serviceLink',
            'socialPrices',
            'customPrices'
        ));
    }

    public function blog()
    {
        $articles = $this->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(24);

        if ($articles->currentPage() > $articles->lastPage()) {
            return $this->html('seo.not-found', [], 404)
                ->header('X-Robots-Tag', 'noindex, follow');
        }

        $site = $this->site();

        return $this->html('seo.blog', compact(
            'articles',
            'site'
        ));
    }

    public function sitemap()
    {
        $site = $this->site();

        $paths = [
            '/',
            '/social-services',
            '/digital-services',
            '/search',
            '/report',
            '/alerts',
            '/community',
            '/mediators',
            '/guide',
            '/about',
        ];

        if ($this->published()->exists()) {
            $paths[] = '/blog';
        }

        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute(
            'xmlns',
            'http://www.sitemaps.org/schemas/sitemap/0.9'
        );

        foreach ($paths as $path) {
            $xml->startElement('url');
            $xml->writeElement('loc', $site.$path);
            $xml->endElement();
        }

        foreach (
            $this->published()->orderBy('id')->cursor()
            as $article
        ) {
            $xml->startElement('url');
            $xml->writeElement(
                'loc',
                $site.'/'.$article->slug
            );
            $xml->writeElement(
                'lastmod',
                $article->updated_at->toAtomString()
            );
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory())
            ->header(
                'Content-Type',
                'application/xml; charset=UTF-8'
            )
            ->header('Cache-Control', 'no-store');
    }
}
