<?php

namespace App\Commerce\Fulfilment;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Checkout\HostedSandboxPolicy;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderItem;
use App\Commerce\Support\DomainEvents;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Verifies the pinned sandbox payment before dispatching one immutable purchased item. */
final class FulfilmentDispatcher
{
    public function __construct(
        private readonly FulfilmentRegistry $handlers,
        private readonly GatewayRegistry $gateways,
        private readonly CapacityReservations $capacity,
        private readonly DomainEvents $events,
    ) {}

    public function run(string $publicId): void
    {
        $candidate = Order::query()->where('public_id', $publicId)->firstOrFail();
        if ($candidate->status === 'fulfilled') {
            return;
        }
        $account = $candidate->gatewayAccount;
        $hosted = HostedSandboxPolicy::hosted($candidate);
        if ($candidate->status !== 'paid' || $candidate->paid_at === null || $candidate->user_id === null
            || $candidate->payment_source !== 'gateway' || $candidate->checkout_ref === null || $candidate->legal_hold
            || $account === null || ($hosted ? ! in_array($account->gateway, ['stripe', 'paypal'], true) : $account->gateway !== 'fake') || $account->environment !== 'sandbox') {
            throw new InvalidArgumentException('This order is not a settled sandbox purchase eligible for delivery.');
        }

        // Only a pinned, explicitly designated sandbox member may receive a local extension.
        if ($hosted) {
            if (! HostedSandboxPolicy::memberAllowed($candidate->buyer)) {
                throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
            }
            HostedSandboxPolicy::assertOrder($candidate);
        }
        $payment = $this->gateways->get($account->gateway)->fetchPayment($account, $candidate->checkout_ref);
        if ($hosted && ! HostedSandboxPolicy::matches($candidate, $payment)) {
            throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
        }
        if ($payment->status !== 'succeeded' || $payment->environment !== 'sandbox'
            || $payment->providerRef !== $candidate->checkout_ref || $payment->orderReference !== $candidate->public_id
            || ($account->merchant_ref !== null && $payment->merchantRef !== $account->merchant_ref)
            || $payment->amount->currency !== $candidate->currency || $payment->amount->minor < $candidate->total_minor) {
            throw new InvalidArgumentException('The settled sandbox payment could not be verified.');
        }

        $failure = DB::transaction(function () use ($candidate, $hosted, $payment): ?string {
            $enabled = DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value');
            if ($enabled !== '1') {
                throw new InvalidArgumentException('Commerce fulfilment is unavailable.');
            }
            $member = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
            $order = Order::query()->lockForUpdate()->findOrFail($candidate->id);
            if ($order->status === 'fulfilled') {
                return null;
            }
            if ($order->status !== 'paid' || $order->paid_at === null || $order->user_id !== $member->id
                || $order->gateway_account_id !== $candidate->gateway_account_id || $order->checkout_ref !== $candidate->checkout_ref
                || $order->legal_hold) {
                throw new InvalidArgumentException('The order changed before delivery.');
            }
            if ($hosted && (! HostedSandboxPolicy::memberAllowed($member)
                || ! HostedSandboxPolicy::matches($order, $payment)
                || ! in_array($order->gatewayAccount->gateway, ['stripe', 'paypal'], true) || $order->gatewayAccount->environment !== 'sandbox'
                || $order->gatewayAccount->merchant_ref !== $payment->merchantRef
                || ! DB::table('commerce_payments')->where('order_id', $order->id)
                    ->where('gateway_account_id', $order->gateway_account_id)->where('provider_payment_ref', $order->checkout_ref)
                    ->where('status', 'succeeded')->where('amount_minor', $order->total_minor)->where('currency', $order->currency)->exists())) {
                throw new InvalidArgumentException(HostedSandboxPolicy::REFUSAL);
            }
            $items = $order->items()->lockForUpdate()->get();
            if ($items->count() !== 1) {
                throw new InvalidArgumentException('Only single-item sandbox orders are supported.');
            }
            $item = $items->firstOrFail();
            $handler = $this->handlers->handler($item->kind);
            if ($handler === null) {
                return $this->review($order, $item, 'unsupported_product');
            }
            if (! $handler->capable()) {
                throw new InvalidArgumentException('Sandbox fulfilment is disabled.');
            }
            if ($item->fulfilment_status === 'fulfilled') {
                throw new InvalidArgumentException('Order and item status require reconciliation.');
            }
            if (($order->snapshot['product']['kind'] ?? null) !== $item->kind
                || ($order->snapshot['price']['public_id'] ?? null) !== $item->price->public_id) {
                return $this->review($order, $item, 'inconsistent_purchase');
            }

            // The savepoint rolls back a partially written grant on a review outcome.
            // Order/item state is owned by the dispatcher, never the product handler.
            try {
                DB::transaction(function () use ($handler, $item, $order, $member): void {
                    if (! $this->capacity->convert($item)) {
                        throw new FulfilmentReview('capacity_unavailable');
                    }
                    $order->setRelation('buyer', $member);
                    $item->setRelation('order', $order);
                    $handler->fulfil($item);
                });
            } catch (FulfilmentReview $e) {
                if ($e->getMessage() === 'capacity_unavailable') {
                    $order->update(['status' => 'capacity_review']);
                }

                return $this->review($order, $item, $e->getMessage());
            }

            $item->update(['fulfilment_status' => 'fulfilled', 'fulfilment_error' => null, 'attempts' => min(32767, $item->attempts + 1)]);
            $order->update(['status' => 'fulfilled', 'fulfilled_at' => now()]);
            $this->events->record('commerce.fulfilled', $order, ['order' => $order->public_id, 'order_item' => $item->id, 'status' => 'fulfilled']);

            return null;
        }, 3);

        if ($failure !== null) {
            throw new InvalidArgumentException($failure);
        }
    }

    private function review(Order $order, OrderItem $item, string $reason): string
    {
        $changed = $item->fulfilment_status !== 'fulfilment_failed' || $item->fulfilment_error !== $reason;
        $item->update([
            'fulfilment_status' => 'fulfilment_failed', 'fulfilment_error' => $reason,
            'attempts' => min(32767, $item->attempts + 1),
        ]);
        if ($changed) {
            $this->events->record('commerce.fulfilment_failed', $order, [
                'order' => $order->public_id, 'order_item' => $item->id, 'status' => 'fulfilment_failed',
            ]);
        }

        return 'Sandbox delivery needs review: '.$reason;
    }
}
