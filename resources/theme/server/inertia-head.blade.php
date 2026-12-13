    {{ \App\Services\Theme::tokens($scope) }}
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
    <link rel="stylesheet" href="{{ \App\Services\Theme::baseStylesheet() }}">
    @if (\App\Services\Theme::stylesheet($scope))
        <link rel="stylesheet" href="{{ \App\Services\Theme::stylesheet($scope) }}">
    @endif
    <link rel="stylesheet" href="{{ \App\Services\Theme::memberTokensStylesheet() }}">
    <link rel="stylesheet" href="{{ asset('css/portal-chrome.css') }}?v={{ config('clubarr.version') }}">
    <style>
        :root {
            --base: {{ $look['bg'] }};
            --panel: {{ $look['card'] }};
            --line: {{ $look['line'] }};
            --quiet: {{ $look['muted'] }};
            --foreground: {{ $look['text'] }};
            --accent: {{ \App\Services\Theme::accentHex($scope) }};
            --on-accent: {{ \App\Services\Theme::onAccentHex(\App\Services\Theme::accentHex($scope)) }};
        }
    </style>
