@php($w = $this->watching())
<x-filament-widgets::widget>
    <div class="cb-grid">
        @if ($w['enabled'])
            <x-filament::section :heading="__('Watching now')" icon="heroicon-o-play-circle" :compact="true">
                @forelse ($w['now'] as $s)
                    <div class="cb-pair">
                        <span><strong>{{ $s['who'] }}</strong> · {{ $s['title'] }}</span><span class="cb-faint cb-nowrap">{{ $s['player'] }}</span>
                    </div>
                @empty
                    <p class="cb-text-sm cb-muted">{{ __('Nobody right now.') }}</p>
                @endforelse
            </x-filament::section>
            <x-filament::section :heading="__('Most watched, 30 days')" icon="heroicon-o-fire" :compact="true">
                @forelse ($w['top'] as $i => $t)
                    <div class="cb-pair">
                        <span>{{ $i + 1 }}. {{ $t['title'] }}</span><span class="cb-faint cb-nowrap">{{ __(':people people', ['people' => $t['people']]) }}</span>
                    </div>
                @empty
                    <p class="cb-text-sm cb-muted">{{ __('Nothing watched yet.') }}</p>
                @endforelse
            </x-filament::section>
        @endif
        <x-filament::section :heading="__('Latest events')" icon="heroicon-o-clipboard-document-list" :compact="true">
            @foreach ($this->events() as $event)
                <div class="cb-pair">
                    <span><code style="font-size:.78rem">{{ $event->action }}</code>@if ($event->actor) <span class="cb-muted">· {{ $event->actor->name }}</span>@endif</span>
                    <span class="cb-faint cb-nowrap">{{ $event->created_at->diffForHumans(short: true) }}</span>
                </div>
            @endforeach
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
