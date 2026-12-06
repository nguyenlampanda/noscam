<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'NoScam.vn')</title>
    <meta name="robots" content="@yield('robots', 'index, follow')">
    @yield('metadata')
    <link rel="icon" href="/avatar.png">
    <link rel="stylesheet" href="/seo-public.css">
</head>
<body>
    <header class="header">
        <nav class="container navigation" aria-label="Điều hướng chính">
            <a class="brand" href="/">NoScam.vn</a>
            <a href="/social-services">Dịch vụ mạng xã hội</a>
            <a href="/digital-services">Dịch vụ số</a>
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
</body>
</html>
