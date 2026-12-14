{{-- The public pages (front page and the admin's own pages). Everything typed by the admin is escaped or safe Markdown. --}}
@php($pc = \App\Services\Theme::pageColors('public'))
@php($display = \App\Services\Theme::displayFont('public'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="light dark">
    <script nonce="{{ Vite::cspNonce() }}">var mode = matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light"; try { var saved = localStorage.getItem("mx-theme"); if (saved === "light" || saved === "dark") mode = saved; } catch (e) {} document.documentElement.dataset.mxTheme = mode;</script>
    <title>@yield('title', $site)</title>
    <link rel="icon" href="{{ $icon }}">
    {{ \App\Services\ThemeSurfaces::fragment('public-head', ['pc' => $pc, 'display' => $display, 'font' => $font, 'color' => $color]) }}
    {{ \App\Services\Theme::pluginCss() }}
    {!! \App\Services\Backdrop::style() !!}
    {{ $css }}
    @vite('resources/theme/seasonal-entry.js')
</head>
<body data-effects-url="{{ route('visual-effects', ['surface' => 'public'], false) }}" data-portal-effects="{{ json_encode(\App\Services\VisualEffects::forSurface('public'), JSON_THROW_ON_ERROR) }}" data-account-effects="{{ auth()->check() && auth()->user() instanceof \App\Models\User ? (auth()->user()->visual_effects ? 'on' : 'off') : '' }}" class="mx site-public" @if (! \App\Services\Theme::motionAllowed()) data-theme-motion="off" @endif data-theme-engine="{{ \App\Services\Theme::engine('public') }}" @if (\App\Services\Theme::atmosphere('public')) data-atmosphere="{{ \App\Services\Theme::atmosphere('public') }}" @endif>
<a class="site-skip" href="#site-content">{{ __('Skip to content') }}</a>
<header class="portal-header">
    <div class="top portal-header-inner">
    <a class="brand portal-brand" href="{{ url('/') }}">@if ($logo){{ \App\Services\ThemeSurfaces::fragment('brand-logo', ['logo' => $logo]) }}@else<span class="site-mark portal-brand-mark" aria-hidden="true">@include('site.cinema-mark')</span>@endif<span class="portal-brand-name">{{ $site }}</span></a>
    <nav class="portal-actions" aria-label="{{ __('Main navigation') }}">
        @foreach ($menu as $item)
            <a href="{{ route('site-page', ['slug' => $item->slug]) }}">{{ $item->title }}</a>
        @endforeach
        <button id="site-theme-toggle" class="site-theme-toggle" type="button" aria-label="{{ __('Dark mode') }}" aria-pressed="false">
            {{ \App\Services\ThemeSurfaces::fragment('theme-toggle-icons') }}
        </button>
        <a class="btn primary" href="{{ $login }}">{{ __('Sign in') }}</a>
    </nav>
    </div>
</header>
<main id="site-content" tabindex="-1">
    @yield('content')
</main>
<footer class="portal-footer">{{ $site }}</footer>
@guest
    <button id="site-effects-toggle" data-on="{{ __('Effects on') }}" data-off="{{ __('Effects off') }}" class="btn site-effects-corner" type="button" aria-pressed="true" hidden>{{ __('Effects on') }}</button>
@endguest
<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        var root = document.documentElement, button = document.getElementById('site-theme-toggle');
        function update() { button.setAttribute('aria-pressed', String(root.dataset.mxTheme === 'dark')); }
        update();
        button.addEventListener('click', function () {
            root.dataset.mxTheme = root.dataset.mxTheme === 'dark' ? 'light' : 'dark';
            try { localStorage.setItem('mx-theme', root.dataset.mxTheme); } catch (e) {}
            update();
        });
    }());
</script>
</body>
</html>
