<?php

namespace App\Http\Controllers;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Audit;
use App\Services\Webhooks;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** API → Webhooks (full admins): endpoints, their events and secret, and the delivery history. */
class AdminWebhooksController
{
    public function index(Request $request): Response
    {
        return Inertia::render('AdminWebhooks', StudioLayout::for($request->user(), 'webhooks') + [
            'endpoints' => WebhookEndpoint::query()->withCount(['deliveries as failed' => fn ($q) => $q->where('status', WebhookDelivery::FAILED)])->orderBy('name')->get()
                ->map(fn (WebhookEndpoint $e) => ['id' => $e->id, 'name' => $e->name, 'url' => $e->url, 'events' => $e->events, 'enabled' => $e->enabled, 'failed' => (int) $e->getAttribute('failed'),
                    'updateUrl' => route('filament.admin.studio.webhooks.update', $e), 'removeUrl' => route('filament.admin.studio.webhooks.remove', $e),
                    'testUrl' => route('filament.admin.studio.webhooks.test', $e), 'secretUrl' => route('filament.admin.studio.webhooks.secret', $e)]),
            'deliveries' => WebhookDelivery::query()->with('endpoint:id,name')->latest('id')->limit(100)->get()->map(fn (WebhookDelivery $d) => [
                'id' => $d->id, 'uuid' => $d->uuid, 'endpoint' => $d->endpoint->name, 'event' => $d->event, 'status' => $d->status, 'attempts' => $d->attempts,
                'code' => $d->response_code, 'error' => $d->error, 'next' => $d->next_attempt_at?->toIso8601String(), 'at' => $d->created_at?->toIso8601String(),
                'payload' => $d->payload, 'retryUrl' => route('filament.admin.studio.webhooks.retry', $d)]),
            'events' => collect(EventTrigger::EVENTS)->map(fn (array $e, string $key) => ['key' => $key, 'label' => __($e[0])])->values(),
            'createUrl' => route('filament.admin.studio.webhooks.create'),
            'docs' => 'https://github.com/Lolles1911/Clubarr-next/blob/main/docs/api.md#webhooks',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $secret = 'whsec_'.Str::random(40);
        $endpoint = WebhookEndpoint::create($data + ['secret' => $secret, 'enabled' => true, 'created_by' => $request->user()->id]);
        Audit::log('webhook.created', $endpoint, ['name' => $endpoint->name, 'events' => count($endpoint->events)]);
        Inertia::flash('newWebhookSecret', $secret);

        return back()->with('success', __('Webhook added. Copy its secret now; it is shown once.'));
    }

    public function update(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $endpoint->update($this->validated($request) + ['enabled' => $request->boolean('enabled')]);
        Audit::log('webhook.updated', $endpoint, ['name' => $endpoint->name, 'enabled' => $endpoint->enabled]);

        return back()->with('success', __('Webhook saved.'));
    }

    public function secret(WebhookEndpoint $endpoint): RedirectResponse
    {
        $secret = 'whsec_'.Str::random(40);
        $endpoint->update(['secret' => $secret]);
        Audit::log('webhook.secret_rotated', $endpoint, ['name' => $endpoint->name]);
        Inertia::flash('newWebhookSecret', $secret);

        return back()->with('success', __('New secret made. Copy it now; it is shown once.'));
    }

    public function destroy(WebhookEndpoint $endpoint): RedirectResponse
    {
        $endpoint->delete();
        Audit::log('webhook.removed', null, ['name' => $endpoint->name]);

        return back()->with('success', __('Webhook removed.'));
    }

    public function test(WebhookEndpoint $endpoint): RedirectResponse
    {
        Webhooks::queue($endpoint, 'webhook.test', ['data' => ['message' => 'Test from Clubarr']]);

        return back()->with('success', __('Test sent. See the history below.'));
    }

    public function retry(WebhookDelivery $delivery): RedirectResponse
    {
        if ($delivery->status !== WebhookDelivery::FAILED) {
            return back()->with('success', __('This delivery is not failed; it is sent or still being tried.'));
        }
        $delivery->update(['status' => WebhookDelivery::PENDING, 'attempts' => 0, 'next_attempt_at' => now(), 'error' => null]);
        DeliverWebhook::dispatch($delivery->id);

        return back()->with('success', __('Sending again.'));
    }

    /** @return array{name: string, url: string, events: list<string>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            // Local addresses are allowed on purpose (Home Assistant, n8n on the same network).
            'url' => ['required', 'string', 'max:500', 'regex:#^https?://[^\s/$.?\#][^\s]*$#i'],
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*' => ['string', Rule::in(['*', ...array_keys(EventTrigger::EVENTS)])],
        ]);

        return ['name' => $data['name'], 'url' => $data['url'], 'events' => array_values(array_unique($data['events']))];
    }
}
