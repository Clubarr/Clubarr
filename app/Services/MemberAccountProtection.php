<?php

namespace App\Services;

use App\Models\User;

/**
 * The standalone account lifecycle has no payment dependency. The legacy
 * provider overrides this protection until its historical data is retired.
 * Do not remove that provider before completing the retirement preflight.
 */
class MemberAccountProtection
{
    public function pending(User $member): bool
    {
        return false;
    }

    public function reason(User $member): ?string
    {
        return null;
    }

    public function beforeDelete(User $member): void {}

    public function holdReason(): string
    {
        return __('Account deletion needs review.');
    }
}
