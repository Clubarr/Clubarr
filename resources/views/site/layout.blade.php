{{-- The public pages (front page and the admin's own pages). Everything typed by the admin is escaped or safe Markdown; no scripts. --}}
@php($pc = \App\Services\Theme::pageColors())
@php($display = \App\Services\Theme::displayFont())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="dark">
    <title>@yield('title', $site)</title>
    <link rel="icon" href="{{ $icon }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ urlencode(strtolower(str_replace(' ', '-', $font))) }}:400,600,800&display=swap">
    @if ($display)<link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ urlencode(strtolower(str_replace(' ', '-', $display))) }}:600,700,800&display=swap">@endif
    <style>
        :root { --accent: {{ $color }}; --on-accent: {{ \App\Services\Theme::onAccentHex() }}; --bg: {{ $pc['bg'] }}; --card: {{ $pc['card'] }}; --line: {{ $pc['line'] }}; --text: {{ $pc['text'] }}; --muted: {{ $pc['muted'] }}; --radius: {{ $pc['radius'] }};
            --display: {!! $display ? "'".e($display)."', " : '' !!}'{{ $font }}', system-ui, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: {{ $pc['flat'] ? '' : 'radial-gradient(1200px 600px at 50% -10%, color-mix(in oklab, var(--accent) 35%, transparent), transparent 70%),' }} var(--bg);
            color: var(--text); font: 16px/1.6 '{{ $font }}', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        a { color: var(--accent); }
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
        .btn.primary { background: linear-gradient(135deg, var(--accent), color-mix(in oklab, var(--accent) 70%, #000)); border-color: transparent; box-shadow: 0 10px 30px -10px var(--accent); }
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
    </style>
    {!! \App\Services\Backdrop::style() !!}
    {{ $css }}
</head>
<body>
<a class="site-skip" href="#site-content">{{ __('Skip to content') }}</a>
<header class="top">
    <a class="brand" href="{{ url('/') }}">@if ($logo)<img src="{{ $logo }}" alt="{{ $site }}">@else{{ $site }}@endif</a>
    <nav aria-label="{{ __('Main navigation') }}">
        @foreach ($menu as $item)
            <a href="{{ route('site-page', ['slug' => $item->slug]) }}">{{ $item->title }}</a>
        @endforeach
        <a class="btn primary" style="padding:8px 18px" href="{{ $login }}">{{ __('Sign in') }}</a>
    </nav>
</header>
<main id="site-content" tabindex="-1">
    @yield('content')
</main>
<footer>{{ $site }}</footer>
</body>
</html>
