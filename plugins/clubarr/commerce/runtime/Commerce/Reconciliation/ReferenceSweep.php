<?php

namespace App\Commerce\Reconciliation;

use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Disputes\DisputeEvents;
use App\Commerce\Gateways\DisputeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\SubscriptionGateway;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\PromotionRedemption;
use App\Commerce\Promotions\Promotions;
use App\Commerce\Subscriptions\DeletionCancellations;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\Outbox;
use App\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Per-reference reconciliation (revision 4 §8.1): waiting orders are re-fetched at 10 minutes, 1 hour and
 * then daily for 7 days, settling through SettleCheckout; paid orders of the last 35 days are re-fetched
 * daily; subscriptions are re-fetched when a renewal looks missed. Any difference becomes one open review case and never changes an order or a grant automatically.
 */
final class ReferenceSweep
{
    /** Minutes after creation at which a waiting order is re-fetched. */
    private const PENDING_CHECKPOINTS = [10, 60, 1_440, 2_880, 4_320, 5_760, 7_200, 8_640, 10_080];

    private const PAID_WINDOW_DAYS = 35;

    private const LIMIT = 200;

    public function __construct(private readonly GatewayRegistry $gateways, private readonly SettleCheckout $settle, private readonly SubscriptionLifecycle $lifecycle, private readonly Outbox $outbox) {}

    public function run(): void
    {
        app(DeletionCancellations::class)->reviewFailed(); // R8: cancellations that ran out of retries
        foreach (GatewayAccount::query()->where('enabled', true)->whereIn('gateway', $this->gateways->available())->get() as $account) {
            $this->pending($account);
            $this->latePayments($account);
            if ($this->gateways->get($account->gateway) instanceof SubscriptionGateway && ! ReconciliationRun::query()->where('gateway_account_id', $account->id)
                ->where('scope', 'subscription')->where('status', 'completed')->where('finished_at', '>', now()->subMinutes(55))->exists()) {
                $this->subscriptions($account);
            }
            if ($this->gateways->get($account->gateway) instanceof DisputeGateway && ! ReconciliationRun::query()->where('gateway_account_id', $account->id)
                ->where('scope', 'disputes')->where('status', 'completed')->where('finished_at', '>', now()->subHours(23))->exists()) {
                $this->disputes($account);
            }
            if (! ReconciliationRun::query()->where('gateway_account_id', $account->id)->where('scope', 'payments')->where('status', 'completed')
                ->where('finished_at', '>', now()->subHours(23))->exists()) {
                $this->payments($account);
            }
        }
        $this->consistency();
    }

    private function pending(GatewayAccount $account): void
    {
        $run = $this->start($account, 'pending');
        $counts = ['checked' => 0, 'settled' => 0, 'mismatch' => 0, 'errors' => 0];
        $orders = Order::query()->where('gateway_account_id', $account->id)->whereIn('status', ['pending', 'requires_action'])->whereNotNull('checkout_ref')
            ->where('created_at', '<=', now()->subMinutes(self::PENDING_CHECKPOINTS[0]))->where('created_at', '>=', now()->subDays(7))
            ->orderBy('id')->limit(self::LIMIT)->get();
        foreach ($orders as $order) {
            $age = (int) $order->created_at->diffInMinutes(now());
            $due = count(array_filter(self::PENDING_CHECKPOINTS, fn (int $m) => $m <= $age));
            if (ReconciliationItem::query()->where('order_id', $order->id)->where('kind', 'pending_check')->count() >= $due) {
                continue;
            }
            try {
                $payment = $this->gateways->get($account->gateway)->observePayment($account, (string) $order->checkout_ref);
                $after = $this->settle->settle($order);
            } catch (Throwable $e) {
                report($e);
                $counts['errors']++;

                continue;
            }
            $counts['checked']++;
            $stuck = $payment->status === 'succeeded' && in_array($after, ['pending', 'requires_action'], true);
            $counts[$stuck ? 'mismatch' : 'settled'] += $after !== $order->status || $stuck ? 1 : 0;
            $this->record($run, $order, 'pending_check', $stuck ? 'mismatch' : 'matched', [
                'local_before' => $order->status, 'local_after' => $after, 'provider_status' => $payment->status,
                'provider_amount_minor' => $payment->amount->minor, 'provider_currency' => $payment->amount->currency,
            ], $stuck);
        }
        $this->finish($run, $counts);
    }

