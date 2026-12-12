<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'NoScam.vn')</title>
    <meta name="robots" content="@yield('robots', 'index, follow')">
    @yield('metadata')
    <link rel="icon" href="/brand-icon-v1.png">
    <link rel="stylesheet" href="/seo-public.css">
</head>
<body>
    <header class="header">
        <nav class="container navigation" aria-label="Điều hướng chính">
            <a class="brand" href="/">NoScam.vn</a>
            <a href="/social-services">Dịch vụ mạng xã hội</a>
            <a href="/social-services?platform=digital">Dịch vụ khác</a>
            <a href="/blog">Blog</a>
            <a href="/guide">Hướng dẫn</a>
            <a href="/login">Đăng nhập</a>
        </nav>
    </header>

    <main class="container main">
        @yield('content')
    </main>

    <footer class="footer">
        <div class="container">
            <strong>NoScam.vn</strong>
            <p>
                <a href="/">Trang chủ</a> ·
                <a href="/about">Giới thiệu</a> ·
                <a href="/blog">Blog</a>
            </p>
            <p>Zalo: {{ config('seo.contact_phone') }}</p>
        </div>
    </footer>
    @if (!str_contains(strtolower(trim($__env->yieldContent('robots', 'index, follow'))), 'noindex'))
        <script src="/seo-analytics.js" defer></script>
    @endif
    <details style="max-width:960px;margin:16px auto;padding:12px">
        <summary>Quyền riêng tư và thống kê truy cập</summary>
        <p>NoScam sử dụng mã phiên, nhóm trang, nguồn truy cập
        và thời gian hoạt động để cải thiện website.
        Trên các bài viết, hệ thống còn thống kê lượt bấm
        nút dịch vụ, Zalo và gọi điện, không ghi nội dung liên hệ.</p>
        <p>Dữ liệu phiên được lưu khoảng 30 ngày kể từ lần hoạt động cuối;
        dữ liệu lượt bấm được lưu khoảng 30 ngày kể từ thời điểm
        ghi nhận. Bạn có thể tắt cả hai loại thống kê trên
        trình duyệt này.</p>
        <p>Lựa chọn này không tắt nhật ký bảo mật,
        giao dịch hoặc thống kê mạng Cloudflare.</p>
        <button type="button" id="seo-analytics-toggle">
            Tùy chọn thống kê truy cập
        </button>
        <p id="seo-analytics-status" aria-live="polite"></p>
    </details>
</body>
</html>
