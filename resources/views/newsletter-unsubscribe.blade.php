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
    {{ \App\Services\ThemeSurfaces::fragment('newsletter-head', ['pc' => $pc, 'color' => $color]) }}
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
    <p class="surface-return"><a href="{{ url('/') }}">{{ $site }}</a></p>
</main>
</body>
</html>
