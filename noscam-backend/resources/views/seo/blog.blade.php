@extends('seo.layout')

@section('title', 'Blog và hướng dẫn | NoScam.vn')

@section('robots', $articles->total() > 0 ? 'index, follow' : 'noindex, follow')

@section('metadata')
    <meta name="description" content="Bài viết, kiến thức và hướng dẫn sử dụng dịch vụ mạng xã hội tại NoScam.vn.">
    <link rel="canonical" href="{{ $site }}/blog{{ $articles->currentPage() > 1 ? '?page='.$articles->currentPage() : '' }}">
@endsection

@section('content')
    <h1>Blog NoScam.vn</h1>
    <p class="intro">
        Kiến thức mạng xã hội, hướng dẫn sử dụng dịch vụ và bảo mật tài khoản.
    </p>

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
