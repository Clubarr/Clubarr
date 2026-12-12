<?php

namespace App\Commerce\Disputes;

use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** F9: retain verified sandbox dispute observations. Status alone never moves money or changes access. */
final class DisputeLedger
{
    /** @param array<string, mixed> $payload */
    public function ingest(array $payload): void
    {
        $accountRef = $payload['account'] ?? null;
        $ref = $payload['dispute'] ?? null;
        $status = $payload['status'] ?? null;
        $amount = $payload['amount_minor'] ?? null;
        $currency = $payload['currency'] ?? null;
        $fingerprint = $payload['fingerprint'] ?? null;
        $reason = $payload['reason'] ?? null;
        $orderRef = $payload['order'] ?? null;
        $rawRefs = $payload['payment_refs'] ?? null;
        if (! is_string($accountRef) || ! is_string($ref) || $ref === '' || strlen($ref) > 190
            || ! is_string($status) || ! in_array($status, DisputeSnapshot::STATUSES, true)
            || ! is_int($amount) || $amount < 1 || ! is_string($currency)
            || ! is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/', $fingerprint) !== 1
            || ($reason !== null && (! is_string($reason) || strlen($reason) > 100))
            || ($orderRef !== null && (! is_string($orderRef) || strlen($orderRef) > 190))
            || ! is_array($rawRefs) || ! array_is_list($rawRefs) || count($rawRefs) > 100) {
            throw new InvalidArgumentException('Invalid dispute observation.');
        }
        $money = Money::of($amount, $currency);
        $due = $this->date($payload['response_due_at'] ?? null);
        $updated = $this->date($payload['provider_updated_at'] ?? null);
        $refs = [];
        foreach ($rawRefs as $raw) {
            if (! is_array($raw) || ! is_string($raw['type'] ?? null) || ! is_string($raw['ref'] ?? null)) {
                throw new InvalidArgumentException('Invalid dispute payment reference.');
            }
            $refs[] = new TransactionRef($raw['type'], $raw['ref']);
        }

        DB::transaction(function () use ($payload, $accountRef, $ref, $status, $money, $fingerprint, $reason, $orderRef, $refs, $due, $updated): void {
            $account = GatewayAccount::query()->where('public_id', $accountRef)->lockForUpdate()->firstOrFail();
            if ($account->environment !== 'sandbox' || ! in_array($account->gateway, ['stripe', 'paypal'], true)
                || ! array_key_exists('merchant', $payload) || $payload['merchant'] !== $account->merchant_ref) {
                throw new InvalidArgumentException('Dispute account identity mismatch.');
            }
            $snapshot = new DisputeSnapshot($ref, $status, $money, $reason, $due, $updated, $refs, $orderRef, $account->environment);
            if (! hash_equals($snapshot->fingerprint($account->id), $fingerprint)) {
                throw new InvalidArgumentException('Dispute observation identity mismatch.');
            }
            $row = DB::table('commerce_disputes')->where('gateway_account_id', $account->id)
                ->where('provider_dispute_ref', $ref)->lockForUpdate()->first();
            if ($row !== null) {
                if ($row->fingerprint === $fingerprint) {
                    return;
                }
                $previous = $row->provider_updated_at === null ? null : Carbon::parse($row->provider_updated_at);
                if ($previous !== null && $updated !== null && $updated->lt($previous)) {
                    return;
                }
                if ($previous === null || $updated === null || $updated->lte($previous)
                    || (in_array($row->status, ['won', 'lost', 'closed'], true) && $row->status !== $status)) {
                    DB::table('commerce_disputes')->where('id', $row->id)->update(['match_state' => 'review', 'updated_at' => now()]);
                    $this->review($account, $ref, 'mismatch', 'uncertain_ordering');

                    return;
                }
            }

            $paymentId = $this->matchPayment($account, $snapshot);
            $match = $paymentId === null ? 'unmatched' : 'matched';
            // An unmatched or ambiguous historical observation is never automatically assigned later.
            if ($row !== null && ($row->payment_id === null || (int) $row->payment_id !== $paymentId || $row->match_state === 'review')) {
                $paymentId = $row->payment_id === null ? null : (int) $row->payment_id;
                $match = 'review';
            }
            if ($status === 'unknown') {
                $match = 'review';
            }
            $values = [
                'payment_id' => $paymentId, 'match_state' => $match, 'status' => $status,
                'amount_minor' => $money->minor, 'currency' => $money->currency, 'reason' => $reason,
                'response_due_at' => $due?->utc(), 'provider_updated_at' => $updated?->utc(),
                'fingerprint' => $fingerprint, 'last_fetched_at' => now(), 'updated_at' => now(),
                'revision' => $row === null ? 1 : (int) $row->revision + 1,
            ];
            if ($row === null) {
                $id = DB::table('commerce_disputes')->insertGetId($values + ['gateway_account_id' => $account->id,
                    'provider_dispute_ref' => $ref, 'created_at' => now()]);
            } else {
                DB::table('commerce_disputes')->where('id', $row->id)->update($values);
                $id = (int) $row->id;
            }
            if ($match !== 'matched') {
                $this->review($account, $ref, $paymentId === null ? 'unmatched_external' : 'mismatch', $match);
            }
            if ($match === 'matched') {
                app(Outbox::class)->add(DisputeConsequences::KIND, DisputeConsequences::KIND.':'.$id.':'.$values['revision'], ['dispute' => $id, 'revision' => $values['revision']]);
            }
            Audit::log('commerce.dispute.observed', null, ['status' => $status, 'currency' => $money->currency, 'match_state' => $match]);
        }, 3);
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            throw new InvalidArgumentException('Invalid dispute timestamp.');
        }

