<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        use App\Services\Theme;
        $look = Theme::pageColors();
    @endphp
    <meta name="theme-color" content="{{ $look['bg'] }}">
    <link rel="icon" href="{{ Theme::iconUrl() }}">
    <link rel="stylesheet" href="{{ Theme::baseStylesheet() }}">
    @if (Theme::stylesheet())
        <link rel="stylesheet" href="{{ Theme::stylesheet() }}">
    @endif
    <style>
        :root {
            --base: {{ $look['bg'] }};
            --panel: {{ $look['card'] }};
            --line: {{ $look['line'] }};
            --quiet: {{ $look['muted'] }};
            --foreground: {{ $look['text'] }};
            --accent: {{ Theme::accentHex() }};
            --on-accent: {{ Theme::onAccentHex() }};
        }
    </style>
    @vite('resources/js/clubarr.js')
    {{ Theme::customCss() }}
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
