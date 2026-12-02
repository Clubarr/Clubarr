@php($look = \App\Services\SiteMail::look())
{{ $look['site'] }}

{{ $slot }}
@isset($subcopy)

{{ $subcopy }}
@endisset

--
{{ $look['footer'] !== '' ? $look['footer'] : $look['site'] }}
