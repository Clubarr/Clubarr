<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\Money;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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
                'id' => $i->id, 'resolvable' => $i->kind !== 'dispute_check', 'order' => $i->order?->public_id, 'kind' => $i->kind, 'finding' => $i->finding, 'details' => $i->details,
                'localStatus' => $i->order?->status, 'total' => $i->order ? number_format($i->order->total_minor / 100, 2, '.', '') : null,
                'currency' => $i->order?->currency, 'createdAt' => $i->created_at?->toIso8601String(),
            ]);
        $runs = ReconciliationRun::query()->latest('id')->limit(10)->get(['id', 'scope', 'status', 'counts', 'finished_at'])
            ->map(fn (ReconciliationRun $r) => ['id' => $r->id, 'scope' => $r->scope, 'status' => $r->status, 'counts' => $r->counts, 'finishedAt' => $r->finished_at?->toIso8601String()]);

        // Explicit projection: no billing identities, raw gateway objects or credentials.
        $disputes = DB::table('commerce_disputes as d')->join('commerce_gateway_accounts as a', 'a.id', '=', 'd.gateway_account_id')
            ->where('a.environment', 'sandbox')->orderByDesc('d.id')->limit(200)
            ->get(['d.id', 'd.provider_dispute_ref', 'd.status', 'd.match_state', 'd.amount_minor', 'd.currency',
                'd.response_due_at', 'd.last_fetched_at', 'a.gateway'])
            ->map(fn ($d) => [
                'id' => (int) $d->id, 'reference' => (string) $d->provider_dispute_ref, 'gateway' => (string) $d->gateway,
                'status' => (string) $d->status, 'matchState' => (string) $d->match_state,
                'amount' => Money::of((int) $d->amount_minor, (string) $d->currency)->decimal(),
                'currency' => (string) $d->currency, 'responseDueAt' => $d->response_due_at, 'lastFetchedAt' => $d->last_fetched_at,
            ]);

        return Inertia::render('CommerceReconciliation', StudioLayout::for($request->user(), 'commerce-reconciliation') + [
            'items' => $items, 'runs' => $runs, 'disputes' => $disputes, 'canResolve' => AdminRole::can($request->user(), Permission::COMMERCE_REFUNDS),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
        ]);
    }

    public function resolve(Request $request, ReconciliationItem $item): RedirectResponse
    {
        abort_unless($item->review_status === 'open', 404);
        abort_if($item->kind === 'dispute_check', 403);
        $data = $request->validate(['status' => ['required', Rule::in(['resolved', 'ignored'])], 'note' => ['required', 'string', 'max:500']]);
        $item->forceFill(['review_status' => $data['status'], 'resolved_by' => $request->user()->id, 'resolution_note' => $data['note'], 'resolved_at' => now()])->save();
        Audit::log('commerce.reconciliation.'.$data['status'], $item->order, ['item' => $item->id]);

        return back()->with('status', __('Review case closed.'));
    }
}
