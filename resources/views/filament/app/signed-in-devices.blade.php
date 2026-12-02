@if ($devices === [])
    <p class="cb-muted" style="font-size:.875rem">{{ __('Not shown on this Clubarr.') }}</p>
@else
    <ul style="list-style:none;margin:0;padding:0;font-size:.875rem">
        @foreach ($devices as $device)
            <li class="cb-item" style="gap:.5rem;border-top-color:var(--cb-rule)">
                <span class="cb-strong" style="display:inline-flex;align-items:center;gap:.5rem">
                    {{ $device['name'] }}
                    @if ($device['current'])
                        <x-filament::badge color="success">{{ __('This device') }}</x-filament::badge>
                    @endif
                </span>
                <span class="cb-muted">
                    {{ $device['ip'] ?? '' }} · {{ __('active :time', ['time' => $device['active']->diffForHumans()]) }}
                </span>
            </li>
        @endforeach
    </ul>
@endif
