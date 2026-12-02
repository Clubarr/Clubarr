{{-- Foyer: a cool paper page, the club's name on graphite, corners by role, and the access as a ticket's stub. --}}
@php($foyer = \App\Services\Theme::current() === 'foyer')
@php($on = \App\Services\Theme::onAccentHex())
@php($sans = "'Instrument Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif")
@php($display = "'Bricolage Grotesque','Instrument Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif")
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ $site }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $foyer ? '#eef0f2' : '#f4f4f5' }};font-family:{{ $foyer ? $sans : "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif" }};color:{{ $foyer ? '#1a1c22' : '#18181b' }}">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $foyer ? '#eef0f2' : '#f4f4f5' }};padding:24px 12px">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:{{ $foyer ? '8px' : '16px' }};overflow:hidden{{ $foyer ? ';border:1px solid #d9dce1' : '' }}">
            <tr><td style="background:{{ $foyer ? '#1a1c22' : $color }};padding:28px 28px 24px;text-align:center{{ $foyer ? ';border-bottom:3px solid '.$color : '' }}">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $site }}" style="max-height:44px;max-width:220px">
                @else
                    <div style="font-size:22px;font-weight:800;color:{{ $foyer ? '#ece6da' : $on }}{{ $foyer ? ';font-family:'.$display.';letter-spacing:-.02em' : '' }}">{{ $site }}</div>
                @endif
            </td></tr>
            <tr><td style="padding:28px">
                <h1 style="margin:0 0 12px;font-size:22px;line-height:1.3{{ $foyer ? ';font-family:'.$display.';letter-spacing:-.02em' : '' }}">
                    @if ($reminder)
                        {{ __('Your invitation is still waiting') }}
                    @elseif ($from)
                        {{ __(':name invites you to :site', ['name' => $from, 'site' => $site]) }}
                    @else
                        {{ __('You are invited to :site', ['site' => $site]) }}
                    @endif
                </h1>
                @if (filled($greeting))
                    <div style="margin:0 0 18px;padding:14px 16px;border-left:{{ $foyer ? '2px' : '4px' }} solid {{ $color }};background:{{ $foyer ? '#f4f5f7' : '#fafafa' }};border-radius:{{ $foyer ? '4px' : '8px' }};font-size:15px;line-height:1.55">{!! nl2br(e($greeting)) !!}</div>
                @endif
                @if ($servers !== [])
                    <p style="margin:0 0 6px;font-size:15px;line-height:1.55">{{ __('You get access to:') }}</p>
                    <ul style="margin:0 0 16px;padding-left:20px;font-size:15px;line-height:1.6">
                        @foreach ($servers as $server)<li>{{ $server }}</li>@endforeach
                    </ul>
                @endif
                @if ($foyer)
                    {{-- The ticket's stub: a perforated line, then how long and until when. --}}
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 24px;border-top:1px dashed #c4c8cf">
                        <tr>
                            <td style="padding:14px 0 0;vertical-align:top">
                                <div style="font-size:12px;color:#6b6f78">{{ __('Access') }}</div>
                                <div style="font-family:{{ $display }};font-size:19px;font-weight:700">{{ $days ? trans_choice(':count day|:count days', $days, ['count' => $days]) : __('Until it is ended') }}</div>
                            </td>
                            @if ($expires)
                                <td style="padding:14px 0 0;vertical-align:top;text-align:right">
                                    <div style="font-size:12px;color:#6b6f78">{{ __('Use by') }}</div>
                                    <div style="font-family:{{ $display }};font-size:19px;font-weight:700">{{ $expires }}</div>
                                </td>
                            @endif
                        </tr>
                    </table>
                @else
                <p style="margin:0 0 22px;font-size:15px;line-height:1.55;color:#52525b">
                    {{ $days ? __('Your access lasts :days days from when you join.', ['days' => $days]) : '' }}
                    {{ $expires ? __('The invitation can be used until :date.', ['date' => $expires]) : '' }}
                </p>
                @endif
                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 22px"><tr><td style="border-radius:{{ $foyer ? '4px' : '10px' }};background:{{ $color }}">
                    <a href="{{ $link }}" style="display:inline-block;padding:14px 28px;font-size:16px;font-weight:700;color:{{ $on }};text-decoration:none">{{ __('Accept the invitation') }}</a>
                </td></tr></table>
                <p style="margin:0;font-size:13px;line-height:1.5;color:#71717a">{{ __('Open the link to make your account and start watching. It is personal; don\'t share it.') }}</p>
                <p style="margin:10px 0 0;font-size:12px;line-height:1.5;color:#71717a;word-break:break-all">{{ $link }}</p>
            </td></tr>
        </table>
        <p style="margin:16px 0 0;font-size:12px;color:#71717a">{{ $site }}</p>
    </td></tr>
</table>
</body>
</html>
