<x-filament-widgets::widget>
    <x-filament::section :heading="__('Getting started')">
        <ol class="cb-stack" style="--cb-gap:.6rem">
            @foreach ($this->steps() as $i => $step)
                <li style="display:flex;align-items:center;gap:var(--cb-s-3)">
                    @if ($step['done'])
                        <x-filament::icon icon="heroicon-s-check-circle" style="width:1.25rem;height:1.25rem;color:var(--cb-success)" />
                        <span class="cb-step-done">{{ $step['label'] }}</span>
                    @else
                        <span class="cb-step-no">{{ $i + 1 }}</span>
                        <x-filament::link :href="$step['url']">{{ $step['label'] }}</x-filament::link>
                    @endif
                </li>
            @endforeach
        </ol>
    </x-filament::section>
</x-filament-widgets::widget>
