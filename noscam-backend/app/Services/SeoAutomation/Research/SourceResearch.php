<?php

namespace App\Services\SeoAutomation\Research;

final class SourceResearch
{
    private const SOURCES = [
        'instagram' => [
            'https://help.instagram.com/',
            'https://creators.instagram.com/',
        ],
        'facebook' => [
            'https://www.facebook.com/help/',
        ],
        'tiktok' => [
            'https://support.tiktok.com/',
            'https://www.tiktok.com/creators/',
        ],
        'youtube' => [
            'https://support.google.com/youtube/',
        ],
        'threads' => [
            'https://help.instagram.com/',
        ],
        'telegram' => [
            'https://telegram.org/faq',
        ],
        'twitter' => [
            'https://help.x.com/',
        ],
        'zalo' => [
            'https://help.zalo.me/',
        ],
        'canva' => [
            'https://www.canva.com/help/',
        ],
        'capcut' => [
            'https://www.capcut.com/',
        ],
        'ai' => [
            'https://help.openai.com/',
        ],
        'safety' => [
            'https://noscam.vn/chong-lua-dao',
        ],
    ];

    public function plan(array $topic): array
    {
        $cluster = $topic['cluster'] ?? 'general';

        $sources = self::SOURCES[$cluster] ?? [];

        return [
            'topic' => $topic['topic'] ?? '',
            'cluster' => $cluster,
            'source_candidates' => array_map(
                fn ($url) => [
                    'url' => $url,
                    'status' => 'not_fetched',
                    'verified' => false,
                ],
                $sources
            ),
            'required_checks' => [
                'search_intent',
                'existing_article_overlap',
                'source_relevance',
                'source_freshness',
                'factual_claims',
                'original_value',
                'risk_classification',
            ],
            'research_status' => 'pending',
            'ready_for_generation' => false,
            'automatic_publish_allowed' => false,
        ];
    }
}
