<?php

namespace App\Http\Controllers\Api;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Models\ApiKey;
use App\Models\WebhookEndpoint;
use App\Plugins\Marketplace;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** /api/v1/webhooks for keys with webhooks:manage: only endpoints made through the API (public_only); the ones admins add on the page stay out of reach. Secrets are returned once, on create. */
final class WebhooksApiController
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => WebhookEndpoint::query()->where('public_only', true)->orderBy('id')->get()->map(fn (WebhookEndpoint $e) => ['id' => $e->id, 'name' => $e->name, 'url' => $e->url, 'events' => $e->events, 'enabled' => $e->enabled])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'url' => ['required', 'string', 'max:500', 'regex:#^https?://[^\s/$.?\#][^\s]*$#i'],
            'events' => ['required', 'array', 'min:1', 'max:100'], 'events.*' => ['string', Rule::in(['*', ...array_keys(EventTrigger::EVENTS)])]]);
        // A key is less trusted than a full admin: only public https addresses (no reaching the local network).
        if (! Marketplace::allowedUrl($data['url'])) {
            return response()->json(['message' => 'Through the API a webhook must be a public https address. Add local addresses under Webhooks in Clubarr.', 'errors' => ['url' => ['Not a public https address.']]], 422);
        }
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');
        $secret = 'whsec_'.Str::random(40);
        $endpoint = WebhookEndpoint::create(['name' => $data['name'], 'url' => $data['url'], 'events' => array_values(array_unique($data['events'])), 'secret' => $secret, 'enabled' => true, 'public_only' => true, 'created_by' => $key->created_by]);
        Audit::log('webhook.created', $endpoint, ['name' => $endpoint->name, 'via' => 'api:'.$key->name]);

        return response()->json(['id' => $endpoint->id, 'secret' => $secret], 201);
    }

    public function destroy(Request $request, WebhookEndpoint $endpoint): JsonResponse
    {
        abort_unless($endpoint->public_only, 404);
        $endpoint->delete();
        Audit::log('webhook.removed', null, ['name' => $endpoint->name, 'via' => 'api:'.$request->attributes->get('api_key')->name]);

        return response()->json(null, 204);
    }
}
