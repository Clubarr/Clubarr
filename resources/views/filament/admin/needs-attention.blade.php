{{-- Dashboard: what is broken or waiting, worst first (NeedsAttention). --}}
@php($a = $this->attention())
<x-filament-widgets::widget>
    <x-filament::section :heading="__('Needs you')" :compact="true">
        @if ($a['advice'] > 0)
            <x-slot name="afterHeader">
                <x-filament::link :href="$a['checks']" size="sm">{{ trans_choice(':count suggestion under Checks|:count suggestions under Checks', $a['advice'], ['count' => $a['advice']]) }}</x-filament::link>
            </x-slot>
        @endif
        @if ($a['rows'] === [])
            <p class="cb-muted cb-text-md cb-attn-none">{{ __('Nothing is waiting for you.') }}</p>
        @else
            <ul class="cb-attn">
                @foreach ($a['rows'] as $row)
                    <li class="cb-attn-row">
                        <span @class(['cb-dot', 'is-bad' => $row['level'] === 'bad', 'is-wait' => $row['level'] === 'todo']) aria-hidden="true"></span>
                        <div class="cb-wrap" style="flex:1">
                            <div class="cb-strong cb-text-md">{{ $row['title'] }}</div>
                            <div class="cb-muted cb-text-sm">{{ $row['detail'] }}</div>
                        </div>
                        @if ($row['url'])
                            <x-filament::link :href="$row['url']" size="sm" class="cb-nowrap">{{ __('Open') }}</x-filament::link>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
