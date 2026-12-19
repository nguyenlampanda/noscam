<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'NoScam.vn')</title>
    <meta name="robots" content="@yield('robots', 'index, follow')">
    @yield('metadata')
    <link rel="icon" href="/brand-icon-v1.png">
    <link rel="stylesheet" href="/seo-public.css?v=e50e2e70fa441828">
</head>
<body>
    @include('seo.navigation')

    <main class="container main">
        @yield('content')
    </main>

    @include('seo.footer')
    @if (!str_contains(strtolower(trim($__env->yieldContent('robots', 'index, follow'))), 'noindex'))
        <script src="/seo-analytics.js" defer></script>
    <script src="/seo-live-presence.js?v=3" defer></script>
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
        <p>Khi bật thống kê, NoScam ghi nhận trạng thái hoạt động gần đây, nhóm trang và thông tin thiết bị (hãng, model nếu có, hệ điều hành, trình duyệt và chế độ PWA). Nếu đã đăng nhập, trạng thái được liên kết với tài khoản để quản trị viên hỗ trợ vận hành. Dữ liệu được dọn định kỳ, thông thường trong 10–15 phút sau lần hoạt động cuối. Bạn có thể tắt tính năng này cùng thống kê truy cập.</p>
        <button type="button" id="seo-analytics-toggle">
            Tùy chọn thống kê truy cập
        </button>
        <p id="seo-analytics-status" aria-live="polite"></p>
    </details>
</body>
</html>
