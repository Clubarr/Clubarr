<x-filament-panels::page>
    <x-filament::section>
        <div class="cb-split">
            <p class="cb-text-lead">{{ __('Missing a film or series? Wish for it, and vote for what others wished for. The most wanted are added first.') }}</p>
            {{ $this->wishAction }}
        </div>
    </x-filament::section>

    @php($mine = $this->myVotes())
    @forelse ($this->open() as $wish)
        <x-filament::section compact>
            <div class="cb-split" style="gap:.75rem">
                <div class="cb-wrap">
                    <div class="cb-strong cb-wrap">{{ $wish->title }}</div>
                    @if (filled($wish->note))
                        <div class="cb-text-sm cb-muted cb-wrap">{{ $wish->note }}</div>
                    @endif
                </div>
                <div style="display:flex;align-items:center;gap:var(--cb-s-3)">
                    <x-filament::badge color="{{ in_array($wish->id, $mine, true) ? 'primary' : 'gray' }}">{{ trans_choice(':count vote|:count votes', $wish->votes) }}</x-filament::badge>
                    {{ ($this->voteAction)(['wish' => $wish->id]) }}
                </div>
            </div>
        </x-filament::section>
    @empty
        <x-filament::section><p class="cb-muted">{{ __('No wishes yet. Be the first!') }}</p></x-filament::section>
    @endforelse

    @php($decided = $this->decided())
    @if ($decided->isNotEmpty())
        <h2 class="cb-heading">{{ __('Lately') }}</h2>
        @foreach ($decided as $wish)
            <x-filament::section compact>
                <div class="cb-split" style="gap:.75rem">
                    <div class="cb-wrap">
                        <div class="cb-strong cb-wrap">{{ $wish->title }}</div>
                        @if (filled($wish->answer))
                            <div class="cb-text-sm cb-muted cb-wrap">{{ $wish->answer }}</div>
                        @endif
                    </div>
                    <x-filament::badge :color="$wish->status === 'added' ? 'success' : 'gray'">{{ \App\Models\Wish::statuses()[$wish->status] }}</x-filament::badge>
                </div>
            </x-filament::section>
        @endforeach
    @endif

    <x-filament-actions::modals />
</x-filament-panels::page>
