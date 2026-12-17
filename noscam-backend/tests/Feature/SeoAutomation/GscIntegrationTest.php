<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Research\GscIntegration;
use RuntimeException;
use Tests\TestCase;

final class GscIntegrationTest extends TestCase
{
    private function snapshot(): array
    {
        $query = [
            'keys' => ['tăng follow instagram'],
            'impressions' => 100,
            'clicks' => 5,
            'position' => 12,
        ];

        $pair = $query;

        $pair['keys'][] =
            'https://noscam.vn/tang-follow-instagram';

        return [
            'articles' => [
                [
                    'slug' => 'tang-follow-instagram',
                    'heading' => 'Tăng follow Instagram',
                    'title' => 'Tăng follow Instagram',
                    'status' => 'published',
                    'version' => 6,
                ],
            ],
            'gsc' => [
                '28' => [
                    'checked_at' => '2026-12-16T00:00:00Z',
                    'result' => [
                        'days' => 28,
                        'has_finalized_data' => true,
                        'start_date' => '2026-11-17',
                        'end_date' => '2026-12-14',
                        'groups' => [
                            'query' => [
                                'available' => true,
                                'data' => [$query],
                            ],
                            'query_page' => [
                                'available' => true,
                                'data' => [$pair],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_maps_real_query_to_existing_article(): void
    {
        $report = app(GscIntegration::class)
            ->build($this->snapshot());

        $item = $report['opportunities'][0];

        $this->assertSame(
            'review_existing_article',
            $item['targeting']
        );

        $this->assertSame(
            6,
            $item['observed_pages'][0]['article_version']
        );

        $this->assertFalse(
            $report['auto_publish_enabled']
        );
    }

    public function test_rejects_external_url(): void
    {
        $snapshot = $this->snapshot();

        $snapshot['gsc']['28']['result']['groups']
            ['query_page']['data'][0]['keys'][1] =
                'https://example.com/tang-follow-instagram';

        $report = app(GscIntegration::class)
            ->build($snapshot);

        $this->assertSame(
            [],
            $report['opportunities'][0]['observed_pages']
        );
    }

    public function test_multiple_pages_require_review(): void
    {
        $snapshot = $this->snapshot();

        $group = &$snapshot['gsc']['28']['result']
            ['groups']['query_page']['data'];

        $other = $group[0];

        $other['keys'][1] =
            'https://noscam.vn/instagram';

        $group[] = $other;

        $report = app(GscIntegration::class)
            ->build($snapshot);

        $this->assertSame(
            'review_multiple_pages',
            $report['opportunities'][0]['targeting']
        );
    }

    public function test_does_not_combine_periods(): void
    {
        $snapshot = $this->snapshot();

        $snapshot['gsc']['7'] =
            $snapshot['gsc']['28'];

        $snapshot['gsc']['7']['result']['days'] = 7;

        $report = app(GscIntegration::class)
            ->build($snapshot);

        $this->assertEquals(
            100,
            $report['opportunities'][0]['impressions']
        );

        $this->assertFalse(
            $report['gsc']['overlapping_periods_combined']
        );
    }

    public function test_unfinalized_data_is_rejected(): void
    {
        $snapshot = $this->snapshot();

        $snapshot['gsc']['28']['result']
            ['has_finalized_data'] = false;

        $this->expectException(RuntimeException::class);

        app(GscIntegration::class)->build($snapshot);
    }

    public function test_missing_query_page_group_is_rejected(): void
    {
        $snapshot = $this->snapshot();

        unset(
            $snapshot['gsc']['28']['result']
                ['groups']['query_page']
        );

        $this->expectException(RuntimeException::class);

        app(GscIntegration::class)->build($snapshot);
    }
}
