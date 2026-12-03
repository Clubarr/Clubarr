<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\Audit;
use App\Services\GroupRules;
use App\Services\MemberAdmin;
use App\Services\MemberHistory;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AdminMemberController
{
    public function show(Request $request, ?User $member = null): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $this->authorize($admin, $member);
        $full = AdminRole::full($admin);
        $member?->load(['groups', 'serverAccounts.mediaServer.libraries']);
        $invitationId = $member?->serverAccounts->pluck('invitation_id')->filter()->first();
        $invitation = $invitationId !== null ? Invitation::with('creator:id,name')->find($invitationId) : null;

        return Inertia::render('AdminMember', StudioLayout::for($admin, 'members') + [
            'member' => $member === null ? null : [
                ...$member->only(['name', 'email', 'is_admin', 'admin_role', 'seerr_access', 'request_limit', 'max_streams', 'admin_note']),
                'ends' => $member->access_expires_at?->format('Y-m-d\TH:i'),
                'disabled' => $member->disabled_at !== null,
                'lastSignIn' => $member->last_login_at?->diffForHumans(),
                'groups' => $member->groups->modelKeys(),
                'groupNames' => $member->groups->pluck('name'),
                'joined' => $member->created_at->translatedFormat('j M Y'),
                'lastWatched' => $member->last_seen_at?->diffForHumans(),
                'requests' => $member->mediaRequests()->latest('id')->limit(8)->get(['id', 'title', 'status']),
            ],
            'source' => $invitation === null ? null : [
                'name' => $invitation->label ?: __('Invitation #:id', ['id' => $invitation->id]),
                'creator' => $invitation->creator?->name,
                'url' => route('filament.admin.studio.invitations.detail', $invitation),
            ],
            'watchStats' => $member !== null && app(MemberHistory::class)->available($member)
                ? Inertia::defer(fn () => app(MemberHistory::class)->stats($member)) : null,
            'groups' => $full && $member !== null ? MemberGroup::orderBy('name')->get(['id', 'name']) : [],
            'canChangeRole' => $full && ($member === null || ! $member->is($admin)),
            'saveUrl' => $member === null ? route('filament.admin.studio.members.store') : route('filament.admin.studio.members.update', $member),
            'accessUrl' => $member !== null ? route('filament.admin.studio.members.access', $member) : null,
            'accounts' => $member === null ? [] : $member->serverAccounts->map(fn (ServerAccount $account) => [
                'id' => $account->id, 'name' => $account->mediaServer->name, 'user' => $account->remote_username,
                'status' => $account->status->label(),
                'saveUrl' => $account->remote_id !== null ? route('filament.admin.studio.members.libraries', [$member, $account]) : null,
                'all' => $account->library_ids === null,
                'selected' => $account->library_ids ?? [],
                'libraries' => $account->mediaServer->libraries->map->only(['name', 'external_id']),
            ]),
            'events' => $member === null ? [] : AuditLog::query()->where(fn ($query) => $query->where('actor_id', $member->id)
                ->orWhere(fn ($subject) => $subject->where('subject_type', $member->getMorphClass())->where('subject_id', $member->id)))
                ->latest('id')->limit(15)->get()->map(fn (AuditLog $entry) => [
                    'id' => $entry->id, 'action' => $entry->action, 'when' => $entry->created_at->diffForHumans(),
                ]),
        ]);
    }

    public function save(Request $request, ?User $member = null): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $this->authorize($admin, $member);
        $full = AdminRole::full($admin);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($member?->id)],
            'password' => [$member === null ? 'required' : 'exclude', 'string', Password::min(12)->letters()->numbers()],
            'is_admin' => ['sometimes', 'boolean'], 'admin_role' => ['nullable', Rule::in(array_keys(AdminRole::options()))],
            'ends' => ['nullable', 'date_format:Y-m-d\TH:i'], 'max_streams' => ['nullable', 'integer', 'between:1,50'],
            'seerr_access' => ['sometimes', 'boolean'], 'request_limit' => ['nullable', 'integer', 'between:0,1000'],
            'admin_note' => ['nullable', 'string', 'max:5000'],
            'groups' => ['sometimes', 'array', 'list'], 'groups.*' => ['integer', 'distinct', 'exists:member_groups,id'],
        ]);

        if ($member === null) {
            $member = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $member->is_admin = (bool) ($data['is_admin'] ?? false);
            $member->admin_role = $member->is_admin && ($data['admin_role'] ?? null) === AdminRole::MODERATOR ? AdminRole::MODERATOR : null;
            $member->email_verified_at = now();
            $member->save();
            Audit::log($member->is_admin ? 'admin.created' : 'member.created', $member, ['email' => $member->email]);
        } else {
            DB::transaction(function () use ($admin, $member, $data, $full): void {
                $member->fill(['name' => $data['name'], 'email' => $data['email']]);
                $member->forceFill([
                    'access_expires_at' => $data['ends'] ?? null, 'max_streams' => $data['max_streams'] ?? null,
                    'request_limit' => $data['request_limit'] ?? null, 'seerr_access' => $data['seerr_access'] ?? false,
                    'admin_note' => $data['admin_note'] ?? null,
                ]);
                if ($member->isDirty('access_expires_at')) {
                    $member->expiry_warned_at = null;
                }
                if ($full && ! $member->is($admin) && array_key_exists('is_admin', $data)) {
                    $member->is_admin = (bool) $data['is_admin'];
                    $member->admin_role = $member->is_admin && ($data['admin_role'] ?? null) === AdminRole::MODERATOR ? AdminRole::MODERATOR : null;
                }
                $changes = array_keys($member->getDirty());
                $member->save();
                if ($full && isset($data['groups'])) {
                    $member->groups()->sync($data['groups']);
                }
                app(GroupRules::class)->apply($member->fresh());
                Audit::log('member.updated', $member, ['changed' => $changes]);
            });
        }

        return $this->done($member, __('Member saved.'));
    }

    public function libraries(Request $request, User $member, ServerAccount $account, AccessManager $access): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_unless($account->user_id === $member->id, 404);
        $data = $request->validate(['all' => ['required', 'boolean'], 'libraries' => ['array', 'list'], 'libraries.*' => ['required', 'string', 'distinct']]);
        $ids = $data['libraries'] ?? [];
        if (! $data['all'] && ($ids === [] || $account->mediaServer->libraries()->whereIn('external_id', $ids)->count() !== count($ids))) {
            throw ValidationException::withMessages(['libraries' => __('Choose libraries from this server.')]);
        }
        try {
            $access->changeLibraries($account, $data['all'] ? null : $ids);
        } catch (\RuntimeException $error) {
            throw ValidationException::withMessages(['libraries' => $error->getMessage()]);
        }

        return $this->done($member, __('Libraries updated.'));
    }

    public function access(Request $request, User $member, MemberAdmin $access): RedirectResponse
    {
        $this->authorize($request->user(), $member);
        abort_if($member->is_admin, 403);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $errors = $data['enabled'] ? $access->enable($member) : $access->disable($member);

        return $this->done($member, $errors ? __('Some servers could not be updated. Check the member’s server accounts.') : __('Access updated.'));
    }

    private function authorize(?User $admin, ?User $member): void
    {
        abort_unless($admin !== null && $admin->is_admin, 403);
        abort_unless(AdminRole::full($admin) || ($member !== null && ! $member->is_admin), 403);
    }

    private function done(User $member, string $notice): RedirectResponse
    {
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.members.detail', $member);
    }
}
