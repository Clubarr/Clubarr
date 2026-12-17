<?php

namespace App\Services;

use App\Models\User;

/**
 * The standalone account lifecycle has no payment dependency. This core
 * boundary keeps account protection separate from media-server provisioning.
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
