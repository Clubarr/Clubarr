<?php

namespace App\Commerce;

use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Disputes\DisputeConsequences;
use App\Commerce\Disputes\DisputeEvents;
use App\Commerce\Disputes\DisputeLedger;
use App\Commerce\Fulfilment\FulfilmentDispatcher;
use App\Commerce\Gateways\WebhookEvent;
use App\Commerce\Gateways\WebhookHandlers;
use App\Commerce\Invitations\GiftClaimMailer;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Membership\RefundAccessConsequences;
use App\Commerce\Orders\LegacyMemberAccountProtection;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\SandboxRefunds;
use App\Commerce\Subscriptions\DeletionCancellations;
use App\Commerce\Subscriptions\RenewalReminders;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Console\Commands\CommerceSandboxMatrix;
use App\Console\Commands\ExpireCommerceCapacity;
use App\Console\Commands\ExpireCommerceOrders;
use App\Console\Commands\ReconcileCommerce;
use App\Console\Commands\RunCommerceOutbox;
use App\Console\Commands\SendRenewalReminders;
use App\Services\MemberAccountProtection;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

/** Owns Commerce's single existing webhook and outbox registration. */
final class CommerceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MemberAccountProtection::class, LegacyMemberAccountProtection::class);
        $this->app->singleton(WebhookHandlers::class, fn () => $this->webhooks());
        $this->app->singleton(Outbox::class, fn () => $this->outbox());
    }

    public function boot(): void
    {
        config()->push('inertia.pages.paths', resource_path('js/commerce'));
        if ($this->app->runningInConsole()) {
            $this->commands([
                CommerceSandboxMatrix::class,
                ExpireCommerceCapacity::class,
                ExpireCommerceOrders::class,
                ReconcileCommerce::class,
                RunCommerceOutbox::class,
                SendRenewalReminders::class,
            ]);
        }
    }

    private function webhooks(): WebhookHandlers
    {
        $handlers = new WebhookHandlers;
        // Gateway payment webhooks settle the order from a fresh provider fetch (revision 4 §6.2).
        $settleFromWebhook = function (WebhookEvent $event): void {
            // FakeGateway sends data.ref; Stripe sends the Checkout Session as data.object.
            $payload = $event->payload;
            $ref = $payload['data']['ref']                                                                   // FakeGateway
                ?? (($payload['data']['object']['object'] ?? null) === 'checkout.session' ? ($payload['data']['object']['id'] ?? null) : null) // Stripe
                ?? $payload['resource']['supplementary_data']['related_ids']['order_id']                        // PayPal capture events
                ?? (str_starts_with((string) ($payload['event_type'] ?? ''), 'CHECKOUT.ORDER.') ? ($payload['resource']['id'] ?? null) : null); // PayPal order events
            $order = is_string($ref) ? Order::query()->where('checkout_ref', $ref)->where('gateway_account_id', $event->gateway_account_id)->first() : null;
            if ($order !== null) {
                app(SettleCheckout::class)->settle($order);
            }
        };
        // Subscriptions apply the provider's fresh state (F5); the payload only says which subscription changed.
        $subscriptionFromWebhook = function (WebhookEvent $event): void {
            $object = $event->payload['data']['object'] ?? [];
            $resource = $event->payload['resource'] ?? [];
            $type = (string) ($event->payload['event_type'] ?? '');
            $ref = str_starts_with($type, 'BILLING.SUBSCRIPTION.') ? ($resource['id'] ?? null)                // PayPal
                : ($type === 'PAYMENT.SALE.COMPLETED' ? ($resource['billing_agreement_id'] ?? null) : null);
            $ref ??= match ($object['object'] ?? null) {
                'subscription' => $object['id'] ?? null,
                'invoice' => $object['subscription'] ?? ($object['parent']['subscription_details']['subscription'] ?? null),
                'checkout.session' => $object['id'] ?? null,
                default => null,
            };
            $subscription = is_string($ref) ? Subscription::query()->where('gateway_account_id', $event->gateway_account_id)
                ->where('provider_subscription_ref', $ref)->first() : null;
            if ($subscription === null && is_string($object['subscription'] ?? null) && ($object['object'] ?? null) === 'checkout.session') {
                $subscription = Subscription::query()->where('gateway_account_id', $event->gateway_account_id)->where('provider_subscription_ref', $object['subscription'])->first();
            }
            if ($subscription !== null) {
                app(SubscriptionLifecycle::class)->apply($subscription);
            }
        };
        // Disputes (Clubarr-dev #46): the event only names the dispute; the state is fetched fresh and published by DisputeEvents.
        $disputeFromWebhook = function (WebhookEvent $event): void {
            $object = $event->payload['data']['object'] ?? [];
            $ref = ($object['object'] ?? null) === 'dispute' ? ($object['id'] ?? null) : ($event->payload['resource']['dispute_id'] ?? null);
            if (is_string($ref) && $ref !== '') {
                app(DisputeEvents::class)->refresh($event->account, $ref);
            }
        };
        foreach (['charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed', 'charge.dispute.funds_withdrawn', 'charge.dispute.funds_reinstated',
            'CUSTOMER.DISPUTE.CREATED', 'CUSTOMER.DISPUTE.UPDATED', 'CUSTOMER.DISPUTE.RESOLVED'] as $type) {
            $handlers->register($type, $disputeFromWebhook);
        }
        foreach (['customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'invoice.paid', 'invoice.payment_failed',
            'BILLING.SUBSCRIPTION.ACTIVATED', 'BILLING.SUBSCRIPTION.UPDATED', 'BILLING.SUBSCRIPTION.CANCELLED', 'BILLING.SUBSCRIPTION.SUSPENDED',
            'BILLING.SUBSCRIPTION.EXPIRED', 'BILLING.SUBSCRIPTION.PAYMENT.FAILED', 'PAYMENT.SALE.COMPLETED'] as $type) {
            $handlers->register($type, $subscriptionFromWebhook);
        }
        foreach (['payment.succeeded', 'payment.failed', 'payment.canceled', 'checkout.session.completed', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed', 'checkout.session.expired',
            'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED'] as $type) {
            $handlers->register($type, $settleFromWebhook);
        }

        return $handlers;
    }

    private function outbox(): Outbox
    {
        $outbox = new Outbox;
        $outbox->handle(DisputeConsequences::KIND,
            fn (array $payload) => app(DisputeConsequences::class)->apply((int) $payload['dispute'], (int) $payload['revision']));
        $outbox->handle(DisputeEvents::CHANGED,
            fn (array $payload) => app(DisputeLedger::class)->ingest($payload));

        // F8 gift claim mail, durable and retried (GiftClaimMailer).
        $outbox->handle(RenewalReminders::KIND,
            fn (array $payload) => app(RenewalReminders::class)->deliver((int) $payload['subscription'], (int) $payload['period_end']));
        $outbox->handle(DeletionCancellations::KIND,
            fn (array $payload) => app(DeletionCancellations::class)->handle((int) $payload['subscription']));
        $outbox->handle(RefundAccessConsequences::KIND,
            fn (array $payload) => app(RefundAccessConsequences::class)->apply((int) $payload['refund']));
        $outbox->handle(SandboxRefunds::NOTE_KIND,
            fn (array $payload) => app(SandboxRefunds::class)->issueCreditNote((int) $payload['refund']));
        $outbox->handle(Invoices::ORDER_KIND, function (array $payload): void {
            app(Invoices::class)->issueReceipt(Order::query()->where('public_id', $payload['order'])->firstOrFail());
        });
        $outbox->handle(Invoices::PERIOD_KIND, function (array $payload): void {
            app(Invoices::class)->issuePeriodReceipt(Subscription::query()->findOrFail($payload['subscription']), (string) $payload['payment_ref'],
                Money::of((int) $payload['amount_minor'], (string) $payload['currency']), Carbon::parse($payload['period_start']), Carbon::parse($payload['period_end']));
        });
        $outbox->handle('commerce.gift_claim_mail', fn (array $payload) => app(GiftClaimMailer::class)->deliver((int) $payload['invitation']));
        $outbox->handle('commerce.fulfil', fn (array $payload) => app(FulfilmentDispatcher::class)->run((string) $payload['order']));

        return $outbox;
    }
}
