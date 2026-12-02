@props(['label', 'value', 'long' => false])
{{-- A number with its label, in a small panel. $long: for a value that may be a title rather than a number. --}}
<x-filament::section :compact="true">
    <div class="cb-stat-label">{{ $label }}</div>
    <div @class(['cb-stat-value', 'is-long' => $long])>{{ $value }}</div>
</x-filament::section>
