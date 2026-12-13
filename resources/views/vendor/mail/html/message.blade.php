@php($look = \App\Services\SiteMail::look())
<x-mail::layout>
<x-slot:header>
<tr>
<td class="header" {{ \App\Services\ThemeSurfaces::mailStyle('header') }}>
<a href="{{ config('app.url') }}" {{ \App\Services\ThemeSurfaces::mailStyle('brand-link') }}>
@if ($look['logo'])
<img src="{{ $look['logo'] }}" alt="{{ $look['site'] }}" {{ \App\Services\ThemeSurfaces::mailStyle('brand-logo') }}>
@else
{{-- The accent as text on white only when it reads (a light accent, like Foyer's amber, would not). --}}
<span {{ \App\Services\ThemeSurfaces::mailStyle('brand-name', $look['color']) }}>{{ $look['site'] }}</span>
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
<table class="footer" {{ \App\Services\ThemeSurfaces::mailTable('footer') }}>
<tr>
<td class="content-cell" {{ \App\Services\ThemeSurfaces::mailAlign('center') }} {{ \App\Services\ThemeSurfaces::mailStyle('footer') }}>
{{ $look['footer'] !== '' ? $look['footer'] : $look['site'] }}
</td>
</tr>
</table>
</td>
</tr>
</x-slot:footer>
</x-mail::layout>
