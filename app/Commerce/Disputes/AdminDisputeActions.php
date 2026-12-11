<?php

namespace App\Commerce\Disputes;

use App\Commerce\Gateways\Data\DisputeSnapshot;
use App\Commerce\Gateways\Data\EvidenceRequest;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\DisputeActionsGateway;
use App\Commerce\Gateways\DisputeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Support\Outbox;
use App\Models\User;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/** Explicit administrative sandbox actions. No background retries or storage of evidence text. */
final class AdminDisputeActions
{
    /** @return array{status: string, providerStatus: ?string} */
    public function execute(int $id, int $revision, string $kind, ?EvidenceRequest $evidence, User $actor): array
    {
        if (! config('clubarr.commerce_sandbox_dispute_actions') || ! AdminRole::can($actor, Permission::COMMERCE_REFUNDS)
            || ! in_array($kind, ['accept', 'evidence'], true) || ($kind === 'evidence') !== ($evidence !== null)) {
            throw new InvalidArgumentException('Dispute action unavailable.');
        }
        $candidate = DB::table('commerce_disputes')->where('id', $id)->first();
        if ($candidate === null || (int) $candidate->revision !== $revision || $candidate->match_state !== 'matched'
            || $candidate->status !== 'needs_response' || $candidate->payment_id === null
            || ($candidate->response_due_at !== null && Carbon::parse($candidate->response_due_at)->isPast())
            || $this->blocked($id, $revision)) {
            throw new InvalidArgumentException('Dispute action unavailable.');
        }
        $account = GatewayAccount::query()->findOrFail($candidate->gateway_account_id);
        if (! $account->enabled || $account->environment !== 'sandbox' || $account->merchant_ref === null
            || ! in_array($account->gateway, ['stripe', 'paypal'], true)) {
            throw new InvalidArgumentException('Dispute action unavailable.');
        }
        // PayPal's adapter accepts at most 2,000 characters, not a silently truncated larger submission.
        if ($account->gateway === 'paypal' && $evidence !== null
            && mb_strlen(implode("\n\n", array_filter([$evidence->productDescription, $evidence->customerCommunication, $evidence->accessActivityLog, $evidence->explanation]))) > 2000) {
            throw new InvalidArgumentException('Dispute evidence too long.');
        }
        $gateway = app(GatewayRegistry::class)->get($account->gateway);
        if (! $gateway instanceof DisputeGateway || ! $gateway instanceof DisputeActionsGateway) {
            throw new InvalidArgumentException('Dispute action unavailable.');
        }
        try {
            $connection = $gateway->testConnection($account);
            $before = $gateway->fetchDispute($account, $candidate->provider_dispute_ref);
        } catch (Throwable) {
            throw new InvalidArgumentException('Dispute action unavailable.');
        }
        if (! $connection->ok || $connection->environment !== 'sandbox'
            || $connection->merchantRef !== $account->merchant_ref
            || $before->environment !== 'sandbox' || $before->providerRef !== $candidate->provider_dispute_ref
            || $before->status !== 'needs_response' || $before->responseDueAt?->isPast()
            || ! hash_equals($candidate->fingerprint, $before->fingerprint($account->id))) {
            throw new InvalidArgumentException('Dispute action unavailable.');
        }
        // Persist intent before the only mutating provider call. The same revision cannot be sent twice.
        $intent = DB::transaction(function () use ($id, $revision, $kind, $actor, $account, $candidate, $before): int {
            if (DB::table('settings')->where('key', 'commerce_enabled')->lockForUpdate()->value('value') !== '1') {
                throw new InvalidArgumentException('Dispute action unavailable.');
            }
            $staff = User::query()->lockForUpdate()->findOrFail($actor->id);
            $lockedAccount = GatewayAccount::query()->lockForUpdate()->findOrFail($account->id);
            $row = DB::table('commerce_disputes')->where('id', $id)->lockForUpdate()->first();
            if (! AdminRole::can($staff, Permission::COMMERCE_REFUNDS) || ! $lockedAccount->enabled
                || $lockedAccount->environment !== 'sandbox' || $lockedAccount->gateway !== $account->gateway
                || $lockedAccount->merchant_ref !== $account->merchant_ref || $lockedAccount->credentials !== $account->credentials
                || $row === null || (int) $row->revision !== $revision || $row->fingerprint !== $candidate->fingerprint
                || $row->match_state !== 'matched' || $row->status !== 'needs_response' || $row->payment_id === null
                || (int) $row->gateway_account_id !== $account->id || $before->responseDueAt?->isPast() || $this->blocked($id, $revision)) {
                throw new InvalidArgumentException('Dispute action unavailable.');
            }
            $payment = DB::table('commerce_payments as p')->join('commerce_orders as o', 'o.id', '=', 'p.order_id')
                ->where('p.id', $row->payment_id)->where('p.gateway_account_id', $account->id)
                ->where('o.gateway_account_id', $account->id)->where('o.payment_source', 'gateway')
                ->first(['p.id', 'p.currency', 'p.amount_minor', 'o.public_id']);
            if ($payment === null || $payment->currency !== $before->amount->currency
                || (int) $payment->amount_minor < $before->amount->minor || $before->amount->minor < 1
                || ($before->orderReference !== null && $before->orderReference !== $payment->public_id)
                || $before->paymentRefs === []) {
                throw new InvalidArgumentException('Dispute action unavailable.');
            }
            foreach ($before->paymentRefs as $ref) {
                if (! DB::table('commerce_payment_transaction_refs')->where('gateway_account_id', $account->id)
                    ->where('payment_id', $payment->id)->where('type', $ref->type)->where('provider_ref', $ref->ref)->exists()) {
                    throw new InvalidArgumentException('Dispute action unavailable.');
                }
            }

            return DB::table('commerce_dispute_actions')->insertGetId([
                'dispute_id' => $id, 'actor_id' => $staff->id, 'revision' => $revision, 'action' => $kind, 'status' => 'pending',
                'idempotency_key' => hash('sha256', 'dispute-action:'.$account->id.':'.$id.':'.$revision),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        $key = hash('sha256', 'dispute-action:'.$account->id.':'.$id.':'.$revision);
        Audit::log('commerce.dispute_action_requested', null, ['dispute' => $id, 'intent' => $intent, 'action' => $kind], $actor->id);
        try {
            $after = $kind === 'accept' ? $gateway->acceptDispute($account, $before->providerRef, $key)
                : $gateway->submitEvidence($account, $before->providerRef, $evidence ?? throw new InvalidArgumentException('Evidence required.'), $key);
            if (! $this->sameIdentity($before, $after) || ! in_array($after->status, DisputeSnapshot::STATUSES, true)) {
                throw new InvalidArgumentException('Dispute response identity mismatch.');
            }
            $observed = $kind === 'accept' ? in_array($after->status, ['lost', 'closed'], true)
                : in_array($after->status, ['under_review', 'won', 'lost', 'closed'], true);
            // The provider method has fetched fresh state after the operation. Deliver it via the normal ledger path.
            $fingerprint = $after->fingerprint($account->id);
            DB::transaction(function () use ($intent, $account, $after, $fingerprint, $observed): void {
                app(Outbox::class)->add(DisputeEvents::CHANGED, DisputeEvents::CHANGED.':'.$fingerprint, [
                    'account' => $account->public_id, 'merchant' => $account->merchant_ref, 'dispute' => $after->providerRef,
                    'payment_refs' => array_map(fn (TransactionRef $r) => $r->toArray(), $after->paymentRefs), 'order' => $after->orderReference,
                    'status' => $after->status, 'amount_minor' => $after->amount->minor, 'currency' => $after->amount->currency,
                    'reason' => $after->reason, 'response_due_at' => $after->responseDueAt?->toIso8601String(),
                    'provider_updated_at' => $after->providerUpdatedAt?->toIso8601String(), 'fingerprint' => $fingerprint,
                ]);
                DB::table('commerce_dispute_actions')->where('id', $intent)->update([
                    'status' => $observed ? 'observed' : 'uncertain', 'provider_status' => $after->status, 'updated_at' => now(),
                ]);
            });
            Audit::log('commerce.dispute_action_result', null, ['intent' => $intent, 'status' => $observed ? 'observed' : 'uncertain'], $actor->id);

            return ['status' => $observed ? 'observed' : 'uncertain', 'providerStatus' => $after->status];
        } catch (Throwable) {
            // Do not log provider exceptions: they may contain submitted evidence. Never retry a mutation here.
            DB::table('commerce_dispute_actions')->where('id', $intent)->update(['status' => 'uncertain', 'updated_at' => now()]);
            Audit::log('commerce.dispute_action_uncertain', null, ['intent' => $intent], $actor->id);

            return ['status' => 'uncertain', 'providerStatus' => null];
        }
    }

    private function blocked(int $id, int $revision): bool
    {
        return DB::table('commerce_dispute_actions')->where('dispute_id', $id)
            ->where(fn ($q) => $q->where('revision', $revision)->orWhereIn('status', ['pending', 'uncertain']))->exists();
    }

    private function sameIdentity(DisputeSnapshot $before, DisputeSnapshot $after): bool
    {
        $refs = fn (DisputeSnapshot $s) => collect($s->paymentRefs)->map(fn (TransactionRef $r) => $r->type.':'.$r->ref)->sort()->values()->all();

        return $after->environment === 'sandbox' && $before->providerRef === $after->providerRef
            && $before->amount->equals($after->amount) && $before->orderReference === $after->orderReference
            && $refs($before) === $refs($after);
    }
}
