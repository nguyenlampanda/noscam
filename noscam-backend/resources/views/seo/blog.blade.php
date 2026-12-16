@extends('seo.layout')

@section('title', 'Blog và hướng dẫn | NoScam.vn')

@section('robots', $articles->total() > 0 ? 'index, follow' : 'noindex, follow')

@section('metadata')
    @php
        $blogCanonical = $site.'/blog'.(
            $articles->currentPage() > 1
                ? '?page='.$articles->currentPage()
                : ''
        );

        $blogSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            '@id' => $blogCanonical.'#webpage',
            'url' => $blogCanonical,
            'name' => 'Blog và hướng dẫn | NoScam.vn',
            'inLanguage' => 'vi-VN',
            'publisher' => [
                '@type' => 'Organization',
                'alternateName' => 'NoScam',
                'sameAs' => [
                    'https://web.facebook.com/profile.php?id=100066606453594',
                    'https://www.instagram.com/tangfollowuytin.dayne/',
                ],
                'telephone' => '+84909172556',
                'contactPoint' => [
                    '@type' => 'ContactPoint',
                    'telephone' => '+84909172556',
                    'contactType' => 'customer support',
                    'availableLanguage' => ['vi'],
                ],
                '@id' => $site.'/#organization',
                'name' => 'NoScam.vn',
                'url' => $site.'/',
                'logo' => $site.'/brand-logo-v1.png',
                'description' => 'NoScam.vn cung cấp dịch vụ mạng xã hội: tăng follow, like, view Facebook, Instagram, TikTok và YouTube. Bảng giá minh bạch, đặt hàng trực tuyến.',
            ],
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => $articles->getCollection()
                    ->values()
                    ->map(fn ($item, $index) => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'url' => $site.'/'.$item->slug,
                        'name' => $item->heading,
                    ])->all(),
            ],
        ];
    @endphp

    <meta property="og:type" content="website">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:site_name" content="NoScam.vn">
    <meta property="og:title" content="Blog và hướng dẫn | NoScam.vn">
    <meta property="og:description" content="Kiến thức mạng xã hội, hướng dẫn sử dụng dịch vụ và bảo mật tài khoản.">
    <meta property="og:url" content="{{ $blogCanonical }}">
    <meta property="og:image" content="{{ $site }}/brand-share-v1.jpg">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Blog và hướng dẫn | NoScam.vn">
    <meta name="twitter:description" content="Kiến thức mạng xã hội và bảo mật tài khoản.">
    <meta name="twitter:image" content="{{ $site }}/brand-share-v1.jpg">

    <script type="application/ld+json">{!! json_encode(
        $blogSchema,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_THROW_ON_ERROR
    ) !!}</script>
    <meta name="description" content="Bài viết, kiến thức và hướng dẫn sử dụng dịch vụ mạng xã hội tại NoScam.vn.">
    <link rel="canonical" href="{{ $site }}/blog{{ $articles->currentPage() > 1 ? '?page='.$articles->currentPage() : '' }}">
@endsection

@section('content')
    <h1>Blog NoScam.vn</h1>

            {{-- NOSCAM_FREE_TOOLS_V7_BLOG --}}
            <section aria-label="Công cụ miễn phí">
                <p>
                    Khám phá bộ công cụ miễn phí của NoScam.vn:
                    kiểm tra dấu hiệu rủi ro giao dịch,
                    bảo mật tài khoản, checklist mua hàng
                    và tính tăng trưởng mạng xã hội.
                    <a href="/cong-cu">
                        Xem tất cả công cụ miễn phí
                    </a>.
                </p>
            </section>

    <p class="intro">
        Kiến thức mạng xã hội, hướng dẫn sử dụng dịch vụ và bảo mật tài khoản.
    </p>


    {{-- NOSCAM_TOPIC_HUB_DISCOVERY_V7 --}}
    <section
        class="panel"
        data-seo-topic-discovery="v7"
        aria-label="Khám phá theo chủ đề"
    >
        <h2>Khám phá kiến thức theo chủ đề</h2>

        <p>
            Tìm hiểu dịch vụ mạng xã hội, hướng dẫn
            phát triển tài khoản, bảo mật và
            phòng tránh lừa đảo.
        </p>

        <ul>
            <li>
                <a href="/instagram">
                    Instagram: dịch vụ, phát triển và bảo mật
                </a>
            </li>
            <li>
                <a href="/tiktok">
                    TikTok: dịch vụ và phát triển tài khoản
                </a>
            </li>
            <li>
                <a href="/facebook">
                    Facebook: dịch vụ và bảo mật tài khoản
                </a>
            </li>
            <li>
                <a href="/chong-lua-dao">
                    Chống lừa đảo và an toàn trực tuyến
                </a>
            </li>
        </ul>
    </section>

    <div class="article-grid">
        @forelse($articles as $article)
            <article class="panel">
                <h2>
                    <a href="/{{ $article->slug }}">
                        {{ $article->heading }}
                    </a>
                </h2>
                <p>{{ $article->description }}</p>
                <a href="/{{ $article->slug }}">Đọc bài viết</a>
            </article>
        @empty
            <p>Chưa có bài viết được xuất bản.</p>
        @endforelse
    </div>

    <nav class="pagination" aria-label="Phân trang">
        @if($articles->currentPage() > 1)
            <a href="/blog{{ $articles->currentPage() > 2 ? '?page='.($articles->currentPage()-1) : '' }}">
                Trang trước
            </a>
        @endif

        <span>
            {{ $articles->currentPage() }}/{{ $articles->lastPage() }}
        </span>

        @if($articles->hasMorePages())
            <a href="/blog?page={{ $articles->currentPage()+1 }}">
                Trang sau
            </a>
        @endif
    </nav>
@endsection
