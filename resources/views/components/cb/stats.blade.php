@props(['items', 'long' => false])
{{--
    A few numbers with their labels. $items: list of [label, value]. Foyer: one strip with lines between the numbers
    (stacked on a phone); the other themes: a small panel per number, in the grid the caller's attributes give.
--}}
@if (\App\Services\ThemeSurfaces::statsStrip())
    <div class="cb-stats" style="{{ \App\Services\ThemeSurfaces::columns(count($items)) }}">
        @foreach ($items as [$label, $value])
            <div class="cb-stats-cell">
                <div class="cb-stat-label">{{ $label }}</div>
                <div @class(['cb-stat-value', 'is-long' => $long])>{{ $value }}</div>
            </div>
        @endforeach
    </div>
@else
    <div {{ $attributes->except('style') }}>
        @foreach ($items as [$label, $value])
            <x-cb.stat :label="$label" :value="$value" :long="$long" />
        @endforeach
    </div>
@endif
