<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Gateways\WebhookEvent;
use App\Jobs\ProcessCommerceWebhook;
use App\Services\Audit;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Revision 4 §8.3 inbox replay (commerce.gateways): the stored provider webhooks, newest first, without their
 * payloads; a failed or never-processed event can be re-processed after recent authentication. Handlers apply
 * fresh provider state and are idempotent, so a replay never double-counts. Every replay is audited.
 */
final class CommerceWebhooksController
{
    public function index(Request $request, CommerceMode $mode): Response
    {
        abort_unless($mode->enabled() || $mode->obligations() !== [], 404);
        $status = $request->validate(['status' => ['nullable', Rule::in(['received', 'processed', 'ignored', 'failed'])]])['status'] ?? null;
        $query = WebhookEvent::query()->with('account:id,label,gateway,environment');
        if ($status !== null) {
            $query->where('status', $status);
        }

        return Inertia::render('CommerceWebhooks', StudioLayout::for($request->user(), 'commerce-webhooks') + [
            'status' => $status ?? '',
            'failedCount' => WebhookEvent::query()->where('status', 'failed')->count(),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'events' => $query->latest('id')->paginate(50)->withQueryString()->through(fn (WebhookEvent $e) => [
                'id' => $e->id, 'type' => $e->type, 'status' => $e->status, 'attempts' => $e->attempts, 'error' => $e->error,
                'account' => $e->account->label.' ('.$e->account->gateway.', '.$e->account->environment.')',
                'receivedAt' => $e->received_at->toIso8601String(), 'processedAt' => $e->processed_at?->toIso8601String(),
                'replayable' => in_array($e->status, ['failed', 'received'], true),
            ]),
        ]);
    }

    public function replay(int $event): RedirectResponse
    {
        $row = WebhookEvent::query()->findOrFail($event);
        if (! in_array($row->status, ['failed', 'received'], true)) {
            return back()->withErrors(['event' => __('Only failed or unprocessed events can be replayed.')]);
        }
        ProcessCommerceWebhook::dispatchSync($row->id);
        $row->refresh();
        Audit::log('commerce.webhook.replayed', $row, ['event' => $row->provider_event_id, 'type' => $row->type, 'result' => $row->status]);
        Inertia::flash('notice', $row->status === 'processed' ? __('The event was processed.') : __('The event failed again: :error', ['error' => (string) $row->error]));

        return back();
    }
}
