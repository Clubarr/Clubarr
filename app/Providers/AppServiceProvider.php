<?php

namespace App\Providers;

use App\Automation\Catalogue;
use App\Automation\Registry;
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
use App\Commerce\Orders\Order;
use App\Commerce\Payments\SandboxRefunds;
use App\Commerce\Subscriptions\DeletionCancellations;
use App\Commerce\Subscriptions\RenewalReminders;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Http\Middleware\ApplySiteLocale;
use App\MediaServers\DriverFactory;
use App\Models\ApiKey;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Services\Health\Heartbeats;
use App\Services\Jobs\JobHistory;
use App\Services\LoginGuard;
use App\Services\MailLog;
use App\Services\SetupState;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use App\Support\Languages;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SiteSettings::class);
        $this->app->singleton(WebhookHandlers::class);
        $this->app->singleton(Outbox::class);
        $this->app->singleton(SetupState::class);
        $this->app->singleton(DriverFactory::class);
        $this->app->singleton(Registry::class, fn ($app) => new Registry([...array_map(fn (string $node) => $app->make($node), Catalogue::nodes()), ...$app->make(Extensions::class)->nodes()]));
    }

    public function boot(): void
    {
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
            app(WebhookHandlers::class)->register($type, $disputeFromWebhook);
        }
        foreach (['customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'invoice.paid', 'invoice.payment_failed',
            'BILLING.SUBSCRIPTION.ACTIVATED', 'BILLING.SUBSCRIPTION.UPDATED', 'BILLING.SUBSCRIPTION.CANCELLED', 'BILLING.SUBSCRIPTION.SUSPENDED',
            'BILLING.SUBSCRIPTION.EXPIRED', 'BILLING.SUBSCRIPTION.PAYMENT.FAILED', 'PAYMENT.SALE.COMPLETED'] as $type) {
            app(WebhookHandlers::class)->register($type, $subscriptionFromWebhook);
        }
        foreach (['payment.succeeded', 'payment.failed', 'payment.canceled', 'checkout.session.completed', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed', 'checkout.session.expired',
            'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED'] as $type) {
            app(WebhookHandlers::class)->register($type, $settleFromWebhook);
        }

        app(Outbox::class)->handle(DisputeConsequences::KIND,
            fn (array $payload) => app(DisputeConsequences::class)->apply((int) $payload['dispute'], (int) $payload['revision']));
        app(Outbox::class)->handle(DisputeEvents::CHANGED,
            fn (array $payload) => app(DisputeLedger::class)->ingest($payload));

        // F8 gift claim mail, durable and retried (GiftClaimMailer).
        app(Outbox::class)->handle(RenewalReminders::KIND,
            fn (array $payload) => app(RenewalReminders::class)->deliver((int) $payload['subscription'], (int) $payload['period_end']));
        app(Outbox::class)->handle(DeletionCancellations::KIND,
            fn (array $payload) => app(DeletionCancellations::class)->handle((int) $payload['subscription']));
        app(Outbox::class)->handle(RefundAccessConsequences::KIND,
            fn (array $payload) => app(RefundAccessConsequences::class)->apply((int) $payload['refund']));
        app(Outbox::class)->handle(SandboxRefunds::NOTE_KIND,
            fn (array $payload) => app(SandboxRefunds::class)->issueCreditNote((int) $payload['refund']));
        app(Outbox::class)->handle(Invoices::ORDER_KIND, function (array $payload): void {
            app(Invoices::class)->issueReceipt(Order::query()->where('public_id', $payload['order'])->firstOrFail());
        });
        app(Outbox::class)->handle(Invoices::PERIOD_KIND, function (array $payload): void {
            app(Invoices::class)->issuePeriodReceipt(Subscription::query()->findOrFail($payload['subscription']), (string) $payload['payment_ref'],
                Money::of((int) $payload['amount_minor'], (string) $payload['currency']), Carbon::parse($payload['period_start']), Carbon::parse($payload['period_end']));
        });
        app(Outbox::class)->handle('commerce.gift_claim_mail', fn (array $payload) => app(GiftClaimMailer::class)->deliver((int) $payload['invitation']));
        app(Outbox::class)->handle('commerce.fulfil', fn (array $payload) => app(FulfilmentDispatcher::class)->run((string) $payload['order']));

        // /up (the container's health check) fails when the database can't be read, not only when PHP runs.
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));
        // Heartbeats for system health: each queue worker on every loop, the scheduler when a task starts.
        Event::listen(Looping::class, fn (Looping $event) => Heartbeats::beat('queue:'.$event->queue));
        Event::listen(ScheduledTaskStarting::class, fn () => Heartbeats::beat('scheduler'));
        // The job manager's history (job_runs): name, queue, timings and outcome of every queued job.
        Event::listen(JobProcessing::class, [JobHistory::class, 'processing']);
        Event::listen(JobProcessed::class, [JobHistory::class, 'processed']);
        Event::listen(JobExceptionOccurred::class, [JobHistory::class, 'exception']);
        Event::listen(JobFailed::class, [JobHistory::class, 'failed']);
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        $this->app->booted(function () {
            app(SiteMail::class)->apply();
            // Mails and messages from scheduled commands use the site's language too (web requests: ApplySiteLocale).
            if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
                $this->applySiteLocale();
            }
        });
        // The queue worker runs for long: each job gets the current settings, mail set-up and language.
        Queue::before(function () {
            app(SiteSettings::class)->refresh();
            app(SiteMail::class)->apply();
            $this->applySiteLocale();
        });
        Queue::failing(function (JobFailed $event): void {
            if ($event->exception instanceof TransportExceptionInterface) {
                MailLog::deliveryFailed(exhausted: true);
            }
        });

        // The API: per key presented (or none) and per IP, so guessing keys is slow too.
        // A key may have its own limit (API keys page); otherwise 60 a minute. The per-IP limit
        // (for guessing keys) rises with a valid key's own limit, so a higher limit really applies.
        RateLimiter::for('clubarr-api', function (Request $request) {
            $perKey = max(1, min(6000, (int) (ApiKey::forRequest($request)->rate_limit ?? 60)));

            return [
                Limit::perMinute($perKey)->by('key:'.hash('sha256', (string) $request->bearerToken())),
                Limit::perMinute(max(120, $perKey))->by('ip:'.$request->ip()),
            ];
        });
        RateLimiter::for('clubarr-api-write', fn (Request $request) => Limit::perHour(100)->by('key:'.hash('sha256', (string) $request->bearerToken())));

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                LoginGuard::signedIn($event->user);
            }
        });
        Event::listen(MessageSent::class, fn (MessageSent $event) => app(MailLog::class)->record($event));
        // Only the email is used; what was typed as the password never leaves the event.
        Event::listen(Failed::class, fn (Failed $event) => LoginGuard::failed((string) ($event->credentials['email'] ?? ''), $event->user instanceof User ? $event->user : null));
    }

    private function applySiteLocale(): void
    {
        app()->setLocale(Languages::site());
    }
}
