@php($appearance = \App\Services\ThemeSurfaces::invitationAppearance($color))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ $site }}</title>
</head>
<body {{ $appearance['body'] }}>
<table {{ \App\Services\ThemeSurfaces::mailTable('invitation') }} {{ $appearance['outer'] }}>
    <tr><td {{ \App\Services\ThemeSurfaces::mailAlign('center') }}>
        <table {{ \App\Services\ThemeSurfaces::mailTable('invitation') }} {{ $appearance['card'] }}>
            <tr><td {{ $appearance['heading-cell'] }}>
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $site }}" {{ $appearance['logo'] }}>
                @else
                    <div {{ $appearance['brand'] }}>{{ $site }}</div>
                @endif
            </td></tr>
            <tr><td {{ $appearance['content'] }}>
                <h1 {{ $appearance['title'] }}>
                    @if ($reminder)
                        {{ __('Your invitation is still waiting') }}
                    @elseif ($from)
                        {{ __(':name invites you to :site', ['name' => $from, 'site' => $site]) }}
                    @else
                        {{ __('You are invited to :site', ['site' => $site]) }}
                    @endif
                </h1>
                @if (filled($greeting))
                    <div {{ $appearance['greeting'] }}>{!! nl2br(e($greeting)) !!}</div>
                @endif
                @if ($servers !== [])
                    <p {{ $appearance['access-label'] }}>{{ __('You get access to:') }}</p>
                    <ul {{ $appearance['server-list'] }}>
                        @foreach ($servers as $server)<li>{{ $server }}</li>@endforeach
                    </ul>
                @endif
                @if ($appearance['ticket-layout'])
                    {{-- The ticket's stub: a perforated line, then how long and until when. --}}
                    <table {{ \App\Services\ThemeSurfaces::mailTable('invitation') }} {{ $appearance['ticket'] }}>
                        <tr>
                            <td {{ $appearance['ticket-start'] }}>
                                <div {{ $appearance['ticket-label'] }}>{{ __('Access') }}</div>
                                <div {{ $appearance['ticket-value'] }}>{{ $days ? trans_choice(':count day|:count days', $days, ['count' => $days]) : __('Until it is ended') }}</div>
                            </td>
                            @if ($expires)
                                <td {{ $appearance['ticket-end'] }}>
                                    <div {{ $appearance['ticket-label'] }}>{{ __('Use by') }}</div>
                                    <div {{ $appearance['ticket-value'] }}>{{ $expires }}</div>
                                </td>
                            @endif
                        </tr>
                    </table>
                @else
                <p {{ $appearance['duration'] }}>
                    {{ $days ? __('Your access lasts :days days from when you join.', ['days' => $days]) : '' }}
                    {{ $expires ? __('The invitation can be used until :date.', ['date' => $expires]) : '' }}
                </p>
                @endif
                <table {{ \App\Services\ThemeSurfaces::mailTable('invitation-action') }} {{ $appearance['action-table'] }}><tr><td {{ $appearance['action-cell'] }}>
                    <a href="{{ $link }}" {{ $appearance['action-link'] }}>{{ __('Accept the invitation') }}</a>
                </td></tr></table>
                <p {{ $appearance['note'] }}>{{ __('Open the link to make your account and start watching. It is personal; don\'t share it.') }}</p>
                <p {{ $appearance['link'] }}>{{ $link }}</p>
            </td></tr>
        </table>
        <p {{ $appearance['footer'] }}>{{ $site }}</p>
    </td></tr>
</table>
</body>
</html>
