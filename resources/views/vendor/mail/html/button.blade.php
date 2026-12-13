@props(['url', 'color' => 'primary', 'align' => 'center'])
@php($accent = \App\Services\SiteMail::look()['color'])
<table class="action" {{ \App\Services\ThemeSurfaces::mailTable('action', $align) }}>
<tr>
<td {{ \App\Services\ThemeSurfaces::mailAlign($align) }}>
<table {{ \App\Services\ThemeSurfaces::mailTable('button') }}>
<tr>
<td>
<a href="{{ $url }}" class="button" target="_blank" rel="noopener" {{ \App\Services\ThemeSurfaces::mailStyle('button', $accent) }}>{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
