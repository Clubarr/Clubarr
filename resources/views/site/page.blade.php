{{-- One of the admin's own pages (Markdown, made safe in SitePage). --}}
@extends('site.layout')

@section('title', $page->title.' · '.$site)

@section('content')
    <article class="block" style="max-width:760px">
        <h1 style="font-size:clamp(1.8rem,5vw,2.6rem);letter-spacing:-.02em;margin:24px 0 18px">{{ $page->title }}</h1>
        <div class="prose">{{ $page->html() }}</div>
    </article>
@endsection
