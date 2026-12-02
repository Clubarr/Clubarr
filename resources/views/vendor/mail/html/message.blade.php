@php($look = \App\Services\SiteMail::look())
<x-mail::layout>
<x-slot:header>
<tr>
<td class="header" style="padding:24px 0;text-align:center">
<a href="{{ config('app.url') }}" style="display:inline-block;text-decoration:none">
@if ($look['logo'])
<img src="{{ $look['logo'] }}" alt="{{ $look['site'] }}" style="max-height:44px;max-width:220px;border:0">
@else
{{-- The accent as text on white only when it reads (a light accent, like Foyer's amber, would not). --}}
<span style="font-size:22px;font-weight:800;color:{{ \App\Services\Theme::onAccentHex() === '#ffffff' ? $look['color'] : '#1a1c22' }}">{{ $look['site'] }}</span>
@endif
</a>
</td>
</tr>
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center" style="font-size:12px;color:#71717a">
{{ $look['footer'] !== '' ? $look['footer'] : $look['site'] }}
</td>
</tr>
</table>
</td>
</tr>
</x-slot:footer>
</x-mail::layout>
