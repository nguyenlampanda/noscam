<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SeoArticle;
use Illuminate\Http\Response;

final class PublicAiDiscoveryController extends Controller
{
    private function clean(string $value): string
    {
        $value = strip_tags($value);

        $value = preg_replace(
            '/[\x00-\x1F\x7F]+/u',
            ' ',
            $value
        ) ?? '';

        return trim(str_replace(
            ['[', ']', '<', '>'],
            '',
            $value
        ));
    }

    public function index(): Response
    {
        abort_unless(
            config('seo.publication_enabled'),
            404
        );

        $site = rtrim(
            (string) config('seo.site_url'),
            '/'
        );

        $lines = [
            '# NoScam.vn',
            '',
            '> Website cung cấp thông tin tra cứu, '
                .'hỗ trợ tài khoản và danh mục dịch vụ số.',
            '',
            'Nội dung do NoScam.vn xuất bản.',
            'Giá và điều kiện dịch vụ có thể thay đổi.',
            'Không bảo đảm kết quả xử lý của nền tảng, '
                .'thứ hạng tìm kiếm hoặc tương tác tự nhiên.',
            'Quyền sử dụng nội dung tuân theo chính sách '
                .'được công bố tại robots.txt.',
            '',
            '## Trang chính',
            '',
            "- [Trang chủ]({$site}/)",
            "- [Giới thiệu]({$site}/about)",
            "- [Hướng dẫn]({$site}/guide)",
            "- [Danh mục dịch vụ]({$site}/social-services)",
            "- [Tra cứu]({$site}/search)",
            "- [Báo cáo]({$site}/report)",
            "- [Blog]({$site}/blog)",
            "- [Sitemap]({$site}/sitemap.xml)",
            '',
            '## Bài viết đã xuất bản',
            '',
        ];

        // NOSCAM_FREE_TOOLS_V7_DISCOVERY
        // Keep the article heading after the tool directory.
        array_pop($lines);
        array_pop($lines);

        $lines[] = '## Công cụ trực tuyến miễn phí';
        $lines[] = '';
        $lines[] = "- [Danh mục công cụ]({$site}/cong-cu)";

        foreach (PublicFreeToolsController::catalog() as $tool) {
            $title = $this->clean($tool['title']);
            $description = $this->clean($tool['description']);
            $slug = $tool['slug'];

            $lines[] = "- [{$title}]({$site}/{$slug}): {$description}";
        }

        $lines[] = '';
        $lines[] = '## Bài viết đã xuất bản';
        $lines[] = '';

        $articles = SeoArticle::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderBy('slug')
            ->select([
                'slug',
                'heading',
                'description',
            ])
            ->cursor();

        foreach ($articles as $article) {
            $slug = (string) $article->slug;

            if (!preg_match(
                '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                $slug
            )) {
                continue;
            }

            $heading = $this->clean(
                (string) $article->heading
            );

            $description = $this->clean(
                (string) $article->description
            );

            if ($heading === '') {
                continue;
            }

            $lines[] = "- [{$heading}]({$site}/{$slug})"
                .": {$description}";
        }

        $lines[] = '';

        // NOSCAM_TOPIC_HUB_DISCOVERY_V7
        $lines[] = '## Chủ đề kiến thức NoScam.vn';
        $lines[] = '';

        $lines[] = "- [Instagram]({$site}/instagram): Dịch vụ, phát triển và bảo mật tài khoản.";
        $lines[] = "- [TikTok]({$site}/tiktok): Dịch vụ và phát triển tài khoản.";
        $lines[] = "- [Facebook]({$site}/facebook): Dịch vụ và bảo mật tài khoản.";
        $lines[] = "- [Chống lừa đảo]({$site}/chong-lua-dao): An toàn giao dịch và bảo mật trực tuyến.";

        $lines[] = '';

        return response(
            implode("\n", $lines),
            200,
            [
                'Content-Type' =>
                    'text/plain; charset=UTF-8',

                'Cache-Control' =>
                    'public, max-age=300',

                'X-Content-Type-Options' =>
                    'nosniff',
            ]
        );
    }
}
