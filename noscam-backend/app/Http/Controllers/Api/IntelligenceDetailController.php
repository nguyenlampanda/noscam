<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IntelligenceService;
use Illuminate\Support\Facades\DB;

class IntelligenceDetailController extends Controller
{
    private function published()
    {
        return DB::table('intelligence_notices')
            ->where('status', 'approved')
            ->whereNotNull('published_at')
            ->select([
                'id', 'title', 'summary', 'source_url',
                'source_key', 'category', 'published_at',
            ]);
    }

    private function present($row, IntelligenceService $service): ?array
    {
        $url = $service->canonical($row->source_key, $row->source_url);

        if (!$url) {
            return null;
        }

        return [
            'id' => $row->id,
            'title' => $row->title,
            'summary' => $row->summary,
            'source_url' => $url,
            'source_key' => $row->source_key,
            'source_name' => IntelligenceService::SOURCES[$row->source_key]['name'],
            'category' => $row->category,
            'published_at' => \Carbon\Carbon::parse(
                $row->published_at,
                config('app.timezone')
            )->toIso8601String(),
        ];
    }

    public function show(string $id, IntelligenceService $service)
    {
        $row = $this->published()->where('id', $id)->first();

        abort_unless($row, 404);

        $notice = $this->present($row, $service);

        abort_unless($notice, 404);

        $related = $this->published()
            ->where('id', '!=', $id)
            ->where('category', $row->category)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(8)->get()
            ->map(fn ($item) => $this->present($item, $service))
            ->filter()->take(4)->values();

        return response()->json([
            'notice' => $notice,
            'related' => $related,
        ])->header('Cache-Control', 'no-store');
    }


    public function publishedPaths(IntelligenceService $service): \Generator
    {
        foreach ($this->published()->orderBy('id')->cursor() as $row) {
            if ($this->present($row, $service)) {
                yield '/alerts/official/'.(int) $row->id;
            }
        }
    }

    public function webShow(string $id, IntelligenceService $service)
    {
        $row = $this->published()->where('id', $id)->first();
        $notice = $row ? $this->present($row, $service) : null;

        if (!$notice) {
            return response(
                '<!doctype html><html lang="vi"><head>'
                .'<meta charset="utf-8">'
                .'<meta name="robots" content="noindex, follow">'
                .'<title>Không tìm thấy cảnh báo | NoScam.vn</title>'
                .'</head><body><h1>Cảnh báo không còn công khai</h1>'
                .'<a href="/alerts">Tất cả cảnh báo</a></body></html>',
                404,
                [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'X-Robots-Tag' => 'noindex, follow',
                    'Cache-Control' => 'no-store',
                ]
            );
        }

        $path = config('public_spa.path');

        if (app()->environment('local') && !is_file((string) $path)) {
            $path = base_path('../noscam-frontend/dist/spa.html');
        }

        abort_unless(is_string($path) && is_readable($path), 503);

        $html = file_get_contents($path);
        abort_if($html === false, 503);

        $escape = fn ($value) => htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $route = '/alerts/official/'.(int) $notice['id'];
        $url = 'https://noscam.vn'.$route;
        $title = $escape($notice['title']);
        $summary = $escape($notice['summary'] ?? '');
        $source = $escape($notice['source_name']);
        $sourceUrl = $escape($notice['source_url']);
        $description = $escape(mb_substr(
            $notice['summary'] ?: $notice['title'], 0, 155
        ));

        $html = preg_replace('~<title\b[^>]*>.*?</title>~is', '', $html);

        $html = preg_replace(
            '~<meta\s+(?:name|property)="(?:robots|description|og:[^"]+|twitter:[^"]+)"[^>]*>~i',
            '',
            $html
        );

        $html = preg_replace(
            '~<link\s+rel="canonical"[^>]*>~i',
            '',
            $html
        );

        $head = '<title>'.$title.' | NoScam.vn</title>'
            .'<meta name="robots" content="index, follow">'
            .'<meta name="description" content="'.$description.'">'
            .'<link rel="canonical" href="'.$url.'">'
            .'<meta property="og:type" content="article">'
            .'<meta property="og:site_name" content="NoScam.vn">'
            .'<meta property="og:locale" content="vi_VN">'
            .'<meta property="og:title" content="'.$title.'">'
            .'<meta property="og:description" content="'.$description.'">'
            .'<meta property="og:url" content="'.$url.'">'
            .'<meta name="twitter:card" content="summary">'
            .'<meta name="twitter:title" content="'.$title.'">'
            .'<meta name="twitter:description" content="'.$description.'">'
            .'<meta name="noscam-alert-rendered" content="'.$route.'">';

        $schema = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'url' => $url,
            'name' => $notice['title'],
            'inLanguage' => 'vi-VN',
            'citation' => $notice['source_url'],
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
           | JSON_HEX_APOS | JSON_HEX_QUOT);

        $head .= '<script type="application/ld+json">'
            .$schema.'</script>';

        $body = '<main class="oad-page">'
            .'<a href="/alerts">← Tất cả cảnh báo</a>'
            .'<article class="oad-card">'
            .'<p>Nguồn chính thống · '.$source.'</p>'
            .'<h1>'.$title.'</h1>'
            .($summary !== '' ? '<p>'.$summary.'</p>' : '')
            .'<p><a href="'.$sourceUrl.'">Đọc nguồn gốc</a></p>'
            .'<h2>Khuyến nghị phòng tránh chung</h2>'
            .'<ul>'
            .'<li>Xác minh thông tin trước khi giao dịch.</li>'
            .'<li>Không cung cấp mật khẩu hoặc mã OTP.</li>'
            .'<li>Lưu bằng chứng khi nghi ngờ lừa đảo.</li>'
            .'</ul></article>';

        $related = $this->published()
            ->where('id', '!=', $id)
            ->where('category', $row->category)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(8)->get()
            ->map(fn ($item) => $this->present($item, $service))
            ->filter()->take(4);

        if ($related->isNotEmpty()) {
            $body .= '<section class="oad-card"><h2>Cảnh báo liên quan</h2><ul>';

            foreach ($related as $item) {
                $body .= '<li><a href="/alerts/official/'.(int) $item['id'].'">'
                    .$escape($item['title']).'</a></li>';
            }

            $body .= '</ul></section>';
        }

        $body .= '</main>';

        abort_unless(
            substr_count($html, '</head>') === 1
                && substr_count($html, '<div id="root"></div>') === 1,
            503
        );

        $html = str_replace('</head>', $head.'</head>', $html);
        $html = str_replace(
            '<div id="root"></div>',
            '<div id="root">'.$body.'</div>',
            $html
        );

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Robots-Tag' => 'index, follow',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function sitemap(IntelligenceService $service)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($this->published()->orderBy('id')->cursor() as $item) {
            if (!$this->present($item, $service)) {
                continue;
            }

            $xml .= '<url><loc>https://noscam.vn/alerts/official/'
                . (int) $item->id . '</loc></url>';
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
