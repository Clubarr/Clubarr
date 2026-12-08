<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class MemberControlCenter
{
    public const EXPIRY_DAYS = 7;

    public const FILTERS = ['enabled', 'expiring', 'expired', 'disabled', 'without-active-server'];

    /** @param Builder<User> $query */
    public function filter(Builder $query, string $state, Carbon $at): void
    {
        $query->where('is_admin', false);
        if ($state === 'disabled') {
            $query->whereNotNull('disabled_at');

            return;
        }

        $query->whereNull('disabled_at');
        if ($state === 'expired') {
            $query->where('access_expires_at', '<=', $at);

            return;
        }

        $query->where(fn ($query) => $query->whereNull('access_expires_at')->orWhere('access_expires_at', '>', $at));
        if ($state === 'expiring') {
            $query->where('access_expires_at', '<=', $at->copy()->addDays(self::EXPIRY_DAYS));
        } elseif ($state === 'without-active-server') {
            $query->whereDoesntHave('serverAccounts', fn ($accounts) => $accounts->where('status', AccountStatus::Active)
                ->whereHas('mediaServer', fn ($server) => $server->where('is_enabled', true)));
        }
    }

    /** @return array{state: string, expiring: bool, accounts: array{total: int, active: int, pending: int, disabled: int, serverDisabled: int}, eligibleAccounts: int} */
    public function profile(User $member): array
    {
        $state = match (true) {
            $member->disabled_at !== null => 'disabled',
            $member->hasAccessExpired() => 'expired',
            default => 'enabled',
        };
        $accounts = $member->loadMissing('serverAccounts.mediaServer')->serverAccounts;
        $counts = ['total' => $accounts->count(), 'active' => 0, 'pending' => 0, 'disabled' => 0, 'serverDisabled' => 0];
        foreach ($accounts as $account) {
            $key = $account->mediaServer->is_enabled ? $account->status->value : 'serverDisabled';
            $counts[$key]++;
        }

        return [
            'state' => $state,
            'expiring' => $state === 'enabled' && $member->access_expires_at !== null
                && $member->access_expires_at->lte(now()->addDays(self::EXPIRY_DAYS)),
            'accounts' => $counts,
            'eligibleAccounts' => $state === 'enabled' ? $counts['active'] : 0,
        ];
    }

    /** Saved lifecycle evidence and renewal suggestions; never contacts a provider. */
    public function lifecycle(User $member): array
    {
        $at = now();
        $end = $member->access_expires_at;
        $groups = $member->loadMissing('groups')->groups;
        $groupNoEnd = $groups->contains('no_end', true);
        $exemptGroups = $groups->where('inactivity_exempt', true)->pluck('name')->sort()->values()->all();
        $renewalAllowed = ! $member->is_admin && $end !== null && ! $groupNoEnd;
        $base = $end !== null && $end->gt($at) ? $end : $at;
        $presets = [];
        if ($renewalAllowed) {
            foreach ([7, 30, 90, 365] as $days) {
                $presets[] = ['days' => $days, 'ends' => $base->copy()->addDays($days)->format('Y-m-d\TH:i')];
            }
        }

        return [
            'suspended' => $member->disabled_at !== null,
            'expired' => $end !== null && $end->lte($at),
            'suspendedAt' => $member->disabled_at?->toIso8601String(),
            'expiryWarnedAt' => $member->expiry_warned_at?->toIso8601String(),
            'inactivityWarnedAt' => $member->inactive_warned_at?->toIso8601String(),
            'inactivityPaused' => $member->inactive_paused_at !== null,
            'selfPausedUntil' => $member->self_pause_until?->toIso8601String(),
            'graceUntil' => $member->inactivity_grace_until?->toIso8601String(),
            'inactivityProtected' => $member->inactivity_exempt || $exemptGroups !== [] || $member->inactivity_grace_until?->gt($at) === true,
            'exemptGroups' => $exemptGroups,
            'groupNoEnd' => $groupNoEnd,
            'renewalAllowed' => $renewalAllowed,
            'renewalPresets' => $presets,
        ];
    }

    /** @return array<string, int> */
    public function totals(Carbon $at): array
    {
        $count = function (string $state) use ($at): int {
            $query = User::query();
            $this->filter($query, $state, $at);

            return $query->count();
        };

        return [
            'total' => User::query()->members()->count(),
            'enabled' => $count('enabled'),
            'expiring' => $count('expiring'),
            'expired' => $count('expired'),
            'disabled' => $count('disabled'),
            'withoutActiveServer' => $count('without-active-server'),
            'expiryDays' => self::EXPIRY_DAYS,
        ];
    }
}
