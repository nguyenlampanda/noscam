<?php

namespace App\Services;

/**
 * Dated public retail references for admin comparison only. No reference
 * certifies supplier entitlement, resale rights, region or term equivalence.
 */
class DigitalOfficialPricing
{
    private const CHECKED = '2027-01-02';

    private const USD_VND = 26200;

    private const FX_SOURCE = 'https://vietindex.net/exchange_rates/USD';

    public static function reference(string $name, string $category): ?array
    {
        $n = mb_strtolower($name);
        $category = self::category($name, $category);
        $year = preg_match('/(?:\b12\s*(?:m\b|tháng)|\b1\s*(?:y\b|năm))/u', $n) === 1;
        $threeMonths = preg_match('/\b3\s*(?:m\b|tháng)/u', $n) === 1;

        if (str_contains($n, 'adobe express')) {
            return self::entry('Adobe Express Premium', 'https://www.adobe.com/vn_vi/creativecloud/plans.html', 9.99, 'USD', 'Mỗi tháng gồm VAT tại Việt Nam; kiểm tra kỳ thanh toán của gói nguồn.');
        }
        if ($category === 'adobe') {
            return self::entry('Creative Cloud Pro cá nhân', 'https://www.adobe.com/vn_vi/creativecloud/pro/plans.html', 33.99, 'USD', 'Việt Nam; giá thường mỗi tháng, cam kết năm, gồm VAT; không tương đương mặc định với gói nguồn 1 tháng.');
        }
        if ($category === 'chatgpt' && ! str_contains($n, 'api') && ! str_contains($n, 'credit')) {
            if (str_contains($n, 'business') || str_contains($n, 'bussiness')) {
                return self::entry('ChatGPT Business suất tiêu chuẩn', 'https://openai.com/vi-VN/business/pricing/', 25, 'USD', 'Mỗi người/tháng khi trả theo tháng; không phải giá admin hay nhiều suất.');
            }
            if (str_contains($n, 'plus')) {
                return self::entry('ChatGPT Plus', 'https://help.openai.com/en/articles/6950777-what-is-chatgpt-plus', 20, 'USD', 'Cá nhân, mỗi tháng; không bao gồm API; giá địa phương có thể khác.');
            }
        }
        if ($category === 'claude' && str_contains($n, 'max') && str_contains($n, '5x') && ! str_contains($n, 'api')) {
            return self::entry('Claude Max 5x', 'https://claude.com/pricing', 100, 'USD', 'Cá nhân mỗi tháng; cần xác minh mã nâng cấp và thời hạn.');
        }
        if ($category === 'claude' || $category === 'codex' || ($category === 'chatgpt' && str_contains($n, 'api'))) {
            return self::entry('Bảng giá theo API hoặc gói của hãng', match ($category) {
                'claude' => 'https://claude.com/pricing',
                default => 'https://openai.com/api/pricing/',
            }, null, null, 'Credit, token và thời hạn nguồn không tương đương với đăng ký cá nhân; cần xác minh mô hình và quyền phân phối.');
        }
        if ($category === 'spotify' && $threeMonths) {
            return self::entry('Spotify Premium Individual 3 tháng', 'https://www.spotify.com/vn-vi/premium/', 195000, 'VND', 'Việt Nam, trả trước 3 tháng cho 1 tài khoản; không bao gồm dùng chung.');
        }
        if ($category === 'microsoft-365' && $year) {
            if (str_contains($n, 'premium')) {
                return self::entry('Microsoft 365 Premium toàn gói', 'https://www.microsoft.com/vi-vn/microsoft-365/buy/microsoft-365-family', 5099000, 'VND', 'Giá gia hạn 1 năm, tối đa 6 người; giá toàn gói không phải giá một suất.');
            }
            if (str_contains($n, '5 slots')) {
                return self::entry('Microsoft 365 Family toàn gói', 'https://www.microsoft.com/vi-vn/microsoft-365/buy/microsoft-365-family', 2599000, 'VND', 'Giá gia hạn một năm, 1–6 người; cần xác minh loại gói và quyền chia sẻ.');
            }
        }
        if (in_array($category, ['gemini', 'veo'], true) && (str_contains($n, '20x') || str_contains($n, '30tb'))) {
            return self::entry('Google AI Ultra hạng 20x', 'https://blog.google/products-and-platforms/products/google-one/google-ai-subscriptions/', 200, 'USD', 'Giá công bố mỗi tháng cho hạng 20x; 30 TB theo bảng gói; giá Việt Nam và quyền lợi nguồn cần xác minh.');
        }
        if ($category === 'gemini' && str_contains($n, 'pro') && ! str_contains($n, 'admin') && ! str_contains($n, 'pixel')) {
            return self::entry('Google AI Pro', 'https://one.google.com/about/google-ai-plans/?gl=VN&hl=vi', 19.99, 'USD', 'Tham chiếu mỗi tháng, 5 TB; không tự nhân giá cho gói nhiều tháng hoặc dùng làm giá địa phương.');
        }
        if ($category === 'grok' && ! str_contains($n, 'credit') && ! str_contains($n, 'cursor')) {
            if (str_contains($n, 'grok plus')) {
                return self::entry('Grok Plus', 'https://grok.com/pricing', 8, 'USD', 'Mỗi tháng, chưa thuế/phí.');
            }
            if (str_contains($n, 'grok premium')) {
                return self::entry('Grok Premium', 'https://grok.com/pricing', 30, 'USD', 'Mỗi tháng, chưa thuế/phí; cần xác minh quyền lợi.');
            }
            if (str_contains($n, 'super grok')) {
                return self::entry('Grok Super', 'https://grok.com/pricing', 100, 'USD', 'Mỗi tháng, chưa thuế/phí; không tương đương gói một ngày.');
            }
        }
        if ($category === 'gamma' && str_contains($n, 'ultra')) {
            return self::entry('Gamma Ultra', 'https://gamma.app/pricing', 90, 'USD', 'Tương đương mỗi tháng khi trả cả năm 1.080 USD; không phải giá gói tháng riêng.');
        }
        if ($category === 'canva' && preg_match('/\bedu\b/u', $n)) {
            return self::entry('Canva Education', 'https://www.canva.com/education/eligibility-guidelines/', 0, 'VND', 'Miễn phí cho giáo viên/học sinh K–12 đủ điều kiện; không dùng giá thương mại để so sánh.');
        }
        if (str_contains($n, '9 proxy') || str_contains($n, '9proxy')) {
            return self::entry('9Proxy', 'https://9proxy.com/residential-proxy-ip', null, null, 'Cần đối chiếu IP/GB, vùng, loại proxy và hạn sử dụng.');
        }
        if (str_contains($n, 'cliproxy')) {
            return self::entry('Cliproxy', 'https://cliproxy.com/pricing/premium-proxies/', null, null, 'Cần đối chiếu IP/GB, vùng, loại proxy và hạn sử dụng.');
        }

        if ($category === 'heygen' && str_contains($n, 'creator')) {
            return self::entry('HeyGen Creator', 'https://www.heygen.com/vi-vn/pricing', 29, 'USD', 'Mỗi tháng, 600 credits; cần kiểm tra hạn sử dụng nguồn.');
        }
        if ($category === 'elevenlabs' && str_contains($n, 'creator')) {
            return self::entry('ElevenLabs Creator', 'https://elevenlabs.io/pricing', 22, 'USD', 'Giá thường mỗi tháng, 121.000 credits; không dùng ưu đãi tháng đầu làm giá gốc.');
        }
        if ($category === 'elevenlabs' && str_contains($n, '10k')) {
            return self::entry('ElevenLabs Free', 'https://elevenlabs.io/pricing', 0, 'USD', 'Gói miễn phí 10.000 credits/tháng; không phải mã nạp credit riêng.');
        }
        if ($category === 'figma' && ! str_contains($n, 'edu')) {
            return self::entry('Figma Professional Full seat', 'https://www.figma.com/pricing/', 16, 'USD', 'Mỗi tháng theo bảng giá; cần xác minh loại suất và kỳ thanh toán trước khi so với gói 1 năm.');
        }
        if ($category === 'zoom') {
            return self::entry('Zoom Workplace Pro', 'https://www.zoom.com/en/products/collaboration-tools/zoom-workplace-pro/', 15.99, 'USD', 'Mỗi người/tháng, trả theo tháng; gói 14 hoặc 28 ngày không mặc định tương đương.');
        }
        if ($category === 'kiro') {
            if (str_contains($n, 'free')) {
                return self::entry('Kiro Free', 'https://kiro.dev/pricing/', 0, 'USD', '50 credits mỗi tháng; không phải hàng thương mại tương đương.');
            }

            return self::entry('Kiro Pro', 'https://kiro.dev/pricing/', 20, 'USD', 'Mỗi người/tháng, 1.000 credits; giá thương mại không áp dụng trực tiếp cho Edu.');
        }
        if ($category === 'canva' && str_contains($n, 'nonprofit')) {
            return self::entry('Canva Nonprofits', 'https://www.canva.com/nonprofits/', 0, 'VND', 'Miễn phí cho tổ chức đủ điều kiện, tối đa 50 người dùng; không dùng giá Canva Pro để quảng cáo giảm giá.');
        }
        if (str_contains($n, 'proton vpn')) {
            return self::entry('Proton VPN Plus', 'https://account.protonvpn.com/pricing', 9.99, 'USD', 'Giá 1 tháng, tối đa 10 thiết bị; không tự áp cho gói 25 ngày hoặc 1 thiết bị.');
        }
        if (str_contains($n, 'expressvpn') || str_contains($n, 'express vpn')) {
            return self::entry('ExpressVPN', 'https://www.expressvpn.com/checkout2?billingCycle=1+Month', 12.95, 'USD', 'Tham chiếu gói một tháng, điều kiện thiết bị và thuế có thể khác.');
        }
        if (str_contains($n, 'hma vpn')) {
            return self::entry('HMA VPN', 'https://www.hidemyass.com/en-us/pricing', null, null, 'Giá thay đổi theo thiết bị, thời hạn, ưu đãi và điều kiện gia hạn.');
        }
        if (str_contains($n, 'nordvpn') || str_contains($n, 'nord vpn')) {
            return self::entry('NordVPN', 'https://nordvpn.com/pricing/', null, null, 'Cần biết đúng hạng gói, số thiết bị và kỳ thanh toán.');
        }
        if (str_contains($n, 'surfshark')) {
            return self::entry('Surfshark VPN', 'https://surfshark.com/pricing', null, null, 'Cần đối chiếu Starter, One hoặc One+ và kỳ thanh toán.');
        }
        if (str_contains($n, 'hotspot shield')) {
            return self::entry('Hotspot Shield', 'https://www.hotspotshield.com/select-plan/', null, null, 'Cần kiểm tra kỳ thanh toán và giá gia hạn.');
        }
        if (str_contains($n, 'adguard')) {
            return self::entry('AdGuard VPN', 'https://adguard-vpn.com/en/license.html', null, null, 'Cần kiểm tra loại đăng ký và thời hạn.');
        }
        if (str_contains($n, 'norton vpn')) {
            return self::entry('Norton VPN', 'https://us.norton.com/products/norton-vpn', null, null, 'Gói 7 ngày không có giá tương đương được xác minh.');
        }
        if (str_contains($n, 'pia vpn')) {
            return self::entry('Private Internet Access', 'https://helpdesk.privateinternetaccess.com/hc/en-us/articles/54630854874779-What-Subscriptions-Are-Available-With-PIA', null, null, 'Cần xem giá tại checkout, đối chiếu thời hạn.');
        }

        $links = [
            'capcut-pro' => ['CapCut', 'https://www.capcut.com/vi-vn/pricing/', 'Giá thay đổi theo quốc gia, thiết bị, gói và credits; cần lấy giá tại checkout.'],
            'canva' => ['Canva', 'https://www.canva.com/vi_vn/pricing/', 'Phân biệt Pro, Edu, Nonprofits và số suất; giá khu vực cần xác minh.'],
            'gemini' => ['Google AI', 'https://one.google.com/intl/vi/about/google-ai-plans/', 'Phân biệt lưu trữ, hạng AI, credit, quyền chia sẻ.'],
            'veo' => ['Google AI / Flow', 'https://one.google.com/intl/vi/about/google-ai-plans/', 'Gói credit và family slot không mặc định tương đương.'],
            'driver' => ['Google One', 'https://one.google.com/intl/vi/about/plans/', 'Đối chiếu dung lượng và chu kỳ thanh toán.'],
            'grok' => ['Grok', 'https://grok.com/pricing', 'Phân biệt Plus, Premium, Super, Ultra và credit API.'],
            'cursor' => ['Cursor', 'https://cursor.com/pricing', 'Không quy đổi số request thành giá gói tháng nếu chưa rõ hạn mức.'],
            'netflix' => ['Netflix', 'https://help.netflix.com/vi/node/24926', 'Giá theo quốc gia và loại gói; không so sánh một suất hoặc cookie với tài khoản đầy đủ.'],
            'youtube' => ['YouTube Premium', 'https://www.youtube.com/premium', 'Kiểm tra giá Việt Nam tại checkout và loại tài khoản.'],
            'duolingo' => ['Duolingo', 'https://vi.duolingo.com/super', 'Giá theo vùng, loại gói và kỳ thanh toán.'],
            'memrise-pro' => ['Memrise', 'https://explore.memrise.com/help', 'Giá trọn đời cần xem khi đăng nhập tại quốc gia tương ứng.'],
            'gamma' => ['Gamma', 'https://gamma.app/pricing', 'Cần xác minh giá Ultra theo kỳ thanh toán.'],
            'kling' => ['Kling AI', 'https://klingai.com/', 'Cần xác minh đúng gói và số credit.'],
            'meitu-wink' => ['Wink / Meitu', 'https://pro.meitu.com/wink-cut/agreements/common/service/service-vi.html', 'Giá trong ứng dụng theo nền tảng và vùng; không tự quy đổi.'],
            'deepseek' => ['DeepSeek API', 'https://api-docs.deepseek.com/quick_start/pricing/', 'Giá theo token đầu vào/đầu ra và model; không tương đương gói token tổng hợp.'],
            'gpm-login' => ['GPM Login', 'https://gpmlogin.com/terms?lang=en', 'Cần xác minh giá bản quyền, thời hạn, thiết bị và quyền phân phối.'],
            'github' => ['GitHub Education', 'https://education.github.com/pack', 'Quyền lợi dành cho đối tượng đủ điều kiện; không dùng giá thương mại để so sánh.'],
        ];

        if (! isset($links[$category])) {
            return null;
        }
        [$plan, $url, $terms] = $links[$category];

        return self::entry($plan, $url, null, null, $terms);
    }

