<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $hub['title'] }}</title>
    <meta name="description" content="{{ $hub['description'] }}">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="NoScam.vn">
    <meta property="og:title" content="{{ $hub['title'] }}">
    <meta property="og:description" content="{{ $hub['description'] }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="https://noscam.vn/brand-share-v1.jpg">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="/brand-logo-v1.png">
    <script type="application/ld+json">{!! $schemaJson !!}</script>
    <script src="/seo-analytics.js" defer></script>
    <style>
        *{box-sizing:border-box}
        body{
            margin:0;
            background:#f8fafc;
            color:#172033;
            font-family:system-ui,-apple-system,BlinkMacSystemFont,sans-serif;
            font-size:16px;
            line-height:1.7
        }
        a{color:#1d4ed8;text-decoration:none;overflow-wrap:anywhere}
        a:hover{text-decoration:underline}
        a:focus-visible{outline:3px solid #2563eb;outline-offset:4px}
        .wrap{width:min(1100px,calc(100% - 32px));margin:auto}
        .site-header{background:#fff;border-bottom:1px solid #e2e8f0}
        .header-inner{
            display:flex;
            align-items:center;
            justify-content:space-between;
            flex-wrap:wrap;
            gap:14px;
            padding:18px 0
        }
        .brand{font-size:22px;font-weight:800;color:#172033}
        nav{display:flex;flex-wrap:wrap;gap:16px}
        .breadcrumbs{font-size:14px;margin:24px 0;color:#475569}
        .hero{
            background:#fff;
            border:1px solid #dbe4ef;
            border-radius:20px;
            padding:clamp(22px,5vw,48px);
            margin-bottom:28px
        }
        .eyebrow{font-size:14px;font-weight:700;color:#1d4ed8}
        h1{
            font-size:clamp(27px,4vw,43px);
            line-height:1.25;
            margin:12px 0 18px;
            overflow-wrap:anywhere
        }
        h2{font-size:24px;line-height:1.4;margin:0 0 12px}
        h3{font-size:19px;line-height:1.45;margin:0 0 10px}
        p{margin:0 0 14px}
        .hero p{max-width:800px}
        .jump-links{display:flex;flex-wrap:wrap;gap:10px;margin-top:22px}
        .jump-links a{
            border:1px solid #bfdbfe;
            background:#eff6ff;
            border-radius:10px;
            padding:9px 14px
        }
        .groups{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:18px;
            margin-bottom:30px
        }
        .panel{
            background:#fff;
            border:1px solid #e2e8f0;
            border-radius:16px;
            padding:24px;
            min-width:0
        }
        .panel p{color:#475569}
        .panel ul{margin:12px 0 0;padding:0;list-style:none}
        .panel li{border-top:1px solid #e2e8f0;padding:12px 0}
        .panel li a{display:block;font-weight:600}
        .content{max-width:850px;margin:0 auto 28px}
        .content section{margin-top:24px}
        .notice{
            background:#eff6ff;
            border:1px solid #bfdbfe;
            border-radius:12px;
            padding:20px;
            margin:24px 0
        }
        .other-topics{margin:30px 0}
        footer{border-top:1px solid #e2e8f0;padding:26px 0;color:#475569}
        @media(max-width:700px){
            .groups{grid-template-columns:1fr}
            .panel{padding:20px}
            nav{gap:12px;font-size:14px}
            .hero{border-radius:14px}
        }
    </style>
</head>
<body>
<header class="site-header">
    <div class="wrap header-inner">
        <a class="brand" href="/">NoScam.vn</a>
        <nav aria-label="Điều hướng chính">
            <a href="/social-services">Dịch vụ</a>
            <a href="/search">Tra cứu</a>
            <a href="/cong-cu">Công cụ</a>
            <a href="/blog">Kiến thức</a>
        </nav>
    </div>
</header>

<main class="wrap" data-topic-hub="v7">
    <nav class="breadcrumbs" aria-label="Đường dẫn">
        <a href="/">Trang chủ</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $hub['name'] }}</span>
    </nav>

    <section class="hero">
        <div class="eyebrow">Trung tâm kiến thức NoScam.vn</div>
        <h1>{{ $hub['heading'] }}</h1>
        <p>{{ $hub['intro'] }}</p>

        <div class="jump-links">
            @foreach($hub['groups'] as $index => $group)
                <a href="#group-{{ $index + 1 }}">
                    {{ $group['title'] }}
                </a>
            @endforeach
        </div>
    </section>

    <div class="groups">
        @foreach($hub['groups'] as $index => $group)
            <section class="panel" id="group-{{ $index + 1 }}">
                <h2>{{ $group['title'] }}</h2>
                <p>{{ $group['description'] }}</p>

                <ul>
                    @foreach($group['links'] as $link)
                        <li>
                            <a href="{{ $link['path'] }}">
                                {{ $link['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>

    <article class="panel content">
        <h2>Những điều cần biết về {{ $hub['name'] }}</h2>

        @foreach($hub['sections'] as $section)
            <section>
                <h3>{{ $section[0] }}</h3>
                <p>{{ $section[1] }}</p>
            </section>
        @endforeach

        <div class="notice">
            @if($hub['slug'] === 'chong-lua-dao')
                Công cụ và thông tin cộng đồng chỉ hỗ trợ
                quá trình xác minh, không bảo đảm giao dịch
                an toàn hoặc thay thế kết luận của cơ quan
                có thẩm quyền.
            @else
                Hãy đọc điều kiện của từng dịch vụ và quy định
                của nền tảng. Chỉ số tương tác không bảo đảm
                doanh thu, thứ hạng hoặc khả năng được đề xuất.
            @endif
        </div>
    </article>

    <section class="other-topics">
        <h2>Khám phá các chủ đề khác</h2>
        <div class="jump-links">
            @foreach($hubs as $other)
                @if($other['slug'] !== $hub['slug'])
                    <a href="/{{ $other['slug'] }}">
                        {{ $other['name'] }}
                    </a>
                @endif
            @endforeach

            <a href="/cong-cu">Công cụ miễn phí</a>
            <a href="/blog">Tất cả bài viết</a>
        </div>
    </section>
</main>

<footer>
    <div class="wrap">
        <strong>NoScam.vn</strong>
        <p>Kiến thức, dịch vụ mạng xã hội và an toàn giao dịch.</p>
        <nav aria-label="Thông tin website">
            <a href="/about">Giới thiệu</a>
            <a href="/guide">Hướng dẫn</a>
            <a href="/search">Tra cứu</a>
            <a href="/blog">Blog</a>
        </nav>
    </div>
</footer>
</body>
</html>
