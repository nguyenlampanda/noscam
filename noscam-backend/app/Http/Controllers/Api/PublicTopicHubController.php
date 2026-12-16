<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

class PublicTopicHubController extends Controller
{
    private const SITE = 'https://noscam.vn';

    public static function catalog(): array
    {
        return json_decode(
            file_get_contents(
                resource_path('seo/topic-hubs-v7.json')
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public static function paths(): array
    {
        return array_map(
            fn (array $hub) => '/' . $hub['slug'],
            self::catalog()
        );
    }

    public function show(string $slug)
    {
        $hubs = self::catalog();

        $hub = collect($hubs)->firstWhere('slug', $slug);

        abort_if(!$hub, 404);

        $canonical = self::SITE . '/' . $slug;

        $items = [];

        foreach ($hub['groups'] as $group) {
            foreach ($group['links'] as $link) {
                $items[] = [
                    '@type' => 'ListItem',
                    'position' => count($items) + 1,
                    'name' => $link['label'],
                    'url' => self::SITE . $link['path'],
                ];
            }
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@graph' => [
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
                    'telephone' => '+84909172556',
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
                [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical . '#webpage',
                    'url' => $canonical,
                    'name' => $hub['heading'],
                    'description' => $hub['description'],
                    'inLanguage' => 'vi-VN',
                    'isPartOf' => [
                        '@id' => self::SITE . '/#website',
                    ],
                    'publisher' => [
                        '@id' => self::SITE . '/#organization',
                    ],
                    'mainEntity' => [
                        '@id' => $canonical . '#items',
                    ],
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Trang chủ',
                            'item' => self::SITE . '/',
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => $hub['name'],
                            'item' => $canonical,
                        ],
                    ],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => $canonical . '#items',
                    'numberOfItems' => count($items),
                    'itemListElement' => $items,
                ],
            ],
        ];

        $schemaJson = json_encode(
            $schema,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_THROW_ON_ERROR
        );

        return response()->view(
            'seo.topic-hub',
            compact(
                'hub',
                'hubs',
                'canonical',
                'schemaJson'
            )
        );
    }
}
