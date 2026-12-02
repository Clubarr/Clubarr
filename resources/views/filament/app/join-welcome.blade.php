{{-- The first step of an invitation: who invites, the greeting, what you get, and what is waiting. --}}
<x-cb.ticket :days="$welcome['days']" :expires="$welcome['expires'] ?? null" data-clubarr-celebrate="">
    @if (filled($welcome['greeting']))
        <figure class="cb-quote">
            <blockquote>{!! nl2br(e($welcome['greeting'])) !!}</blockquote>
            @if ($welcome['from'])
                <figcaption>{{ __('— :name', ['name' => $welcome['from']]) }}</figcaption>
            @endif
        </figure>
    @elseif ($welcome['from'])
        <p class="cb-text-lead">{{ __(':name has invited you.', ['name' => $welcome['from']]) }}</p>
    @endif

    @if (filled($welcome['text']))
        <div class="cb-prose" style="font-size:.92rem">{!! nl2br(e($welcome['text'])) !!}</div>
    @endif

    <div>
        <div style="font-weight:600;font-size:.92rem;margin-bottom:.35rem">{{ __('You get:') }}</div>
        <ul class="cb-list" style="gap:.3rem;font-size:.92rem">
            @foreach ($welcome['servers'] as $server)
                <li style="display:flex;gap:.5rem;align-items:center"><x-filament::icon icon="heroicon-m-check-circle" class="cb-icon" />{{ $server['name'] }} <span class="cb-faint">({{ $server['type'] }})</span></li>
            @endforeach
            <li class="cb-ticket-days" style="display:flex;gap:.5rem;align-items:center"><x-filament::icon icon="heroicon-m-clock" class="cb-icon" />{{ $welcome['days'] ? __('Access for :days days', ['days' => $welcome['days']]) : __('Access until it is ended') }}</li>
        </ul>
    </div>

    @if ($welcome['posters'] !== [])
        <div>
            <div style="font-weight:600;font-size:.92rem;margin-bottom:.45rem">{{ __('New on the server') }}</div>
            <div class="cb-mini-posters">
                @foreach ($welcome['posters'] as $item)
                    <img src="{{ route('filament.app.join-poster', ['key' => $item['key']]) }}" alt="{{ $item['title'] }}" title="{{ $item['title'] }}" loading="lazy"
                        onerror="this.style.display='none'">
                @endforeach
            </div>
        </div>
    @endif
</x-cb.ticket>
