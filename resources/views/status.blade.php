{{-- The public status page: servers, uptime and planned maintenance; nothing about members. No scripts. --}}
@php($pc = \App\Services\Theme::pageColors())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="120">
    <title>{{ __('Status') }} · {{ $site }}</title>
    <link rel="icon" href="{{ asset('clubarr-icon.svg') }}">
    {{ \App\Services\ThemeSurfaces::fragment('status-head', ['pc' => $pc, 'color' => $color, 'font' => $font]) }}
</head>
<body>
<main>
    <h1>{{ $site }}</h1>
    <p class="sub">{{ __('Status of the servers. Updated every five minutes.') }}</p>
    <section class="card">
        @forelse ($servers as $s)
            <div class="row">
                <span class="name"><span class="dot {{ $s['state'] }}"></span>{{ $s['name'] }}</span>
                <span class="state">{{ match ($s['state']) { 'up' => __('Online'), 'maintenance' => __('Maintenance'), default => __('Not answering') } }}</span>
                <span class="numbers">
                    {{ __('Last 24 hours: :p', ['p' => $s['day'] === null ? '—' : $s['day'].' %']) }} · {{ __('Last 30 days: :p', ['p' => $s['month'] === null ? '—' : $s['month'].' %']) }}
                </span>
            </div>
        @empty
            <div class="row"><span>{{ __('No servers.') }}</span></div>
        @endforelse
    </section>
    @foreach ($maintenance as $planned)
        <p class="planned">{{ __('Planned maintenance') }}: {{ $planned }}</p>
    @endforeach
    <p class="surface-return"><a href="{{ url('/') }}">{{ $site }}</a></p>
</main>
</body>
</html>
