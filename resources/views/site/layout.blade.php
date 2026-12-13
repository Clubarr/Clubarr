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
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ urlencode(strtolower(str_replace(' ', '-', $font))) }}:400,500,600,700,800&display=swap">
    @if ($display)<link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ urlencode(strtolower(str_replace(' ', '-', $display))) }}:600,700,800&display=swap">@endif
    <link rel="stylesheet" href="{{ \App\Services\Theme::memberTokensStylesheet() }}">
    <style>
        :root {
            --accent: {{ $color }}; --on-accent: {{ \App\Services\Theme::onAccentHex($color) }};
            --member-font: '{{ $font }}', ui-sans-serif, system-ui, sans-serif;
            @if ($display)
            --cb-font-display: '{{ $display }}';
            @endif
            --bg: var(--mx-bg); --card: var(--mx-surface);
            --raised: var(--mx-raised); --line: var(--mx-line);
            --text: var(--mx-text); --muted: var(--mx-muted);
            --radius: var(--mx-radius); --accent-text: var(--mx-accent-text);
            --ok: var(--mx-ok); --warn: var(--mx-warn); --fail: var(--mx-fail);
            --site-font: var(--mx-font); --display: var(--mx-display);
            color-scheme: light;
        }
        :root[data-mx-theme="dark"] {
            color-scheme: dark;
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100svh; background: var(--bg);
            color: var(--text); font: 16px/1.6 var(--site-font); display: flex; flex-direction: column; }
        a { color: var(--accent-text); }
        .top { display: flex; align-items: center; justify-content: space-between; gap: 12px; max-width: 1100px; margin: 0 auto; padding: 16px 20px; flex-wrap: wrap; }
        .top .brand { display: flex; align-items: center; gap: 10px; color: #fff; text-decoration: none; font-weight: 800; font-size: 1.15rem; }
        .top .brand img { max-height: 36px; max-width: 180px; }
        .top nav { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .top nav a { color: #d4d4d8; text-decoration: none; font-weight: 600; font-size: .95rem; }
        .top nav a:hover { color: #fff; }
        main { max-width: 1100px; margin: 0 auto; padding: 8px 20px 48px; }
        .block { margin: 0 auto 44px; max-width: 760px; }
        .block.posters-block { max-width: 960px; }
        .block h2 { font-family: var(--display); font-size: clamp(1.3rem, 3vw, 1.8rem); margin: 0 0 14px; letter-spacing: -.01em; }
        .prose { color: #d4d4d8; }
        .prose img { max-width: 100%; border-radius: 12px; }
        .prose h1, .prose h2, .prose h3 { color: #fff; }
        .buttons { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; }
        .btn { display: inline-block; padding: 12px 24px; border-radius: var(--radius); font-weight: 600; text-decoration: none; color: #fff; border: 1px solid rgba(255,255,255,.14); background: rgba(255,255,255,.06); }
        .btn.primary { background: var(--accent); color: var(--on-accent); border-color: transparent; }
        .btn:hover { filter: brightness(1.12); }
        .hero { position: relative; overflow: hidden; border-radius: 24px; text-align: center; padding: 56px 24px; margin: 0 auto 44px; display: flex; flex-direction: column; justify-content: center; align-items: center; }
        .hero.tall { min-height: 60vh; } .hero.full { min-height: calc(100vh - 90px); }
        .hero > :not(.cb-bg) { position: relative; z-index: 1; }
        .hero .logo { max-height: 72px; max-width: 280px; }
        .hero h1 { font-family: var(--display); font-size: clamp(2rem, 6vw, 3.4rem); margin: 18px 0 8px; letter-spacing: -.02em; text-shadow: 0 2px 20px rgba(0,0,0,.4); }
        .hero p { max-width: 640px; margin: 0 auto 28px; color: #e4e4e7; font-size: 1.15rem; }
        .posters { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(30%, 120px), 1fr)); gap: 12px; }
        .posters img { width: 100%; aspect-ratio: 2/3; object-fit: cover; border-radius: 10px; background: #18181b; box-shadow: 0 8px 24px rgba(0,0,0,.4); }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 18px 22px; }
        .countdowns { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: 1rem; max-width: 960px; }
        .countdowns time { color: var(--muted); }
        .countdown-actions { grid-column: 1 / -1; text-align: center; }
        .countdown-actions .btn:disabled { opacity: .7; cursor: default; }
        .countdown-units { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .45rem; margin-top: .9rem; }
        .countdown-units[hidden] { display: none; }
        .countdown-units span { display: grid; text-align: center; padding: .5rem .15rem; border: 1px solid var(--line); border-radius: var(--radius); }
        .countdown-units strong { color: var(--accent); font-variant-numeric: tabular-nums; font-size: clamp(1.25rem, 3vw, 2rem); }
        .countdown-units small { color: var(--muted); font-size: .73rem; }
        .row { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; border-top: 1px solid rgba(255,255,255,.06); }
        .row:first-of-type { border-top: 0; }
        .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 8px; }
        .up { background: #22c55e; } .down { background: #ef4444; } .maintenance { background: #f59e0b; }
        .planned { margin-top: 10px; font-size: .9rem; color: #fbbf24; }
        details { border-top: 1px solid var(--line); padding: 12px 0; } details:first-of-type { border-top: 0; }
        summary { cursor: pointer; font-weight: 600; }
        figure { margin: 0; text-align: center; } figure img { max-width: 100%; border-radius: 16px; } figcaption { color: var(--muted); font-size: .9rem; margin-top: 8px; }
        .wide { max-width: 1100px; }
        .links { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
        .links a { display: block; padding: 16px 18px; border-radius: 14px; background: var(--card); border: 1px solid var(--line); color: #fff; text-decoration: none; font-weight: 600; }
        footer { text-align: center; color: #71717a; font-size: .85rem; padding: 24px; }
        @media (max-width: 640px) { .hero { padding: 40px 16px; border-radius: 18px; } }
        @if ($pc['flat'])
        {{-- Foyer: flat panels, a solid light for the main button, corners by role. --}}
        .btn { border-color: var(--line); background: var(--card); }
        .btn.primary { background: var(--accent); color: var(--on-accent); box-shadow: none; }
        .btn:hover { filter: none; background: color-mix(in oklab, var(--card) 80%, var(--text)); } .btn.primary:hover { background: color-mix(in oklab, var(--accent) 88%, var(--text)); }
        .hero { border-radius: 8px; } .hero h1 { text-shadow: none; letter-spacing: -.03em; }
        .card, .links a { border-radius: 8px; } .posters img, .prose img, figure img { border-radius: 6px; box-shadow: none; }
        .top nav a { color: var(--muted); } .top nav a:hover { color: var(--text); }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        @endif
        /* Shared public identity: brand, readable actions, consistent cards and mobile layout. */
        .site-skip { position: absolute; top: -5rem; left: 1rem; z-index: 20; padding: .8rem 1rem; border-radius: 8px; background: var(--accent); color: var(--on-accent); font-weight: 700; }
        .site-skip:focus { top: 1rem; }
        :focus-visible { outline: 2px solid var(--text); outline-offset: 3px; }
        .top { min-height: 76px; gap: 1rem; padding: 18px 24px; }
        .top .brand { color: var(--text); min-width: 0; overflow-wrap: anywhere; }
        .top nav a:not(.btn) { color: var(--muted); }
        .top nav a:hover { color: var(--text); }
        main { padding: 12px 24px 48px; }
        .hero { border: 1px solid var(--line); background: var(--card); padding: clamp(2.5rem, 8vw, 6rem) clamp(1.25rem, 5vw, 3rem); }
        .hero h1 { font-size: clamp(2rem, 6vw, 4rem); line-height: 1.08; letter-spacing: -.035em; overflow-wrap: anywhere; }
        .hero p { color: var(--text); font-size: clamp(1rem, 2vw, 1.2rem); }
        .hero:has(.cb-bg) { color: #fff; }
        .hero:has(.cb-bg) p { color: #fff; }
        .hero .cb-bg::before { content: ''; position: absolute; inset: 0; z-index: 1; background: rgba(0,0,0,.4); }
        .hero .logo { object-fit: contain; max-width: min(100%, 280px); }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; text-align: center; color: var(--text); background: var(--card); border: 1px solid var(--line); }
        .btn.primary { color: var(--on-accent); background: var(--accent); box-shadow: none; }
        .top nav a.btn.primary:hover { color: var(--on-accent); }
        .hero:has(.cb-bg) .btn:not(.primary) { background: #222; color: #fff; border-color: #777; }
        .card, .links a { border-radius: 14px; padding: clamp(1rem, 3vw, 1.5rem); }
        .links a { color: var(--text); overflow-wrap: anywhere; }
        .prose { color: var(--text); overflow-wrap: anywhere; }
        .prose h1, .prose h2, .prose h3 { color: var(--text); }
        .row { border-color: var(--line); flex-wrap: wrap; }
        footer { color: var(--muted); border-top: 1px solid var(--line); }
        @media (max-width: 640px) {
            .top, main { padding-inline: 16px; }
            .top nav { gap: .75rem; }
            .hero .buttons { display: grid; width: min(100%, 24rem); }
            .block { margin-bottom: 32px; }
            .posters { gap: 8px; }
        }
        /* Landing composition shares the member palette; no independent purple surface. */
        .top { width: 100%; }
        .top .brand { gap: .75rem; }
        .site-mark { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: var(--radius); background: var(--accent); color: var(--on-accent); }
        .site-theme-toggle { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--card); color: var(--text); cursor: pointer; }
        .site-theme-toggle .sun, :root[data-mx-theme="dark"] .site-theme-toggle .moon { display: none; }
        :root[data-mx-theme="dark"] .site-theme-toggle .sun { display: block; }
        main { width: 100%; flex: 1; }
        .hero { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr); align-items: center; text-align: left; gap: clamp(1.5rem, 5vw, 4rem); border-radius: var(--radius); background: var(--card); padding: clamp(1.5rem, 5vw, 4rem); }
        .hero-content { min-width: 0; }
        .hero-kicker { color: var(--accent-text); font-size: .82rem; font-weight: 700; letter-spacing: .06em; }
        .hero h1 { margin: .6rem 0 1rem; text-shadow: none; }
        .hero p { margin: 0 0 1.5rem; }
        .hero .buttons { justify-content: flex-start; margin-top: 1.5rem; }
        .hero-art { min-height: 15rem; display: grid; place-items: center; position: relative; overflow: hidden; border-radius: var(--radius); background: color-mix(in oklab, var(--accent) 12%, var(--raised)); border: 1px solid var(--line); }
        .hero-art::before, .hero-art::after { content: ''; position: absolute; width: 60%; aspect-ratio: 1; border: 1px solid color-mix(in oklab, var(--accent) 35%, transparent); border-radius: 25%; transform: rotate(-18deg); }
        .hero-art::after { transform: rotate(18deg); width: 78%; }
        .hero-art-mark { position: relative; z-index: 1; width: 6rem; height: 6rem; display: grid; place-items: center; border-radius: var(--radius); color: var(--on-accent); background: var(--accent); }
        .hero-art-mark svg { width: 3rem; height: 3rem; }
        .hero:has(.cb-bg) { grid-template-columns: 1fr; }
        .hero:has(.cb-bg) .hero-art { display: none; }
        .hero:has(.cb-bg) .hero-kicker { color: #fff; }
        .hero:has(.cb-bg) .hero-content { max-width: 42rem; }
        .btn { border-radius: var(--radius); }
        .btn:not(.primary):hover { background: var(--raised); }
        .status-block { max-width: 1100px; }
        .status-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: .75rem; }
        .status-grid .row { border: 1px solid var(--line); border-radius: var(--radius); background: var(--card); padding: 1rem; flex-direction: column; align-items: flex-start; gap: .6rem; }
        .status-name { display: flex; align-items: center; gap: .65rem; font-weight: 700; overflow-wrap: anywhere; min-width: 0; }
        .status-name svg { flex: none; color: var(--accent-text); }
        .status-state { display: inline-flex; align-items: center; font-size: .85rem; font-weight: 650; color: var(--muted); }
        .status-state.is-up { color: var(--ok); }
        .status-state.is-down { color: var(--fail); }
        .status-state.is-maintenance, .planned { color: var(--warn); }
        .status-state .dot { background: currentColor; }
        .posters img { background: var(--raised); }
        footer { margin-top: auto; }
        @media (max-width: 640px) {
            .hero { grid-template-columns: 1fr; gap: 1.25rem; padding: 1.5rem; }
            .hero-art { min-height: 9rem; order: -1; }
            .hero-art-mark { width: 4.5rem; height: 4.5rem; }
            .hero-art-mark svg { width: 2.25rem; height: 2.25rem; }
            .hero .buttons { width: 100%; }
            .status-grid { grid-template-columns: 1fr; }
            .status-grid .row { flex-direction: row; align-items: center; }
        }
        /* Shared V2 visual presets; only validated values can reach these variables. */
        body.site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) { background-image: radial-gradient(ellipse at 50% 0%, color-mix(in srgb, var(--accent) var(--mx-theme-glow, 0%), transparent), transparent 55%); background-repeat: no-repeat; }
        .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .hero:not(:has(.cb-bg)), .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .status-grid .row, .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .card {
            background-color: color-mix(in srgb, var(--card) var(--mx-theme-opacity, 100%), transparent);
            backdrop-filter: var(--mx-theme-glass-filter, none);
        }
        .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .hero:not(:has(.cb-bg)) { background-image: linear-gradient(125deg, color-mix(in srgb, var(--accent) var(--mx-theme-hero, 0%), transparent), transparent 80%); }
        .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) main, .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .top { max-width: var(--mx-max, 1100px); }
        /* Public hero polish: abstract portal illustration, not actual member/media data. */
        .hero-showcase { min-height: clamp(17rem, 27vw, 23rem); background: radial-gradient(ellipse at 75% 15%, color-mix(in srgb, var(--accent) 26%, var(--raised)), transparent 65%), var(--raised); padding: clamp(1.15rem, 3vw, 2.4rem); }
        .hero-showcase::before { width: 86%; opacity: .6; }
        .hero-showcase::after { width: 96%; opacity: .4; }
        .hero-showcase-panel { position: relative; z-index: 1; width: 100%; max-width: 26rem; border: 1px solid var(--line); border-radius: var(--radius); padding: clamp(.85rem, 2vw, 1.4rem); background: var(--card); box-shadow: 0 20px 50px -22px color-mix(in srgb, var(--text) 45%, transparent); display: grid; gap: .9rem; }
        .hero-showcase-top { display: flex; align-items: center; gap: .8rem; }
        .hero-showcase-top .hero-art-mark { width: 2.75rem; height: 2.75rem; flex: none; }
        .hero-showcase-top .hero-art-mark svg { width: 1.4rem; height: 1.4rem; }
        .hero-showcase-lines { flex: 1; display: grid; gap: .45rem; }
        .hero-showcase-lines i, .hero-showcase-bottom span { display: block; height: .45rem; border-radius: 999px; background: color-mix(in srgb, var(--text) 22%, transparent); }
        .hero-showcase-lines i:first-child { width: 65%; } .hero-showcase-lines i:last-child { width: 42%; }
        .hero-showcase-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; }
        .hero-showcase-tiles span { aspect-ratio: 2 / 3; border-radius: calc(var(--radius) / 2); border: 1px solid var(--line); background: linear-gradient(155deg, color-mix(in srgb, var(--accent) 35%, var(--raised)), var(--card) 70%); }
        .hero-showcase-tiles span:nth-child(2) { background: linear-gradient(30deg, var(--raised), color-mix(in srgb, var(--accent) 48%, var(--card))); }
        .hero-showcase-tiles span:nth-child(3) { background: linear-gradient(135deg, var(--card), color-mix(in srgb, var(--accent) 24%, var(--raised))); }
        .hero-showcase-bottom { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; }
        .hero-benefits { display: flex; flex-wrap: wrap; gap: .5rem 1rem; margin-top: 1.5rem; color: var(--muted); font-size: .85rem; }
        .hero-benefits span::before { content: ''; display: inline-block; width: .4rem; height: .4rem; margin-inline-end: .4rem; border-radius: 50%; background: var(--accent-text); vertical-align: middle; }
        .hero:has(.cb-bg) .hero-benefits { color: #fff; }
        .status-block h2 { font-size: 1.15rem; }
        .status-grid .row { flex-direction: row; align-items: center; padding: .7rem .85rem; gap: .5rem; }
        @media (max-width: 640px) { .hero-showcase { min-height: auto; order: 0; } .hero-benefits { margin-top: 1rem; } }
        @media (forced-colors: active) { .hero-showcase-panel, .hero-showcase-tiles span { border: 1px solid CanvasText; } }
        @keyframes mx-theme-enter { from { transform: translateY(6px); } to { transform: translateY(0); } }
        @media (prefers-reduced-motion: no-preference) {
            .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .hero { animation: var(--mx-theme-motion, none) var(--mx-theme-duration, 0ms) ease-out both; }
        }
        @media (forced-colors: active) {
            body.site-public:where([data-theme-engine="2"], [data-theme-engine="3"]), .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .hero:not(:has(.cb-bg)) { background-image: none; }
            .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .card, .site-public:where([data-theme-engine="2"], [data-theme-engine="3"]) .status-grid .row { background: Canvas; backdrop-filter: none; }
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/portal-chrome.css') }}?v={{ config('clubarr.version') }}">
    <link rel="stylesheet" href="{{ asset('css/motion-atmosphere.css') }}?v={{ config('clubarr.version') }}">
    {{ \App\Services\Theme::pluginCss() }}
    {!! \App\Services\Backdrop::style() !!}
    {{ $css }}
</head>
<body class="mx site-public" @if (! \App\Services\Theme::motionAllowed()) data-theme-motion="off" @endif data-theme-engine="{{ \App\Services\Theme::engine('public') }}" @if (\App\Services\Theme::atmosphere('public')) data-atmosphere="{{ \App\Services\Theme::atmosphere('public') }}" @endif>
<a class="site-skip" href="#site-content">{{ __('Skip to content') }}</a>
<header class="portal-header">
    <div class="top portal-header-inner">
    <a class="brand portal-brand" href="{{ url('/') }}">@if ($logo)<img class="portal-brand-mark" src="{{ $logo }}" alt="" width="34" height="34">@else<span class="site-mark portal-brand-mark" aria-hidden="true">@include('site.cinema-mark')</span>@endif<span class="portal-brand-name">{{ $site }}</span></a>
    <nav class="portal-actions" aria-label="{{ __('Main navigation') }}">
        @foreach ($menu as $item)
            <a href="{{ route('site-page', ['slug' => $item->slug]) }}">{{ $item->title }}</a>
        @endforeach
        <button id="site-theme-toggle" class="site-theme-toggle" type="button" aria-label="{{ __('Dark mode') }}" aria-pressed="false">
            <svg class="moon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.9 13.35A9 9 0 0 1 10.65 3.1a9 9 0 1 0 10.25 10.25Z"/></svg>
            <svg class="sun" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4m0-14.2-1.4 1.4M6.3 17.7l-1.4 1.4"/></svg>
        </button>
        <a class="btn primary" href="{{ $login }}">{{ __('Sign in') }}</a>
    </nav>
    </div>
</header>
<main id="site-content" tabindex="-1">
    @yield('content')
</main>
<footer class="portal-footer">{{ $site }}</footer>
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
