<?php

namespace App\Http\Controllers;

use App\Analytics\MemberAnalytics;
use App\Analytics\Period;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Integrations\Discord;
use App\Models\Announcement;
use App\Models\Invitation;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\WizardBundle;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\InvitationMaker;
use App\Services\InvitationProgress;
use App\Services\LibrarySearch;
use App\Services\MemberDashboard;
use App\Services\MemberHistory;
use App\Services\MemberOnboarding;
use App\Services\NavigationBadges;
use App\Services\Requests as MediaRequests;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class StudioController
{
    public function navigation(Request $request, NavigationBadges $badges): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return response()->json($badges->for($viewer, $request->routeIs('filament.admin.*')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function member(Request $request, MediaRequests $requests, MemberHistory $history): Response
    {
        /** @var User $member */
        $member = $request->user();
        app(AccessManager::class)->refreshMemberPending($member);

        $layout = StudioLayout::for($member, 'home');
        $canWatch = $member->disabled_at === null && ! $member->hasAccessExpired();
        $serverAccounts = $member->serverAccounts()->with('mediaServer')->orderBy('id')->get();
        $accounts = $serverAccounts->map(function (ServerAccount $account) use ($canWatch, $layout): array {
            $server = $account->mediaServer;
            $state = match (true) {
                ! $canWatch, $account->status === AccountStatus::Disabled => 'inactive',
                ! $server->is_enabled => 'unavailable',
                default => $account->status->value,
            };

            return [
                'id' => $account->id,
                'name' => $server->name,
                'type' => $server->type->label(),
                'kind' => $server->type->value,
                'username' => $account->remote_username,
                'status' => $state,
                'watch' => $state === 'active' ? $server->watchUrl() : null,
                'setup' => $layout['urls']['access'].'#server-'.$account->id,
            ];
        })->sortBy(fn (array $account) => match ($account['status']) {
            'pending' => 0, 'active' => 1, default => 2,
        })->values();
        $requestAccess = $requests->visibleFor($member);
        $dashboard = app(MemberDashboard::class);
        $membership = $dashboard->membership($member, $serverAccounts);

        return Inertia::render('MemberHome', $layout + [
            'membership' => $membership,
            'onboardingPending' => app(MemberOnboarding::class)->pending($member),
            'warnings' => $dashboard->warnings($member, $serverAccounts, $membership),
            'stats' => $canWatch && $accounts->contains('status', 'active') ? Inertia::defer(fn () => $dashboard->stats($member), group: 'discover') : null,
            'fresh' => Inertia::defer(fn () => $dashboard->fresh($member), group: 'discover'),
            'upcoming' => Inertia::defer(fn () => $dashboard->upcoming($member), group: 'discover'),
            'accounts' => $accounts,
            'requestQuota' => $requestAccess ? [
                'limit' => $member->request_limit, 'remaining' => $requests->remaining($member),
                'canSubmit' => $canWatch && $serverAccounts->contains('status', AccountStatus::Active),
            ] : null,
            'resume' => $canWatch && $accounts->contains('status', 'active') ? Inertia::defer(fn () => $history->resume($member, 6), group: 'resume') : null,
            'readyRequests' => $requestAccess ? $requests->unreadReady($member) : 0,
            'recentRequests' => $requestAccess ? Inertia::defer(fn () => $requests->recent($member, 3)) : null,
            'announcements' => Announcement::bannersFor($member)->map->only(['id', 'title', 'body']),
            'maintenance' => Maintenance::upcoming()->filter(
                fn (Maintenance $entry) => $entry->media_server_id === null || $serverAccounts->contains('media_server_id', $entry->media_server_id),
            )->map(fn (Maintenance $entry) => ['id' => $entry->id, 'description' => $entry->describe(), 'note' => $entry->note])->values(),
        ]);
    }

    public function library(Request $request, LibrarySearch $library): HttpResponse
    {
        /** @var User $member */
        $member = $request->user();
        $query = mb_substr($request->string('q')->squish()->value(), 0, 100);
        $canSearch = $member->hasActiveAccess();

        $response = Inertia::render('MemberLibrary', StudioLayout::for($member, 'find') + [
            'query' => $query,
            'canSearch' => $canSearch,
            'matches' => $canSearch && mb_strlen($query) >= 2 ? Inertia::defer(fn () => $library->for($member, $query)) : null,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function statistics(Request $request, MemberHistory $history): Response
    {
        /** @var User $member */
        $member = $request->user();
        $available = $history->available($member);
        $types = $member->serverAccounts()->with('mediaServer')->get()->groupBy(fn (ServerAccount $account) => $account->mediaServer->type->value)
            ->map(function ($accounts, string $type) {
                $server = $accounts->first()->mediaServer;

                return ['id' => $type, 'name' => $accounts->count() === 1 ? $server->name : __('All :type servers', ['type' => ServerType::from($type)->label()])];
            });
        $type = $request->string('server')->value();
        $type = $types->has($type) ? $type : null;

        return Inertia::render('MemberStats', StudioLayout::for($member, 'stats') + [
            // What Clubarr stored itself (Phase 6), the member's own plays only.
            'stored' => Inertia::defer(fn () => array_intersect_key(app(MemberAnalytics::class)->member($member, Period::of('30d')), array_flip(['totals', 'recent', 'devices', 'titles', 'heatmap']))),
            'forgetHistoryUrl' => route('filament.app.profile.history.forget'),
            'available' => $available,
            'serverOptions' => $types->values(),
            'selectedServer' => $type,
            'numbers' => $available ? Inertia::defer(function () use ($history, $member, $type): array {
                $periods = $history->overview($member, $type);
                $year = $periods['year'];
                $day = array_search(max($year['weekdays']), $year['weekdays'], true);
                $hour = array_search(max($year['hours_of_day']), $year['hours_of_day'], true);
                $numbers = array_map(fn (array $period) => array_intersect_key($period, array_flip(['hours', 'plays', 'days', 'platforms', 'titles', 'recent'])), $periods);
                $numbers['year'] += [
                    'firstDate' => $year['first'] === null ? null : Carbon::createFromTimestamp($year['first'])->translatedFormat('j F Y'),
                    'favouriteDay' => $day === false ? null : Carbon::now()->startOfWeek(Carbon::MONDAY)->addDays($day - 1)->translatedFormat('l'),
                    'favouriteHour' => $hour === false ? null : sprintf('%02d:00', $hour),
                ];

                return $numbers;
            }) : null,
        ]);
    }

    public function members(Request $request, MediaRequests $mediaRequests): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless($admin->is_admin, 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $full = AdminRole::can($admin, Permission::ADMINS);
        $role = $full ? match ($request->query('role')) {
            'members' => 'members',
            'admins' => 'admins',
            default => 'all',
        } : 'members';
        $group = (int) $request->string('group_filter')->value();
        $access = $request->query('access_filter');
        $server = $request->integer('server_filter');
        $groups = MemberGroup::orderBy('name')->get(['id', 'name']);
        $members = User::query()->when($role !== 'all', fn ($query) => $query->where('is_admin', $role === 'admins'))
            ->with(['groups', 'serverAccounts.mediaServer'])
            ->when($role !== 'members', fn ($query) => $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$admin->id]))
            ->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $members->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
        }
        if ($group > 0) {
            $members->whereHas('groups', fn ($query) => $query->whereKey($group));
        }
        if ($server > 0) {
            $members->whereHas('serverAccounts', fn ($query) => $query->where('media_server_id', $server)
                ->where('status', AccountStatus::Active));
        }
        if (in_array($access, ['disabled', 'enabled'], true)) {
            $access === 'disabled' ? $members->whereNotNull('disabled_at') : $members->whereNull('disabled_at');
        }

        $requestFilter = $request->string('request_filter')->value();
        $requestFilter = in_array($requestFilter, ['ready', 'off', 'exhausted', 'blocked'], true) ? $requestFilter : null;
        $mediaRequests->directoryStatus($members, $requestFilter);

        return Inertia::render('Directory', StudioLayout::for($admin, 'members') + [
            'title' => 'Members', 'search' => $search, 'placeholder' => 'Name or email', 'stateLabel' => 'Status',
            'role' => $full ? $role : null,
            'createUrl' => AdminRole::can($admin, Permission::MEMBERS_CREATE) ? route('filament.admin.studio.members.new') : null,
            'createLabel' => 'Add member',
            'groupFilter' => $group > 0 ? $group : null,
            'accessFilter' => in_array($access, ['disabled', 'enabled'], true) ? $access : null,
            'serverFilter' => $server > 0 ? $server : null,
            'filterServers' => MediaServer::query()->orderBy('name')->get(['id', 'name']),
            'memberGroups' => $groups,
            'showRequests' => true,
            'requestFilter' => $requestFilter,
            'canManageGroups' => AdminRole::can($admin, Permission::MEMBERS_GROUPS),
            'bulkUrl' => $role !== 'admins' ? route('filament.admin.studio.members.bulk') : null,
            'exportUrl' => AdminRole::can($admin, Permission::MEMBERS_EXPORT) ? route('filament.admin.studio.members.export') : null,
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
            'records' => $members->paginate(20)->withQueryString()->through(fn (User $member) => [
                'id' => $member->id, 'name' => $member->name, 'detail' => $member->email,
                'isAdmin' => $member->is_admin, 'isSelf' => $member->is($admin),
                'requests' => $mediaRequests->directoryRow($member),
                'state' => $member->disabled_at !== null ? 'Disabled' : ($member->hasAccessExpired() ? 'Access expired' : 'Enabled'),
                'good' => $member->disabled_at === null && ! $member->hasAccessExpired(),
                'ends' => $member->access_expires_at?->translatedFormat('j M Y'),
                'servers' => $member->serverAccounts->map(fn (ServerAccount $account) => $account->mediaServer->name),
                'groups' => $member->groups->pluck('name'),
                'manage' => route('filament.admin.studio.members.detail', $member),
            ]),
        ]);
    }

    public function servers(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::SERVERS), 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $servers = MediaServer::query()->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $servers->where('name', 'like', '%'.$search.'%');
        }

        return Inertia::render('Directory', StudioLayout::for($admin, 'servers') + [
            'title' => 'Media servers', 'search' => $search, 'placeholder' => 'Server name', 'stateLabel' => 'Health',
            'createUrl' => route('filament.admin.studio.servers.new'),
            'createLabel' => 'New server',
            'manageUrl' => null,
            'records' => $servers->paginate(20)->withQueryString()->through(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'detail' => $server->type->label(),
                'state' => $this->serverState($server),
                'good' => $server->is_enabled && $server->last_checked_at !== null && $server->last_error === null,
                'manage' => route('filament.admin.studio.servers.edit', $server),
            ]),
        ]);
    }

    public function invitations(Request $request): Response
    {
        abort_unless($request->user()?->is_admin, 403);
        /** @var User $admin */
        $admin = $request->user();
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $status = $this->invitationStatus($request);
        $stalled = app(InvitationProgress::class)->stalledInvitationIds();
        $liveLinks = Invitation::query()->where('is_template', false)->whereNull('revoked_at');
        // Withdrawal prevents new redemptions; existing members may still need activation.
        $activation = Invitation::query()->where('is_template', false)->whereHas('accounts', fn ($accounts) => $accounts
            ->where('status', AccountStatus::Pending->value)
            ->whereHas('mediaServer', fn ($server) => $server->where('is_enabled', true))
            ->whereHas('user', fn ($user) => $user->whereNull('disabled_at')
                ->where(fn ($query) => $query->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now())))
            ->whereExists(fn ($pivot) => $pivot->selectRaw('1')->from('invitation_media_server')
                ->whereColumn('invitation_media_server.invitation_id', 'server_accounts.invitation_id')
                ->whereColumn('invitation_media_server.media_server_id', 'server_accounts.media_server_id')));
        $invitations = Invitation::query()->with(['mediaServers', 'accounts.user:id,name,disabled_at,access_expires_at', 'creator:id,name'])
            ->withCount(['progress as recorded_visits_count' => fn ($query) => $query->whereNotNull('opened_at'),
                'progress as recorded_joins_count' => fn ($query) => $query->whereNotNull('account_at')])
            ->withMax('discordDeliveries', 'created_at')->where('is_template', $status === 'templates')->latest('id');
        match ($status) {
            'open' => $invitations->usable(),
            'awaiting' => $invitations->where('awaiting_approval', true)->whereNull('revoked_at'),
            'withdrawn' => $invitations->whereNotNull('revoked_at'),
            'stuck' => $invitations->whereNull('revoked_at')->whereIn('id', $stalled),
            'activation' => $invitations->whereIn('id', (clone $activation)->select('invitations.id')),
            'redeemed' => $invitations->where('uses', '>', 0),
            'expired' => $invitations->whereNull('revoked_at')->where('awaiting_approval', false)->where('expires_at', '<=', now()),
            'used' => $invitations->whereNull('revoked_at')->where('awaiting_approval', false)
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->whereNotNull('max_uses')->whereColumn('uses', '>=', 'max_uses'),
            default => null,
        };
        if ($search !== '') {
            $invitations->where(fn ($query) => $query->where('label', 'like', '%'.$search.'%')
                ->orWhere('sent_to', 'like', '%'.$search.'%')
                ->orWhereHas('mediaServers', fn ($servers) => $servers->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('accounts.user', fn ($users) => $users->where('name', 'like', '%'.$search.'%')));
        }

        return Inertia::render('Invitations', StudioLayout::for($admin, 'invitations') + [
            'search' => $search,
            'status' => $status,
            'totals' => [
                'open' => Invitation::query()->usable()->count(),
                'awaiting' => (clone $liveLinks)->where('awaiting_approval', true)->count(),
                'stuck' => (clone $liveLinks)->whereIn('id', $stalled)->count(),
                'templates' => Invitation::query()->where('is_template', true)->count(),
                'activation' => $activation->count(),
                'redeemed' => Invitation::query()->where('is_template', false)->where('uses', '>', 0)->count(),
            ],
            'invitations' => $invitations->paginate(15)->withQueryString()->through($this->invitationRow(...)),
            'requestsEnabled' => app(MediaRequests::class)->configured(),
            'bulkUrl' => route('filament.admin.studio.invitations.bulk'),
            'templates' => Invitation::query()->where('is_template', true)->whereHas('mediaServers')->with('mediaServers.libraries')->orderBy('label')->get()
                ->map($this->invitationTemplate(...)),
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
            'createUrl' => route('filament.admin.studio.invitations.store'),
            'groups' => MemberGroup::orderBy('name')->get(['id', 'name']),
            'wizards' => WizardBundle::orderBy('name')->get(['id', 'name']),
            'discordEnabled' => Discord::fromSettings() !== null,
            'defaultExpiry' => now()->addDays(7)->startOfHour()->format('Y-m-d\TH:i'),
            'expiryPresets' => collect([1, 7, 30])->mapWithKeys(fn (int $days) => [$days => now()->addDays($days)->format('Y-m-d\TH:i')]),
            'timeZone' => (string) config('app.timezone'),
            'mediaServers' => fn () => MediaServer::query()->where('is_enabled', true)->with('libraries')->orderBy('name')->get()->map(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
                'libraries' => $server->libraries->map(fn ($library) => ['id' => $library->id, 'name' => $library->name]),
            ]),
        ]);
    }

    private function invitationTemplate(Invitation $template): array
    {
        $servers = [];
        $available = true;
        foreach ($template->mediaServers as $server) {
            $restricted = $template->libraryIdsFor($server);
            $libraries = $restricted === null ? [] : $server->libraries->whereIn('external_id', $restricted)->pluck('id')->all();
            if (! $server->is_enabled || ($restricted !== null && count($libraries) !== count($restricted))) {
                $available = false;
            }
            $servers[] = ['id' => $server->id, 'libraries' => $libraries];
        }

        return [
            'id' => $template->id, 'name' => $template->label ?: __('Template #:id', ['id' => $template->id]),
            'defaults' => $available ? $template->only(['max_uses', 'access_days', 'max_streams', 'seerr_access', 'request_limit',
                'greeting', 'member_group_id', 'wizard_bundle_id']) + ['servers' => $servers] : null,
        ];
    }

    private function invitationRow(Invitation $invite): array
    {
        $problem = $invite->problem();
        $state = match (true) {
            $invite->is_template => 'Template',
            $invite->revoked_at !== null => 'Withdrawn',
            $invite->awaiting_approval => 'Awaiting approval',
            $invite->expires_at?->isPast() => 'Expired',
            $invite->max_uses !== null && $invite->uses >= $invite->max_uses => 'Limit reached',
            $problem === null => 'Available',
            default => 'Unavailable',
        };

        $enabledServers = $invite->mediaServers->where('is_enabled', true)->modelKeys();
        $available = $invite->accounts->filter(fn (ServerAccount $account) => in_array($account->media_server_id, $enabledServers, true)
            && $account->user->disabled_at === null && ! $account->user->hasAccessExpired());

        return [
            'id' => $invite->id, 'name' => $invite->label ?: __('Invitation #:id', ['id' => $invite->id]),
            'servers' => $invite->mediaServers->pluck('name'),
            'usedBy' => $invite->accounts->pluck('user.name')->filter()->unique()->values(),
            'creator' => $invite->by_member ? $invite->creator?->name : null,
            'expiry' => $invite->expires_at?->translatedFormat('j M Y, H:i'),
            'uses' => $invite->uses, 'limit' => $invite->max_uses, 'template' => $invite->is_template,
            'accessDays' => $invite->access_days, 'canRequest' => $invite->seerr_access,
            'delivery' => $invite->deliverySummary(),
            'recordedVisits' => (int) $invite->getAttribute('recorded_visits_count'),
            'recordedJoins' => (int) $invite->getAttribute('recorded_joins_count'),
            'activeAccounts' => $available->where('status', AccountStatus::Active)->count(),
            'waitingAccounts' => $available->where('status', AccountStatus::Pending)->count(),
            'problem' => $problem, 'state' => $state,
            'showLink' => $problem === null && $invite->getRawOriginal('code_secret') !== null
                ? route('filament.admin.studio.invitations.link', $invite) : null,
            'rotate' => $problem === null
                ? route('filament.admin.studio.invitations.rotate', $invite) : null,
            'withdraw' => ! $invite->is_template && $invite->revoked_at === null
                ? route('filament.admin.studio.invitations.withdraw', $invite) : null,
            'edit' => route('filament.admin.studio.invitations.detail', $invite),
        ];
    }

    public function storeInvitation(Request $request, InvitationMaker $maker): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        /** @var User $admin */
        $admin = $request->user();
        $data = $request->validate([
            'label' => ['required_if:template,true', 'nullable', 'string', 'max:120'],
            'template' => ['boolean'],
            'greeting' => ['nullable', 'string', 'max:1000'],
            'max_streams' => ['nullable', 'integer', 'min:1', 'max:50'],
            'servers' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'servers.*' => ['required', 'array:id,libraries'],
            'servers.*.id' => ['required', 'integer', 'distinct'],
            'servers.*.libraries' => ['array', 'list', 'max:150'],
            'servers.*.libraries.*' => ['integer'],
            'seerr_access' => ['boolean'],
            'request_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'expires' => ['sometimes', 'required', 'integer', 'min:1', 'max:365'],
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
            'member_group_id' => ['nullable', 'integer', 'exists:member_groups,id'],
            'wizard_bundle_id' => ['nullable', 'integer', 'exists:wizard_bundles,id'],
            'send_to' => ['nullable', 'email', 'max:190'],
            'send_discord' => ['nullable', 'regex:/^\d{15,22}$/'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'access_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
        ]);

        $servers = MediaServer::query()->where('is_enabled', true)->with('libraries')
            ->whereKey(array_column($data['servers'], 'id'))->get()->keyBy('id');
        $pivots = [];
        foreach ($data['servers'] as $index => $selection) {
            $server = $servers->get($selection['id']);
            if ($server === null) {
                throw ValidationException::withMessages(["servers.$index.id" => __('Choose an enabled media server.')]);
            }
            $selected = $selection['libraries'] ?? [];
            $libraries = $server->libraries->whereIn('id', $selected)->pluck('external_id')->all();
            if (count($selected) !== count($libraries)) {
                throw ValidationException::withMessages(["servers.$index.libraries" => __('Choose libraries from that server.')]);
            }
            $pivots[$server->id] = ['library_ids' => $libraries === [] ? null : json_encode($libraries, JSON_THROW_ON_ERROR)];
        }
        $canRequest = (bool) ($data['seerr_access'] ?? false) && app(MediaRequests::class)->configured();

        $template = (bool) ($data['template'] ?? false);
        $expires = array_key_exists('expires_at', $data) ? $data['expires_at'] : now()->addDays($data['expires'] ?? 7);
        [$invitation, $code] = $maker->create(
            ['label' => $data['label'] ?? null, 'expires_at' => $template ? null : $expires,
                'member_group_id' => $data['member_group_id'] ?? null, 'wizard_bundle_id' => $data['wizard_bundle_id'] ?? null,
                'max_uses' => $data['max_uses'] ?? null, 'access_days' => $data['access_days'] ?? null,
                'greeting' => $data['greeting'] ?? null, 'max_streams' => $data['max_streams'] ?? null,
                'seerr_access' => $canRequest, 'request_limit' => $canRequest ? ($data['request_limit'] ?? null) : null],
            $pivots,
            $admin,
            template: $template,
        );
        if ($template) {
            Inertia::flash('notice', __('Invitation template saved.'));

            return to_route('filament.admin.studio.invitations', ['status' => 'templates']);
        }

        $delivery = $maker->send($invitation, $code, $data['send_to'] ?? null, $data['send_discord'] ?? null, $admin);
        if ($delivery !== []) {
            Inertia::flash('notice', implode(' ', array_column($delivery, 'text')));
        }

        return $this->shareInvitation($request, $code);
    }

    public function bulkInvitations(Request $request, InvitationMaker $maker): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        /** @var User $admin */
        $admin = $request->user();
        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'emails' => ['required', 'string', 'max:5000'],
            'expires' => ['required', 'integer', 'min:1', 'max:365'],
            'greeting' => ['nullable', 'string', 'max:1000'],
        ]);
        $emails = array_values(array_unique(preg_split('/[\s,;]+/', mb_strtolower(trim($data['emails'])), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        validator(['email' => $emails], ['email' => ['required', 'array', 'min:1', 'max:25'], 'email.*' => ['required', 'email:rfc', 'max:190']])->validate();
        $template = Invitation::query()->where('is_template', true)->findOrFail($data['template_id']);
        [$settings, $pivot] = $maker->setupOf($template);
        if (filled($data['greeting'] ?? null)) {
            $settings['greeting'] = $data['greeting'];
        }
        if ($pivot === [] || MediaServer::query()->whereKey(array_keys($pivot))->where('is_enabled', true)->count() !== count($pivot)) {
            throw ValidationException::withMessages(['template_id' => __('The template must use enabled media servers.')]);
        }

        $mail = app(SiteSettings::class)->get('mail_enabled') === '1';
        $links = [];
        foreach ($emails as $email) {
            [$invite, $code] = $maker->create(['label' => $email, 'max_uses' => 1, 'expires_at' => now()->addDays($data['expires'])] + $settings, $pivot, $admin);
            $sent = $mail && collect($maker->send($invite, $code, $email, null, $admin))->contains(fn (array $result) => $result['ok']);
            $links[] = ['email' => $email, 'link' => $sent ? null : InvitationMaker::link($code)];
        }
        Audit::log('invitation.many', $template, ['count' => count($emails)], $admin->id);
        Inertia::flash('batchLinks', $links);

        return to_route('filament.admin.studio.invitations');
    }

    public function showInvitationLink(Request $request, Invitation $invitation): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $code = $invitation->isUsable() ? $invitation->code() : null;

        return $this->shareInvitation($request, $code);
    }

    public function rotateInvitation(Request $request, Invitation $invitation, InvitationMaker $maker): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $code = $maker->rotate($invitation);

        return $this->shareInvitation($request, $code);
    }

    public function withdrawInvitation(Request $request, Invitation $invitation, InvitationMaker $maker): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        abort_if($invitation->is_template, 404);
        $maker->withdraw($invitation);

        Inertia::flash('notice', __('Invitation withdrawn.'));

        return $this->invitationRedirect($request);
    }

    private function shareInvitation(Request $request, ?string $code): RedirectResponse
    {
        if ($code === null) {
            Inertia::flash('notice', __('This invitation link is no longer available.'));
        } else {
            Inertia::flash('createdLink', InvitationMaker::link($code));
        }

        return $this->invitationRedirect($request);
    }

    private function invitationRedirect(Request $request): RedirectResponse
    {
        return to_route('filament.admin.studio.invitations', array_filter([
            'search' => mb_substr($request->string('search')->trim()->value(), 0, 100),
            'status' => $this->invitationStatus($request),
        ]));
    }

    private function invitationStatus(Request $request): string
    {
        $status = $request->input('status');

        return in_array($status, ['open', 'awaiting', 'withdrawn', 'templates', 'stuck', 'expired', 'used', 'activation', 'redeemed'], true) ? $status : '';
    }

    private function serverState(MediaServer $server): string
    {
        return match (true) {
            ! $server->is_enabled => 'Disabled',
            $server->last_checked_at === null => 'Awaiting check',
            $server->last_error !== null => 'Needs attention',
            default => 'Online',
        };
    }
}
