{{-- The public front page: the admin's blocks, in their order (see Landing). --}}
@extends('site.layout')

@section('content')
    @if ($prelaunch)
        <section class="hero">
            <div class="hero-content">
                @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
                <span class="hero-kicker">{{ __('Welcome to :site', ['site' => $site]) }}</span>
                <h1>{{ $site }}</h1>
                @include('site.join-buttons')
            </div>
            <div class="hero-art" aria-hidden="true"><span class="hero-art-mark">@include('site.cinema-mark')</span></div>
        </section>
    @endif
    @if ($schedule !== [])
        <section class="block countdowns" id="opening-times" aria-label="{{ __('Opening times') }}" data-server-time="{{ $serverTime }}">
            @foreach ($schedule as $label => $date)
                <article class="card" data-opens="{{ $date->getTimestamp() }}">
                    <h2>{{ $label }}</h2>
                    <time datetime="{{ $date->toIso8601String() }}">{{ $date->format('j M Y, H:i T') }}</time>
                    <div class="countdown-units" hidden>
                        @foreach (['Days', 'Hours', 'Minutes', 'Seconds'] as $unit)
                            <span><strong>00</strong><small>{{ __($unit) }}</small></span>
                        @endforeach
                    </div>
                </article>
            @endforeach
            @if ($applicationPending)
                <div class="countdown-actions">
                    <button class="btn" type="button" disabled>{{ __('Applications not open yet') }}</button>
                </div>
            @endif
        </section>
        <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/clubarr-countdown.js') }}?v={{ config('clubarr.version') }}" defer></script>
    @endif
    @if ($applicationScheduledOpen && $apply)
        <section class="block countdown-actions" id="{{ $schedule === [] ? 'opening-times' : 'apply-open' }}">
            <a class="btn primary" href="{{ $apply }}">{{ __('Apply to join') }}</a>
        </section>
    @endif
    @foreach ($blocks as $block)
        @php($d = $block['data'])
        @switch($block['type'])
            @case('hero')
                <section class="hero {{ $d['height'] }}">
                    {!! $d['background'] !!}
                    <div class="hero-content">
                        @if ($d['logo'] && $logo)<img class="logo" src="{{ $logo }}" alt="{{ $site }}">@endif
                        <span class="hero-kicker">{{ __('Welcome to :site', ['site' => $site]) }}</span>
                        <h1>{{ $d['title'] !== '' ? $d['title'] : $site }}</h1>
                        @if ($d['text'] !== '')<p>{!! nl2br(e($d['text'])) !!}</p>
                        @elseif ($d['buttons'])<p class="hero-default-intro">{{ __('Your account, access and club in one place.') }}</p>@endif
                        @if ($d['buttons'])@include('site.join-buttons')@endif
                        @if ($d['text'] === '' && $d['buttons'])
                            <div class="hero-benefits"><span>{{ __('Your account') }}</span><span>{{ __('My access') }}</span><span>{{ __('Get help') }}</span></div>
                        @endif
                    </div>
                    <div class="hero-art hero-showcase" aria-hidden="true">
                        <div class="hero-showcase-panel">
                            <div class="hero-showcase-top"><span class="hero-art-mark">@include('site.cinema-mark')</span><span class="hero-showcase-lines"><i></i><i></i></span></div>
                            <div class="hero-showcase-tiles"><span></span><span></span><span></span></div>
                            <div class="hero-showcase-bottom"><span></span><span></span><span></span></div>
                        </div>
                    </div>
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
                <section class="block status-block">
                    <h2>{{ $d['heading'] !== '' ? $d['heading'] : __('Status') }}</h2>
                    <div class="status-grid">
                        @foreach ($d['servers'] as $server)
                            <article class="row">
                                <span class="status-name"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/></svg>{{ $server['name'] }}</span>
                                <span class="status-state is-{{ $server['state'] }}"><span class="dot {{ $server['state'] }}" aria-hidden="true"></span>{{ match ($server['state']) { 'up' => __('Online'), 'maintenance' => __('Maintenance'), default => __('Not answering') } }}</span>
                            </article>
                        @endforeach
                    </div>
                    @foreach ($d['maintenance'] as $planned)<div class="planned">{{ __('Planned maintenance') }}: {{ $planned }}</div>@endforeach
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
