<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        use App\Services\Backdrop;
        use App\Services\Theme;
        $account = auth()->user();
        $accountTheme = $account instanceof \App\Models\User && $account->disabled_at === null
            ? ['admin' => $account->themePreference('admin'), 'member' => $account->themePreference('member')]
            : null;
        $public = request()->routeIs('filament.*.auth.login', 'filament.*.auth.password-reset.*', 'filament.app.setup', 'filament.app.apply', 'filament.app.waitlist', 'filament.app.waitlist.restore', 'filament.app.claim', 'filament.app.ticket.guest', 'filament.app.join');
        // Public and member shells resolve their own selection; admin keeps its existing defaults.
        $member = ! $public && ! request()->routeIs('filament.admin.*');
        $scope = $public ? 'public' : ($member ? 'member' : null);
        $look = Theme::pageColors($scope);
        $font = Theme::font($scope);
        $fontFamily = strtolower(str_replace(' ', '-', $font));
    @endphp
    <meta name="theme-color" content="{{ $look['bg'] }}">
    <link rel="icon" href="{{ Theme::iconUrl() }}">
    <link rel="manifest" href="{{ route('manifest') }}">
    <link rel="apple-touch-icon" href="{{ Theme::iconUrl(true) }}">
    {{ Theme::tokens($scope) }}
    @if ($public)
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ $fontFamily }}:400,500,600,700&display=swap">
        <style>
            :root { --member-font: '{{ $font }}', ui-sans-serif, system-ui, sans-serif; --public-font: var(--mx-font); }
            .public-layout { position: relative; font-family: var(--public-font); }
            .public-layout h1 { font-family: var(--cb-font-display, var(--public-font)); }
            .clubarr-public-backdrop { display: none; position: fixed; inset: 0; z-index: 0; pointer-events: none; overflow: hidden; }
            body:has(.mx-public) .clubarr-public-backdrop { display: block; }
            .clubarr-public-backdrop .cb-bg-fixed, .clubarr-public-backdrop .cb-backdrop { z-index: 0; }
            body:has(.clubarr-public-backdrop .cb-bg, .clubarr-public-backdrop .cb-backdrop) .mx-public { background: transparent; }
            body:has(.clubarr-public-backdrop .cb-bg, .clubarr-public-backdrop .cb-backdrop) .mx-public-top,
            body:has(.clubarr-public-backdrop .cb-bg, .clubarr-public-backdrop .cb-backdrop) .mx-public-showcase,
            body:has(.clubarr-public-backdrop .cb-bg, .clubarr-public-backdrop .cb-backdrop) .mx-public-foot { background: var(--mx-surface); }
        </style>
    @elseif ($member)
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ $fontFamily }}:400,500,600,700&display=swap">
        <style>:root { --member-font: '{{ $font }}', ui-sans-serif, system-ui, sans-serif; }</style>
    @endif
    <link rel="stylesheet" href="{{ Theme::baseStylesheet() }}">
    @if (Theme::stylesheet($scope))
        <link rel="stylesheet" href="{{ Theme::stylesheet($scope) }}">
    @endif
    <link rel="stylesheet" href="{{ Theme::memberTokensStylesheet() }}">
    <link rel="stylesheet" href="{{ asset('css/portal-chrome.css') }}?v={{ config('clubarr.version') }}">
    <style>
        :root {
            --base: {{ $look['bg'] }};
            --panel: {{ $look['card'] }};
            --line: {{ $look['line'] }};
            --quiet: {{ $look['muted'] }};
            --foreground: {{ $look['text'] }};
            --accent: {{ Theme::accentHex($scope) }};
            --on-accent: {{ Theme::onAccentHex(Theme::accentHex($scope)) }};
        }
    </style>
    <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/qrcode.js') }}" defer></script>
    <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/clubarr-share.js') }}" defer></script>
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            var account = @json($accountTheme);
            var system = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            function mode(scope, key) {
                var saved = account && account[scope];
                if (saved === 'dark' || saved === 'light') return saved;
                try { saved = localStorage.getItem(key); } catch (e) {}
                return saved === 'dark' || saved === 'light' ? saved : system;
            }
            document.documentElement.dataset.cxTheme = mode('admin', 'cx-theme');
            document.documentElement.dataset.mxTheme = mode('member', 'mx-theme');
        })();
    </script>
    @vite('resources/js/clubarr.js')
    <link rel="stylesheet" href="{{ asset('css/motion-atmosphere.css') }}?v={{ config('clubarr.version') }}">
    {{ Theme::pluginCss() }}
    {{ Theme::customCss() }}
    @inertiaHead
    <script nonce="{{ Vite::cspNonce() }}">if ('serviceWorker' in navigator) { addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {})) }</script>
</head>
<body>
    @if ($public)
        <div class="clubarr-public-backdrop" aria-hidden="true">{{ Backdrop::forSimplePage() }}</div>
    @endif
    @inertia
</body>
</html>
