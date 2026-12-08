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
