@props(['ticket', 'staffName' => null])
{{-- A ticket's messages, oldest first. Everything is plain text (escaped). Ours on one side, theirs on the other. --}}
<div class="cb-thread">
    @foreach ($ticket->messages as $message)
        <div @class(['cb-bubble', 'is-staff' => $message->from_staff])>
            <div class="cb-bubble-meta">
                {{ $message->from_staff ? ($staffName ?? ($message->author->name ?? __('Us'))) : $ticket->who() }} · {{ $message->created_at?->translatedFormat(__('j M, H:i')) }}@if ($message->via === 'mail') · {{ __('by mail') }}@endif
            </div>
            <div class="cb-bubble-body">{!! nl2br(e($message->body)) !!}</div>
        </div>
    @endforeach
</div>
