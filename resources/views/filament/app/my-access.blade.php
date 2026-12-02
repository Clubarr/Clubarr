@php
    $member = $this->member();
    $accounts = $this->accounts();
@endphp
{{-- My access: the members' front page. Shapes in public/css/clubarr.css (.clubarr-*, .cb-*); the themes change them. --}}
<x-filament-panels::page>
    @foreach ($this->banners() as $banner)
        <x-cb.banner :title="$banner->title" :body="$banner->body" />
    @endforeach
    @php($active = $accounts->filter(fn ($a) => $a->status === \App\Enums\AccountStatus::Active))
    @php($rows = $this->posterRows())
    @php($new = $this->newOnServers())
    @php($backdrop = \App\Services\Theme::current() === 'streaming' ? ($rows['continue'][0] ?? $new[0] ?? $rows['new'][0] ?? null) : null)
    <section class="clubarr-hero">
        @if ($backdrop)
            <div class="clubarr-hero-bg" aria-hidden="true" style="background-image:url('{{ isset($backdrop['server']) ? route('filament.app.server-poster', ['key' => $backdrop['key']]) : route('filament.app.poster', ['key' => $backdrop['key']]) }}')"></div>
        @endif
        <div class="clubarr-hero-more">
            <x-filament-actions::group :actions="$this->moreActions()" :label="__('More')" icon="heroicon-m-ellipsis-horizontal" color="gray" :button="true" size="sm" dropdown-placement="bottom-end" />
        </div>
        <div class="clubarr-hero-main">
            <h2 class="clubarr-hero-title">{{ __('Hi :name', ['name' => \Illuminate\Support\Str::before($member->name, ' ')]) }}</h2>
            @if ($member->access_expires_at)
                @if ($member->hasAccessExpired())
                    <p class="clubarr-hero-sub is-ended">{{ __('Your access ended on :date.', ['date' => $member->access_expires_at->translatedFormat(__('j F Y'))]) }}</p>
                @else
                    <p class="clubarr-hero-sub">{{ __('Your access lasts until :date.', ['date' => $member->access_expires_at->translatedFormat(__('j F Y'))]) }}</p>
                @endif
                @if (\App\Services\MemberRequests::canAskForTime($member))
                    <div style="margin-top:.6rem">{{ $this->askForTimeAction }}</div>
                @elseif (\App\Models\ExtensionRequest::where('user_id', $member->id)->where('status', 'pending')->exists())
                    <p class="clubarr-hero-sub cb-text-sm">{{ __('You have asked for more time; you get a mail when it is decided.') }}</p>
                @endif
            @elseif ($active->isNotEmpty())
                <p class="clubarr-hero-sub">{{ __('Pick a server and start watching.') }}</p>
            @endif
        </div>
        @if ($active->isNotEmpty())
            <div class="clubarr-hero-apps">
                @foreach ($active as $account)
                    @php($server = $account->mediaServer)
                    <x-filament::button tag="a" size="lg" :href="$server->watchUrl()" target="_blank" rel="noopener noreferrer" icon="heroicon-m-play">{{ __('Open :server', ['server' => $server->name]) }}</x-filament::button>
                @endforeach
            </div>
        @endif
        <x-cb.pass :member="$member" :accounts="$accounts" />
    </section>

    @if ($accounts->isEmpty())
        <x-filament::section>
            <p>{{ __('You have no servers yet. Got an invitation? Open its link, or') }}
                <x-filament::link :href="route('filament.app.join')">{{ __('enter the code here') }}</x-filament::link>.</p>
        </x-filament::section>
    @endif

    @php($nights = $this->movieNights())
    @php($challenges = $this->challenges())
    @if ($nights->isNotEmpty() || $challenges !== [])
        <div class="cb-grid">
            @foreach ($nights as $night)
                <x-filament::section :compact="true" icon="heroicon-o-film" :heading="__('Movie night: :title', ['title' => $night->title])"
                    :description="$night->starts_at->translatedFormat(__('l j F, H:i')).($night->mediaServer ? ' · '.$night->mediaServer->name : '')">
                    @if ($night->note)<p class="cb-soft" style="font-size:.88rem">{!! nl2br(e($night->note)) !!}</p>@endif
                    <div class="cb-split cb-text-sm" style="margin-top:.5rem;gap:.75rem">
                        <span class="cb-muted">{{ trans_choice(':count is coming|:count are coming', $night->attendees_count, ['count' => $night->attendees_count]) }}</span>
                        {{ ($this->comingAction)(['night' => $night->id]) }}
                    </div>
                </x-filament::section>
            @endforeach
            @foreach ($challenges as ['challenge' => $challenge, 'progress' => $progress])
                @php($percent = (int) min(100, round(100 * $progress / max(1, $challenge->target))))
                <x-filament::section :compact="true" icon="heroicon-o-trophy" :heading="$challenge->title"
                    :description="__('Until :date', ['date' => $challenge->ends_at->translatedFormat(__('j F'))])">
                    @if ($challenge->note)<p class="cb-soft" style="font-size:.88rem">{{ $challenge->note }}</p>@endif
                    <x-cb.meter :percent="$percent" :label="$challenge->title" style="margin-top:.5rem" />
                    <div class="cb-text-sm" style="margin-top:.35rem">{{ $percent >= 100 ? __('Done! :n of :target :unit.', ['n' => $progress, 'target' => $challenge->target, 'unit' => $challenge->unit()]) : __(':n of :target :unit', ['n' => $progress, 'target' => $challenge->target, 'unit' => $challenge->unit()]) }}</div>
                </x-filament::section>
            @endforeach
        </div>
    @endif

    @php($because = $this->because())
    @foreach (['new' => __('New on the server'), 'continue' => __('Continue watching'), 'because' => $because ? __('Because you watched :title', ['title' => $because['title']]) : '', 'popular' => __('Popular now')] as $row => $heading)
        @php($items = $row === 'because' ? ($because['items'] ?? []) : ($row === 'new' && $new !== [] ? $new : $rows[$row]))
        @if ($items !== [] && $accounts->isNotEmpty())
            <section>
                <h2 class="clubarr-row-title">{{ $heading }}</h2>
                <div class="clubarr-row">
                    @foreach ($items as $item)
                        <x-cb.poster
                            :src="isset($item['server']) ? route('filament.app.server-poster', ['key' => $item['key']]) : route('filament.app.poster', ['key' => $item['key']])"
                            :title="$item['title']" :meta="$item['year'] ?? null" :percent="isset($item['percent']) ? (int) $item['percent'] : null" />
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach

    @php($soon = $this->comingSoon())
    @if ($soon !== [])
        <section>
            <h2 class="clubarr-row-title">{{ __('Coming soon') }}</h2>
            <div class="clubarr-row">
                @foreach ($soon as $item)
                    <x-cb.poster
                        :src="$item['tmdb'] ? route('filament.app.tmdb', ['file' => $item['tmdb']]) : null" :hide-on-error="false"
                        :title="$item['title']" :meta="$item['detail'].' · '.\Illuminate\Support\Carbon::parse($item['date'])->translatedFormat('j M')" />
                @endforeach
            </div>
        </section>
    @endif

    @php($activity = $this->activity())
    @if ($activity !== [])
        <x-filament::section :heading="__('In the club')" :compact="true" icon="heroicon-o-sparkles">
            @if (\App\Filament\App\Pages\Club::canAccess())
                <x-slot name="afterHeader"><x-filament::link :href="\App\Filament\App\Pages\Club::getUrl(panel: 'app')" size="sm" icon="heroicon-m-arrow-right" icon-position="after">{{ __('Open the club') }}</x-filament::link></x-slot>
            @endif
            <ul class="cb-list">
                @foreach ($activity as $item)
                    <li class="cb-text-md" style="display:flex;gap:.6rem;align-items:flex-start">
                        <x-filament::icon :icon="$item['icon']" class="cb-icon" style="margin-top:.15rem" />
                        @if ($item['url'])
                            <a href="{{ $item['url'] }}" class="cb-wrap" style="flex:1;text-decoration:underline;text-decoration-color:color-mix(in oklab,currentColor 30%,transparent);text-underline-offset:3px">{{ $item['text'] }}</a>
                        @else
                            <span class="cb-wrap" style="flex:1">{{ $item['text'] }}</span>
                        @endif
                        @if ($item['when'])<span class="cb-faint cb-text-xs cb-nowrap">{{ $item['when']->diffForHumans(short: true) }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    @php($requests = $member->seerr_access ? $member->mediaRequests()->latest()->limit(4)->get() : collect())
    @php($invites = \App\Services\MemberInvites::allowed($member) ? \App\Services\MemberInvites::remaining($member) : null)
    @if ($requests->isNotEmpty() || $invites !== null)
        <div class="cb-grid">
            @if ($requests->isNotEmpty())
                <x-filament::section :heading="__('Your latest requests')" :compact="true">
                    @foreach ($requests as $request)
                        <div class="cb-pair"><span>{{ $request->title }}</span><span class="cb-faint">{{ $request->created_at->translatedFormat('j M') }}</span></div>
                    @endforeach
                    @if (app(\App\Services\Requests::class)->availableFor($member))
                        <div style="margin-top:.4rem"><x-filament::link :href="route('filament.app.studio.requests')" size="sm">{{ __('All requests') }}</x-filament::link></div>
                    @endif
                </x-filament::section>
            @endif
            @if ($invites !== null)
                <x-filament::section :heading="__('Invite a friend')" :compact="true">
                    <p style="font-size:.88rem">{{ $invites === 0 ? __('You have no invitations left this month.') : ($invites === 1 ? __('You can invite 1 more person this month.') : __('You can invite :count more people this month.', ['count' => $invites])) }}</p>
                    @if ($invites > 0)<div style="margin-top:.4rem"><x-filament::link :href="\App\Filament\App\Pages\InviteFriend::getUrl(panel: 'app')" size="sm">{{ __('Make an invitation') }}</x-filament::link></div>@endif
                </x-filament::section>
            @endif
        </div>
    @endif

    @if ($accounts->isNotEmpty())
        <h2 id="servers" class="clubarr-row-title" style="margin-bottom:-.5rem;scroll-margin-top:5rem">{{ __('Your servers') }}</h2>
    @endif
    <div class="cb-grid-fill" style="--cb-min:24rem">
        @foreach ($accounts as $account)
            @php($server = $account->mediaServer)
            <x-filament::section>
                <x-slot name="heading">{{ $server->name }}</x-slot>
                <x-slot name="description">{{ $server->type->label() }}</x-slot>
                <x-slot name="afterHeader">
                    <x-filament::badge :color="$account->status->color()">{{ $account->status->label() }}</x-filament::badge>
                </x-slot>

                <div class="cb-stack cb-text-md">
                    @if ($account->status === \App\Enums\AccountStatus::Pending && $account->claim_url)
                        <p>{{ __('One step left: choose your user name and password on :server\'s own page.', ['server' => $server->name]) }}</p>
                        <div class="cb-inline"><x-filament::button tag="a" :href="$account->claim_url" target="_blank" rel="noopener noreferrer">{{ __('Finish on :server', ['server' => $server->name]) }}</x-filament::button>
                            {{ ($this->newClaimAction)(['account' => $account->id]) }}</div>
                        <p class="cb-muted cb-text-xs">{{ __('The link does not work any more? Get a new one.') }}</p>
                    @elseif ($account->status === \App\Enums\AccountStatus::Pending)
                        <p>{{ __('Accept the invitation in Plex (plex.tv or the mail from Plex). Then the server shows up in your Plex apps.') }}</p>
                        <div><x-filament::button tag="a" href="https://app.plex.tv/desktop/#!/settings/friends" target="_blank" rel="noopener noreferrer" color="gray" size="sm" icon="heroicon-m-arrow-top-right-on-square">{{ __('Open Plex to accept it') }}</x-filament::button></div>
                        <p class="cb-muted cb-text-xs">{{ __('No invitation from Plex? Tell us under Help, and we send it again.') }}</p>
                    @elseif ($account->status === \App\Enums\AccountStatus::Disabled)
                        <p>{{ __('Your user is paused. Contact the person who invited you.') }}</p>
                    @else
                        <dl class="cb-dl" style="gap:.35rem 1rem">
                            @if ($account->remote_username)
                                <dt>{{ __('User name') }}</dt><dd class="cb-strong">{{ $account->remote_username }}</dd>
                            @endif
                            @php($libraries = $account->library_ids === null ? null : $server->libraries->whereIn('external_id', $account->library_ids)->pluck('name'))
                            <dt>{{ __('Libraries') }}</dt><dd>{{ $libraries === null ? __('All') : $libraries->implode(', ') }}</dd>
                        </dl>
                        <div class="cb-inline" style="gap:1rem;padding-top:.25rem">
                            @if ($this->canChangePassword($account))
                                {{ ($this->changePasswordAction)(['account' => $account->id]) }}
                            @endif
                        </div>
                    @endif
                </div>
            </x-filament::section>
        @endforeach
    </div>

    @php($stats = $this->stats())
    @if ($stats !== null && $accounts->isNotEmpty())
        <x-cb.stats style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem"
            :items="[[__('Watched, 7 days'), __(':hours h', ['hours' => $stats['hours7']])], [__('Watched, 30 days'), __(':hours h', ['hours' => $stats['hours30']])], [__('Plays, 30 days'), $stats['plays30']]]" />
        <div style="text-align:right;margin-top:-.5rem"><x-filament::link :href="\Filament\Facades\Filament::getPanel('app')->getProfileUrl(['tab' => 'numbers'])" size="sm">{{ __('More numbers') }}</x-filament::link></div>
    @endif

    @if ($accounts->isNotEmpty() && ! $member->is_admin)
        @include('filament.app.account-status', ['status' => \App\Support\AccountSummary::of($member)])
    @endif

    @if ($this->helpText())
        <x-filament::section :heading="__('Getting started')">
            <div class="cb-prose">{!! nl2br(e($this->helpText())) !!}</div>
        </x-filament::section>
    @endif

    <x-filament-actions::modals />
</x-filament-panels::page>
