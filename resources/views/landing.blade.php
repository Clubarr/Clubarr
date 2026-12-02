{{-- The public front page: the admin's blocks, in their order (see Landing). --}}
@extends('site.layout')

@section('content')
    @foreach ($blocks as $block)
        @php($d = $block['data'])
        @switch($block['type'])
            @case('hero')
                <section class="hero {{ $d['height'] }}">
                    {!! $d['background'] !!}
                    @if ($d['logo'] && $logo)<img class="logo" src="{{ $logo }}" alt="{{ $site }}">@endif
                    <h1>{{ $d['title'] !== '' ? $d['title'] : $site }}</h1>
                    @if ($d['text'] !== '')<p>{!! nl2br(e($d['text'])) !!}</p>@endif
                    @if ($d['buttons'])@include('site.join-buttons')@endif
                </section>
                @break
            @case('text')
                <section class="block">
                    @if ($d['heading'] !== '')<h2>{{ $d['heading'] }}</h2>@endif
                    <div class="prose">{{ $d['html'] }}</div>
                </section>
                @break
            @case('image')
                <section class="block {{ $d['wide'] ? 'wide' : '' }}">
                    <figure>
                        @if ($d['link'])<a href="{{ $d['link'] }}" rel="noopener">@endif<img src="{{ $d['url'] }}" alt="{{ $d['caption'] }}" loading="lazy">@if ($d['link'])</a>@endif
                        @if ($d['caption'] !== '')<figcaption>{{ $d['caption'] }}</figcaption>@endif
                    </figure>
                </section>
                @break
            @case('posters')
                <section class="block posters-block">
                    @if ($d['heading'] !== '')<h2>{{ $d['heading'] }}</h2>@endif
                    <div class="posters">
                        @foreach ($d['posters'] as $poster)<img src="{{ route('filament.app.join-poster', ['key' => $poster['key']]) }}" alt="" loading="lazy">@endforeach
                    </div>
                </section>
                @break
            @case('status')
                <section class="block" style="max-width:560px">
                    <h2>{{ $d['heading'] !== '' ? $d['heading'] : __('Status') }}</h2>
                    <div class="card">
                        @foreach ($d['servers'] as $server)
                            <div class="row"><span><span class="dot {{ $server['state'] }}"></span>{{ $server['name'] }}</span>
                                <span>{{ match ($server['state']) { 'up' => __('Online'), 'maintenance' => __('Maintenance'), default => __('Not answering') } }}</span></div>
                        @endforeach
                        @foreach ($d['maintenance'] as $planned)<div class="planned">{{ __('Planned maintenance') }}: {{ $planned }}</div>@endforeach
                    </div>
                </section>
                @break
            @case('faq')
                <section class="block">
                    <h2>{{ $d['heading'] !== '' ? $d['heading'] : __('Questions and answers') }}</h2>
                    <div class="card">
                        @foreach ($d['items'] as $item)
                            <details><summary>{{ $item['question'] }}</summary><div class="prose">{{ $item['answer'] }}</div></details>
                        @endforeach
                    </div>
                </section>
                @break
            @case('buttons')
                <section class="block"><div class="buttons">
                    @foreach ($d['buttons'] as $button)<a class="btn {{ $button['primary'] ? 'primary' : '' }}" href="{{ $button['url'] }}" rel="noopener">{{ $button['label'] }}</a>@endforeach
                </div></section>
                @break
            @case('join')
                <section class="block">@include('site.join-buttons')</section>
                @break
            @case('pages')
                <section class="block">
                    @if ($d['heading'] !== '')<h2>{{ $d['heading'] }}</h2>@endif
                    <div class="links">@foreach ($d['pages'] as $page)<a href="{{ route('site-page', ['slug' => $page->slug]) }}">{{ $page->title }} →</a>@endforeach</div>
                </section>
                @break
        @endswitch
    @endforeach
@endsection
