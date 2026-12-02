@props(['src' => null, 'title', 'meta' => null, 'percent' => null, 'hideOnError' => true])
{{--
    One poster in a row (.clubarr-row). No picture: a box with the title.
    $hideOnError: a picture that fails takes the whole poster away; otherwise only the picture.
--}}
<figure {{ $attributes->class('clubarr-poster') }}>
    @if ($src)
        <img src="{{ $src }}" alt="" loading="lazy" data-loading onload="this.removeAttribute('data-loading')" onerror="{{ $hideOnError ? "this.closest('figure').style.display='none'" : "this.style.visibility='hidden'" }}">
    @else
        <div class="cb-poster-ph">{{ $title }}</div>
    @endif
    @if ($percent !== null)<x-cb.meter :percent="$percent" :thin="true" />@endif
    <figcaption>{{ $title }}@if (filled($meta)) <span>{{ $meta }}</span>@endif</figcaption>
</figure>
