<?php

namespace App\Commerce\Orders;

use App\Commerce\Reconciliation\ReconciliationItem;

/**
 * What a member sees for an order: payment and delivery kept apart, in plain words.
 * Read-only presentation; it never changes an order.
 */
final class OrderStatusView
{
    private const STATES = [
        'pending' => 'awaiting_payment', 'requires_action' => 'awaiting_payment',
        'paid' => 'processing', 'partially_fulfilled' => 'processing',
        'fulfilled' => 'fulfilled', 'fulfilled_without_payment' => 'fulfilled',
        'failed' => 'failed', 'expired' => 'expired',
        'capacity_review' => 'attention', 'disputed' => 'attention',
        'refunded' => 'refunded', 'partially_refunded' => 'refunded',
    ];

    private const TERMINAL = ['fulfilled', 'failed', 'expired', 'refunded', 'attention'];

    /** @return array{state: string, label: string, detail: string, tone: string, terminal: bool} */
    public static function for(Order $order): array
    {
        $state = self::STATES[$order->status] ?? 'attention';
        if ($state === 'processing' && $order->items()->where('fulfilment_status', 'fulfilment_failed')->exists()) {
            $state = 'attention';
        }
        if (in_array($state, ['expired', 'failed'], true) && ReconciliationItem::query()
            ->where('order_id', $order->id)->where('kind', 'late_capture')->where('review_status', 'open')->exists()) {
            $state = 'attention';
        }
        [$label, $detail, $tone] = match ($state) {
            'awaiting_payment' => [__('Waiting for payment'), __('The payment has not been confirmed yet.'), 'info'],
            'processing' => [__('Payment received'), __('Your purchase is being delivered.'), 'info'],
            'fulfilled' => [__('Delivered'), __('Your purchase is ready.'), 'ok'],
            'failed' => [__('Payment failed'), __('The payment did not go through.'), 'fail'],
            'expired' => [__('Expired'), __('The checkout was not completed in time.'), 'fail'],
            'refunded' => [__('Refunded'), __('The payment was refunded.'), 'info'],
            default => [__('Needs attention'), __('Staff have been notified and will follow up.'), 'warn'],
        };

        return ['state' => $state, 'label' => $label, 'detail' => $detail, 'tone' => $tone, 'terminal' => in_array($state, self::TERMINAL, true)];
    }
}
