<?php

namespace App\Commerce\Invoices;

use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Support\Money;
use App\Services\Audit;
use App\Services\SiteSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * F9 document side (revision 4 §4.9, C1). Issues receipts only: legal invoices stay locked until the
 * jurisdiction review. One document per source (an order, or a subscription period); numbers come from a
 * gapless per-series counter taken in the same transaction. Documents are immutable once issued.
 */
final class Invoices
{
    public const ORDER_KIND = 'commerce.issue_receipt';

    public const PERIOD_KIND = 'commerce.issue_renewal_receipt';

    private const PAID = ['paid', 'fulfilled', 'partially_fulfilled', 'refunded', 'partially_refunded', 'disputed'];

    public function __construct(private readonly SiteSettings $settings) {}

    /** A receipt for a paid one-time order (subscription orders get period receipts). */
    public function issueReceipt(Order $order): Invoice
    {
        if (! in_array($order->status, self::PAID, true) || $order->payment_source === 'none' || ($order->snapshot['product']['kind'] ?? null) === 'subscription') {
            throw new InvalidArgumentException('Only a paid one-time order gets a receipt.');
        }
        $lines = $order->items()->get()->map(fn ($item) => [
            'description' => (string) ($order->snapshot['product']['name'] ?? $item->kind), 'quantity' => $item->quantity,
            'unit_minor' => $item->unit_minor, 'total_minor' => $item->unit_minor * $item->quantity,
        ])->all();
        if ($order->discount_minor > 0) {
            $lines[] = ['description' => 'Discount'.(isset($order->snapshot['promotion']['code']) ? ' ('.$order->snapshot['promotion']['code'].')' : ''),
                'quantity' => 1, 'unit_minor' => -$order->discount_minor, 'total_minor' => -$order->discount_minor];
        }

        return $this->issue('order:'.$order->public_id, $order, null, $lines, Money::of($order->total_minor, $order->currency), $order->tax_minor,
            (string) ($order->tax_snapshot['mode'] ?? 'none'), $order->paid_at ?? now());
    }

    /** A receipt for one verified paid subscription period (queued by the lifecycle; never for a trial). */
    public function issuePeriodReceipt(Subscription $subscription, string $paymentRef, Money $amount, CarbonInterface $start, CarbonInterface $end): Invoice
    {
        $order = $subscription->order()->firstOrFail();
        $plan = (string) ($subscription->price?->product->name ?? ($order->snapshot['product']['name'] ?? 'Subscription'));
        // The order's tax applies to each period at the same rate; scaled when the period amount differs (a plan change).
        $tax = $order->tax_minor === null || $order->total_minor === 0 ? null : (int) round($order->tax_minor * $amount->minor / $order->total_minor);

        return $this->issue('period:'.$subscription->public_id.':'.$start->getTimestamp(), $order, $subscription, [[
            'description' => $plan.' ('.$start->toDateString().' – '.$end->toDateString().')', 'quantity' => 1,
            'unit_minor' => $amount->minor, 'total_minor' => $amount->minor, 'payment_ref' => $paymentRef,
        ]], $amount, $tax, (string) ($order->tax_snapshot['mode'] ?? 'none'), now());
    }

    /**
     * A credit note against an issued receipt, for a refund or correction recorded by the payment ledger
     * (ChatGPT calls this from the refund flow). One per (receipt, refund reference); the total credited never
     * exceeds the receipt; tax in the receipt's proportion; its own gapless series "<prefix>-CN".
     */
    public function issueCreditNote(Invoice $receipt, string $refundRef, Money $amount, string $reason): CreditNote
    {
        if ($refundRef === '' || $amount->minor < 1 || $amount->currency !== $receipt->currency || $receipt->status !== 'issued') {
            throw new InvalidArgumentException('A credit note needs a refund reference and a positive amount in the receipt currency.');
        }

        return DB::transaction(function () use ($receipt, $refundRef, $amount, $reason): CreditNote {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($receipt->id);
            $existing = CreditNote::query()->where('invoice_id', $locked->id)->where('refund_ref', $refundRef)->first();
            if ($existing !== null) {
                return $existing;
            }
            $credited = (int) CreditNote::query()->where('invoice_id', $locked->id)->sum('gross_minor');
            if ($credited + $amount->minor > $locked->gross_minor) {
                throw new InvalidArgumentException('A credit note cannot exceed what is left on the receipt.');
            }
            $series = $locked->series.'-CN';
            $number = $this->nextNumber($series);
            $tax = $locked->tax_minor === null || $locked->gross_minor === 0 ? null : (int) round($locked->tax_minor * $amount->minor / $locked->gross_minor);
            $note = CreditNote::query()->create([
                'series' => $series, 'number' => $number, 'invoice_id' => $locked->id, 'user_id' => $locked->user_id, 'refund_ref' => $refundRef,
                'reason' => mb_substr($reason, 0, 200), 'seller' => $locked->seller, 'buyer_snapshot' => $locked->buyer_snapshot, 'currency' => $amount->currency,
                'gross_minor' => $amount->minor, 'tax_minor' => $tax, 'net_minor' => $amount->minor - ($tax ?? 0), 'issued_at' => now(),
                'retention_until' => $locked->retention_until->toDateString(),
            ]);
            Audit::log('commerce.document.credit_note_issued', $note, ['document' => $note->display_number, 'receipt' => $locked->display_number]);

            return $note;
        }, 3);
    }

    private function nextNumber(string $series): int
    {
        DB::table('commerce_document_series')->insertOrIgnore(['series' => $series, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $last = (int) DB::table('commerce_document_series')->where('series', $series)->lockForUpdate()->value('last_number');
        if (DB::table('commerce_document_series')->where('series', $series)->where('last_number', $last)->update(['last_number' => $last + 1, 'updated_at' => now()]) !== 1) {
            throw new RuntimeException('The document counter moved; try again.');
        }

        return $last + 1;
    }

    /** @param list<array<string, mixed>> $lines */
    private function issue(string $source, Order $order, ?Subscription $subscription, array $lines, Money $gross, ?int $tax, string $treatment, CarbonInterface $at): Invoice
    {
        return DB::transaction(function () use ($source, $order, $subscription, $lines, $gross, $tax, $treatment, $at): Invoice {
            $existing = Invoice::query()->where('kind', 'receipt')->where('source_ref', $source)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }
            $seller = SellerProfile::current() ?? throw new RuntimeException('No seller profile yet; the receipt waits until one exists.');
            $series = $seller->receipt_prefix;
            $number = $this->nextNumber($series);
            $years = max(1, (int) $this->settings->get('commerce_document_retention_years', '5'));
            $invoice = Invoice::query()->create([
                'kind' => 'receipt', 'series' => $series, 'number' => $number, 'order_id' => $order->id, 'subscription_id' => $subscription?->id,
                'user_id' => $order->user_id, 'source_ref' => $source, 'seller_profile_id' => $seller->id, 'seller' => $seller->printable(),
                'buyer_snapshot' => $order->billing_snapshot ?? [], 'lines_snapshot' => $lines, 'currency' => $gross->currency,
                'gross_minor' => $gross->minor, 'tax_minor' => $tax, 'net_minor' => $gross->minor - ($tax ?? 0), 'tax_treatment' => mb_substr($treatment, 0, 12),
                'status' => 'issued', 'issued_at' => $at, 'retention_until' => now()->addYears($years)->endOfYear()->toDateString(),
            ]);
            Audit::log('commerce.document.issued', $invoice, ['document' => $invoice->display_number, 'kind' => 'receipt']);

            return $invoice;
        }, 3);
    }
}
