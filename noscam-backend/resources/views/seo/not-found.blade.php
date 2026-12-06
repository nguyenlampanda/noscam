@extends('seo.layout')

@section('title', 'Không tìm thấy bài viết | NoScam.vn')
@section('robots', 'noindex, follow')

@section('content')
    <div class="panel">
        <h1>Không tìm thấy bài viết</h1>
        <p>Bài viết không tồn tại hoặc chưa được xuất bản.</p>
        <a class="button" href="/">Về trang chủ</a>
        <a href="/blog">Xem Blog</a>
    </div>
@endsection
