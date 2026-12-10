<?php

namespace App\Services;

use App\Commerce\Orders\DeletionHold;
use App\Commerce\Orders\FinancialDeletion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What an admin does to a member, for one or many at once: pause, let back
 * in, change when access ends, remove. Returns the servers that failed.
 */
class MemberAdmin
{
    public function __construct(private AccessManager $access, private DiscordSync $discord) {}

    /** @return list<string> */
    public function disable(User $user, bool $inactivity = false): array
    {
        $user->forceFill(['disabled_at' => now(), 'inactive_paused_at' => $inactivity ? now() : $user->inactive_paused_at])->save();
        Audit::log('member.disabled', $user);
        $failed = $this->access->disableAll($user, $inactivity ? 'inactivity' : 'disabled by admin');
        $this->discord->sync($user);

        return $failed;
    }

    /** @return list<string> */
    public function enable(User $user): array
    {
        $enabled = DB::transaction(function () use ($user): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if (app(DeletionHold::class)->pending($locked)) {
                return false;
            }
            $locked->forceFill(['disabled_at' => null, 'inactive_paused_at' => null, 'inactive_warned_at' => null])->save();

            return true;
        }, 3);
        if (! $enabled) {
            return [__('Account deletion needs a Commerce review because financial obligations or protected records remain.')];
        }
        $user->refresh();
        Audit::log('member.enabled', $user);
        $failed = $user->hasAccessExpired() ? [] : $this->access->enableAll($user);
        $this->discord->sync($user);

        return $failed;
    }

    /** @return list<string> */
    public function setEnd(User $user, ?Carbon $until, bool $enableRemote = true): array
    {
        $user->forceFill(['access_expires_at' => $until, 'expiry_warned_at' => null])->save();
        Audit::log('member.access_changed', $user, ['until' => $until?->toIso8601String()]);

        return $enableRemote && ! $user->hasAccessExpired() && $user->disabled_at === null ? $this->access->enableAll($user) : [];
    }

    /** Reconcile a failed batch change without applying the local change a second time. @return list<string> */
    public function retry(User $user, string $action): array
    {
        return match ($action) {
            'disable' => $this->access->disableAll($user, 'disabled by admin'),
            'remove' => $this->remove($user),
            default => $user->disabled_at === null && ! $user->hasAccessExpired() ? $this->access->enableAll($user) : [],
        };
    }

    /** Removes the member's users everywhere and then the member; kept when a server failed. @return list<string> */
    public function remove(User $user): array
    {
        if (($reason = FinancialDeletion::reason($user)) !== null) {
            return [$reason];
        }
        $failed = $this->access->removeAll($user);
        $this->discord->sync($user);
        if ($failed === []) {
            Audit::log('member.removed', null, ['email' => $user->email]);
            $user->delete();
        }

        return $failed;
    }
}
