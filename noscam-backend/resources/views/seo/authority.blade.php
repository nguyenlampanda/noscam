@php
    $authority = app(
        \App\Services\Seo\SeoAuthority::class
    )->describe($article);
@endphp

<section
    class="seo-authority"
    data-seo-authority="v6"
    aria-labelledby="seo-authority-heading"
>
    <h2 id="seo-authority-heading">Thông tin cần biết</h2>

    @if($authority['summary'] !== '')
        <p data-seo-answer-summary>
            {{ $authority['summary'] }}
        </p>
    @endif

    <p data-seo-service-notice>
        {{ $authority['notice'] }}
    </p>

    <p data-seo-publisher>
        Đơn vị xuất bản: {{ $authority['publisher'] }}.
        Nội dung cung cấp thông tin tham khảo và giới thiệu dịch vụ
        của NoScam.vn, không phải thông báo chính thức từ các
        nền tảng mạng xã hội.
    </p>

    <p>
        <a href="{{ $authority['about_url'] }}">
            Giới thiệu NoScam.vn
        </a>
        ·
        <a href="{{ $authority['guide_url'] }}">
            Hướng dẫn sử dụng
        </a>
    </p>
</section>
