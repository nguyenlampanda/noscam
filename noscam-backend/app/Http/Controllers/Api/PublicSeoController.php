<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SeoArticle;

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

    public function article(string $slug)
    {
        $article = $this->published()
            ->where('slug', $slug)
            ->first();

        if (!$article) {
            return $this->html('seo.not-found', [], 404)
                ->header('X-Robots-Tag', 'noindex, follow');
        }

        $related = $this->published()
            ->where('id', '!=', $article->id)
            ->where('category', $article->category)
            ->orderByDesc('published_at')
            ->limit(8)
            ->get(['slug', 'heading']);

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
                    'datePublished' => $article->published_at->toAtomString(),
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

            $serviceLink = '/social-services?'.http_build_query($params);
        }

        return $this->html('seo.article', compact(
            'article',
            'related',
            'site',
            'canonical',
            'schema',
            'serviceLink'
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
