@props(['member', 'accounts'])
{{--
    The membership card on a member's front page: the club, the member, how long the access lasts and the servers.
    Shown by the Foyer theme (hidden by the base stylesheet in the others). Nothing here that the member can't see elsewhere.
--}}
@php
    $site = (string) app(\App\Services\SiteSettings::class)->get('site_name');
    $ends = $member->access_expires_at;
    $ended = $ends !== null && $member->hasAccessExpired();
@endphp
<aside {{ $attributes->except('style')->class('cb-pass') }} aria-label="{{ __('Your membership') }}">
    <div class="cb-pass-venue">{{ $site }}</div>
    <div class="cb-pass-name">{{ $member->name }}</div>
    <div class="cb-pass-since">{{ __('Member since :date', ['date' => $member->created_at->translatedFormat('F Y')]) }}</div>
    <dl class="cb-pass-valid">
        <dt>{{ $ended ? __('Access ended') : __('Valid until') }}</dt>
        <dd @class(['is-ended' => $ended])>{{ $ends ? $ends->translatedFormat(__('j F Y')) : __('No end date') }}</dd>
    </dl>
    @if ($accounts->isNotEmpty())
        <ul class="cb-pass-servers">
            @foreach ($accounts as $account)
                <li>
                    <span @class(['cb-dot', 'is-ok' => $account->status === \App\Enums\AccountStatus::Active, 'is-wait' => $account->status === \App\Enums\AccountStatus::Pending]) aria-hidden="true"></span>
                    {{ $account->mediaServer->name }}<span class="cb-sr">: {{ $account->status->label() }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</aside>
