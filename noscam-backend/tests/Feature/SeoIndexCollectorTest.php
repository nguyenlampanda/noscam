<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PublicSeoController;
use App\Services\Monitoring\GoogleSearchConsole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class SeoIndexCollectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);

        Http::fake();
        Http::preventStrayRequests();

        Cache::forget('monitoring:seo-index-v2');
    }

    private function sitemap(array $urls): void
    {
        $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($urls as $url) {
            $xml .= '<url><loc>'.
                htmlspecialchars($url, ENT_XML1).
                '</loc></url>';
        }

        $xml .= '</urlset>';

        $this->mock(
            PublicSeoController::class,
            function ($mock) use ($xml) {
                $mock->shouldReceive('sitemap')
                    ->andReturn(response($xml));
            }
        );
    }

    public function test_collects_valid_urls_without_duplicates(): void
    {
        $home = 'https://noscam.vn/';
        $guide = 'https://noscam.vn/guide';

        $this->sitemap([
            $home,
            $guide,
            $home,
            'https://example.com/',
            'https://noscam.vn/guide?test=1',
        ]);

        $this->mock(
            GoogleSearchConsole::class,
            function ($mock) use ($home, $guide) {
                $mock->shouldReceive('inspectUrl')
                    ->once()->with($home)
                    ->andReturn(['verdict' => 'PASS']);

                $mock->shouldReceive('inspectUrl')
                    ->once()->with($guide)
                    ->andReturn(['verdict' => 'FAIL']);
            }
        );

        $this->artisan('monitoring:sync-seo-index')
            ->assertExitCode(0);

        $snapshot = Cache::get('monitoring:seo-index-v2');

        $this->assertSame([$home, $guide], $snapshot['urls']);

        $this->assertSame(
            'PASS',
            $snapshot['rows'][$home]['result']['verdict']
        );

        $this->assertSame(
            'FAIL',
            $snapshot['rows'][$guide]['result']['verdict']
        );

        Http::assertNothingSent();
    }

    public function test_respects_limit_and_skips_fresh_results(): void
    {
        $urls = [
            'https://noscam.vn/',
            'https://noscam.vn/guide',
            'https://noscam.vn/about',
        ];

        $this->sitemap($urls);

        $this->mock(
            GoogleSearchConsole::class,
            function ($mock) use ($urls) {
                foreach ($urls as $url) {
                    $mock->shouldReceive('inspectUrl')
                        ->once()->with($url)
                        ->andReturn(['verdict' => 'PASS']);
                }
            }
        );

        $this->artisan('monitoring:sync-seo-index', [
            '--limit' => 2,
        ])->assertExitCode(0);

        $this->assertCount(
            2,
            Cache::get('monitoring:seo-index-v2')['rows']
        );

        $this->artisan('monitoring:sync-seo-index')
            ->assertExitCode(0);

        $this->assertCount(
            3,
            Cache::get('monitoring:seo-index-v2')['rows']
        );

        $this->artisan('monitoring:sync-seo-index')
            ->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_failure_preserves_previous_result(): void
    {
        $url = 'https://noscam.vn/';
        $old = now()->subDays(2)->toIso8601String();

        $this->sitemap([$url]);

        Cache::put('monitoring:seo-index-v2', [
            'urls' => [$url],
            'rows' => [
                $url => [
                    'checked_at' => $old,
                    'attempted_at' => $old,
                    'result' => ['verdict' => 'PASS'],
                    'error' => false,
                ],
            ],
        ], 604800);

        $this->mock(
            GoogleSearchConsole::class,
            function ($mock) use ($url) {
                $mock->shouldReceive('inspectUrl')
                    ->once()->with($url)
                    ->andThrow(new \RuntimeException('API unavailable'));
            }
        );

        $this->artisan('monitoring:sync-seo-index')
            ->assertExitCode(1);

        $row = Cache::get('monitoring:seo-index-v2')['rows'][$url];

        $this->assertTrue($row['error']);
        $this->assertSame($old, $row['checked_at']);
        $this->assertSame('PASS', $row['result']['verdict']);

        $this->artisan('monitoring:sync-seo-index')
            ->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_removed_urls_are_removed_from_snapshot(): void
    {
        $home = 'https://noscam.vn/';
        $removed = 'https://noscam.vn/removed';
        $now = now()->toIso8601String();

        $this->sitemap([$home]);

        $row = [
            'checked_at' => $now,
            'attempted_at' => $now,
            'result' => ['verdict' => 'PASS'],
            'error' => false,
        ];

        Cache::put('monitoring:seo-index-v2', [
            'urls' => [$home, $removed],
            'rows' => [
                $home => $row,
                $removed => $row,
            ],
        ], 604800);

        $this->mock(
            GoogleSearchConsole::class,
            function ($mock) {
                $mock->shouldNotReceive('inspectUrl');
            }
        );

        $this->artisan('monitoring:sync-seo-index')
            ->assertExitCode(0);

        $snapshot = Cache::get('monitoring:seo-index-v2');

        $this->assertSame([$home], $snapshot['urls']);
        $this->assertArrayNotHasKey($removed, $snapshot['rows']);

        Http::assertNothingSent();
    }

    public function test_invalid_limit_is_rejected(): void
    {
        $this->mock(
            GoogleSearchConsole::class,
            function ($mock) {
                $mock->shouldNotReceive('inspectUrl');
            }
        );

        $this->artisan('monitoring:sync-seo-index', [
            '--limit' => 51,
        ])->assertExitCode(1);

        Http::assertNothingSent();
    }
}
