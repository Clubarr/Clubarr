<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistInvitation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;

class Waitlist
{
    public const SEAT_LOCK = 'clubarr:waitlist-seats';

    public const HOURS = 48;

    public static function hours(): int
    {
        return (int) app(SiteSettings::class)->get('waitlist_hold_hours');
    }

    public static function perServer(): bool
    {
        return app(SiteSettings::class)->get('waitlist_per_server') === '1';
    }

    public static function template(): ?Invitation
    {
        $id = (int) app(SiteSettings::class)->get('waitlist_template_id');

        return $id > 0 ? Invitation::with('mediaServers')->find($id) : null;
    }

    public static function enabled(): bool
    {
        return self::template() !== null;
    }

    /** @return Collection<int, MediaServer> */
    public static function offered(): Collection
    {
        return (self::template()->mediaServers ?? collect())->where('is_enabled', true)->values();
    }

    public static function held(MediaServer $server): int
    {
        return Invitation::where('from_waitlist', true)->whereNull('revoked_at')->where('uses', 0)->where('expires_at', '>', now())
            ->whereHas('mediaServers', fn ($query) => $query->whereKey($server->id))->count();
    }

    public static function isFull(MediaServer $server): bool
    {
        return $server->capacity !== null && $server->seatsTaken() + self::held($server) >= $server->capacity;
    }

    public function join(string $name, string $email, ?int $serverId = null, ?User $returning = null): WaitlistEntry
    {
        $entry = WaitlistEntry::firstOrCreate([
            'email' => mb_strtolower(trim($email)), 'queue_key' => $serverId === null ? 'shared' : 'server:'.$serverId,
        ], ['name' => trim($name), 'media_server_id' => $serverId]);
        if ($entry->wasRecentlyCreated) {
            Audit::log('waitlist.joined', $entry, ['email' => $entry->email, 'server' => $serverId], null);
            $entry->refresh();
        }
        if ($returning !== null && in_array($entry->status, ['waiting', 'review', 'expired', 'joined'], true)) {
            if (in_array($entry->status, ['expired', 'joined'], true)) {
                $entry->forceFill(['queued_at' => now(), 'delivery_failed_at' => null, 'invitation_id' => null, 'invited_at' => null]);
            }
            $mode = app(SiteSettings::class)->get('waitlist_return_mode');
            $entry->forceFill(['returning_user_id' => $returning->id, 'media_server_id' => $serverId,
                'status' => $mode === 'review' ? 'review' : 'waiting', 'priority' => $mode === 'priority',
            ])->save();
        }

        return $entry;
    }

    public function requestReturn(string $email, array $serverIds): void
    {
        $member = User::members()->where('email', mb_strtolower(trim($email)))->first();
        if ($member === null || $member->hasAccessExpired() || ($member->disabled_at !== null && $member->inactive_paused_at === null)) {
            return;
        }
        foreach ($member->serverAccounts()->whereIn('media_server_id', $serverIds)->where('status', AccountStatus::Disabled)->get() as $account) {
            if ($account->inactive_paused_at !== null || $member->inactive_paused_at !== null) {
                $this->join($member->name, $member->email, $account->media_server_id, $member);
            }
        }
    }

    /** @return Collection<int, MediaServer> */
    public function destinations(WaitlistEntry $entry, Invitation $template): Collection
    {
        if ($entry->queue_key === 'shared') {
            return $template->mediaServers;
        }

        return $template->mediaServers->where('id', $entry->media_server_id)->values();
    }

    /** Runs every 10 minutes. A full or offline server does not hold up the other queues. */
    public function tick(): int
    {
        $checked = Cache::lock(self::SEAT_LOCK, 120)->get(function (): bool {
            foreach (WaitlistEntry::with('invitation')->where('status', 'invited')->lazyById(100) as $entry) {
                $invitation = $entry->invitation;
                if (($invitation->uses ?? 0) > 0) {
                    $entry->forceFill(['status' => 'joined'])->save();
                } elseif ($invitation === null || $invitation->revoked_at !== null || $invitation->expires_at?->isPast()) {
                    $entry->forceFill(['status' => 'expired'])->save();
                    Audit::log('waitlist.expired', $entry, [], null);
                }
            }

            return true;
        });
        if ($checked !== true) {
            return 0;
        }
        $template = self::template();
        if (! self::autoInviteEnabled() || $template === null || $template->mediaServers->isEmpty()) {
            return 0;
        }
        $invited = 0;
        $unlimited = [];
        foreach (WaitlistEntry::where('status', 'waiting')->whereNull('delivery_failed_at')->orderByDesc('priority')->orderByRaw('COALESCE(queued_at, created_at)')->orderBy('id')->cursor() as $entry) {
            $servers = $this->destinations($entry, $template);
            if ($servers->isEmpty() || $servers->contains(fn (MediaServer $server) => isset($unlimited[$server->id]))) {
                continue;
            }
            try {
                if ($this->invite($entry, $template, automatic: true)) {
                    $invited++;
                    if ($servers->every(fn (MediaServer $server) => $server->capacity === null)) {
                        foreach ($servers as $server) {
                            $unlimited[$server->id] = true;
                        }
                    }
                }
            } catch (Throwable $error) {
                report($error);
                break;
            }
        }

        return $invited;
    }

