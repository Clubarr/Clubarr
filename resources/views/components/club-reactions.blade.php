@props(['type', 'id', 'reactions'])
{{-- Emoji reactions: how many, and the viewer's own lit up. Never who. --}}
<div class="cb-reactions">
    @foreach (\App\Services\Club::EMOJIS as $emoji)
        @php($r = $reactions[$emoji] ?? ['count' => 0, 'mine' => false])
        <button type="button" wire:click="react('{{ $type }}', {{ (int) $id }}, '{{ $emoji }}')"
            @class(['cb-reaction', 'is-used' => $r['count'] > 0, 'is-mine' => $r['mine']])
            aria-pressed="{{ $r['mine'] ? 'true' : 'false' }}">
            <span>{{ $emoji }}</span>@if ($r['count'] > 0)<span class="cb-reaction-count">{{ $r['count'] }}</span>@endif
        </button>
    @endforeach
</div>
