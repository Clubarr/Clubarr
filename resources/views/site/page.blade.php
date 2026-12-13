{{-- One of the admin's own pages (Markdown, made safe in SitePage). --}}
@extends('site.layout')

@section('title', $page->title.' · '.$site)

@section('content')
    <article class="block site-article">
        <h1 class="site-article-title">{{ $page->title }}</h1>
        <div class="prose">{{ $page->html() }}</div>
    </article>
@endsection