    public static function autoInviteEnabled(): bool
    {
        return app(SiteSettings::class)->get('waitlist_auto_invite') === '1';
    }

    public function invite(WaitlistEntry $entry, Invitation $template, bool $automatic = false): bool
    {
        $held = Cache::lock(self::SEAT_LOCK, 30)->get(fn () => DB::transaction(function () use ($entry, $template, $automatic) {
            $entry->refresh();
            $template->load('mediaServers.libraries');
            $servers = $this->destinations($entry, $template);
            $requireSpace = $automatic || $entry->returning_user_id !== null;
            if (! in_array($entry->status, $automatic ? ['waiting'] : ['waiting', 'review', 'expired'], true)
                || $servers->isEmpty()
                || $servers->contains(fn (MediaServer $server) => ! $server->is_enabled
                    || ($requireSpace && ($server->last_error !== null || self::isFull($server))))) {
                return null;
            }
            if (! InvitationTemplateCatalog::ready($template, $servers->pluck('id')->all())) {
                return null;
            }
            [$settings, $pivot] = app(InvitationMaker::class)->setupOf($template);
            $invitation = new Invitation([
                'label' => __('Waiting list: :email', ['email' => $entry->email]),
                'expires_at' => now()->addHours(self::hours()), 'max_uses' => 1,
            ] + $settings);
            $invitation->from_waitlist = true;
            $code = $invitation->assignCode();
            $invitation->save();
            $invitation->mediaServers()->sync(array_intersect_key($pivot, array_flip($servers->pluck('id')->all())));
            $previous = $entry->status;
            $entry->forceFill(['status' => 'invited', 'invitation_id' => $invitation->id, 'invited_at' => now(), 'delivery_failed_at' => null])->save();

            return [$invitation, $code, $previous];
        }));
        if (! is_array($held)) {
            return false;
        }
        [$invitation, $code, $previous] = $held;
        try {
            if (app(SiteSettings::class)->get('mail_enabled') !== '1') {
                throw new RuntimeException(__('Enable outgoing email before sending invitations.'));
            }
            $link = $entry->returning_user_id === null ? InvitationMaker::link($code)
                : URL::temporarySignedRoute('filament.app.waitlist.restore', $invitation->expires_at, ['entry' => $entry->id, 'invitation' => $invitation->id]);
            Notification::route('mail', $entry->email)->notify(new WaitlistInvitation($entry->name, $link, self::hours()));
        } catch (Throwable $error) {
            DB::transaction(function () use ($entry, $invitation, $previous) {
                $revoked = Invitation::whereKey($invitation->id)->where('uses', 0)->update(['revoked_at' => now()]);
                if ($revoked > 0) {
                    WaitlistEntry::whereKey($entry->id)->where('invitation_id', $invitation->id)->where('status', 'invited')
                        ->update(['status' => $previous, 'invitation_id' => null, 'invited_at' => null, 'delivery_failed_at' => now()]);
                }
            });
            Audit::log('waitlist.delivery_failed', $entry, ['server' => $entry->media_server_id], null);

            throw $error;
        }
        Audit::log('waitlist.invited', $entry, ['email' => $entry->email]);

        return true;
    }

    public function restore(WaitlistEntry $entry, int $invitationId): void
    {
        Cache::lock(self::SEAT_LOCK, 300)->block(2, function () use ($entry, $invitationId) {
            $entry->refresh();
            $invitation = $entry->invitation;
            $member = $entry->returningUser;
            $account = $member?->serverAccounts()->where('media_server_id', $entry->media_server_id)->first();
            if ($entry->status !== 'invited' || $invitation === null || $invitation->id !== $invitationId
                || $invitation->problem() !== null || $member === null || $account === null || mb_strtolower($member->email) !== $entry->email
                || ! $invitation->mediaServers()->whereKey($entry->media_server_id)->exists()) {
                throw new RuntimeException(__('This return invitation is no longer available.'));
            }
            app(AccessManager::class)->restoreFromWaitingList($account);
            $invitation->increment('uses');
            $entry->forceFill(['status' => 'joined'])->save();
            Audit::log('member.access_restored_from_queue', $member, ['server' => $entry->media_server_id], null);
        });
    }
}
