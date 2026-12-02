<x-filament-panels::page>
    @if ($shareLink)
        <x-filament::section :heading="__('Here is the invitation link')" :description="__('It is shown only this once, and works for :days days.', ['days' => \App\Services\MemberInvites::VALID_DAYS])">
            <x-slot name="afterHeader"><x-filament::link tag="button" wire:click="closeShare" color="gray">{{ __('Close') }}</x-filament::link></x-slot>
            @php($site = (string) app(\App\Services\SiteSettings::class)->get('site_name'))
            <x-share-link :link="$shareLink" :title="$site" :text="__(':name invites you to :site! Open the link to join:', ['name' => $this->member()->name, 'site' => $site])" />
        </x-filament::section>
    @endif
    <x-filament::section>
        <div class="cb-split">
            <div>
                <p class="cb-strong">{{ $this->remaining() === 0 ? __('You have no invitations left this month.') : ($this->remaining() === 1 ? __('You can invite 1 more person this month.') : __('You can invite :count more people this month.', ['count' => $this->remaining()])) }}</p>
                <p class="cb-muted cb-text-md" style="margin-top:.25rem">{{ __('Each invitation is for one person and works for :days days.', ['days' => \App\Services\MemberInvites::VALID_DAYS]) }}</p>
            </div>
            {{ $this->inviteAction }}
        </div>
    </x-filament::section>

    @php($mine = $this->mine())
    @if ($mine->isNotEmpty())
        <x-filament::section :heading="__('Your invitations')">
            <ul class="cb-list" style="gap:.6rem;font-size:.92rem">
                @foreach ($mine as $invitation)
                    @php($joined = $invitation->accounts->pluck('user.name')->filter()->unique()->implode(', '))
                    <li class="cb-split" style="align-items:normal">
                        <span>{{ $invitation->label }} <span class="cb-faint">· {{ $invitation->created_at->translatedFormat('j M') }}</span></span>
                        <x-filament::badge :color="$joined ? 'success' : ($invitation->isUsable() ? 'warning' : 'gray')">
                            {{ $joined ? __('Joined: :name', ['name' => $joined]) : ($invitation->isUsable() ? __('Waiting') : __('Expired')) }}
                        </x-filament::badge>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    <x-filament-actions::modals />
</x-filament-panels::page>
