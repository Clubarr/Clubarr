<x-filament-panels::page>
    @if (! $this->enabled())
        <x-filament::section>{{ __('Set up Tracearr or Tautulli under Integrations to see what is watched.') }}</x-filament::section>
    @else
        @php($s = $this->summary())
        <div class="cb-inline">
            @foreach ([7 => __('7 days'), 30 => __('30 days'), 90 => __('90 days'), 365 => __('Year')] as $d => $label)
                <x-filament::button size="sm" :color="$days === $d ? 'primary' : 'gray'" wire:click="$set('days', {{ $d }})">{{ $label }}</x-filament::button>
            @endforeach
        </div>
        <x-cb.stats class="cb-grid" style="--cb-min:10rem"
            :items="[[__('Hours watched'), $s['hours']], [__('Plays'), $s['plays']], [__('Members who watched'), count(array_filter($s['people']))]]" />
        <x-filament::section :heading="__('Hours per day')">
            <x-bars :values="$s['days']" :labels="array_map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('j/n'), array_keys($s['days']))" :every="max(1, intdiv(count($s['days']), 10))" />
        </x-filament::section>
        <div class="cb-grid" style="--cb-min:22rem">
            <x-filament::section :heading="__('When (hour of the day)')">
                <x-bars :values="$s['hours_of_day']" :every="3" height="5rem" />
            </x-filament::section>
            <x-filament::section :heading="__('Devices')">
                @foreach ($s['platforms'] as $platform => $count)
                    <div class="cb-pair"><span>{{ $platform }}</span><span class="cb-muted">{{ __(':count plays', ['count' => $count]) }}</span></div>
                @endforeach
            </x-filament::section>
            <x-filament::section :heading="__('Members who watched most')">
                @foreach ($s['people'] as $name => $hours)
                    <div class="cb-pair"><span>{{ $name }}</span><span class="cb-muted">{{ __(':hours h', ['hours' => $hours]) }}</span></div>
                @endforeach
            </x-filament::section>
            <x-filament::section :heading="__('Most watched')">
                @foreach ($s['titles'] as $i => $t)
                    <div class="cb-pair"><span>{{ $i + 1 }}. {{ $t['title'] }}</span><span class="cb-muted">{{ __(':hours h', ['hours' => $t['hours']]) }}</span></div>
                @endforeach
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
