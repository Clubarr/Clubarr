<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Filament\Admin\Resources\Invitations\InvitationResource;
use App\Filament\Admin\Resources\MediaServers\MediaServerResource;
use App\Models\Announcement;
use App\Models\Invitation;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\InvitationMaker;
use App\Services\MemberHistory;
use App\Services\Requests as MediaRequests;
use App\Services\SiteSettings;
use App\Services\Watching;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudioController
{
    public function member(Request $request): Response
    {
        /** @var User $member */
        $member = $request->user();
        app(AccessManager::class)->refreshMemberPending($member);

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

        return Inertia::render('MemberHome', StudioLayout::for($member, 'home') + [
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

        return Inertia::render('MemberStats', StudioLayout::for($member, 'stats') + [
            'available' => $available,
            'numbers' => $available ? Inertia::defer(function () use ($history, $member): array {
                $periods = $history->overview($member);
                $year = $periods['year'];
                $day = array_search(max($year['weekdays']), $year['weekdays'], true);
                $hour = array_search(max($year['hours_of_day']), $year['hours_of_day'], true);
                $summary = [
                    'firstDate' => $year['first'] === null ? null : Carbon::createFromTimestamp($year['first'])->translatedFormat('j F Y'),
                    'favouriteDay' => $day === false ? null : Carbon::now()->startOfWeek(Carbon::MONDAY)->addDays($day - 1)->translatedFormat('l'),
                    'favouriteHour' => $hour === false ? null : sprintf('%02d:00', $hour),
                ];
                $numbers = array_map(fn (array $period) => array_intersect_key($period, array_flip(['hours', 'plays', 'days', 'hours_of_day', 'platforms', 'titles'])), $periods);
                $numbers['year'] += $summary;

                return $numbers;
            }) : null,
        ]);
    }

    public function overview(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $servers = AdminRole::full($admin) ? MediaServer::query()->orderBy('name')->get()->map(fn (MediaServer $server) => [
            'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
            'state' => $this->serverState($server),
        ]) : null;

        return Inertia::render('AdminHome', StudioLayout::for($admin, 'overview') + [
            'metrics' => [
                'members' => User::members()->whereNull('disabled_at')->count(),
                'invitations' => Invitation::usable()->count(),
                'pending' => ServerAccount::where('status', AccountStatus::Pending)->count(),
                'servers' => MediaServer::query()->where('is_enabled', true)->count(),
            ],
            'servers' => $servers,
            'addServer' => $servers !== null && MediaServerResource::canCreate() ? route('filament.admin.studio.servers.new') : null,
            'watching' => Inertia::defer(fn () => array_slice(app(Watching::class)->everyoneNow(), 0, 12)),
        ]);
    }

    public function members(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless($admin->is_admin, 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $full = AdminRole::full($admin);
        $role = $full && $request->query('role') === 'admins' ? 'admins' : 'members';
        $group = (int) $request->string('group_filter')->value();
        $access = $request->query('access_filter');
        $groups = MemberGroup::orderBy('name')->get(['id', 'name']);
        $members = User::query()->where('is_admin', $role === 'admins')->with(['groups', 'serverAccounts.mediaServer'])
            ->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $members->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
        }
        if ($group > 0) {
            $members->whereHas('groups', fn ($query) => $query->whereKey($group));
        }
        if (in_array($access, ['disabled', 'enabled'], true)) {
            $access === 'disabled' ? $members->whereNotNull('disabled_at') : $members->whereNull('disabled_at');
        }

        return Inertia::render('Directory', StudioLayout::for($admin, 'members') + [
            'title' => 'Members', 'search' => $search, 'placeholder' => 'Name or email', 'stateLabel' => 'Status',
            'role' => $full ? $role : null,
            'createUrl' => $full ? route('filament.admin.studio.members.new') : null,
            'createLabel' => 'New member',
            'groupFilter' => $group > 0 ? $group : null,
            'accessFilter' => in_array($access, ['disabled', 'enabled'], true) ? $access : null,
            'memberGroups' => $groups,
            'canManageGroups' => $full,
            'bulkUrl' => $role === 'members' ? route('filament.admin.studio.members.bulk') : null,
            'exportUrl' => $full ? route('filament.admin.studio.members.export') : null,
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
            'records' => $members->paginate(20)->withQueryString()->through(fn (User $member) => [
                'id' => $member->id, 'name' => $member->name, 'detail' => $member->email,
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
        abort_unless(AdminRole::full($admin) && MediaServerResource::canViewAny(), 403);
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $servers = MediaServer::query()->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $servers->where('name', 'like', '%'.$search.'%');
        }

        return Inertia::render('Directory', StudioLayout::for($admin, 'servers') + [
            'title' => 'Media servers', 'search' => $search, 'placeholder' => 'Server name', 'stateLabel' => 'Health',
            'createUrl' => MediaServerResource::canCreate() ? route('filament.admin.studio.servers.new') : null,
            'createLabel' => 'New server',
            'manageUrl' => null,
            'records' => $servers->paginate(20)->withQueryString()->through(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'detail' => $server->type->label(),
                'state' => $this->serverState($server),
                'good' => $server->is_enabled && $server->last_checked_at !== null && $server->last_error === null,
                'manage' => MediaServerResource::canEdit($server) ? route('filament.admin.studio.servers.edit', $server) : null,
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
        $invitations = Invitation::query()->with('mediaServers')->where('is_template', $status === 'templates')->latest('id');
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

        return Inertia::render('Invitations', StudioLayout::for($admin, 'invitations') + [
            'search' => $search,
            'status' => $status,
            'invitations' => $invitations->paginate(15)->withQueryString()->through($this->invitationRow(...)),
            'requestsEnabled' => app(MediaRequests::class)->configured(),
            'bulkUrl' => InvitationResource::canCreate() ? route('filament.admin.studio.invitations.bulk') : null,
            'templates' => InvitationResource::canCreate() ? Invitation::query()->where('is_template', true)->whereHas('mediaServers')->orderBy('label')->get(['id', 'label'])
                ->map(fn (Invitation $template) => ['id' => $template->id, 'name' => $template->label ?: __('Template #:id', ['id' => $template->id])]) : [],
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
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
            $invite->is_template => 'Template',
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
            'withdraw' => ! $invite->is_template && $invite->revoked_at === null && $canEdit
                ? route('filament.admin.studio.invitations.withdraw', $invite) : null,
            'edit' => $canEdit ? route('filament.admin.studio.invitations.detail', $invite) : null,
        ];
    }

    public function storeInvitation(Request $request, InvitationMaker $maker): RedirectResponse
    {
        abort_unless(InvitationResource::canCreate(), 403);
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
        $canRequest = (bool) ($data['seerr_access'] ?? false) && app(MediaRequests::class)->configured();

        $template = (bool) ($data['template'] ?? false);
        [, $code] = $maker->create(
            ['label' => $data['label'] ?? null, 'expires_at' => $template ? null : now()->addDays($data['expires']),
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

        return $this->shareInvitation($request, $code);
    }

    public function bulkInvitations(Request $request, InvitationMaker $maker): RedirectResponse
    {
        abort_unless(InvitationResource::canCreate(), 403);
        /** @var User $admin */
        $admin = $request->user();
        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'emails' => ['required', 'string', 'max:5000'],
            'expires' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
        $emails = array_values(array_unique(preg_split('/[\s,;]+/', mb_strtolower(trim($data['emails'])), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        validator(['email' => $emails], ['email' => ['required', 'array', 'min:1', 'max:25'], 'email.*' => ['required', 'email:rfc', 'max:190']])->validate();
        $template = Invitation::query()->where('is_template', true)->findOrFail($data['template_id']);
        [$settings, $pivot] = $maker->setupOf($template);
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

        return in_array($status, ['open', 'awaiting', 'withdrawn', 'templates'], true) ? $status : '';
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
