@props(['values', 'labels' => null, 'unit' => 'h', 'height' => null, 'every' => 1])
{{-- A simple bar chart in plain HTML: no scripts. $values: label => number. Shapes: .cb-bars in public/css/clubarr.css. --}}
@php($max = max(array_values($values) ?: [0]) ?: 1)
<div class="cb-bars" style="{{ \App\Services\ThemeSurfaces::chart($height) }}">
    @foreach ($values as $label => $value)
        <div title="{{ $label }}: {{ $value }} {{ $unit }}" @class(['cb-bar', 'is-zero' => $value <= 0]) style="{{ \App\Services\ThemeSurfaces::bar($value / $max) }}"></div>
    @endforeach
</div>
<div class="cb-bars-labels">
    @foreach (array_keys($values) as $i => $label)
        <div>{{ $i % $every === 0 ? ($labels[$i] ?? $label) : '' }}</div>
    @endforeach
</div>
