<?php

namespace App\Commerce\Orders;

use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Subscriptions\DeletionCancellations;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Support\OutboxItem;
use App\Models\User;

/**
 * Read-only completion gate for a held deletion. A local terminal subscription
 * is not sufficient: the cancellation outbox must also have completed.
 * This is not authorization to delete a member or retained financial records.
 */
final class DeletionReadiness
{
    public function __construct(private readonly DeletionHold $holds, private readonly DeletionCancellations $cancellations) {}

    public function cancellationsVerified(User $member): bool
    {
        $fresh = User::query()->find($member->id);
        if ($fresh === null || $fresh->is_admin || $fresh->disabled_at === null
            || ! $this->holds->pending($fresh) || ! $this->cancellations->settled($fresh)) {
            return false;
        }

        $subscriptions = Subscription::query()->where('user_id', $fresh->id)->get();
        if ($subscriptions->isEmpty()) {
            return false;
        }

        foreach ($subscriptions as $subscription) {
            // Fail closed on missing evidence, including historical subscriptions
            // that were terminal before the hold. A later review path may clear them.
            $item = OutboxItem::query()->where('kind', DeletionCancellations::KIND)
                ->where('key', DeletionCancellations::KIND.':'.$subscription->public_id)
                ->where('status', 'done')->first();
            if ($item === null || (int) ($item->payload['subscription'] ?? 0) !== $subscription->id) {
                return false;
            }
        }

        return ! ReconciliationItem::query()->where('kind', 'deletion_cancel')
            ->whereIn('provider_ref', $subscriptions->pluck('public_id'))
            ->where('review_status', 'open')->exists();
    }

    /** Financial clearance is necessary but does not permit physical deletion. */
    public function financiallyCleared(User $member): bool
    {
        return $this->cancellationsVerified($member) && FinancialDeletion::reason($member) === null;
    }
}
