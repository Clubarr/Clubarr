<?php

namespace App\Services;

use App\Commerce\Invitations\PaidInvitations;
use App\MediaServers\Data\PlexIdentity;
use App\MediaServers\Data\RemoteUser;
use App\Models\Invitation;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\InvitationUsed;
use App\Notifications\Welcome;
use App\Support\MemberNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Redeeming an invitation: reserve a use (under a row lock, so two people
 * can't take the last one), make the users on the servers, then save the
 * account. A failure gives the use back and removes what was made.
 */
class Redeemer
{
    public function __construct(private AccessManager $access) {}

    /**
     * @param  array{name: string, email: string, password: string}|null  $newAccount  null when $existing redeems
     * @param  array{identity: PlexIdentity, token: string}|null  $plex
     * @param  array<int, RemoteUser>  $linked  server ID => a user the visitor already has there (checked with its password)
     */
    public function redeem(Invitation $invitation, ?User $existing, ?array $newAccount, string $username, ?string $serverPassword, ?array $plex, array $linked = []): User
    {
        // Paid invitations are for their buyer, gifts for their recipient (revision 4 §4.4).
        PaidInvitations::assertMayRedeem($invitation, $existing, $newAccount);
        $user = $existing ?? new User(['name' => $newAccount['name'], 'email' => $newAccount['email'], 'password' => $newAccount['password']]);
        $result = Cache::lock(Waitlist::SEAT_LOCK, 300)->get(function () use ($invitation, $existing, $user, $username, $serverPassword, $plex, $linked): array {
            $invitation->loadMissing('mediaServers');
            $this->reserve($invitation, $existing);

            return $this->provision($user, $invitation, $username, $serverPassword, $plex, $linked);
        });
        if ($result === false) {
            throw new InvitationProblem(__('Clubarr is setting up another invitation. Please try again in a moment.'));
        }

        [$made, $enableGroupAccounts] = $result;
        $this->complete($user, $invitation, $made, $existing === null, $enableGroupAccounts);
        if (in_array($invitation->source, ['paid', 'gift'], true)) {
            Invitation::query()->whereKey($invitation->id)->whereNull('claimed_by')->update(['claimed_by' => $user->id, 'claimed_at' => now()]);
        }

        return $user;
    }

    private function provision(User $user, Invitation $invitation, string $username, ?string $serverPassword, ?array $plex, array $linked): array
    {
        try {
            $made = $this->access->provision($user, $invitation, $username, $serverPassword, $plex, $linked);
        } catch (Throwable $e) {
            $this->release($invitation);

            throw $e;
        }

        try {
            $enableGroupAccounts = DB::transaction(function () use ($user, $invitation, $made): bool {
                if ($user->exists) {
                    $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                    $user->setRawAttributes($locked->getAttributes(), true);
                }
                $overrides = $user->request_overrides ?? [];
                if ($invitation->access_days !== null) {
                    $until = now()->addDays($invitation->access_days);
                    // Never shortens access the member already has.
                    if (! $user->exists || ($user->access_expires_at !== null && $user->access_expires_at->lt($until))) {
                        $user->access_expires_at = $until;
                        $user->expiry_warned_at = null;
                    }
                } elseif ($user->exists) {
                    $user->access_expires_at = null;
                }
                // The invitation's limits; a member keeps the more generous one (null = none).
                $user->max_streams = self::generous($user->exists ? $user->max_streams : 0, $invitation->max_streams, $user->exists);
                if (! in_array('request_limit', $overrides, true)) {
                    $user->request_limit = self::generous($user->exists ? $user->request_limit : 0, $invitation->request_limit, $user->exists);
                }
                if (! in_array('seerr_access', $overrides, true)) {
                    $user->seerr_access = ($user->exists && $user->seerr_access) || $invitation->seerr_access;
                }
                $user->save();
                $this->access->record($user, $invitation, $made);
                $enable = false;
                if ($invitation->member_group_id !== null) {
                    $user->groups()->syncWithoutDetaching([$invitation->member_group_id]);
                    $enable = app(GroupRules::class)->applyLocal($user);
                }
                app(MemberOnboarding::class)->start($user);
                // Do not clear the reminder belonging to a rotated code.
                Invitation::whereKey($invitation->id)->where('code_hash', $invitation->code_hash)->update(['reminder_link' => null]);

                return $enable;
            });
        } catch (Throwable $e) {
            $this->access->undo($made, $invitation);
            $this->release($invitation);

            throw $e;
        }

        return [$made, $enableGroupAccounts];
    }

    private function complete(User $user, Invitation $invitation, array $made, bool $welcome, bool $enableGroupAccounts): void
    {
        Audit::log('invitation.redeemed', $invitation, ['servers' => array_map(fn ($r) => $r['server']->name, $made)], $user->id);
        if ($enableGroupAccounts) {
            self::followUp($invitation, $user, 'group_enable', function () use ($user): void {
                if ($this->access->enableAll($user) !== []) {
                    throw new RuntimeException('Some group accounts could not be enabled.');
                }
            });
        }
        self::followUp($invitation, $user, 'creator_notice', fn () => $this->tellCreator($invitation, $user));
        self::followUp($invitation, $user, 'discord', fn () => app(DiscordSync::class)->sync($user));
        self::followUp($invitation, $user, 'seerr_queue', function () use ($user): void {
            // Their own user in Seerr, on the queue. Do not repeat redemption when dispatch fails.
            if ($user->seerr_access && app(Requests::class)->enabled()) {
                $userId = $user->id;
                dispatch(function () use ($userId) {
                    $member = User::find($userId);
                    try {
                        $member && app(Requests::class)->seerrUser($member);
                    } catch (Throwable $e) {
                        Log::info('Clubarr: no Seerr user yet for user '.$userId.': '.class_basename($e));
                    }
                });
            }
        });
        if ($welcome) {
            self::followUp($invitation, $user, 'welcome', fn () => $user->notify(new Welcome));
        }
    }

    /** Best-effort side effects after the account and reservation were committed. */
    public static function followUp(Invitation $invitation, User $user, string $step, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            Audit::log('invitation.followup_failed', $invitation, ['step' => $step, 'user_id' => $user->id], $user->id);
            Log::warning('Clubarr: invitation follow-up failed.', ['invitation' => $invitation->id, 'step' => $step, 'exception' => class_basename($e)]);
        }
    }

    /** Mails the one who made the invitation (admin or member) that it was used. */
    private function tellCreator(Invitation $invitation, User $user): void
    {
        $creator = $invitation->creator;
        if ($creator === null || $creator->id === $user->id || $creator->disabled_at !== null || app(SiteSettings::class)->get('mail_enabled') !== '1'
            || (! $creator->is_admin && ! MemberNotifications::wants($creator, MemberNotifications::ACCESS, 'mail'))) {
            return;
        }
        try {
            $creator->notify(new InvitationUsed($user->name, $creator->is_admin ? $invitation->label : null));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Throws when a server the visitor doesn't have yet is full (waiting-list invitations hold their seat). */
    public static function checkSeats(Invitation $invitation, ?User $existing): void
    {
        if ($invitation->from_waitlist) {
            if (WaitlistEntry::where('invitation_id', $invitation->id)->whereNotNull('returning_user_id')->exists()) {
                throw new InvitationProblem(__('Use the return link sent by email to restore this account.'));
            }

            return;
        }
        $have = $existing?->serverAccounts()->pluck('media_server_id')->all() ?? [];
        foreach ($invitation->mediaServers as $server) {
            if (! in_array($server->id, $have, true) && Waitlist::isFull($server)) {
                throw new InvitationProblem(__(':server is full right now.', ['server' => $server->name]), full: true);
            }
        }
    }

    /** The more generous of two limits; null means no limit. A new member just gets the invitation's. */
    private static function generous(?int $current, ?int $offered, bool $existing): ?int
    {
        if (! $existing || $current === null || $offered === null) {
            return $existing && $current === null ? null : $offered;
        }

        return max($current, $offered);
    }

    private function reserve(Invitation $invitation, ?User $existing): void
    {
        DB::transaction(function () use ($invitation, $existing) {
            $locked = Invitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if ($locked->code_hash !== $invitation->code_hash) {
                throw new InvitationProblem(__('This invitation code is not valid.'));
            }
            if (($problem = $locked->problem()) !== null) {
                throw new InvitationProblem($problem);
            }
            PaidInvitations::assertMayRedeem($locked, $existing, null, lock: true);
            // The form was validated against this snapshot. Never provision from stale access settings.
            foreach (['max_uses', 'access_days', 'max_streams', 'request_limit', 'seerr_access', 'member_group_id', 'wizard_bundle_id'] as $field) {
                if (array_key_exists($field, $invitation->getRawOriginal()) && $invitation->getAttribute($field) !== $locked->getAttribute($field)) {
                    throw new InvitationProblem(__('Invitation settings changed. Reopen the link and try again.'));
                }
            }
            if (self::scopeSnapshot($invitation) !== self::scopeSnapshot($locked)) {
                throw new InvitationProblem(__('Invitation settings changed. Reopen the link and try again.'));
            }
            self::checkSeats($locked, $existing);
            $invitation->setRelation('mediaServers', $locked->mediaServers);
            $locked->increment('uses');
        });
    }

    private static function scopeSnapshot(Invitation $invitation): array
    {
        return $invitation->mediaServers->mapWithKeys(fn ($server) => [
            $server->id => [$server->type->value, $server->is_enabled, $invitation->libraryIdsFor($server)],
        ])->sortKeys()->all();
    }

    private function release(Invitation $invitation): void
    {
        Invitation::whereKey($invitation->id)->where('uses', '>', 0)->decrement('uses');
    }
}
