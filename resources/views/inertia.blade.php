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
    {{ \App\Services\ThemeSurfaces::fragment('inertia-head', ['scope' => $scope, 'public' => $public, 'member' => $member, 'look' => $look, 'font' => $font, 'fontFamily' => $fontFamily]) }}
    <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/qrcode.js') }}" defer></script>
    <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/clubarr-share.js') }}" defer></script>
    {{ \App\Services\ThemeSurfaces::fragment('inertia-mode', ['accountTheme' => $accountTheme]) }}
    @vite('resources/js/clubarr.js')
    {{ \App\Services\ThemeSurfaces::fragment('inertia-motion') }}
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
