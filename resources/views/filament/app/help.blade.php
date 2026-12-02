<x-filament-panels::page>
    <x-filament::section>
        <div class="cb-split">
            <p class="cb-text-lead">{{ __('A film that won\'t play, missing subtitles, can\'t sign in? Tell us here.') }}</p>
            {{ $this->reportAction }}
        </div>
    </x-filament::section>

    @php($guides = $this->guides())
    @if ($guides->isNotEmpty())
        <h2 class="cb-heading">{{ __('Guides') }}</h2>
        @foreach ($guides as $step)
            <x-filament::section :heading="$step->title" :description="$step->mediaServer?->name" collapsible collapsed>
                @include('filament.app.wizard-step', ['step' => $step])
            </x-filament::section>
        @endforeach
        <h2 class="cb-heading">{{ __('Your conversations with us') }}</h2>
    @endif

    @foreach ($this->tickets() as $ticket)
        <x-filament::section :heading="$ticket->subject" :description="(\App\Models\Ticket::categories()[$ticket->category] ?? '').' · '.$ticket->created_at->translatedFormat('j M Y').($ticket->mediaServer ? ' · '.$ticket->mediaServer->name : '')"
            :collapsible="true" :collapsed="$ticket->status === 'closed'">
            <x-slot name="afterHeader">
                <x-filament::badge :color="match ($ticket->status) { 'closed' => 'gray', 'answered' => 'success', default => 'warning' }">
                    {{ match ($ticket->status) { 'closed' => __('Closed'), 'answered' => __('Answered'), default => __('Waiting for us') } }}
                </x-filament::badge>
            </x-slot>
            <x-ticket-thread :ticket="$ticket" />
            <div class="cb-inline" style="gap:1rem;margin-top:.9rem">
                {{ ($this->answerAction)(['ticket' => $ticket->id]) }}
                @if ($ticket->status !== 'closed') {{ ($this->closeTicketAction)(['ticket' => $ticket->id]) }} @endif
            </div>
        </x-filament::section>
    @endforeach

    <x-filament-actions::modals />
</x-filament-panels::page>
