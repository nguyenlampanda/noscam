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
    <meta property="og:image" content="{{ $site }}/brand-share-v1.jpg">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $article->title }}">
    <meta name="twitter:description" content="{{ $article->description }}">
    <meta name="twitter:image" content="{{ $site }}/brand-share-v1.jpg">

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

    <article class="panel seo-article-v4" data-seo-slug="{{ $article->slug }}">
        <header class="hero">
            <h1>{{ $article->heading }}</h1>

            <p class="intro">{{ $article->description }}</p>

            <p class="muted">
                NoScam.vn ·
                Cập nhật {{ $article->updated_at->format('d/m/Y') }}
            </p>

        </header>

        <div class="article-reading-layout">
        <nav class="toc" aria-label="Mục lục">
            <details>
                <summary>Nội dung bài viết</summary>
                <ol>
                    @if($socialPrices->isNotEmpty())
                        <li><a href="#bang-gia">Bảng giá dịch vụ</a></li>
                    @endif
                    @if($customPrices->isNotEmpty())
                        <li><a href="#bang-gia-custom">Bảng giá dịch vụ</a></li>
                    @endif
                    @foreach($article->sections as $index => $section)
                        <li>
                            <a href="#section-{{ $index + 1 }}">
                                {{ $section[0] }}
                            </a>
                        </li>
                    @endforeach
                    @if(count($article->faq))
                        <li><a href="#cau-hoi-thuong-gap">Câu hỏi thường gặp</a></li>
                    @endif
                    @if($knowledge['isKnowledge'] ?? false)
                        <li><a href="#nguon-tham-khao">Nguồn tham khảo</a></li>
                    @else
                        <li><a href="#lien-he">Liên hệ tư vấn</a></li>
                    @endif
                </ol>
            </details>
        </nav>

        <div class="article-reading-body">
        @include('seo.authority')

        {{-- NOSCAM_KNOWLEDGE_V7 --}}
        @if(($knowledge['isKnowledge'] ?? false) && !empty($knowledge['tools']))
            <section class="contact" data-seo-knowledge-tools="v7">
                <h2>Công cụ và hướng dẫn hữu ích</h2>

                <ul>
                    @foreach($knowledge['tools'] as $tool)
                        <li>
                            <a href="{{ $tool[0] }}">{{ $tool[1] }}</a>
                        </li>
                    @endforeach
                </ul>

                <p>
                    Thông tin trong bài viết nhằm hỗ trợ người đọc
                    tham khảo và đánh giá rủi ro.
                    Kết quả tra cứu cộng đồng không phải kết luận
                    của cơ quan có thẩm quyền.
                </p>
            </section>
        @endif

        @if($article->category === 'guide' && !($knowledge['isKnowledge'] ?? false))
            <section class="contact" aria-label="Tư vấn dịch vụ">
                <h2>Liên hệ hỗ trợ trực tiếp</h2>
                <p>
                    Liên hệ NoScam.vn để được kiểm tra tình trạng,
                    tư vấn phương án xử lý và báo giá phù hợp
                    với từng trường hợp.
                </p>
                <p>
                    Zalo / Hotline:
                    <strong>{{ config('seo.contact_phone') }}</strong>
                </p>
                <div class="seo-cta-group">
                    <a class="button"
                       data-seo-cta="zalo"
                       data-seo-position="top"
                       href="{{ config('seo.zalo_url') }}">
                        Liên hệ Zalo để được hỗ trợ
                    </a>
                    <a class="button seo-phone-button"
                       data-seo-cta="phone"
                       data-seo-position="top"
                       href="tel:{{ preg_replace('/[^0-9+]/', '', config('seo.contact_phone')) }}">
                        Gọi điện tư vấn
                    </a>
                </div>
                <p class="muted">
                    Không cung cấp mật khẩu, cookie,
                    mã OTP hoặc mã khôi phục.
                </p>
            </section>
        @elseif(!($knowledge['isKnowledge'] ?? false))
            <div class="seo-cta-group">
                <a class="button"
                       data-seo-cta="service"
                       data-seo-position="top"
                       href="{{ $serviceLink }}">
                        Xem bảng giá và đặt dịch vụ
                    </a>
                <a class="button"
                       data-seo-cta="zalo"
                       data-seo-position="top"
                       href="{{ config('seo.zalo_url') }}">
                        Liên hệ Zalo
                    </a>
                <a class="button seo-phone-button"
                       data-seo-cta="phone"
                       data-seo-position="top"
                       href="tel:{{ preg_replace('/[^0-9+]/', '', config('seo.contact_phone')) }}">
                        Gọi điện tư vấn
                    </a>
            </div>
        @endif

        @if($socialPrices->isNotEmpty())
            <section class="seo-pricing" id="bang-gia">
                <h2>Bảng giá dịch vụ tại NoScam.vn</h2>

                <p>
                    Tham khảo giá bán của các gói dịch vụ
                    đang được niêm yết trên hệ thống.
                    Đơn giá tính trên 1.000 lượt.
                </p>

                <div class="seo-table-wrap"
                     role="region"
                     aria-label="Bảng giá dịch vụ"
                     tabindex="0">
                    <table class="seo-price-table">
                        <caption>Danh sách gói dịch vụ tham khảo</caption>
                        <thead>
                            <tr>
                                <th scope="col">Dịch vụ</th>
                                <th scope="col">Giá / 1.000 lượt</th>
                                <th scope="col">Tối thiểu</th>
                                <th scope="col">Tối đa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($socialPrices as $service)
                                <tr>
                                    <td>{{ $service->name }}</td>
                                    <td class="seo-price">
                                        {{ rtrim(rtrim(number_format(
                                            (float) $service->sell_price_per_1000,
                                            4, ',', '.'
                                        ), '0'), ',') }} đ
                                    </td>
                                    <td>{{ number_format(
                                        $service->min_quantity, 0, ',', '.'
                                    ) }}</td>
                                    <td>{{ number_format(
                                        $service->max_quantity, 0, ',', '.'
                                    ) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="muted">
                    Tổng chi phí phụ thuộc số lượng và gói
                    dịch vụ bạn chọn. Giá và khả năng xử lý
                    được xác nhận tại thời điểm đặt hàng.
                    Vui lòng kiểm tra điều kiện dịch vụ
                    trước khi thanh toán.
                </p>

                <a class="button"
                       data-seo-cta="service"
                       data-seo-position="pricing"
                       href="{{ $serviceLink }}">
                        Xem toàn bộ dịch vụ và đặt hàng
                    </a>
            </section>
        @endif

        @if($customPrices->isNotEmpty())
            @php
                $isNewsPricing =
                    $article->slug === 'dich-vu-dang-bao';
            @endphp

            <section class="seo-pricing" id="bang-gia-custom">
                <h2>
                    {{ $isNewsPricing
                        ? 'Bảng giá dịch vụ đăng báo'
                        : 'Bảng giá dịch vụ SMS' }}
                </h2>

                <p>
                    Giá bán của các dịch vụ đang mở bán
                    tại NoScam.vn.
                </p>

                <div class="seo-table-wrap"
                     role="region"
                     aria-label="Bảng giá dịch vụ"
                     tabindex="0">
                    <table class="seo-price-table">
                        <caption>
                            Danh mục dịch vụ và giá bán
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Dịch vụ</th>
                                @if($isNewsPricing)
                                    <th scope="col">Website</th>
                                @endif
                                <th scope="col">
                                    {{ $isNewsPricing
                                        ? 'Giá / bài'
                                        : 'Giá / gói' }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($customPrices as $service)
                                <tr>
                                    <td>{{ $service->name }}</td>

                                    @if($isNewsPricing)
                                        <td>
                                            {{ $service->website_domain }}
                                        </td>
                                    @endif

                                    <td class="seo-price">
                                        {{ rtrim(rtrim(number_format(
                                            (float) $service->sell_price,
                                            4, ',', '.'
                                        ), '0'), ',') }} đ
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($isNewsPricing)
                    <p class="muted">
                        Giá áp dụng cho một bài đăng.
                        Nội dung cần đáp ứng quy định biên tập
                        của từng website. Việc đăng bài không
                        bảo đảm tài khoản được cấp tích xanh.
                    </p>
                @else
                    <p class="muted">
                        Giá áp dụng cho một gói SMS.
                        Người nhận cần đồng ý nhận tin nhắn.
                    </p>
                @endif

                <a class="button"
                   data-seo-cta="service"
                   data-seo-position="pricing"
                   href="{{ $serviceLink }}">
                    {{ $isNewsPricing
                        ? 'Xem dịch vụ đăng báo'
                        : 'Xem dịch vụ SMS' }}
                </a>
            </section>
        @endif

        {{-- NOSCAM_SEO_TOPIC_ARCHITECTURE_V6 --}}
        @php
            $seoTopic = app(
                \App\Services\Seo\SeoTopicArchitecture::class
            )->describe($article->slug);
        @endphp

        @if (!empty($seoTopic['links']))
            <section data-seo-topic-cluster="{{ $seoTopic['cluster'] }}">
                <h2>{{ $seoTopic['label'] }}: nội dung liên quan</h2>
                <nav aria-label="Nội dung cùng chủ đề">
                    <ul>
                        @foreach ($seoTopic['links'] as $topicLink)
                            <li>
                                <a href="{{ $topicLink['url'] }}"
                                   data-seo-topic-link="{{ $topicLink['slug'] }}">
                                    {{ $topicLink['heading'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            </section>
        @endif

        @foreach($article->sections as $index => $section)
            <section id="section-{{ $index + 1 }}">
                <h2>{{ $section[0] }}</h2>
                @foreach(preg_split('/\R\s*\R/u', trim($section[1]), -1, PREG_SPLIT_NO_EMPTY) as $paragraph)
                    <p class="body-text">{{ $paragraph }}</p>
                @endforeach
            </section>
        @endforeach

        @if(count($article->faq))
            <section id="cau-hoi-thuong-gap" class="seo-faq-v4">
                <h2>Câu hỏi thường gặp</h2>

                @foreach($article->faq as $item)
                    <details>
                        <summary>{{ $item[0] }}</summary>
                        @foreach(preg_split('/\R\s*\R/u', trim($item[1]), -1, PREG_SPLIT_NO_EMPTY) as $paragraph)
                            <p class="body-text">{{ $paragraph }}</p>
                        @endforeach
                    </details>
                @endforeach
            </section>
        @endif

        @if(!empty($knowledge['references']))
            <section id="nguon-tham-khao" data-seo-knowledge-references="v7">
                <h2>Nguồn tham khảo</h2>

                <ul>
                    @foreach($knowledge['references'] as $reference)
                        <li>
                            <a href="{{ $reference['url'] }}"
                               target="_blank"
                               rel="noopener noreferrer">
                                {{ $reference['name'] }}
                            </a>

                            @if(!empty($reference['publisher']))
                                <span> — {{ $reference['publisher'] }}</span>
                            @endif

                            @if(!empty($reference['scope']))
                                <p>{{ $reference['scope'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if(isset($knowledge['links']) && $knowledge['links']->isNotEmpty())
            <section data-seo-knowledge-related="v7">
                <h2>Kiến thức và hướng dẫn liên quan</h2>

                <ul>
                    @foreach($knowledge['links'] as $item)
                        <li>
                            <a href="/{{ $item->slug }}">
                                {{ $item->heading }}
                            </a>
                        </li>
                    @endforeach
                </ul>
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

        @if(!($knowledge['isKnowledge'] ?? false))
        <section class="contact" id="lien-he">
            <h2>Liên hệ tư vấn và báo giá tại NoScam.vn</h2>
            <p>
                Gửi thông tin về nhu cầu dịch vụ hoặc tình trạng
                bạn đang gặp phải để được tư vấn phương án phù hợp.
            </p>
            <p>Zalo: <strong>{{ config('seo.contact_phone') }}</strong></p>
            <p>Không cung cấp mật khẩu hoặc mã OTP cho người khác.</p>
            <div class="seo-cta-group">
                @if($article->category !== 'guide')
                    <a class="button"
                       data-seo-cta="service"
                       data-seo-position="bottom"
                       href="{{ $serviceLink }}">
                        Xem bảng giá và đặt dịch vụ
                    </a>
                @endif

                <a class="button"
                       data-seo-cta="zalo"
                       data-seo-position="bottom"
                       href="{{ config('seo.zalo_url') }}">
                        Liên hệ qua Zalo
                    </a>
                <a class="button seo-phone-button"
                       data-seo-cta="phone"
                       data-seo-position="bottom"
                       href="tel:{{ preg_replace('/[^0-9+]/', '', config('seo.contact_phone')) }}">
                        Gọi điện tư vấn
                    </a>
            </div>
        </section>
        @endif

        {{-- NOSCAM_TOPIC_HUB_REVERSE_V7 --}}
        @php
            $topicHubCatalog = json_decode(
                file_get_contents(
                    resource_path('seo/topic-hub-links-v7.json')
                ),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $topicHubEntry =
                $topicHubCatalog['articles'][$article->slug] ?? null;

            $topicHubLinks =
                $topicHubEntry ? [$topicHubEntry] : [];
        @endphp

        @include('seo.topic-hub-links', [
            'topicHubLinks' => $topicHubLinks
        ])

        </div>
        </div>
    </article>
@endsection
