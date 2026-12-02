@props(['link', 'title', 'text'])
{{-- An invitation link with Copy, Share (the phone's own share menu) and a QR code made in the browser. --}}
<div x-data="{ link: @js($link), qr: false }" class="cb-stack">
    <div class="cb-code">{{ $link }}</div>
    <div class="cb-inline">
        <x-filament::button size="sm" icon="heroicon-m-clipboard-document" x-on:click="{{ \App\Support\Copy::handler($link) }}">{{ __('Copy link') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" icon="heroicon-m-share" x-on:click="if (! clubarrShare(@js($title), @js($text), link)) { {{ \App\Support\Copy::handler($text.' '.$link) }} }">{{ __('Share') }}</x-filament::button>
        <x-filament::button size="sm" color="gray" icon="heroicon-m-qr-code" x-on:click="qr = ! qr">{{ __('QR code') }}</x-filament::button>
    </div>
    <div x-show="qr" x-cloak class="cb-stack" style="--cb-gap:.5rem;align-items:flex-start">
        <div x-init="$el.innerHTML = clubarrQr(link)" class="cb-qr"></div>
        <x-filament::link tag="button" size="sm" icon="heroicon-m-arrow-down-tray" x-on:click="clubarrQrDownload(link, 'invitation')">{{ __('Download the QR code') }}</x-filament::link>
    </div>
</div>