        return Carbon::parse($value)->utc();
    }

    private function matchPayment(GatewayAccount $account, DisputeSnapshot $snapshot): ?int
    {
        // Every supplied reference must agree. In particular a multi-transaction
        // PayPal dispute must not be assigned to just the first known capture.
        $id = null;
        foreach ($snapshot->paymentRefs as $ref) {
            if (! str_starts_with($ref->type, $account->gateway.'_')) {
                return null;
            }
            $alias = DB::table('commerce_payment_transaction_refs')->where('gateway_account_id', $account->id)
                ->where('type', $ref->type)->where('provider_ref', $ref->ref)->first();
            if ($alias === null || ($id !== null && $id !== (int) $alias->payment_id)) {
                return null;
            }
            $id = (int) $alias->payment_id;
        }
        if ($id === null || $account->merchant_ref === null) {
            return null;
        }
        $payment = DB::table('commerce_payments as p')->join('commerce_orders as o', 'o.id', '=', 'p.order_id')
            ->where('p.id', $id)->where('p.gateway_account_id', $account->id)->where('o.gateway_account_id', $account->id)
            ->where('o.payment_source', 'gateway')->select(['p.amount_minor', 'p.currency', 'p.status', 'o.public_id'])->first();
        if ($payment === null || ! in_array($payment->status, ['succeeded', 'partially_refunded', 'refunded', 'disputed'], true)
            || $payment->currency !== $snapshot->amount->currency || (int) $payment->amount_minor < $snapshot->amount->minor
            || ($snapshot->orderReference !== null && $payment->public_id !== $snapshot->orderReference)) {
            return null;
        }

        return $id;
    }

    private function review(GatewayAccount $account, string $ref, string $finding, string $reason): void
    {
        $exists = ReconciliationItem::query()->where('provider_ref', $ref)->where('kind', 'dispute_check')
            ->where('review_status', 'open')->whereIn('run_id', ReconciliationRun::query()->where('gateway_account_id', $account->id)->select('id'))->exists();
        if ($exists) {
            return;
        }
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $account->id, 'kind' => 'reference',
            'scope' => 'disputes', 'status' => 'completed', 'started_at' => now(), 'finished_at' => now(),
            'counts' => ['checked' => 1, 'mismatch' => 1]]);
        ReconciliationItem::query()->create(['run_id' => $run->id, 'order_id' => null, 'provider_ref' => $ref,
            'kind' => 'dispute_check', 'finding' => $finding, 'review_status' => 'open', 'details' => ['reason' => $reason]]);
    }
}
