{{-- Leave the newsletter. No scripts. --}}
@php($pc = \App\Services\Theme::pageColors())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Newsletter') }} · {{ $site }}</title>
    <link rel="icon" href="{{ asset('clubarr-icon.svg') }}">
    <style>
        :root { --accent: {{ $color }}; --bg: {{ $pc['bg'] }}; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: {{ $pc['text'] }}; font: 16px/1.55 system-ui, sans-serif; }
        main { max-width: 440px; padding: 32px 20px; text-align: center; }
        h1 { font-size: 1.6rem; margin: 0 0 8px; }
        p { color: {{ $pc['muted'] }}; }
        button { margin-top: 12px; padding: 12px 22px; border: 0; border-radius: {{ $pc['flat'] ? '4px' : '10px' }}; background: var(--accent); color: {{ \App\Services\Theme::onAccentHex() }}; font: inherit; font-weight: 600; cursor: pointer; }
        a { color: var(--accent); }
    </style>
</head>
<body>
<main>
    <h1>{{ $site }}</h1>
    @if ($done)
        <p>{{ __('You no longer get the newsletter. You can turn it on again on your page.') }}</p>
    @else
        <p>{{ __('Stop getting the newsletter?') }}</p>
        <form method="post" action="{{ $action }}"><button type="submit">{{ __('Unsubscribe') }}</button></form>
    @endif
    <p style="margin-top:28px;font-size:.9rem"><a href="{{ url('/') }}">{{ $site }}</a></p>
</main>
</body>
</html>
