<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

class PublicFreeToolsController extends Controller
{
    private const SITE = 'https://noscam.vn';

    public static function catalog(): array
    {
        return json_decode(
            file_get_contents(
                resource_path('seo/free-tools-v7.json')
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public static function paths(): array
    {
        return array_merge(
            ['/cong-cu'],
            array_map(
                fn (array $tool) => '/' . $tool['slug'],
                self::catalog()
            )
        );
    }

    public function index()
    {
        return $this->renderTool(null);
    }

    public function show(string $slug)
    {
        foreach (self::catalog() as $tool) {
            if ($tool['slug'] === $slug) {
                return $this->renderTool($tool);
            }
        }

        abort(404);
    }

    private function renderTool(?array $tool)
    {
        $tools = self::catalog();

        $title = $tool['title']
            ?? 'Công cụ trực tuyến miễn phí';

        $description = $tool['description']
            ?? 'Bộ công cụ miễn phí giúp kiểm tra dấu hiệu rủi ro giao dịch, bảo mật tài khoản, mua hàng online và tính tăng trưởng mạng xã hội.';

        $path = $tool
            ? '/' . $tool['slug']
            : '/cong-cu';

        $canonical = self::SITE . $path;

        $breadcrumbs = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Trang chủ',
                'item' => self::SITE . '/',
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => 'Công cụ miễn phí',
                'item' => self::SITE . '/cong-cu',
            ],
        ];

        if ($tool) {
            $breadcrumbs[] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $title,
                'item' => $canonical,
            ];
        }

        $page = [
            '@type' => $tool ? 'WebPage' : 'CollectionPage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => $title,
            'description' => $description,
            'inLanguage' => 'vi-VN',
            'isPartOf' => [
                '@id' => self::SITE . '/#website',
            ],
            'publisher' => [
                '@id' => self::SITE . '/#organization',
            ],
        ];

        $graph = [
            [
                '@type' => 'Organization',
                '@id' => self::SITE . '/#organization',
                'name' => 'NoScam.vn',
                'url' => self::SITE . '/',
                'logo' => self::SITE . '/brand-logo-v1.png',
                'sameAs' => [
                    'https://web.facebook.com/profile.php?id=100066606453594',
                    'https://www.instagram.com/tangfollowuytin.dayne/',
                ],
            ],
            [
                '@type' => 'WebSite',
                '@id' => self::SITE . '/#website',
                'name' => 'NoScam.vn',
                'url' => self::SITE . '/',
                'inLanguage' => 'vi-VN',
                'publisher' => [
                    '@id' => self::SITE . '/#organization',
                ],
            ],
            $page,
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => $breadcrumbs,
            ],
        ];

        if ($tool) {
            $graph[] = [
                '@type' => 'WebApplication',
                '@id' => $canonical . '#application',
                'name' => $title,
                'url' => $canonical,
                'description' => $description,
                'applicationCategory' => 'UtilitiesApplication',
                'operatingSystem' => 'Any',
                'browserRequirements' => 'Requires JavaScript',
                'inLanguage' => 'vi-VN',
                'isAccessibleForFree' => true,
                'offers' => [
                    '@type' => 'Offer',
                    'price' => 0,
                    'priceCurrency' => 'VND',
                ],
            ];
        } else {
            $graph[] = [
                '@type' => 'ItemList',
                'itemListElement' => array_map(
                    fn ($entry, $index) => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $entry['title'],
                        'url' => self::SITE . '/' . $entry['slug'],
                    ],
                    $tools,
                    array_keys($tools)
                ),
            ];
        }

        $schemaJson = json_encode(
            [
                '@context' => 'https://schema.org',
                '@graph' => $graph,
            ],
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_THROW_ON_ERROR
        );

        return response()->view(
            'seo.free-tools',
            compact(
                'tool',
                'tools',
                'title',
                'description',
                'canonical',
                'schemaJson'
            )
        );
    }
}
