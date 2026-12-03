@props(['label', 'value', 'long' => false])
{{-- A number with its label, in a small panel. $long: for a value that may be a title rather than a number. --}}
<div class="surface section">
    <div class="cb-stat-label">{{ $label }}</div>
    <div @class(['cb-stat-value', 'is-long' => $long])>{{ $value }}</div>
</div>
