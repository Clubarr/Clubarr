@php($streams = $this->streams())
@php($devices = $this->devices())
<x-filament-panels::page>
    <x-filament::section :heading="__('Playing now')">
        @forelse ($streams as $s)
            <div class="cb-item" style="flex-wrap:nowrap;padding:.65rem 0">
                <div>
                    <div class="cb-strong">{{ ($s['show_title'] ?? '') !== '' ? $s['show_title'].' · '.($s['media_title'] ?? '') : ($s['media_title'] ?? '') }}</div>
                    <div class="cb-muted cb-text-sm">{{ trim(($s['device'] ?? '').' · '.($s['player'] ?? ''), ' ·') }} · {{ ucfirst((string) ($s['server_type'] ?? '')) }}</div>
                </div>
                {{ ($this->stopAction)(['id' => (string) ($s['id'] ?? '')]) }}
            </div>
        @empty
            <p class="cb-muted">{{ __('Nothing is playing on your users right now.') }}</p>
        @endforelse
        @if ($this->member()->max_streams)
            <p class="cb-muted cb-text-sm" style="margin-top:.75rem">{{ __('Your account allows :count streams at the same time.', ['count' => $this->member()->max_streams]) }}</p>
        @endif
    </x-filament::section>

    <x-filament::section :heading="__('Devices, last 30 days')">
        @forelse ($devices as $d)
            <div class="cb-item" style="flex-wrap:nowrap;padding:.65rem 0">
                <div>
                    <div class="cb-strong">{{ $d['device'] }}</div>
                    <div class="cb-muted cb-text-sm">{{ trim($d['player'].' · '.$d['server'], ' ·') }}</div>
                </div>
                <div class="cb-muted cb-text-sm" style="text-align:right">{{ \Illuminate\Support\Carbon::createFromTimestamp($d['last'])->diffForHumans() }}<br>{{ $d['plays'] === 1 ? __('1 play') : __(':count plays', ['count' => $d['plays']]) }}</div>
            </div>
        @empty
            <p class="cb-muted">{{ __('No plays in the last 30 days.') }}</p>
        @endforelse
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
