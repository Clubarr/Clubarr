@props(['title', 'body' => null, 'icon' => 'heroicon-o-megaphone'])
{{-- A message from the admin on a member's page. The body is plain text (escaped, line breaks kept). --}}
<div role="status" {{ $attributes->class('cb-banner') }}>
    <x-filament::icon :icon="$icon" class="cb-banner-icon" />
    <div class="cb-banner-body">
        <div class="cb-banner-title">{{ $title }}</div>
        @if (filled($body))<div>{!! nl2br(e($body)) !!}</div>@endif
        {{ $slot }}
    </div>
</div>