    public static function category(string $name, string $category): string
    {
        $n = mb_strtolower($name);
        $aliases = ['chat-gpt' => 'chatgpt', 'cusor' => 'cursor', 'capcut' => 'capcut-pro', 'khac' => 'other'];
        $category = $aliases[$category] ?? $category;
        // Name-based recovery applies only to the supplier catch-all categories.
        if ($category === 'other') {
            $brands = [
                'adobe' => 'adobe', 'canva' => 'canva', 'capcut' => 'capcut-pro', 'figma' => 'figma',
                'gemini' => 'gemini', 'google flow' => 'veo', 'veo3' => 'veo', 'kiro' => 'kiro',
                'express vpn' => 'vpn-fake-ip', 'nord vpn' => 'vpn-fake-ip', 'nordvpn' => 'vpn-fake-ip',
                'hma vpn' => 'vpn-fake-ip', 'proxy' => 'proxy',
            ];
            foreach ($brands as $needle => $value) {
                if (str_contains($n, $needle)) {
                    return $value;
                }
            }
        }
        if (str_contains($n, 'muse ai')) {
            return 'muse';
        }

        return $category;
    }

    public static function reviewReason(string $name): ?string
    {
        $name = mb_strtolower($name);
        if (preg_match('/cookie|tempmail|\botp\b|sms verify|hotmail.*100|developer pack|\bedu\b|nonprofit|học sinh|family add|dùng chung/u', $name)) {
            return 'Cần xác minh quyền sử dụng/phân phối; không tự mở bán.';
        }

        return null;
    }

    private static function entry(string $plan, string $url, int|float|null $amount, ?string $currency, string $terms): array
    {
        $price = $amount === null ? 'Chưa xác minh số tiền' : number_format($amount, $currency === 'USD' && floor($amount) != $amount ? 2 : 0, ',', '.').' '.$currency;
        $vnd = $amount === null ? null : (int) round($currency === 'USD' ? $amount * self::USD_VND : $amount);

        return [
            'plan' => $plan, 'price' => $price, 'terms' => $terms, 'url' => $url,
            'checked_at' => self::CHECKED, 'amount_vnd' => $vnd,
            'fx_rate' => $currency === 'USD' ? self::USD_VND : null,
            'fx_source' => $currency === 'USD' ? self::FX_SOURCE : null,
            'kind' => $amount === null ? 'source_only' : 'retail_reference',
        ];
    }
}
