<?php

namespace App\Http\Controllers\Api;

use App\Integrations\InboundWebhook;
use App\Jobs\ProcessIntegrationWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Authenticated inbound notifications, separate from the public REST API keys. */
final class IntegrationWebhookController
{
    public function __invoke(Request $request, string $provider): JsonResponse
    {
        $secret = InboundWebhook::secret($provider);
        abort_if($secret === null, 404);
        abort_unless(hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 401);
        $body = $request->getContent();
        abort_if(strlen($body) > 65536, 413);
        abort_unless($request->isJson(), 415);
        $payload = json_decode($body, true, 32);
        $event = is_array($payload) && ! array_is_list($payload) ? InboundWebhook::normalize($provider, $payload) : null;
        abort_if($event === null, 422);
        if ($event['test']) {
            return response()->json(['ok' => true, 'test' => true]);
        }
        // No payload, token, remote URLs, usernames or arbitrary event names enter the queue.
        $digest = hash('sha256', $provider."\n".$body);
        $key = 'clubarr:inbound-webhook:'.$digest;
        $claimed = false;
        try {
            $claimed = Cache::add($key, true, 300);
            if (! $claimed) {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }
            ProcessIntegrationWebhook::dispatch($provider, $event['event'], $event['title_id']);
        } catch (Throwable) {
            // Fail closed on cache/queue outage; no secrets or payloads in logs or responses.
            if ($claimed) {
                try {
                    Cache::forget($key);
                } catch (Throwable) {
                }
            }

            return response()->json(['message' => 'Webhook temporarily unavailable.'], 503);
        }

        return response()->json(['ok' => true], 202);
    }
}