    /** Recover a capture that arrived after local expiry without creating a grant or repeating a charge. */
    private function latePayments(GatewayAccount $account): void
    {
        // Terminal settlement uses observePayment for every supported gateway.
        if ($account->environment !== 'sandbox' || ! in_array($account->gateway, ['fake', 'stripe', 'paypal'], true)
            || ReconciliationRun::query()->where('gateway_account_id', $account->id)->where('scope', 'late_sweep')
                ->where('status', 'completed')->where('finished_at', '>', now()->subHours(23))->exists()) {
            return;
        }
        $orders = Order::query()->where('gateway_account_id', $account->id)->where('payment_source', 'gateway')
            ->whereIn('status', ['expired', 'failed'])->whereNotNull('checkout_ref')
            ->where('created_at', '>=', now()->subDays(7))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('commerce_reconciliation_items')
                ->whereColumn('commerce_reconciliation_items.order_id', 'commerce_orders.id')->where('kind', 'late_capture'))
            ->orderBy('id')->limit(self::LIMIT)->get();
        if ($orders->isEmpty()) {
            return;
        }
        $run = $this->start($account, 'late_sweep');
        $counts = ['checked' => 0, 'mismatch' => 0, 'errors' => 0];
        foreach ($orders as $order) {
            try {
                $this->settle->settle($order);
                $counts['checked']++;
                $counts['mismatch'] += (int) ReconciliationItem::query()->where('order_id', $order->id)->where('kind', 'late_capture')->exists();
            } catch (Throwable $e) {
                report($e);
                $counts['errors']++;
            }
        }
        $this->finish($run, $counts);
    }

    private function payments(GatewayAccount $account): void
    {
        $run = $this->start($account, 'payments');
        $counts = ['checked' => 0, 'mismatch' => 0, 'errors' => 0];
        $orders = Order::query()->where('gateway_account_id', $account->id)->whereIn('status', ['paid', 'partially_fulfilled', 'fulfilled'])
            ->whereNotNull('checkout_ref')->where('paid_at', '>=', now()->subDays(self::PAID_WINDOW_DAYS))->orderBy('id')->limit(self::LIMIT * 5)->get();
        foreach ($orders as $order) {
            try {
                $payment = $this->gateways->get($account->gateway)->observePayment($account, (string) $order->checkout_ref);
            } catch (Throwable $e) {
                report($e);
                $counts['errors']++;

                continue;
            }
            $counts['checked']++;
            $differs = $payment->status !== 'succeeded' || $payment->providerRef !== $order->checkout_ref
                || $payment->orderReference !== $order->public_id || $payment->environment !== $account->environment
                || ($account->merchant_ref !== null && $payment->merchantRef !== $account->merchant_ref)
                || $payment->amount->currency !== $order->currency || $payment->amount->minor < $order->total_minor;
            if ($differs && ! ReconciliationItem::query()->where('order_id', $order->id)->where('review_status', 'open')->exists()) {
                $counts['mismatch']++;
                $this->record($run, $order, 'payment_check', 'mismatch', [
                    'local_status' => $order->status, 'provider_status' => $payment->status,
                    'provider_amount_minor' => $payment->amount->minor, 'provider_currency' => $payment->amount->currency,
                ], true);
                Audit::log('commerce.reconciliation.mismatch', $order, ['order' => $order->public_id, 'status' => $payment->status]);
            }
        }
        $this->finish($run, $counts);
    }

    /**
     * Subscriptions whose period has ended without a renewal arriving, and checkouts still pending after an hour,
     * are re-fetched and applied (a missed webhook). A period that stays lapsed for a day while the provider
     * still reports it active or trialing becomes one review case; grants still follow verified periods only.
     */
    private function subscriptions(GatewayAccount $account): void
    {
        $run = $this->start($account, 'subscription');
        $counts = ['checked' => 0, 'mismatch' => 0, 'errors' => 0];
        $due = Subscription::query()->where('gateway_account_id', $account->id)->whereNotNull('provider_subscription_ref')
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('status', ['active', 'trialing', 'past_due'])->where('current_period_end', '<=', now()->subHour()))
                ->orWhere(fn ($q) => $q->where('status', 'pending')->whereBetween('created_at', [now()->subDays(7), now()->subHour()])))
            ->orderBy('id')->limit(self::LIMIT)->get();
        foreach ($due as $subscription) {
            try {
                $this->lifecycle->apply($subscription);
            } catch (Throwable $e) {
                report($e);
                $counts['errors']++;

                continue;
            }
            $counts['checked']++;
            $fresh = $subscription->fresh();
            $lapsed = $fresh !== null && in_array($fresh->status, ['active', 'trialing'], true) && $fresh->current_period_end?->lessThanOrEqualTo(now()->subDay());
            if ($lapsed && ! ReconciliationItem::query()->where('order_id', $fresh->order_id)->where('kind', 'subscription_check')->where('review_status', 'open')->exists()) {
                $counts['mismatch']++;
                ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $fresh->order_id, 'provider_ref' => (string) $fresh->provider_subscription_ref,
                    'kind' => 'subscription_check', 'finding' => 'mismatch', 'review_status' => 'open', 'details' => [
                        'subscription' => $fresh->public_id, 'provider_status' => $fresh->status, 'period_end' => $fresh->current_period_end->toIso8601String(),
                    ]]);
                Audit::log('commerce.reconciliation.subscription_lapsed', $fresh, ['subscription' => $fresh->public_id]);
            }
        }
        $this->finish($run, $counts);
    }

    /**
     * F10-3: local consistency, no provider calls. Paid one-time orders without a receipt are queued again
     * once a seller profile exists (receipts that waited or ran out of retries), and promotion uses still
     * reserved for orders that expired or failed are released. At most hourly; recorded as a run.
     */
    private function consistency(): void
    {
        if (ReconciliationRun::query()->where('scope', 'consistency')->where('finished_at', '>', now()->subMinutes(55))->exists()) {
            return;
        }
        $account = GatewayAccount::query()->orderBy('id')->value('id');
        if ($account === null) {
            return;
        }
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $account, 'kind' => 'reference', 'scope' => 'consistency', 'status' => 'running', 'started_at' => now()]);
        $counts = ['receipts_requeued' => 0, 'promotions_released' => 0];
        if (SellerProfile::current() !== null) {
            $orders = Order::query()->whereIn('status', ['paid', 'fulfilled', 'partially_fulfilled'])->where('payment_source', '!=', 'none')
                ->where('paid_at', '<=', now()->subHour())->whereDoesntHave('documents')->orderBy('id')->limit(self::LIMIT)->get(['id', 'public_id', 'snapshot']);
            foreach ($orders as $order) {
                if (($order->snapshot['product']['kind'] ?? null) === 'subscription') {
                    continue;
                }
                $key = Invoices::ORDER_KIND.':'.$order->public_id;
                $queued = $this->outbox->retry(Invoices::ORDER_KIND, $key) || $this->outbox->add(Invoices::ORDER_KIND, $key, ['order' => $order->public_id]);
                $counts['receipts_requeued'] += (int) $queued;
            }
        }
        $stale = PromotionRedemption::query()->where('status', 'reserved')
            ->whereHas('order', fn ($o) => $o->whereIn('status', ['expired', 'failed']))->limit(self::LIMIT)->get();
        foreach ($stale as $redemption) {
            app(Promotions::class)->release(Order::query()->findOrFail($redemption->order_id));
            $counts['promotions_released']++;
        }
        $this->finish($run, $counts);
    }

    /**
     * §8.1 / Clubarr-dev #46: open disputes (read from the ledger's commerce_disputes, never written here) are
     * fetched fresh daily for 35 days and published through DisputeEvents; the ledger applies them. An open
     * dispute older than that gets one review case, so it stays visible and is never closed silently.
     */
    private function disputes(GatewayAccount $account): void
    {
        if (! Schema::hasTable('commerce_disputes')) {
            return;
        }
        $run = $this->start($account, 'disputes');
        // "unchanged" (fetched, identical snapshot, deduped) is a successful fetch and never an error (Clubarr-dev #49).
        $counts = ['checked' => 0, 'changed' => 0, 'unchanged' => 0, 'stale' => 0, 'errors' => 0];
        $open = DB::table('commerce_disputes')->where('gateway_account_id', $account->id)->whereIn('status', ['needs_response', 'under_review', 'unknown'])
            ->orderBy('id')->limit(self::LIMIT)->get(['id', 'provider_dispute_ref', 'status', 'created_at']);
        foreach ($open as $dispute) {
            if (Carbon::parse($dispute->created_at)->lessThan(now()->subDays(self::PAID_WINDOW_DAYS))) {
                if (! ReconciliationItem::query()->where('kind', 'dispute_stale')->where('provider_ref', $dispute->provider_dispute_ref)->where('review_status', 'open')->exists()) {
                    $counts['stale']++;
                    ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => null, 'provider_ref' => $dispute->provider_dispute_ref, 'kind' => 'dispute_stale',
                        'finding' => 'mismatch', 'review_status' => 'open', 'details' => ['status' => $dispute->status, 'reason' => 'open_after_35_days']]);
                }

                continue;
            }
            try {
                $events = app(DisputeEvents::class);
                $events->refresh($account, (string) $dispute->provider_dispute_ref);
                $counts['checked']++;
                $counts[$events->published ? 'changed' : 'unchanged']++;
            } catch (Throwable $e) {
                report($e);
                $counts['errors']++;
            }
        }
        $this->finish($run, $counts);
    }

    private function start(GatewayAccount $account, string $scope): ReconciliationRun
    {
        return ReconciliationRun::query()->create(['gateway_account_id' => $account->id, 'kind' => 'reference', 'scope' => $scope, 'status' => 'running', 'started_at' => now()]);
    }

    /** @param array<string, int> $counts */
    private function finish(ReconciliationRun $run, array $counts): void
    {
        $run->forceFill(['status' => 'completed', 'counts' => $counts, 'finished_at' => now()])->save();
    }

    /** @param array<string, mixed> $details */
    private function record(ReconciliationRun $run, Order $order, string $kind, string $finding, array $details, bool $review): void
    {
        ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => $order->id, 'provider_ref' => (string) $order->checkout_ref,
            'kind' => $kind, 'finding' => $finding, 'details' => $details, 'review_status' => $review ? 'open' : 'none']);
    }
}
