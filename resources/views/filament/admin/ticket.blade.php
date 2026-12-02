<x-filament-panels::page>
    @php($ticket = $this->ticket())
    <x-filament::section :compact="true">
        <div class="cb-inline cb-text-md" style="gap:.5rem 1rem">
            <x-filament::badge :color="match ($ticket->status) { 'open' => 'warning', 'answered' => 'success', default => 'gray' }">{{ \App\Models\Ticket::statuses()[$ticket->status] ?? $ticket->status }}</x-filament::badge>
            <x-filament::badge color="gray">{{ \App\Models\Ticket::categories()[$ticket->category] ?? $ticket->category }}</x-filament::badge>
            <x-filament::badge :color="match ($ticket->priority) { 'high' => 'danger', 'low' => 'gray', default => 'info' }">{{ \App\Models\Ticket::priorities()[$ticket->priority] ?? $ticket->priority }}</x-filament::badge>
            <span class="cb-muted">{{ $ticket->who() }}@if ($ticket->email()) · {{ $ticket->email() }}@endif @if ($ticket->mediaServer) · {{ $ticket->mediaServer->name }}@endif</span>
            <span class="cb-muted">{{ __('Handled by') }}: {{ $ticket->assignee->name ?? __('Nobody yet') }}</span>
        </div>
    </x-filament::section>
    <x-filament::section>
        <x-ticket-thread :ticket="$ticket" />
    </x-filament::section>
</x-filament-panels::page>
