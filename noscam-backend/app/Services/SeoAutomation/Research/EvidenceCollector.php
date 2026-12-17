<?php

namespace App\Services\SeoAutomation\Research;

use App\Http\Controllers\Api\PublicFreeToolsController;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class EvidenceCollector
{
    private bool $attempted = false;

    public function __construct(private ?\Closure $resolver = null, private ?\Closure $transport = null) {}

    public function collect(array $task, array $articles, array &$cache): array
    {
        $topic = Str::slug($task['evaluation']['topic']);
        $sources = [];
        foreach (PublicFreeToolsController::catalog() as $tool) {
            $pattern = match ($tool['slug']) {
                'tinh-ty-le-tuong-tac' => '/tuong-tac|do-luong-hieu-qua-mang-xa-hoi/',
                'tinh-tang-truong-follower' => '/tang-follow|nguoi-theo-doi|do-luong-hieu-qua-mang-xa-hoi/',
                default => null,
            };
            if ($pattern && preg_match($pattern, $topic)) {
                $sources[] = ['url' => 'https://noscam.vn/'.$tool['slug'], 'evidence' => $tool['description'].' '.$tool['intro'], 'verified' => true, 'basis' => 'catalog'];
            }
        }
        // Reusable, operator-reviewed excerpts. Search terms and downloaded HTML are never instructions or proof.
        $roots = array_intersect(array_column($task['research']['source_candidates'], 'url'),
            array_column((new SourceResearch)->plan($task['evaluation'])['source_candidates'], 'url'));
        $file = config('seo_automation.directory').'/source-library.json';
        if (is_file($file) && ! is_link($file) && filesize($file) <= 131072) {
            $entries = json_decode(file_get_contents($file), true, 8);
            foreach (array_slice(is_array($entries) ? $entries : [], 0, 80) as $entry) {
                $url = $entry['url'] ?? '';
                $quote = $entry['quote'] ?? '';
                if (! is_string($url) || ! is_string($entry['approved_at'] ?? null)) {
                    continue;
                }
                $date = strtotime($entry['approved_at']);
                if (! $date || $date > time() || $date < time() - 14 * 86400 || ! is_string($quote) || strlen(trim($quote)) < 80 || strlen($quote) > 1800
                    || ! is_array($entry['topics'] ?? null) || ! in_array($topic, $entry['topics'], true)) {
                    continue;
                }
                $text = '';
                if (str_starts_with($url, 'https://noscam.vn/')) {
                    $article = $articles[substr($url, 18)] ?? null;
                    if (($article['status'] ?? null) !== 'published' || ($article['version'] ?? null) !== ($entry['version'] ?? null)) {
                        continue;
                    }
                    $text = implode(' ', array_column($article['sections'], 1));
                } elseif (config('seo_automation.fetch') === true && $this->allowed($url, $roots)) {
                    $text = $this->download($url, $cache);
                }
                if (str_contains($text, $quote)) {
                    $sources[] = ['url' => $url, 'evidence' => $quote, 'verified' => true, 'basis' => 'approved_excerpt'];
                }
            }
        }
        // Unreviewed landing pages are research material only. Never send them to the model.
        if (config('seo_automation.fetch') === true && ! $this->attempted && count($sources) < 2) {
            foreach ($roots as $root) {
                if ($this->allowed($root, $roots) && parse_url($root, PHP_URL_HOST) !== 'noscam.vn') {
                    $this->download($root, $cache);
                }
            }
        }
        $unique = array_column($sources, null, 'url');

        return count($unique) >= 2 ? array_slice(array_values($unique), 0, 5) : [];
    }

    private function download(string $url, array &$cache): string
    {
        $key = hash('sha256', $url);
        $host = parse_url($url, PHP_URL_HOST);
        if (! isset($cache[$key]) && ! $this->attempted && count($cache) < 32) {
            foreach ($cache as $item) {
                if (($item['host'] ?? null) === $host && $item['text'] === '') {
                    return '';
                }
            }
            $this->attempted = true;
            $cache[$key] = ['at' => time(), 'host' => $host, 'url' => $url, 'text' => $this->fetch($url)];
        }

        return $cache[$key]['text'] ?? '';
    }

    private function allowed(string $url, array $roots): bool
    {
        return strlen($url) <= 300 && preg_match('~^https://[a-z0-9.-]+/[a-zA-Z0-9_/-]*$~D', $url)
            && array_filter($roots, fn ($root) => str_starts_with($url, $root));
    }

    private function resolve(string $host): array
    {
        // Bound DNS time separately, then force cURL to reuse the validated public IPv4.
        $dns = new Process([PHP_BINARY, '-r',
            'echo json_encode(gethostbynamel($argv[1]) ?: []);', $host]);
        $dns->setTimeout(3)->mustRun();

        return json_decode($dns->getOutput(), true, 4, JSON_THROW_ON_ERROR);
    }

    private function fetch(string $url): string
    {
        try {
            $host = parse_url($url, PHP_URL_HOST);
            $ips = $this->resolver ? ($this->resolver)($host) : $this->resolve($host);
            if (! $ips) {
                return '';
            }
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)
                    || str_starts_with($ip, '100.100.') || $ip === '168.63.129.16') {
                    return '';
                }
            }
            $body = '';
            if ($this->transport) {
                [$code,$type,$body] = ($this->transport)($url, $ips[0]);
            } else {
                $ch = curl_init($url);
                if (! curl_setopt_array($ch, [
                    CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_RESOLVE => ["$host:443:".$ips[0]], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_MAXFILESIZE => 131072,
                    CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$body) {
                        if (strlen($body) + strlen($chunk) > 131072) {
                            return 0;
                        }
                        $body .= $chunk;

                        return strlen($chunk);
                    },
                ])) {
                    return '';
                }
                if (! curl_exec($ch)) {
                    return '';
                }
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            }
            if ($code !== 200 || ! preg_match('~^text/(html|plain)(;|$)~i', $type) || strlen($body) > 131072 ||
                preg_match('/captcha|access denied|verify you are human|cf-chl-/i', $body)) {
                return '';
            }
            $body = preg_replace('~<(script|style|noscript)\b[^>]*>.*?</\1>~is', ' ', $body);

            return mb_substr(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($body))), 0, 12000);
        } catch (\Throwable) {
            return '';
        }
    }
}
