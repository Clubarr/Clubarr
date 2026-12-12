<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Services\Audit;

/** Q3: a plan change that failed or is uncertain becomes one open review case (deduplicated per change, no secrets). */
final class PlanChangeReview
{
    public const REASONS = ['provider_error', 'provider_terms_mismatch', 'renewal_at_old_terms', 'uncertain'];

    public static function open(SubscriptionChange $change, Subscription $subscription, string $reason): void
    {
        Audit::log('commerce.subscription.change_review', $subscription, ['subscription' => $subscription->public_id, 'change' => $change->public_id, 'reason' => $reason]);
        if (ReconciliationItem::query()->where('kind', 'plan_change_failed')->where('provider_ref', $change->public_id)->where('review_status', 'open')->exists()) {
            return;
        }
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $subscription->gateway_account_id, 'kind' => 'lifecycle', 'scope' => 'subscription',
            'status' => 'completed', 'counts' => ['mismatch' => 1], 'started_at' => now(), 'finished_at' => now()]);
        ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $subscription->order_id, 'provider_ref' => $change->public_id,
            'kind' => 'plan_change_failed', 'finding' => 'mismatch', 'review_status' => 'open', 'details' => [
                'subscription' => $subscription->public_id, 'change' => $change->public_id, 'reason' => $reason,
                'provider_subscription' => $subscription->provider_subscription_ref, 'provider_change' => $change->provider_change_ref,
            ]]);
    }
}
