<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\InvitationProgress as Progress;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Support\MemberNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * How far each person got with an invitation: the link opened, the account
 * made (or the access added to an account they had), then for each server
 * waiting for them (a Plex share to accept, a Silo user to finish) or done.
 * Who got stuck shows under "Needs you"; they can be reminded, and their
 * users checked against the servers.
 */
class InvitationProgress
{
    public const STUCK_AFTER_DAYS = 2;

    /** Opened rows kept for an invitation without an account, at most (bots and refreshes make no more). */
    private const MAX_OPEN = 30;

    /** The link was opened (once per visitor's session). */
    public function opened(Invitation $invitation): void
    {
        $key = 'join.progress.'.$invitation->id;
        $id = session($key);
        if (is_int($id) && Progress::whereKey($id)->where('invitation_id', $invitation->id)->exists()) {
            return;
        }
        if (Progress::where('invitation_id', $invitation->id)->whereNull('account_at')->count() >= self::MAX_OPEN) {
            return;
        }
        session()->put($key, Progress::create(['invitation_id' => $invitation->id, 'opened_at' => now()])->id);
    }

    /** They joined: their account (new, or one they had). */
    public function joined(Invitation $invitation, User $user, bool $ownAccount): void
    {
        $id = session('join.progress.'.$invitation->id);
        $row = is_int($id) ? Progress::where('invitation_id', $invitation->id)->whereNull('account_at')->find($id) : null;
        $values = ['user_id' => $user->id, 'own_account' => $ownAccount, 'account_at' => now()];
        $row !== null ? $row->update($values) : Progress::create($values + ['invitation_id' => $invitation->id, 'opened_at' => now()]);
        session()->forget('join.progress.'.$invitation->id);
    }

    /**
     * Where one person is now.
     *
     * @return array{step: string, label: string, waiting: list<string>, accounts: Collection<int, ServerAccount>}
     *                                                                                                             step: opened | waiting | done | partial | inactive | gone
     */
    public function state(Progress $row): array
    {
        if ($row->account_at === null) {
            return ['step' => 'opened', 'label' => __('Opened the link'), 'waiting' => [], 'accounts' => collect()];
        }
        $row->loadMissing(['user', 'invitation.mediaServers']);
        $accounts = ServerAccount::with('mediaServer')->where('user_id', $row->user_id)->where('invitation_id', $row->invitation_id)->get();
        if ($row->user_id === null || $accounts->isEmpty()) {
            return ['step' => 'gone', 'label' => __('Removed since'), 'waiting' => [], 'accounts' => $accounts];
        }
        if ($row->user === null || $row->user->disabled_at !== null || $row->user->hasAccessExpired()) {
            return ['step' => 'inactive', 'label' => __('Access inactive'), 'waiting' => [], 'accounts' => $accounts];
        }
        $enabled = $accounts->filter(fn (ServerAccount $account) => $account->mediaServer->is_enabled);
        $waiting = $enabled->where('status', AccountStatus::Pending)
            ->map(fn (ServerAccount $a) => $a->mediaServer->type === ServerType::Plex
                ? __(':server: the Plex share is not accepted yet', ['server' => $a->mediaServer->name])
                : __(':server: the user is not finished on the server\'s page yet', ['server' => $a->mediaServer->name]))->values()->all();
        if ($waiting !== []) {
            return ['step' => 'waiting', 'label' => __('Waiting for activation'), 'waiting' => $waiting, 'accounts' => $accounts];
        }
        $active = $enabled->where('status', AccountStatus::Active)->count();
        if ($active === 0) {
            return ['step' => 'inactive', 'label' => __('Access inactive'), 'waiting' => [], 'accounts' => $accounts];
        }
        $complete = $active === $accounts->count() && $active >= $row->invitation->mediaServers->count();

        return ['step' => $complete ? 'done' : 'partial', 'label' => $complete ? __('Access active') : __('Partially active'), 'waiting' => [], 'accounts' => $accounts];

    }

    /** @return Collection<int, Progress> who stopped half-way, a while ago: opened without joining, or joined and waiting */
    public function stuck(?Invitation $invitation = null): Collection
    {
        return $this->stuckQuery()->with(['invitation', 'user'])
            ->when($invitation, fn ($q) => $q->where('invitation_id', $invitation->id))
            ->latest('opened_at')->get();
    }

    /** @return Builder<Progress> */
    public function stalledInvitationIds(): Builder
    {
        return $this->stuckQuery()->select('invitation_id')->distinct();
    }

    /** @return Builder<Progress> */
    private function stuckQuery(): Builder
    {
        $before = now()->subDays(self::STUCK_AFTER_DAYS);

        return Progress::query()
            ->where('opened_at', '>', now()->subDays(30))
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('account_at')->where('opened_at', '<', $before)->whereHas('invitation', fn ($invite) => Invitation::applyUsable($invite)))
                ->orWhere(fn ($q) => $q->where('account_at', '<', $before)->whereNotNull('user_id')
                    ->whereExists(fn ($e) => $e->selectRaw('1')->from('server_accounts')->whereColumn('server_accounts.user_id', 'invitation_progress.user_id')
                        ->whereColumn('server_accounts.invitation_id', 'invitation_progress.invitation_id')->where('server_accounts.status', AccountStatus::Pending->value)
                        ->whereExists(fn ($server) => $server->selectRaw('1')->from('media_servers')->whereColumn('media_servers.id', 'server_accounts.media_server_id')->where('is_enabled', true))
                        ->whereExists(fn ($user) => $user->selectRaw('1')->from('users')->whereColumn('users.id', 'server_accounts.user_id')->whereNull('disabled_at')
                            ->where(fn ($active) => $active->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))))));
    }

    /** Reminds someone who joined and is waiting (mail, Discord, phone); once a day at most. */
    public function remind(Progress $row): bool
    {
        $state = $this->state($row);
        if ($state['step'] !== 'waiting' || $row->user === null || ($row->reminded_at?->gt(now()->subDay()) ?? false)) {
            return false;
        }
        MemberRequests::tell($row->user, fn () => __('One step left'), fn () => __('You are almost in. Still to do: :what. Open your page to finish: :url', [
            'what' => implode('; ', $state['waiting']), 'url' => route('filament.app.studio.access'),
        ]), MemberNotifications::ACCESS);
        $row->forceFill(['reminded_at' => now()])->save();
        Audit::log('invitation.reminded_step', $row->invitation, ['user' => $row->user->email]);

        return true;
    }

    /**
     * Asks the servers about an invitation's users: finished Silo users and
     * accepted Plex shares become active, and users gone from a server are
     * seen (the same as the sync every 15 minutes). Returns the servers that
     * could not be asked.
     *
     * @return list<string>
     */
    public function check(Invitation $invitation): array
    {
        $failed = [];
        foreach (ServerAccount::with('mediaServer')->where('invitation_id', $invitation->id)->where('status', AccountStatus::Pending)->get() as $account) {
            try {
                app(AccessManager::class)->refreshPending($account, throwOnFailure: true);
            } catch (Throwable) {
                $failed[] = $account->mediaServer->name;
            }
        }
        foreach ($invitation->mediaServers as $server) {
            /** @var MediaServer $server */
            if (! $server->is_enabled) {
                continue;
            }
            try {
                app(ServerSync::class)->syncUsers($server);
            } catch (Throwable) {
                $failed[] = $server->name;
            }
        }
        $failed = array_values(array_unique($failed));
        Audit::log('invitation.checked', $invitation, ['failed' => $failed]);

        return $failed;
    }
}
