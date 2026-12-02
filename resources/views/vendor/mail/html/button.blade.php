@props(['url', 'color' => 'primary', 'align' => 'center'])
@php($accent = \App\Services\SiteMail::look()['color'])
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button" target="_blank" rel="noopener" style="background-color:{{ $accent }};border:solid {{ $accent }};border-width:10px 22px;border-radius:{{ \App\Services\Theme::current() === 'foyer' ? '4px' : '10px' }};color:{{ \App\Services\Theme::onAccentHex() }};font-weight:600">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
