<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Integrations\Discord;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\InvitationProgress as Progress;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\User;
use App\Models\WizardBundle;
use App\Services\Audit;
use App\Services\InvitationMaker;
use App\Services\InvitationProgress;
use App\Services\InvitationTemplateCatalog;
use App\Services\MemberInvites;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AdminInvitationController
{
    public function show(Request $request, Invitation $invitation, InvitationProgress $progress): Response
    {
        abort_unless($request->user()?->is_admin, 403);
        /** @var User $admin */
        $admin = $request->user();
        $available = $this->servers($invitation)->with('libraries')->orderBy('name')->get();
        $assigned = $invitation->mediaServers->keyBy('id');

        $failure = $invitation->is_template ? null : AuditLog::query()
            ->whereMorphedTo('subject', $invitation)->where('action', 'invitation.redeem_failed')->latest('id')->first();

        $followup = $invitation->is_template ? null : AuditLog::query()
            ->whereMorphedTo('subject', $invitation)->where('action', 'invitation.followup_failed')->latest('id')->first();

        $rollback = $invitation->is_template ? collect() : AuditLog::query()
            ->whereMorphedTo('subject', $invitation)->where('action', 'invitation.rollback_incomplete')->latest('id')->limit(10)->get();

        return Inertia::render('AdminInvitation', StudioLayout::for($admin, 'invitations') + [
            'invitation' => [
                ...$invitation->only(['label', 'greeting', 'max_uses', 'access_days', 'max_streams', 'seerr_access', 'request_limit', 'member_group_id', 'wizard_bundle_id']),
                'expiry' => $invitation->expires_at?->format('Y-m-d\TH:i'),
                'new_link_expiry' => $invitation->is_template ? now()->addDays(7)->startOfHour()->format('Y-m-d\TH:i') : null,
                'template' => $invitation->is_template,
                'awaiting' => $invitation->awaiting_approval && $invitation->revoked_at === null,
                'selected' => $invitation->mediaServers->map(fn (MediaServer $server) => [
                    'id' => $server->id, 'all' => $invitation->libraryIdsFor($server) === null,
                    'libraries' => $invitation->libraryIdsFor($server) ?? [],
                ]),
            ],
            'servers' => $available->map(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'enabled' => $server->is_enabled,
                'libraries' => $server->libraries->map->only(['name', 'external_id'])->concat(
                    collect($assigned->has($server->id) ? $invitation->libraryIdsFor($assigned->get($server->id)) ?? [] : [])->diff($server->libraries->pluck('external_id'))
                        ->map(fn (string $id) => ['external_id' => $id, 'name' => __('Unavailable library (:id)', ['id' => $id])]),
                )->values(),
            ]),
            'groups' => MemberGroup::orderBy('name')->get(['id', 'name']),
            'wizards' => WizardBundle::orderBy('name')->get(['id', 'name']),
            'rows' => $invitation->is_template ? [] : $invitation->progress()->with('user:id,name,email,is_admin,admin_role,disabled_at,access_expires_at')->latest('opened_at')->limit(50)->get()
                ->map(function (Progress $row) use ($progress, $admin): array {
                    $state = $progress->state($row);

                    return ['id' => $row->id, 'who' => $row->user?->name, 'email' => $row->user?->email,
                        'memberUrl' => $row->user !== null && AdminRole::mayHandle($admin, $row->user, false)
                            ? route('filament.admin.studio.members.detail', $row->user) : null,
                        'opened' => $row->opened_at?->translatedFormat('j M Y, H:i'),
                        'accountAt' => $row->account_at?->translatedFormat('j M Y, H:i'), 'ownAccount' => $row->own_account,
                        'reminded' => $row->reminded_at?->diffForHumans(), 'state' => $state['label'], 'waiting' => $state['waiting'],
                        'accounts' => $state['accounts']->map(fn ($account) => [
                            'id' => $account->id, 'server' => $account->mediaServer->name, 'status' => $account->status->label(), 'username' => $account->remote_username,
                            'setupUrl' => $account->status === AccountStatus::Pending && $row->user !== null
                                && AdminRole::mayHandle($admin, $row->user, false)
                                ? route('filament.admin.studio.members.detail', $row->user).'#server-account-'.$account->id : null,
                        ]),
                    ];
                }),
            'templateStatus' => $invitation->is_template ? InvitationTemplateCatalog::inspect($invitation) : null,
            'lastFailure' => $failure === null ? null : [
                'when' => $failure->created_at->translatedFormat('j M Y, H:i'),
                'reason' => match ($failure->meta['reason'] ?? null) {
                    'plex_libraries_unavailable' => __('Plex libraries could not be loaded.'),
                    'plex_share_already_exists' => __('Plex reported an existing share or pending invitation.'),
                    'plex_share_permission' => __('Plex rejected the server credentials. Reconnect with the server owner account.'),
                    'plex_share_rejected' => __('Plex rejected the share. Check the target account and selected libraries.'),
                    default => __('The media server refused the request to set up access.'),
                },
            ],
            'rollbackIssues' => $rollback->map(fn (AuditLog $issue) => [
                'when' => $issue->created_at->translatedFormat('j M Y, H:i'),
                'serverId' => (int) ($issue->meta['server_id'] ?? 0),
                'reason' => match ($issue->meta['reason'] ?? null) {
                    'linked_account_review' => 'Existing account may have changed',
                    'claim_review' => 'Untracked setup link may remain',
                    'remote_identity_unknown' => 'Remote identity not confirmed',
                    'delete_failed' => 'Could not remove newly created account',
                    default => 'Manual review required',
                },
            ])->values(),
            'followupFailure' => $followup === null ? null : [
                'when' => $followup->created_at->translatedFormat('j M Y, H:i'),
                'step' => match ($followup->meta['step'] ?? null) {
                    'group_enable' => 'Group account activation',
                    'creator_notice' => 'Creator notification',
                    'discord' => 'Discord sync',
                    'seerr_queue' => 'Seerr queue',
                    'welcome' => 'Welcome email',
                    'newsletter' => 'Newsletter preference',
                    'progress' => 'Joining progress',
                    default => 'Post-join task',
                },
            ],
            'delivery' => $invitation->loadMax('discordDeliveries', 'created_at')->deliverySummary(),
            'mailEnabled' => app(SiteSettings::class)->get('mail_enabled') === '1',
            'discordEnabled' => Discord::fromSettings() !== null,
            'canSend' => app(SiteSettings::class)->get('mail_enabled') === '1' && ! $invitation->is_template && $invitation->isUsable() && $invitation->getRawOriginal('code_secret') !== null,
            'removeUrl' => route('filament.admin.studio.invitations.remove', $invitation),
            'saveUrl' => route('filament.admin.studio.invitations.update', $invitation),
            'actionUrl' => route('filament.admin.studio.invitations.action', $invitation),
        ]);
    }

    public function update(Request $request, Invitation $invitation): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $data = $request->validate([
            'label' => [$invitation->is_template ? 'required' : 'nullable', 'string', 'max:120'],
            'greeting' => ['nullable', 'string', 'max:1000'], 'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'max_uses' => ['nullable', 'integer', 'between:1,10000'], 'access_days' => ['nullable', 'integer', 'between:1,36500'],
            'max_streams' => ['nullable', 'integer', 'between:1,50'], 'seerr_access' => ['required', 'boolean'],
            'request_limit' => ['nullable', 'integer', 'between:0,1000'], 'member_group_id' => ['nullable', 'exists:member_groups,id'],
            'wizard_bundle_id' => ['nullable', 'exists:wizard_bundles,id'],
            'servers' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'servers.*' => ['required', 'array:id,all,libraries'],
            'servers.*.id' => ['required', 'integer', 'distinct'],
            'servers.*.all' => ['required', 'boolean'],
            'servers.*.libraries' => ['array', 'list', 'max:150'],
            'servers.*.libraries.*' => ['required', 'string'],
        ]);
        $servers = $this->servers($invitation)->with('libraries')->whereKey(array_column($data['servers'], 'id'))->get()->keyBy('id');
        $assigned = $invitation->mediaServers->keyBy('id');
        $pivot = [];
        foreach ($data['servers'] as $entry) {
            $server = $servers->get($entry['id']);
            $ids = array_values(array_unique($entry['libraries'] ?? []));
            $existing = $assigned->get($entry['id']);
            $previous = $existing === null ? [] : ($invitation->libraryIdsFor($existing) ?? []);
            if ($server === null || (! $entry['all'] && ($ids === [] || array_diff($ids, [...$server->libraries->pluck('external_id')->all(), ...$previous]) !== []))) {
                throw ValidationException::withMessages(['servers' => __('Choose valid servers and libraries.')]);
            }
            $pivot[$server->id] = ['library_ids' => $entry['all'] ? null : json_encode($ids, JSON_THROW_ON_ERROR)];
        }
        unset($data['servers']);
        if ($invitation->is_template) {
            $data['expires_at'] = null;
        }
        DB::transaction(function () use ($invitation, $data, $pivot): void {
            $invitation->update($data);
            $invitation->mediaServers()->sync($pivot);
            Audit::log('invitation.updated', $invitation, ['label' => $invitation->label]);
        });

        return $this->done($invitation, __('Invitation saved.'));
    }

    public function action(Request $request, Invitation $invitation, InvitationProgress $progress, MemberInvites $invites, InvitationMaker $maker): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'decline', 'check', 'remind', 'use-template', 'send'])]]);
        if ($data['action'] === 'send') {
            abort_unless(app(SiteSettings::class)->get('mail_enabled') === '1' && $invitation->isUsable() && ($code = $invitation->code()) !== null, 409);
            $fields = $request->validate(['send_to' => ['required', 'email', 'max:190']]);
            $results = $maker->send($invitation, $code, $fields['send_to'], null, $request->user());

            return $this->done($invitation, implode(' ', array_column($results, 'text')));
        }
        if ($data['action'] === 'use-template') {
            abort_unless($invitation->is_template, 403);
            $fields = $request->validate([
                'label' => ['nullable', 'string', 'max:120'],
                'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
                'greeting' => ['nullable', 'string', 'max:1000'],
                'send_to' => ['nullable', 'email', 'max:190'],
                'send_discord' => ['nullable', 'regex:/^\d{15,22}$/'],
            ]);
            if (! InvitationTemplateCatalog::inspect($invitation)['ready']) {
                throw ValidationException::withMessages(['template_id' => __('Repair the template servers and libraries before creating invitations.')]);
            }
            [$settings, $pivot] = $maker->setupOf($invitation);
            [$created, $code] = $maker->create([
                'label' => $fields['label'] ?? null,
                'expires_at' => $fields['expires_at'] ?? null,
            ] + array_intersect_key($fields, ['greeting' => true]) + $settings, $pivot, $request->user());
            $results = $maker->send($created, $code, $fields['send_to'] ?? null, $fields['send_discord'] ?? null, $request->user());
            Inertia::flash('createdLink', InvitationMaker::link($code));

            return $this->done($invitation, $results === [] ? __('Invitation created.') : implode(' ', array_column($results, 'text')));
        }

        abort_if($invitation->is_template, 409);
        if (in_array($data['action'], ['approve', 'decline'], true)) {
            abort_unless($invitation->awaiting_approval && $invitation->revoked_at === null, 409);
            $data['action'] === 'approve' ? $invites->approve($invitation) : $invites->decline($invitation);

            return $this->done($invitation, $data['action'] === 'approve' ? __('Invitation approved.') : __('Invitation declined.'));
        }
        if ($data['action'] === 'check') {
            $failed = $progress->check($invitation);

            return $this->done($invitation, $failed === [] ? __('Checked with the servers.') : __('Some servers could not be reached.'));
        }
        $count = $invitation->progress()->with(['user', 'invitation'])->whereNotNull('user_id')
            ->get()->filter(fn (Progress $row) => $progress->remind($row))->count();

        return $this->done($invitation, __('Reminders sent: :count.', ['count' => $count]));
    }

    public function remove(Request $request, Invitation $invitation): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $meta = ['label' => $invitation->label, 'hint' => $invitation->code_hint];
        $status = $invitation->is_template ? 'templates' : null;
        $invitation->delete();
        Audit::log('invitation.deleted', null, $meta);
        Inertia::flash('notice', __('Invitation deleted.'));

        return to_route('filament.admin.studio.invitations', ['status' => $status]);
    }

    /** @return Builder<MediaServer> */
    private function servers(Invitation $invitation): Builder
    {
        return MediaServer::query()->where(fn ($query) => $query->where('is_enabled', true)->orWhereKey($invitation->mediaServers->modelKeys()));
    }

    private function done(Invitation $invitation, string $notice): RedirectResponse
    {
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.invitations.detail', $invitation);
    }
}
