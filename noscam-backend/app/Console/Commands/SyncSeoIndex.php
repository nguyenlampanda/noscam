<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\PublicSeoController;
use App\Services\Monitoring\GoogleSearchConsole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncSeoIndex extends Command
{
    protected $signature =
        'monitoring:sync-seo-index {--limit=10}';

    protected $description =
        'Inspect published sitemap URLs using Google Search Console';

    public function handle(GoogleSearchConsole $gsc): int
    {
        $limit = (int) $this->option('limit');

        if ($limit < 1 || $limit > 50) {
            $this->error('Invalid inspection limit');

            return self::FAILURE;
        }

        $lock = Cache::lock('monitoring:seo-index-sync', 1800);

        if (!$lock->get()) {
            return self::SUCCESS;
        }

        try {
            $response = app(PublicSeoController::class)->sitemap();

            $xml = simplexml_load_string(
                $response->getContent(),
                \SimpleXMLElement::class,
                LIBXML_NONET
            );

            if ($xml === false) {
                throw new \RuntimeException('Invalid sitemap');
            }

            $urls = [];

            foreach (
                $xml->xpath('//*[local-name()="loc"]') ?: []
                as $node
            ) {
                $url = trim((string) $node);
                $parts = parse_url($url);

                if (
                    ($parts['scheme'] ?? '') === 'https' &&
                    ($parts['host'] ?? '') === 'noscam.vn' &&
                    !isset($parts['query']) &&
                    !isset($parts['fragment']) &&
                    !isset($parts['port']) &&
                    !isset($parts['user']) &&
                    !isset($parts['pass'])
                ) {
                    $urls[$url] = $url;
                }
            }

            $urls = array_values($urls);

            if (!$urls) {
                throw new \RuntimeException('Empty sitemap');
            }

            $key = 'monitoring:seo-index-v2';

            $previous = Cache::get($key, []);
            $rows = $previous['rows'] ?? [];

            $rows = array_intersect_key(
                $rows,
                array_flip($urls)
            );

            $pending = $urls;

            usort($pending, function ($a, $b) use ($rows) {
                return strcmp(
                    $rows[$a]['attempted_at'] ?? '',
                    $rows[$b]['attempted_at'] ?? ''
                );
            });

            $attempted = 0;
            $failed = 0;

            foreach ($pending as $url) {
                $row = $rows[$url] ?? [];

                $lastAttempt = strtotime(
                    $row['attempted_at'] ?? ''
                ) ?: 0;

                $interval = !empty($row['error'])
                    ? 3600
                    : 86400;

                if ($lastAttempt > time() - $interval) {
                    continue;
                }

                if ($attempted >= $limit) {
                    break;
                }

                $attempted++;

                $row['url'] = $url;
                $row['attempted_at'] = now()->toIso8601String();

                try {
                    $result = $gsc->inspectUrl($url);

                    if (empty($result['verdict'])) {
                        throw new \RuntimeException(
                            'Missing inspection verdict'
                        );
                    }

                    $row['previous_verdict'] =
                        $row['result']['verdict'] ?? null;

                    $row['result'] = $result;
                    $row['checked_at'] = now()->toIso8601String();
                    $row['error'] = false;

                    $this->info($url.': '.$result['verdict']);
                } catch (\Throwable $e) {
                    $failed++;
                    $row['error'] = true;

                    $this->warn(
                        $url.': FAILED - previous result preserved'
                    );
                }

                $rows[$url] = $row;
            }

            Cache::put($key, [
                'checked_at' => now()->toIso8601String(),
                'urls' => $urls,
                'rows' => $rows,
            ], 604800);

            $this->info(
                'URLs: '.count($urls).
                ' | attempted: '.$attempted.
                ' | failed: '.$failed
            );

            return $failed
                ? self::FAILURE
                : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
