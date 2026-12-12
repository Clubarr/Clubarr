<?php

namespace App\Http\Controllers\Api;

use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\InvalidWebhook;
use App\Commerce\Gateways\WebhookEvent;
use App\Jobs\ProcessCommerceWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Gateway webhooks (§6.2): no session, no CSRF, raw body. Verify first and store nothing on failure;
 * a duplicate event is acknowledged; processing runs on the queue.
 */
final class CommerceWebhookController
{
    private const MAX_BYTES = 1_048_576;

    public function __invoke(Request $request, string $gateway, string $account, CommerceMode $mode, GatewayRegistry $registry): JsonResponse
    {
        // Reachable while Commerce has obligations: every mode except off and disabled (§3.0).
        abort_unless($mode->enabled(), 404);
        abort_if(strlen($request->getContent()) > self::MAX_BYTES, 413);
        $model = GatewayAccount::query()->where('public_id', $account)->where('gateway', $gateway)->where('enabled', true)->first();
        abort_if($model === null, 404);
        try {
            $verified = $registry->get($gateway)->verifyWebhook($model, $request);
        } catch (InvalidArgumentException) {
            abort(404);
        } catch (InvalidWebhook $e) {
            Log::warning('Commerce webhook rejected', ['gateway' => $gateway, 'account' => $model->public_id, 'reason' => $e->getMessage()]);

            return response()->json(['ok' => false], 400);
        }

        $inserted = WebhookEvent::query()->insertOrIgnore([
            'gateway_account_id' => $model->id, 'provider_event_id' => $verified->providerEventId, 'type' => $verified->type,
            'payload' => (new WebhookEvent)->forceFill(['payload' => $verified->payload])->getAttributes()['payload'],
            'signature_ok' => true, 'status' => 'received', 'attempts' => 0, 'received_at' => now(),
        ]);
        if ($inserted === 1) {
            $id = (int) WebhookEvent::query()->where('gateway_account_id', $model->id)->where('provider_event_id', $verified->providerEventId)->value('id');
            ProcessCommerceWebhook::dispatch($id);
        }

        return response()->json(['ok' => true]);
    }
}
