@extends('seo.layout')

@section('title', $article->title)

@section('metadata')
    <meta name="description" content="{{ $article->description }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="article">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:site_name" content="NoScam.vn">
    <meta property="og:title" content="{{ $article->title }}">
    <meta property="og:description" content="{{ $article->description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $site }}/avatar.png">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $article->title }}">
    <meta name="twitter:description" content="{{ $article->description }}">
    <meta name="twitter:image" content="{{ $site }}/avatar.png">

    <script type="application/ld+json">{!! json_encode(
        $schema,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_THROW_ON_ERROR
    ) !!}</script>
@endsection

@section('content')
    <nav class="breadcrumb" aria-label="Đường dẫn">
        <a href="/">Trang chủ</a> /
        <a href="/blog">Blog</a> /
        {{ $article->heading }}
    </nav>

    <article class="panel">
        <h1>{{ $article->heading }}</h1>

        <p class="intro">{{ $article->description }}</p>

        <p class="muted">
            NoScam.vn ·
            Cập nhật {{ $article->updated_at->format('d/m/Y') }}
        </p>

        <a class="button" href="{{ $serviceLink }}">
            Xem dịch vụ và bảng giá
        </a>

        <nav class="toc" aria-label="Mục lục">
            <strong>Mục lục</strong>
            <ol>
                @foreach($article->sections as $index => $section)
                    <li>
                        <a href="#section-{{ $index + 1 }}">
                            {{ $section[0] }}
                        </a>
                    </li>
                @endforeach
            </ol>
        </nav>

        @foreach($article->sections as $index => $section)
            <section id="section-{{ $index + 1 }}">
                <h2>{{ $section[0] }}</h2>
                <p class="body-text">{{ $section[1] }}</p>
            </section>
        @endforeach

        @if(count($article->faq))
            <section>
                <h2>Câu hỏi thường gặp</h2>

                @foreach($article->faq as $item)
                    <details>
                        <summary>{{ $item[0] }}</summary>
                        <p class="body-text">{{ $item[1] }}</p>
                    </details>
                @endforeach
            </section>
        @endif

        @if($related->isNotEmpty())
            <section>
                <h2>Bài viết liên quan</h2>
                <ul>
                    @foreach($related as $item)
                        <li>
                            <a href="/{{ $item->slug }}">
                                {{ $item->heading }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="contact">
            <h2>Liên hệ NoScam.vn</h2>
            <p>Zalo: <strong>{{ config('seo.contact_phone') }}</strong></p>
            <p>Không cung cấp mật khẩu hoặc mã OTP cho người khác.</p>
            <a class="button" href="{{ config('seo.zalo_url') }}">
                Liên hệ qua Zalo
            </a>
        </section>
    </article>
@endsection
