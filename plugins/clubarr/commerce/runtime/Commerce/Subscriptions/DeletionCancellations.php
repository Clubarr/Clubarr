<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\Outbox;
use App\Commerce\Support\OutboxItem;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * R8 (revision 4 §4.17), gateway side. When a member is being deleted, every open subscription is cancelled
 * now at the provider through the outbox and verified with a fresh fetch (no future charge). settled() tells
 * the deletion flow when it may proceed; a cancellation that cannot be verified within the outbox retry
 * budget becomes an admin-only "deletion_cancel" review case, and the deletion keeps waiting.
 */
final class DeletionCancellations
{
    public const KIND = 'commerce.subscription_deletion_cancel';

    private const FINAL = ['canceled', 'expired'];

    public function __construct(private readonly Outbox $outbox, private readonly SubscriptionLifecycle $lifecycle) {}

    /** Queues a cancellation per open subscription; returns how many were newly queued. */
    public function request(User $member): int
    {
        $added = 0;
        foreach ($this->open($member)->get() as $subscription) {
            $added += (int) DB::transaction(fn () => $this->outbox->add(self::KIND, self::KIND.':'.$subscription->public_id, ['subscription' => $subscription->id]));
        }
        if ($added > 0) {
            Audit::log('commerce.subscription.deletion_cancel_requested', $member, ['subscriptions' => $added]);
        }

        return $added;
    }

    /** True when the member has no subscription that could still charge them. */
    public function settled(User $member): bool
    {
        return ! $this->open($member)->exists();
    }

    /** Outbox handler: cancel now, then verify with a fresh fetch; throws (retry) until verified. */
    public function handle(int $subscriptionId): void
    {
        $subscription = Subscription::query()->find($subscriptionId);
        if ($subscription === null) {
            return;
        }
        if (! in_array($subscription->status, self::FINAL, true)) {
            if ($subscription->status === 'pending') {
                $this->lifecycle->apply($subscription); // an unfinished checkout: wait until the provider expires or completes it
                $subscription = $subscription->fresh();
            }
            if ($subscription !== null && ! in_array($subscription->status, ['pending', ...self::FINAL], true)) {
                $this->lifecycle->cancel($subscription, atPeriodEnd: false);
            }
        }
        $subscription = $subscription?->fresh();
        if ($subscription !== null) {
            $this->lifecycle->apply($subscription);
            $subscription = $subscription->fresh();
        }
        if ($subscription !== null && ! in_array($subscription->status, self::FINAL, true)) {
            throw new RuntimeException('The cancellation is not verified yet (provider status '.$subscription->status.').');
        }
        if ($subscription !== null) {
            Audit::log('commerce.subscription.deletion_cancel_verified', $subscription, ['subscription' => $subscription->public_id]);
        }
    }

    /** Opens one review case per cancellation that ran out of retries (called by the reconciliation sweep). */
    public function reviewFailed(): int
    {
        $opened = 0;
        $failed = OutboxItem::query()->where('kind', self::KIND)->where('status', 'failed')->get();
        foreach ($failed as $item) {
            $subscription = Subscription::query()->find((int) ($item->payload['subscription'] ?? 0));
            if ($subscription === null || in_array($subscription->status, self::FINAL, true)
                || ReconciliationItem::query()->where('kind', 'deletion_cancel')->where('provider_ref', $subscription->public_id)->where('review_status', 'open')->exists()) {
                continue;
            }
            $run = ReconciliationRun::query()->create(['gateway_account_id' => $subscription->gateway_account_id, 'kind' => 'lifecycle', 'scope' => 'subscription',
                'status' => 'completed', 'counts' => ['mismatch' => 1], 'started_at' => now(), 'finished_at' => now()]);
            ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $subscription->order_id, 'provider_ref' => $subscription->public_id,
                'kind' => 'deletion_cancel', 'finding' => 'mismatch', 'review_status' => 'open', 'details' => [
                    'subscription' => $subscription->public_id, 'provider_subscription' => $subscription->provider_subscription_ref,
                    'provider_status' => $subscription->status, 'reason' => 'cancellation_not_verified',
                ]]);
            Audit::log('commerce.subscription.deletion_cancel_review', $subscription, ['subscription' => $subscription->public_id]);
            $opened++;
        }

        return $opened;
    }

    /** @return Builder<Subscription> */
    private function open(User $member)
    {
        return Subscription::query()->where('user_id', $member->id)->whereNotIn('status', self::FINAL);
    }
}
