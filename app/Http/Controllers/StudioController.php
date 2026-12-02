<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Filament\Admin\Resources\Invitations\InvitationResource;
use App\Filament\Admin\Resources\MediaServers\MediaServerResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\App\Pages\MyAccess;
use App\Filament\App\Pages\MyStats;
use App\MediaServers\MediaServerException;
use App\Models\Announcement;
use App\Models\Invitation;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\Branding;
use App\Services\InvitationMaker;
use App\Services\MemberHistory;
use App\Services\Requests as MediaRequests;
use App\Services\SiteSettings;
use App\Services\Watching;
use App\Support\AdminRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudioController
{
    public function member(Request $request): Response
    {
        /** @var User $member */
        $member = $request->user();
        if (Cache::add('clubarr:pending-check:'.$member->id, 1, 60)) {
            foreach ($member->serverAccounts()->with('mediaServer')->where('status', AccountStatus::Pending)->get() as $account) {
                app(AccessManager::class)->refreshPending($account);
            }
        }

        $hasAccess = $member->hasActiveAccess();
        $accounts = $member->serverAccounts()->with('mediaServer')->orderBy('id')->get()->map(
            fn (ServerAccount $account) => [
                'id' => $account->id,
                'name' => $account->mediaServer->name,
                'type' => $account->mediaServer->type->label(),
                'username' => $account->remote_username,
                'status' => $account->status->value,
                'label' => $account->status->label(),
                'watch' => $account->status === AccountStatus::Active && $account->mediaServer->is_enabled && $hasAccess
                    ? $account->mediaServer->watchUrl() : null,
            ],
        );

        return Inertia::render('MemberHome', $this->shell($member, 'home') + [
            'accounts' => $accounts,
            'expires' => $member->access_expires_at?->translatedFormat('j M Y'),
            'announcements' => Announcement::bannersFor($member)->map->only(['id', 'title', 'body']),
            'maintenance' => Maintenance::upcoming()->filter(
                fn (Maintenance $entry) => $entry->media_server_id === null || $member->serverAccounts->contains('media_server_id', $entry->media_server_id),
            )->map(fn (Maintenance $entry) => ['id' => $entry->id, 'description' => $entry->describe(), 'note' => $entry->note])->values(),
        ]);
    }

    public function statistics(Request $request, MemberHistory $history): Response
    {
        /** @var User $member */
        $member = $request->user();
        $available = $history->available($member);

        return Inertia::render('MemberStats', $this->shell($member, 'stats') + [
            'available' => $available,
            'details' => $available ? MyStats::getUrl(panel: 'app') : null,
            'numbers' => $available ? Inertia::defer(fn () => array_map(
                fn (array $period) => array_intersect_key($period, array_flip(['hours', 'plays', 'days', 'hours_of_day', 'platforms', 'titles'])),
                $history->overview($member),
            )) : null,
        ]);
    }

    public function requests(Request $request, MediaRequests $service): Response
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($service->availableFor($member), 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);

        return Inertia::render('MemberRequests', $this->shell($member, 'requests') + [
            'search' => $search,
            'catalog' => Inertia::defer(function () use ($service, $member, $search): array {
                try {
                    $results = $service->search($member, $search);

                    return ['results' => array_map(function (array $title): array {
                        $poster = ltrim((string) $title['poster'], '/');
                        $title['poster'] = $poster !== '' ? route('filament.app.tmdb', ['file' => $poster]) : null;

                        return $title;
                    }, $results), 'error' => null];
                } catch (MediaServerException $error) {
                    return ['results' => [], 'error' => $error->getMessage()];
                }
            }),
            'history' => Inertia::defer(fn () => $service->recent($member), group: 'history'),
            'remaining' => $service->remaining($member),
            'canSubmit' => $member->hasActiveAccess(),
            'submitUrl' => route('filament.app.studio.requests.store'),
        ]);
    }

    public function storeRequest(Request $request, MediaRequests $service): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($service->availableFor($member), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(['movie', 'tv'])],
            'tmdb' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $service->request($member, $data['type'], (int) $data['tmdb']);
        } catch (MediaServerException $error) {
            throw ValidationException::withMessages(['request' => $error->getMessage()]);
        }

        Inertia::flash('requestCreated', __('Requested. You can follow it below.'));

        return to_route('filament.app.studio.requests', array_filter(['search' => $data['search'] ?? null]));
    }

    public function overview(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $servers = AdminRole::full($admin) ? MediaServer::query()->orderBy('name')->get()->map(fn (MediaServer $server) => [
            'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
            'state' => $this->serverState($server),
        ]) : null;

        return Inertia::render('AdminHome', $this->shell($admin, 'overview') + [
            'metrics' => [
                'members' => User::members()->whereNull('disabled_at')->count(),
                'invitations' => Invitation::usable()->count(),
                'pending' => ServerAccount::where('status', AccountStatus::Pending)->count(),
                'servers' => MediaServer::query()->where('is_enabled', true)->count(),
            ],
            'servers' => $servers,
            'addServer' => $servers !== null && MediaServerResource::canCreate() ? MediaServerResource::getUrl('create', panel: 'admin') : null,
            'watching' => Inertia::defer(fn () => array_slice(app(Watching::class)->everyoneNow(), 0, 12)),
        ]);
    }

    public function members(Request $request): Response
    {
        abort_unless(UserResource::canViewAny(), 403);
        /** @var User $admin */
        $admin = $request->user();
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $members = User::query()->members()->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $members->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
        }

        return Inertia::render('Directory', $this->shell($admin, 'members') + [
            'title' => 'Members', 'search' => $search, 'placeholder' => 'Name or email', 'stateLabel' => 'Status',
            'createUrl' => UserResource::canCreate() ? UserResource::getUrl('create', panel: 'admin') : null,
            'createLabel' => 'New member',
            'manageUrl' => UserResource::getUrl(panel: 'admin'),
            'records' => $members->paginate(20)->withQueryString()->through(fn (User $member) => [
                'id' => $member->id, 'name' => $member->name, 'detail' => $member->email,
                'state' => $member->disabled_at !== null ? 'Disabled' : ($member->hasAccessExpired() ? 'Access expired' : 'Enabled'),
                'good' => $member->disabled_at === null && ! $member->hasAccessExpired(),
                'manage' => UserResource::canView($member) ? UserResource::getUrl('view', ['record' => $member], panel: 'admin') : null,
            ]),
        ]);
    }

    public function servers(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::full($admin) && MediaServerResource::canViewAny(), 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $servers = MediaServer::query()->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $servers->where('name', 'like', '%'.$search.'%');
        }

        return Inertia::render('Directory', $this->shell($admin, 'servers') + [
            'title' => 'Media servers', 'search' => $search, 'placeholder' => 'Server name', 'stateLabel' => 'Health',
            'createUrl' => MediaServerResource::canCreate() ? MediaServerResource::getUrl('create', panel: 'admin') : null,
            'createLabel' => 'New server',
            'manageUrl' => MediaServerResource::getUrl(panel: 'admin'),
            'records' => $servers->paginate(20)->withQueryString()->through(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'detail' => $server->type->label(),
                'state' => $this->serverState($server),
                'good' => $server->is_enabled && $server->last_checked_at !== null && $server->last_error === null,
                'manage' => MediaServerResource::canEdit($server) ? MediaServerResource::getUrl('edit', ['record' => $server], panel: 'admin') : null,
            ]),
        ]);
    }

    public function invitations(Request $request): Response
    {
        abort_unless(InvitationResource::canViewAny(), 403);
        /** @var User $admin */
        $admin = $request->user();
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $status = $this->invitationStatus($request);
        $invitations = Invitation::query()->with('mediaServers')->where('is_template', false)->latest('id');
        match ($status) {
            'open' => $invitations->usable(),
            'awaiting' => $invitations->where('awaiting_approval', true)->whereNull('revoked_at'),
            'withdrawn' => $invitations->whereNotNull('revoked_at'),
            default => null,
        };
        if ($search !== '') {
            $invitations->where(fn ($query) => $query->where('label', 'like', '%'.$search.'%')
                ->orWhereHas('mediaServers', fn ($servers) => $servers->where('name', 'like', '%'.$search.'%')));
        }

        return Inertia::render('Invitations', $this->shell($admin, 'invitations') + [
            'search' => $search,
            'status' => $status,
            'invitations' => $invitations->paginate(15)->withQueryString()->through($this->invitationRow(...)),
            'manageUrl' => InvitationResource::getUrl(panel: 'admin'),
            'seerrEnabled' => app(MediaRequests::class)->enabled(),
            'createUrl' => InvitationResource::canCreate() ? route('filament.admin.studio.invitations.store') : null,
            'mediaServers' => fn () => InvitationResource::canCreate()
                ? MediaServer::query()->where('is_enabled', true)->with('libraries')->orderBy('name')->get()->map(fn (MediaServer $server) => [
                    'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
                    'libraries' => $server->libraries->map(fn ($library) => ['id' => $library->id, 'name' => $library->name]),
                ]) : [],
        ]);
    }

    private function invitationRow(Invitation $invite): array
    {
        $problem = $invite->problem();
        $canEdit = InvitationResource::canEdit($invite);
        $state = match (true) {
            $invite->revoked_at !== null => 'Withdrawn',
            $invite->awaiting_approval => 'Awaiting approval',
            $problem === null => 'Available',
            default => 'Unavailable',
        };

        return [
            'id' => $invite->id, 'name' => $invite->label ?: __('Invitation #:id', ['id' => $invite->id]),
            'servers' => $invite->mediaServers->pluck('name'),
            'expiry' => $invite->expires_at?->translatedFormat('j M Y, H:i'),
            'uses' => $invite->uses, 'limit' => $invite->max_uses,
            'problem' => $problem, 'state' => $state,
            'showLink' => $problem === null && $invite->getRawOriginal('code_secret') !== null
                ? route('filament.admin.studio.invitations.link', $invite) : null,
            'rotate' => $problem === null && $canEdit
                ? route('filament.admin.studio.invitations.rotate', $invite) : null,
            'withdraw' => $invite->revoked_at === null && $canEdit
                ? route('filament.admin.studio.invitations.withdraw', $invite) : null,
            'edit' => $canEdit ? InvitationResource::getUrl('edit', ['record' => $invite], panel: 'admin') : null,
        ];
    }

    public function storeInvitation(Request $request, InvitationMaker $maker): RedirectResponse
    {
        abort_unless(InvitationResource::canCreate(), 403);
        /** @var User $admin */
        $admin = $request->user();
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'servers' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'servers.*' => ['required', 'array:id,libraries'],
            'servers.*.id' => ['required', 'integer', 'distinct'],
            'servers.*.libraries' => ['array', 'list', 'max:150'],
            'servers.*.libraries.*' => ['integer'],
            'seerr_access' => ['boolean'],
            'request_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'expires' => ['required', 'integer', 'min:1', 'max:365'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'access_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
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
        $canRequest = (bool) ($data['seerr_access'] ?? false) && app(MediaRequests::class)->enabled();

        [, $code] = $maker->create(
            ['label' => $data['label'] ?? null, 'expires_at' => now()->addDays($data['expires']),
                'max_uses' => $data['max_uses'] ?? null, 'access_days' => $data['access_days'] ?? null,
                'seerr_access' => $canRequest, 'request_limit' => $canRequest ? ($data['request_limit'] ?? null) : null],
            $pivots,
            $admin,
        );

        return $this->shareInvitation($request, $code);
    }

    public function showInvitationLink(Request $request, Invitation $invitation): RedirectResponse
    {
        abort_unless(InvitationResource::canViewAny(), 403);
        $code = $invitation->isUsable() ? $invitation->code() : null;

        return $this->shareInvitation($request, $code);
    }

    public function rotateInvitation(Request $request, Invitation $invitation, InvitationMaker $maker): RedirectResponse
    {
        abort_unless(InvitationResource::canEdit($invitation), 403);
        $code = $maker->rotate($invitation);

        return $this->shareInvitation($request, $code);
    }

    public function withdrawInvitation(Request $request, Invitation $invitation, InvitationMaker $maker): RedirectResponse
    {
        abort_unless(InvitationResource::canEdit($invitation), 403);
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

        return in_array($status, ['open', 'awaiting', 'withdrawn'], true) ? $status : '';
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

    private function shell(User $user, string $page): array
    {
        return [
            'site' => ['name' => (string) app(SiteSettings::class)->get('site_name'), 'logo' => Branding::logoUrl(), 'version' => config('clubarr.version')],
            'viewer' => ['name' => $user->name, 'admin' => (bool) $user->is_admin],
            'current' => $page,
            'urls' => [
                'home' => route('filament.app.studio.home'),
                'overview' => $user->is_admin ? route('filament.admin.studio.overview') : null,
                'invitations' => $user->is_admin ? route('filament.admin.studio.invitations') : null,
                'members' => $user->is_admin ? route('filament.admin.studio.members') : null,
                'servers' => AdminRole::full($user) ? route('filament.admin.studio.servers') : null,
                'access' => MyAccess::getUrl(panel: 'app'),
                'requests' => app(MediaRequests::class)->availableFor($user) ? route('filament.app.studio.requests') : null,
                'stats' => route('filament.app.studio.stats'),
                'help' => route('filament.app.pages.help'),
                'account' => route('filament.app.auth.profile'),
                'admin' => url('/admin/management'),
                'logout' => route('filament.app.auth.logout'),
            ],
        ];
    }
}
