<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Disputes\AdminDisputeActions;
use App\Commerce\Gateways\Data\EvidenceRequest;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\Currencies;
use App\Commerce\Support\Money;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Commerce → Review queue, reconciliation cases (revision 4 §9.1, §8). Read with commerce.view (no personal
 * data: order public id, amounts and provider status only); resolving needs commerce.refunds and a fresh
 * confirmation, and only records the decision. Money is moved in the gateway, never from here.
 */
final class CommerceReconciliationController
{
    public function index(Request $request, CommerceMode $mode): Response
    {
        abort_unless($mode->enabled() || $mode->obligations() !== [], 404);
        $items = ReconciliationItem::query()->with('order:id,public_id,total_minor,currency,status')->where('review_status', 'open')
            ->latest('id')->limit(200)->get()->map(fn (ReconciliationItem $i) => [
                'id' => $i->id, 'resolvable' => ! in_array($i->kind, ['dispute_check', 'dispute_access', 'dispute_stale', 'late_capture'], true), 'order' => $i->order?->public_id, 'kind' => $i->kind, 'finding' => $i->finding, 'details' => $i->details,
                'localStatus' => $i->order?->status, 'total' => $i->order ? $i->order->totalMoney()->decimal() : null,
                'currency' => $i->order?->currency, 'providerAmount' => self::providerAmount($i), 'createdAt' => $i->created_at?->toIso8601String(),
            ]);
        $runs = ReconciliationRun::query()->latest('id')->limit(10)->get(['id', 'scope', 'status', 'counts', 'finished_at'])
            ->map(fn (ReconciliationRun $r) => ['id' => $r->id, 'scope' => $r->scope, 'status' => $r->status, 'counts' => $r->counts, 'finishedAt' => $r->finished_at?->toIso8601String()]);

        $canAct = $mode->enabled() && config('clubarr.commerce_sandbox_dispute_actions') && AdminRole::can($request->user(), Permission::COMMERCE_REFUNDS);
        // Explicit projection: no billing identities, raw gateway objects or credentials.
        $disputes = DB::table('commerce_disputes as d')->join('commerce_gateway_accounts as a', 'a.id', '=', 'd.gateway_account_id')
            ->where('a.environment', 'sandbox')->orderByDesc('d.id')->limit(200)
            ->selectSub(DB::table('commerce_dispute_actions as x')->selectRaw('count(*)')->whereColumn('x.dispute_id', 'd.id')
                ->where(fn ($q) => $q->whereColumn('x.revision', 'd.revision')->orWhereIn('x.status', ['pending', 'uncertain'])), 'action_blocked')
            ->addSelect(['d.id', 'd.provider_dispute_ref', 'd.status', 'd.match_state', 'd.amount_minor', 'd.currency',
                'd.response_due_at', 'd.last_fetched_at', 'd.revision', 'd.payment_id', 'a.gateway', 'a.enabled', 'a.merchant_ref'])->get()
            ->map(fn ($d) => [
                'id' => (int) $d->id, 'reference' => (string) $d->provider_dispute_ref, 'gateway' => (string) $d->gateway,
                'status' => (string) $d->status, 'matchState' => (string) $d->match_state,
                'amount' => Money::of((int) $d->amount_minor, (string) $d->currency)->decimal(),
                'currency' => (string) $d->currency, 'responseDueAt' => $d->response_due_at, 'lastFetchedAt' => $d->last_fetched_at,
                'revision' => (int) $d->revision, 'canAct' => $canAct && (bool) $d->enabled && $d->merchant_ref !== null
                    && $d->payment_id !== null && $d->match_state === 'matched' && $d->status === 'needs_response'
                    && (int) $d->action_blocked === 0 && ($d->response_due_at === null || Carbon::parse($d->response_due_at)->isFuture()),
            ]);

        return Inertia::render('CommerceReconciliation', StudioLayout::for($request->user(), 'commerce-reconciliation') + [
            'items' => $items, 'runs' => $runs, 'disputes' => $disputes, 'canResolve' => AdminRole::can($request->user(), Permission::COMMERCE_REFUNDS),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    private static function providerAmount(ReconciliationItem $item): ?string
    {
        $amount = $item->details['provider_amount_minor'] ?? null;
        $currency = $item->details['provider_currency'] ?? null;
        if (! is_int($amount) || $amount < 0 || ! is_string($currency) || ! Currencies::supported($currency)) {
            return null;
        }

        return Money::of($amount, $currency)->decimal();
    }

    public function disputeAction(Request $request, int $dispute, CommerceMode $mode, AdminDisputeActions $actions): JsonResponse
    {
        abort_unless($mode->enabled() && config('clubarr.commerce_sandbox_dispute_actions'), 404);
        abort_unless(AdminRole::can($request->user(), Permission::COMMERCE_REFUNDS), 403);
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'action' => ['required', Rule::in(['accept', 'evidence'])],
            'confirmed' => ['accepted'],
            'explanation' => ['nullable', 'required_if:action,evidence', 'string', 'max:2000'],
        ]);
        try {
            $evidence = $data['action'] === 'evidence' ? new EvidenceRequest(explanation: $data['explanation']) : null;
            $result = $actions->execute($dispute, (int) $data['revision'], $data['action'], $evidence, $request->user());
        } catch (InvalidArgumentException) {
            return response()->json(['message' => __('This dispute action is unavailable. Refresh and review the case before trying again.')], 409);
        }

        return response()->json($result, $result['status'] === 'observed' ? 200 : 409)->header('Cache-Control', 'no-store, private');
    }

    public function resolve(Request $request, ReconciliationItem $item): RedirectResponse
    {
        abort_unless($item->review_status === 'open', 404);
        abort_if(in_array($item->kind, ['dispute_check', 'dispute_access', 'dispute_stale', 'late_capture'], true), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['resolved', 'ignored'])], 'note' => ['required', 'string', 'max:500']]);
        $item->forceFill(['review_status' => $data['status'], 'resolved_by' => $request->user()->id, 'resolution_note' => $data['note'], 'resolved_at' => now()])->save();
        Audit::log('commerce.reconciliation.'.$data['status'], $item->order, ['item' => $item->id]);

        return back()->with('status', __('Review case closed.'));
    }
}
