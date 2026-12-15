<?php

namespace App\Http\Controllers;

use App\MediaServers\Data\RemoteUser;
use App\MediaServers\MediaServerException;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Access\AccessShadowPreview;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\ExistingUsers;
use App\Services\GroupRules;
use App\Services\MemberAccounts;
use App\Services\MemberAdmin;
use App\Services\MemberControlCenter;
use App\Services\MemberHistory;
use App\Services\MemberServerSupport;
use App\Services\Requests as MediaRequests;
use App\Services\Watching;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

final class AdminMemberController
{
    public function show(Request $request, MemberServerSupport $support, ?User $member = null): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $this->authorize($admin, $member, change: false);
        $groupsAllowed = AdminRole::can($admin, Permission::MEMBERS_GROUPS);
        $member?->load(['groups', 'serverAccounts.mediaServer.libraries']);
        $invitationId = $member?->serverAccounts->pluck('invitation_id')->filter()->first();
        $invitation = $invitationId !== null ? Invitation::with('creator:id,name')->find($invitationId) : null;

        return Inertia::render('AdminMember', StudioLayout::for($admin, 'members') + [
            'member' => $member === null ? null : [
                ...$member->only(['name', 'email', 'is_admin', 'admin_role', 'seerr_access', 'request_limit', 'max_streams', 'admin_note']),
                'ends' => $member->access_expires_at?->format('Y-m-d\TH:i'),
                'disabled' => $member->disabled_at !== null,
                'inactivityUrl' => AdminRole::can($admin, Permission::SETTINGS) && ! $member->is_admin ? route('filament.admin.studio.automation', ['member' => $member->id]) : null,
                'lastSignIn' => $member->last_login_at?->diffForHumans(),
                'lastPortalActivity' => $member->last_portal_activity_at?->diffForHumans(),
                'inactivePausedAt' => $member->inactive_paused_at?->diffForHumans(),
                'groups' => $member->groups->modelKeys(),
                'groupNames' => $member->groups->pluck('name'),
                'joined' => $member->created_at->translatedFormat('j M Y'),
                'lastWatched' => $member->last_seen_at?->diffForHumans(),
                'requests' => $member->mediaRequests()->latest('id')->limit(8)->get(['id', 'title', 'status']),
            ],
            'profileOverview' => $member === null ? null : app(MemberControlCenter::class)->profile($member),
            'groupPolicy' => $member === null ? null : app(GroupRules::class)->policy($member),
            'lifecycle' => $member === null ? null : app(MemberControlCenter::class)->lifecycle($member),
            'accessShadow' => $member !== null && AdminRole::full($admin) ? app(AccessShadowPreview::class)->forMember($member) : null,
            'requestAccess' => $member === null ? null : app(MediaRequests::class)->accessSummary($member),
            'requestServers' => $member === null ? [] : app(MediaRequests::class)->serverAccess($member),
            'requestOverrides' => $member->request_overrides ?? [],
            'requestRules' => $member === null ? null : $this->requestRules($member),
            'requestAccessUrl' => $member === null ? null : route('filament.admin.studio.members.requests', $member),
            'source' => $invitation === null ? null : [
                'name' => $invitation->label ?: __('Invitation #:id', ['id' => $invitation->id]),
                'creator' => $invitation->creator?->name,
                'url' => route('filament.admin.studio.invitations.detail', $invitation),
            ],
            'watchStats' => $member !== null && app(MemberHistory::class)->available($member)
                ? Inertia::defer(fn () => [
                    ...(app(MemberHistory::class)->stats($member) ?? []),
                    'devices' => $this->devices($member),
                ]) : null,
            'groups' => $groupsAllowed && $member !== null ? MemberGroup::orderBy('name')->get(['id', 'name']) : [],
            'canChangeRole' => ($member === null || ! $member->is($admin)) && (AdminRole::full($admin) || AdminRole::can($admin, Permission::ADMINS)),
            'roles' => collect(AdminRole::options())->filter(fn (string $label, string $key) => AdminRole::mayGive($admin, $key))
                ->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values(),
            'canEdit' => $member === null || (AdminRole::can($admin, Permission::MEMBERS_MANAGE) && AdminRole::mayHandle($admin, $member)),
            'saveUrl' => $member === null ? route('filament.admin.studio.members.store') : route('filament.admin.studio.members.update', $member),
            'accessUrl' => $member !== null && ! $member->is($admin) ? route('filament.admin.studio.members.access', $member) : null,
            'passwordUrl' => $member !== null ? route('filament.admin.studio.members.password', $member) : null,
            'removeUrl' => $member !== null && ! $member->is($admin) ? route('filament.admin.studio.members.remove', $member) : null,
            'linkUrl' => $member !== null ? route('filament.admin.studio.members.link', $member) : null,
            'availableServers' => MediaServer::query()->where('is_enabled', true)
                ->when($member !== null, fn ($query) => $query->whereNotIn('id', $member->serverAccounts->pluck('media_server_id')))
                ->orderBy('name')->get(['id', 'name', 'type'])->map(fn (MediaServer $server) => [
                    'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
                    'userUrl' => $member === null ? route('filament.admin.studio.members.new.remote-users', $server)
                        : route('filament.admin.studio.members.remote-users', [$member, $server]),
                ]),
            'accounts' => $member === null ? [] : $member->serverAccounts->sortBy('id')->values()->map(fn (ServerAccount $account) => $support->summary($member, $account)),
            'events' => $member === null ? [] : AuditLog::query()->where(fn ($query) => $query->where('actor_id', $member->id)
                ->orWhere(fn ($subject) => $subject->where('subject_type', $member->getMorphClass())->where('subject_id', $member->id)))
                ->latest('id')->limit(15)->get()->map(fn (AuditLog $entry) => [
                    'id' => $entry->id, 'action' => $entry->action, 'when' => $entry->created_at->diffForHumans(),
                ]),
        ]);
    }

    public function save(Request $request, ExistingUsers $users, ?User $member = null): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $this->authorize($admin, $member);
        $groupsAllowed = AdminRole::can($admin, Permission::MEMBERS_GROUPS);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($member?->id)],
            'password' => [$member === null ? 'required' : 'exclude', 'string', Password::min(12)->letters()->numbers()],
            'is_admin' => ['sometimes', 'boolean'], 'admin_role' => ['nullable', 'string', Rule::in(array_keys(AdminRole::options()))],
            'ends' => ['nullable', 'date_format:Y-m-d\TH:i'], 'max_streams' => ['nullable', 'integer', 'between:1,50'],
            'seerr_access' => ['sometimes', 'boolean'], 'request_limit' => ['nullable', 'integer', 'between:0,1000'],
            'admin_note' => ['nullable', 'string', 'max:5000'],
            'groups' => ['sometimes', 'array', 'list'], 'groups.*' => ['integer', 'distinct', 'exists:member_groups,id'],
            'server' => [$member === null ? 'required_with:remote' : 'exclude', 'nullable', 'integer'],
            'remote' => [$member === null ? 'required_with:server' : 'exclude', 'nullable', 'string', 'max:255'],
        ]);

        if ($member === null) {
            if (! AdminRole::can($admin, Permission::ADMINS)) {
                $data['is_admin'] = false; // only staff who give roles make admins
            }
            abort_if((bool) ($data['is_admin'] ?? false) && ! AdminRole::mayGive($admin, self::role($data)), 403);
            $server = isset($data['server']) ? MediaServer::where('is_enabled', true)->find($data['server']) : null;
            if (isset($data['server']) && $server === null) {
                throw ValidationException::withMessages(['server' => __('Choose an enabled media server.')]);
            }
            $remote = $server !== null ? $this->resolveRemote($users, $server, $data['remote']) : null;
            try {
                $member = DB::transaction(function () use ($data, $server, $remote, $users): User {
                    $member = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
                    $member->forceFill([
                        'is_admin' => (bool) ($data['is_admin'] ?? false), 'email_verified_at' => now(),
                        'access_expires_at' => $data['ends'] ?? null, 'max_streams' => $data['max_streams'] ?? null,
                        'request_limit' => $data['request_limit'] ?? null, 'seerr_access' => $data['seerr_access'] ?? false,
                        'admin_note' => $data['admin_note'] ?? null,
                    ]);
                    $member->admin_role = $member->is_admin ? self::role($data) : null;
                    $member->save();
                    if ($server !== null && $remote !== null) {
                        $users->link($member, $server, $remote, 'admin');
                    }
                    Audit::log($member->is_admin ? 'admin.created' : 'member.created', $member, ['email' => $member->email]);

                    return $member;
                });
            } catch (UniqueConstraintViolationException) {
                $field = User::where('email', $data['email'])->exists() ? 'email' : 'remote';
                throw ValidationException::withMessages([$field => $field === 'email' ? __('That email is already in use.') : __('That server user is already linked.')]);
            } catch (RuntimeException $error) {
                if ($server === null) {
                    throw $error;
                }
                report($error);
                throw ValidationException::withMessages(['remote' => __('Could not link that account. Refresh the list and try again.')]);
            }
            if ($remote !== null) {
                return $this->done($member, __('Member created and existing server user linked.'));
            }
        } else {
            $wasExpired = $member->hasAccessExpired();
            DB::transaction(function () use ($admin, $member, $data, $groupsAllowed): void {
                $member->fill(['name' => $data['name'], 'email' => $data['email']]);
                $member->forceFill([
                    'access_expires_at' => $data['ends'] ?? null, 'max_streams' => $data['max_streams'] ?? null,
                    ...array_intersect_key($data, array_flip(['request_limit', 'seerr_access'])),
                    'admin_note' => $data['admin_note'] ?? null,
                ]);
                if ($member->isDirty('access_expires_at')) {
                    $member->expiry_warned_at = null;
                }
                if (! $member->is($admin) && array_key_exists('is_admin', $data) && AdminRole::can($admin, Permission::ADMINS)) {
                    $role = (bool) $data['is_admin'] ? self::role($data) : null;
                    $changing = (bool) $data['is_admin'] !== $member->is_admin || ($member->is_admin && $role !== $member->admin_role);
                    if ($changing) {
                        // Taking admin rights away needs the same right as giving the role the person has now.
                        abort_unless((bool) $data['is_admin'] ? AdminRole::mayGive($admin, $role) : ($member->is_admin ? AdminRole::mayGive($admin, $member->admin_role) : true), 403);
                        $member->is_admin = (bool) $data['is_admin'];
                        $member->admin_role = $role;
                    }
                }
                $changes = array_keys($member->getDirty());
                $member->save();
                if ($groupsAllowed && isset($data['groups'])) {
                    $member->groups()->sync($data['groups']);
                }
                app(GroupRules::class)->apply($member->fresh());
                Audit::log('member.updated', $member, ['changed' => $changes]);
            });
            $member->refresh();
            if ($wasExpired && ! $member->hasAccessExpired() && $member->disabled_at === null) {
                $errors = app(AccessManager::class)->enableAll($member);
                if ($errors !== []) {
                    return $this->done($member, __('Member saved, but some server accounts could not be re-enabled.'));
                }
            }
        }

        return $this->done($member, __('Member saved.'));
    }

    public function requests(Request $request, User $member, GroupRules $groups): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        $data = $request->validate([
            'seerr_access' => ['sometimes', 'required', 'boolean'],
            'request_limit' => ['sometimes', 'nullable', 'integer', 'between:0,1000'],
            'override_access' => ['sometimes', 'required', 'boolean'],
            'override_limit' => ['sometimes', 'required', 'boolean'],
            'return_to_requests' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $member, $groups): void {
            $locked = User::query()->lockForUpdate()->findOrFail($member->id);
            $defaults = $groups->requestDefaults($locked->groups()->get());
            $overrides = array_fill_keys($locked->request_overrides ?? [], true);
            foreach (['seerr_access' => 'override_access', 'request_limit' => 'override_limit'] as $field => $mode) {
                if (array_key_exists($mode, $data)) {
                    if ($data[$mode]) {
                        $overrides[$field] = true;
                    } else {
                        unset($overrides[$field]);
                    }
                }
                if (! isset($overrides[$field]) && array_key_exists($field, $defaults)) {
                    $locked->{$field} = $defaults[$field];
                } elseif (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            $locked->request_overrides = $overrides === [] ? null : array_keys($overrides);
            $changes = array_keys($locked->getDirty());
            if ($changes !== []) {
                $locked->save();
                Audit::log('member.updated', $locked, ['changed' => $changes]);
            }
        });

        if ($request->boolean('return_to_requests') && $member->is($request->user())) {
            Inertia::flash('requestCreated', __('Your request permission is enabled.'));

            return to_route('filament.app.studio.requests');
        }

        return $this->done($member, __('Request access saved.'));
    }

    /** @return array{seerr_access: list<string>, request_limit: list<string>} */
    private function requestRules(User $member): array
    {
        $groups = $member->loadMissing('groups')->groups;

        return [
            'seerr_access' => $groups->whereNotNull('seerr_access')->pluck('name')->sort()->values()->all(),
            'request_limit' => $groups->whereNotNull('request_limit')->pluck('name')->sort()->values()->all(),
        ];
    }

    public function libraries(Request $request, User $member, ServerAccount $account, AccessManager $access, MemberServerSupport $support): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_unless($account->user_id === $member->id, 404);
        abort_unless($account->mediaServer->is_enabled, 409);
        $data = $request->validate(['all' => ['required', 'boolean'], 'libraries' => ['array', 'list'], 'libraries.*' => ['required', 'string', 'distinct'], 'revision' => ['sometimes', 'required', 'string', 'size:64']]);
        $updated = Cache::lock('clubarr:account-reconcile:'.$account->id, 120)->get(function () use ($request, $member, $account, $access, $support, $data): bool {
            $member->refresh();
            $this->authorize($request->user(), $member);
            $account = ServerAccount::with('mediaServer.libraries')->findOrFail($account->id);
            abort_unless($account->user_id === $member->id, 404);
            abort_unless($account->mediaServer->is_enabled, 409);
            if ($account->remote_id === null) {
                throw ValidationException::withMessages(['libraries' => __('Link the server account before changing libraries.')]);
            }
            if (isset($data['revision']) && ! hash_equals($support->libraryRevision($member, $account), $data['revision'])) {
                throw ValidationException::withMessages(['libraries' => __('Access or libraries changed. Review the current selection before saving again.')]);
            }
            $ids = $data['libraries'] ?? [];
            if (! $data['all'] && ($ids === [] || $account->mediaServer->libraries()->whereIn('external_id', $ids)->count() !== count($ids))) {
                throw ValidationException::withMessages(['libraries' => __('Choose libraries from this server.')]);
            }
            try {
                $access->changeLibraries($account, $data['all'] ? null : $ids);
            } catch (RuntimeException $error) {
                report($error);
                throw ValidationException::withMessages(['libraries' => __('Could not update libraries. Check the server connection and review the current access.')]);
            }

            return true;
        });
        if ($updated !== true) {
            throw ValidationException::withMessages(['libraries' => __('This account is already being updated. Try again shortly.')]);
        }

        return $this->done($member, __('Libraries updated.'));
    }

    public function serverAction(Request $request, User $member, ServerAccount $account, string $action, MemberServerSupport $support): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_unless($account->user_id === $member->id, 404);
        abort_unless($account->mediaServer->is_enabled, 409);
        try {
            $notice = match ($action) {
                'check' => $support->check($account),
                'remind' => $support->remind($account),
                'replace-link' => $support->replaceLink($account),
                'apply-libraries', 'copy-libraries', 'sync-access' => $support->reconcile($account, $action),
            };
        } catch (MediaServerException $error) {
            $notice = $error->getMessage();
        } catch (Throwable $error) {
            report($error);
            $notice = __('This server action could not be completed. Check the server connection and try again.');
        }
        Inertia::flash('serverNotice', ['account' => $account->id, 'text' => $notice]);

        return redirect(route('filament.admin.studio.members.detail', $member).'#server-account-'.$account->id, 303);
    }

    public function access(Request $request, User $member, MemberAdmin $access): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_if($member->is($request->user()), 403);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $errors = $data['enabled'] ? $access->enable($member) : $access->disable($member);

        return $this->done($member, $errors ? __('Some servers could not be updated. Check the member’s server accounts.') : __('Access updated.'));
    }

    public function legacy(Request $request, ?User $member = null): RedirectResponse
    {
        abort_if($member !== null && $member->is_admin && ! AdminRole::mayHandle($request->user(), $member, false), 404);
        $this->authorize($request->user(), $member, change: false);

        return $member === null ? to_route('filament.admin.studio.members.new') : to_route('filament.admin.studio.members.detail', $member);
    }

    public function password(Request $request, User $member, MemberAccounts $accounts): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        $accounts->sendPasswordLink($member);
        Audit::log('member.password_link', $member);

        return $this->done($member, __('Password link sent.'));
    }

    public function remoteUsers(Request $request, User $member, MediaServer $server, ExistingUsers $users): JsonResponse
    {
        $this->authorize($request->user(), $member);
        abort_if($member->serverAccounts()->where('media_server_id', $server->id)->exists(), 409);

        return $this->serverUsers($server, $users, $request->boolean('refresh'));
    }

    public function newRemoteUsers(Request $request, MediaServer $server, ExistingUsers $users): JsonResponse
    {
        $this->authorize($request->user(), null);

        return $this->serverUsers($server, $users, $request->boolean('refresh'));
    }

    private function serverUsers(MediaServer $server, ExistingUsers $users, bool $fresh): JsonResponse
    {
        abort_unless($server->is_enabled, 404);
        try {
            $candidates = $users->unlinked($server, fresh: $fresh, throwOnFailure: true);
        } catch (MediaServerException) {
            return response()->json(['message' => __('Could not load users from this server.')], 502)->header('Cache-Control', 'private, no-store');
        }

        return response()->json(['users' => array_map(fn (RemoteUser $user) => [
            'id' => $user->id, 'name' => $user->username, 'email' => $user->email, 'disabled' => $user->isDisabled,
        ], $candidates)])->header('Cache-Control', 'private, no-store');
    }

    public function link(Request $request, User $member, ExistingUsers $users): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        $data = $request->validate(['server' => ['required', 'integer'], 'remote' => ['required', 'string', 'max:255']]);
        $server = MediaServer::where('is_enabled', true)->find($data['server']);
        if ($server === null) {
            throw ValidationException::withMessages(['server' => __('Choose an enabled media server.')]);
        }
        if ($member->serverAccounts()->where('media_server_id', $server->id)->exists()) {
            throw ValidationException::withMessages(['server' => __('This member already has an account on this server.')]);
        }
        $remote = $this->resolveRemote($users, $server, $data['remote']);
        try {
            $users->link($member, $server, $remote, 'admin');
        } catch (RuntimeException $error) {
            report($error);
            throw ValidationException::withMessages(['remote' => __('Could not link that account. Refresh the list and try again.')]);
        }

        return $this->done($member, __('Server user linked.'));
    }

    private function resolveRemote(ExistingUsers $users, MediaServer $server, string $id): RemoteUser
    {
        try {
            $remote = collect($users->unlinked($server, fresh: true, throwOnFailure: true))->first(fn (RemoteUser $user) => $user->id === $id);
        } catch (MediaServerException) {
            throw ValidationException::withMessages(['remote' => __('Could not load users from this server. Try again.')]);
        }
        if ($remote === null) {
            throw ValidationException::withMessages(['remote' => __('This server user is unavailable or already linked.')]);
        }

        return $remote;
    }

    public function unlink(Request $request, User $member, ServerAccount $account, AccessManager $access): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_unless($account->user_id === $member->id, 404);
        try {
            $removed = Cache::lock('clubarr:account-reconcile:'.$account->id, 120)->get(function () use ($request, $member, $account, $access): bool {
                $member->refresh();
                $this->authorize($request->user(), $member);
                $account = ServerAccount::with('mediaServer')->findOrFail($account->id);
                abort_unless($account->user_id === $member->id, 404);
                $access->removeOne($account);

                return true;
            });
        } catch (MediaServerException $error) {
            report($error);

            return $this->done($member, __('Could not remove the server account. Check the server connection and review access.'));
        }
        abort_unless($removed === true, 409);

        return $this->done($member, __('Server access removed.'));
    }

    public function remove(Request $request, User $member, MemberAdmin $access): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_if($member->is($request->user()), 403);
        $issues = $access->remove($member);
        if ($issues !== []) {
            return $this->done($member, __('Some server accounts could not be removed: :errors', ['errors' => implode(', ', $issues)]));
        }

        Inertia::flash('notice', __('Member removed.'));

        return to_route('filament.admin.studio.members');
    }

    private function authorize(?User $admin, ?User $member, bool $change = true): void
    {
        abort_unless($admin !== null && $admin->is_admin, 403);
        abort_unless($member === null ? AdminRole::can($admin, Permission::MEMBERS_CREATE) : AdminRole::mayHandle($admin, $member, $change), 403);
    }

    /** The role chosen in the form: null for a full admin. */
    private static function role(array $data): ?string
    {
        $role = $data['admin_role'] ?? null;

        return $role === null || $role === '' || $role === 'admin' ? null : (string) $role;
    }

    private function devices(User $member): array
    {
        $watching = app(Watching::class);
        if (! $watching->enabled()) {
            return [];
        }
        try {
            return array_slice($watching->devicesOf($member), 0, 6);
        } catch (Throwable) {
            return [];
        }
    }

    private function done(User $member, string $notice): RedirectResponse
    {
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.members.detail', $member);
    }
}
