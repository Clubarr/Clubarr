@props(['percent', 'thin' => false, 'label' => null])
{{-- How far along, 0–100. $thin: the line under a poster. --}}
@php($percent = (int) max(0, min(100, round((float) $percent))))
<div {{ $attributes->class(['cb-meter', 'is-thin' => $thin]) }} role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" @if ($label) aria-label="{{ $label }}" @endif>
    <div style="width:{{ $percent }}%"></div>
</div>
