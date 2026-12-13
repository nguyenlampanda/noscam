<?php

namespace Tests\Unit;

use App\Services\Monitoring\SeoIntelligence;
use App\Services\Monitoring\SeoIntelligenceReport;
use PHPUnit\Framework\TestCase;

final class SeoIntelligenceTest extends TestCase
{
    private function service(): SeoIntelligenceReport
    {
        return new SeoIntelligenceReport(
            new SeoIntelligence()
        );
    }

    private function group(array $rows): array
    {
        return [
            'available' => true,
            'data' => $rows,
        ];
    }

    private function fixture(): array
    {
        return [
            'days' => 28,
            'start_date' => '2026-11-13',
            'end_date' => '2026-12-10',
            'has_finalized_data' => true,
            'groups' => [
                'query' => $this->group([
                    [
                        'keys' => ['tăng follow facebook'],
                        'impressions' => 120,
                        'clicks' => 1,
                        'position' => 8,
                    ],
                    [
                        'keys' => ['tăng like instagram'],
                        'impressions' => 6,
                        'clicks' => 0,
                        'position' => 12,
                    ],
                ]),
                'query_page' => $this->group([
                    [
                        'keys' => ['follow facebook', '/a'],
                        'impressions' => 60,
                        'clicks' => 2,
                        'position' => 8,
                    ],
                    [
                        'keys' => ['follow facebook', '/b'],
                        'impressions' => 40,
                        'clicks' => 1,
                        'position' => 10,
                    ],
                ]),
            ],
            'current_pages' => $this->group([
                [
                    'keys' => ['/a'],
                    'impressions' => 100,
                    'clicks' => 10,
                    'position' => 12,
                ],
            ]),
            'previous_pages' => $this->group([
                [
                    'keys' => ['/a'],
                    'impressions' => 200,
                    'clicks' => 20,
                    'position' => 8,
                ],
            ]),
            'previous_period' => [
                'available' => true,
                'data' => [
                    'start_date' => '2026-10-16',
                    'end_date' => '2026-11-12',
                    'totals' => [
                        'impressions' => 200,
                        'clicks' => 20,
                    ],
                ],
            ],
        ];
    }

    public function test_finalized_report(): void
    {
        $report = $this->service()->summarize(
            $this->fixture()
        );

        self::assertTrue($report['available']);
        self::assertSame(2, $report['summary']['keywords']);
        self::assertSame(1, $report['summary']['quick_wins']);
        self::assertSame(1, $report['summary']['ctr_opportunities']);
        self::assertSame(1, $report['summary']['insufficient_sample']);
        self::assertSame(1, $report['summary']['cannibalization_candidates']);
        self::assertSame(1, $report['summary']['decay_candidates']);
        self::assertFalse($report['coverage']['complete_dataset_guaranteed']);
    }

    public function test_missing_cache(): void
    {
        $report = $this->service()->summarize(null);

        self::assertFalse($report['available']);
        self::assertSame('insufficient_data', $report['status']);
        self::assertNull($report['summary']);
    }

    public function test_stale_cache(): void
    {
        $report = $this->service()->summarize(
            $this->fixture(),
            true
        );

        self::assertTrue($report['stale']);
        self::assertSame('stale', $report['status']);
    }

    public function test_old_cache_compatibility(): void
    {
        $fixture = $this->fixture();

        unset(
            $fixture['groups']['query_page'],
            $fixture['current_pages'],
            $fixture['previous_pages']
        );

        $report = $this->service()->summarize($fixture);

        self::assertTrue($report['available']);
        self::assertSame(
            'insufficient_data',
            $report['cannibalization']['status']
        );
        self::assertSame(
            'insufficient_data',
            $report['content_decay']['status']
        );
    }

    public function test_overlapping_periods_are_rejected(): void
    {
        $fixture = $this->fixture();

        $fixture['previous_period']['data']['end_date']
            = '2026-11-13';

        $report = $this->service()->summarize($fixture);

        self::assertSame(
            'insufficient_data',
            $report['content_decay']['status']
        );
    }

    public function test_missing_rows_are_not_zero_traffic(): void
    {
        $fixture = $this->fixture();

        $fixture['current_pages'] = $this->group([]);

        $report = $this->service()->summarize($fixture);

        self::assertSame(
            'insufficient_data',
            $report['content_decay']['status']
        );
    }

    public function test_unfinalized_data_is_rejected(): void
    {
        $fixture = $this->fixture();

        $fixture['has_finalized_data'] = false;

        self::assertFalse(
            $this->service()->summarize($fixture)['available']
        );
    }
}
