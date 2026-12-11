<?php

namespace App\Commerce\Checkout;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\PaymentLedger;
use App\Commerce\Promotions\Promotions;
use App\Commerce\Support\DomainEvents;
use App\Commerce\Support\Outbox;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Settles a gateway order from a fresh provider fetch, never from a webhook payload or the browser
 * (revision 4 §3.2). Idempotent: the status changes with a conditional update, so a second run does nothing.
 * Paid orders get capacity converted in the same transaction and a "commerce.fulfil" outbox item; grants
 * (entitlements, credits, invitations) are written by the fulfilment handler of F2/F7, never here.
 */
final class SettleCheckout
{
    private const SETTLEABLE = ['pending', 'requires_action'];

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly CapacityReservations $capacity,
        private readonly DomainEvents $events,
        private readonly Outbox $outbox,
    ) {}

    public function settle(Order $order): string
    {
        if (! in_array($order->status, self::SETTLEABLE, true) || $order->payment_source !== 'gateway' || $order->checkout_ref === null) {
            return $order->status;
        }
        $account = $order->gatewayAccount;
        if (HostedSandboxPolicy::hosted($order)) {
            HostedSandboxPolicy::assertOrder($order);
        }
        $payment = $this->gateways->get($account->gateway)->fetchPayment($account, $order->checkout_ref);

        if (HostedSandboxPolicy::hosted($order) && ! HostedSandboxPolicy::matches($order, $payment)) {
            Audit::log('commerce.order.payment_mismatch', $order, ['order' => $order->public_id]);
            throw new \InvalidArgumentException('Cannot settle a hosted sandbox payment with a mismatched identity.');
        }

        $matches = $payment->orderReference === $order->public_id && $payment->environment === $account->environment
            && ($account->merchant_ref === null || $payment->merchantRef === $account->merchant_ref)
            && $payment->amount->currency === $order->currency && $payment->amount->minor >= $order->total_minor;

        if ($payment->status === 'succeeded' && ! $matches) {
            Audit::log('commerce.order.payment_mismatch', $order, ['order' => $order->public_id, 'currency' => $payment->amount->currency, 'amount_minor' => $payment->amount->minor]);

            return $order->status;
        }

        return match ($payment->status) {
            'succeeded' => $this->paid($order, $payment),
            'failed', 'canceled' => $this->failed($order),
            default => $order->status,
        };
    }

    private function paid(Order $order, PaymentSnapshot $payment): string
    {
        return DB::transaction(function () use ($order, $payment): string {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, self::SETTLEABLE, true)) {
                return $order->status;
            }
            // The payment remains a financial fact even if capacity cannot be converted.
            $account = $order->gatewayAccount;
            $hosted = HostedSandboxPolicy::hosted($order);
            if ($hosted && ($account->gateway !== 'stripe' || $account->environment !== 'sandbox'
                || $account->merchant_ref !== $payment->merchantRef || ! HostedSandboxPolicy::matches($order, $payment))) {
                throw new \InvalidArgumentException('Cannot settle a hosted sandbox payment after an account identity change.');
            }
            if ($hosted || $account->gateway === 'fake' || ($account->environment === 'sandbox'
                && in_array($account->gateway, ['stripe', 'paypal'], true)
                && $account->merchant_ref !== null && $account->merchant_ref !== ''
                && $payment->transactionRefs !== [] && $payment->amount->minor === $order->total_minor)) {
                app(PaymentLedger::class)->recordCapture($order, $payment);
            }
            foreach ($order->items as $item) {
                if (! $this->capacity->convert($item)) {
                    $this->transition($order, 'capacity_review');
                    Audit::log('commerce.order.capacity_review', $order, ['order' => $order->public_id]);

                    return 'capacity_review';
                }
            }
            $this->transition($order, 'paid', ['paid_at' => now()]);
            app(Promotions::class)->redeem($order);
            $this->events->record('commerce.order_paid', $order, ['order' => $order->public_id, 'amount_minor' => $order->total_minor, 'currency' => $order->currency, 'status' => 'paid']);
            $this->outbox->add('commerce.fulfil', 'commerce.fulfil:'.$order->public_id, ['order' => $order->public_id]);
            if (($order->snapshot['product']['kind'] ?? null) !== 'subscription') {
                $this->outbox->add(Invoices::ORDER_KIND, Invoices::ORDER_KIND.':'.$order->public_id, ['order' => $order->public_id]); // F9 receipt
            }

            return 'paid';
        }, 3);
    }

    private function failed(Order $order): string
    {
        return DB::transaction(function () use ($order): string {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, self::SETTLEABLE, true)) {
                return $order->status;
            }
            $this->transition($order, 'failed');
            app(Promotions::class)->release($order);
            foreach ($order->items as $item) {
                $this->capacity->release($item);
            }
            $this->events->record('commerce.order_failed', $order, ['order' => $order->public_id, 'status' => 'failed']);

            return 'failed';
        }, 3);
    }

    /** @param  array<string, mixed>  $extra */
    private function transition(Order $order, string $status, array $extra = []): void
    {
        $changed = Order::query()->whereKey($order->id)->whereIn('status', self::SETTLEABLE)->update(['status' => $status, 'updated_at' => now()] + $extra);
        if ($changed !== 1) {
            throw new \LogicException('The order changed while settling.');
        }
    }
}
