@props(['venue' => null, 'days' => null, 'expires' => null])
{{--
    An invitation as a ticket: the main part (the slot) and a stub with how long the access lasts and until when the
    invitation can be used. The Foyer theme draws the ticket and the stub; the others show the main part only.
--}}
<div {{ $attributes->except('style')->class('cb-ticket') }}>
    <div class="cb-ticket-main">
        @if (filled($venue))<div class="cb-ticket-venue">{{ $venue }}</div>@endif
        {{ $slot }}
    </div>
    <div class="cb-ticket-stub">
        <div>
            <div class="cb-ticket-label">{{ __('Access') }}</div>
            <div class="cb-ticket-value">{{ $days ? trans_choice(':count day|:count days', $days, ['count' => $days]) : __('Until it is ended') }}</div>
        </div>
        @if ($expires)
            <div>
                <div class="cb-ticket-label">{{ __('Use by') }}</div>
                <div class="cb-ticket-value">{{ $expires }}</div>
            </div>
        @endif
    </div>
</div>
