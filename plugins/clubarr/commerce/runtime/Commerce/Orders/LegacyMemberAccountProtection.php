<?php

namespace App\Commerce\Orders;

use App\Models\User;
use App\Services\MemberAccountProtection;
use Illuminate\Support\Facades\Schema;

/** Compatibility only: preserve legacy financial deletion safeguards during retirement. */
final class LegacyMemberAccountProtection extends MemberAccountProtection
{
    public function pending(User $member): bool
    {
        return Schema::hasTable('commerce_deletion_holds') && app(DeletionHold::class)->pending($member);
    }

    public function reason(User $member): ?string
    {
        return FinancialDeletion::reason($member);
    }

    public function beforeDelete(User $member): void
    {
        FinancialDeletion::anonymize($member);
    }

    public function holdReason(): string
    {
        return __('Account deletion needs a Commerce review because financial obligations or protected records remain.');
    }
}
