<?php

namespace App\Http\Controllers\Api;

use App\Models\Plugin;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Verified ingress only. No plugin handler or payment operation runs here. */
final class PluginWebhookController
{
    public function __invoke(Request $request, string $vendor, string $name, string $endpoint): JsonResponse
    {
        abort_if(Plugins::safeMode(), 503);
        $body = $request->getContent();
        abort_if(strlen($body) > 1_048_576, 413);
        $id = $vendor.'/'.$name;
        $plugin = Plugin::query()->find($id);
        abort_if($plugin === null, 404);
        abort_unless($plugin->state === Plugin::ENABLED && $plugin->verified && $plugin->type === 'extension', 503);
        $registration = app(Extensions::class)->webhookFor($id, $endpoint);
        abort_if($registration === null, 404);
        abort_unless(hash_equals($registration['fingerprint'], $plugin->runtimeFingerprint()), 503);
        try {
            $event = ($registration['verify'])($request);
        } catch (Throwable) {
            // Do not expose a provider exception or any untrusted payload.
            abort(503);
        }
        abort_unless(is_string($event) && $event !== '' && strlen($event) <= 512, 400);

        $key = hash('sha256', $event);
        $digest = hash('sha256', $body);
        DB::transaction(function () use ($id, $plugin, $endpoint, $key, $digest, $body): void {
            $current = Plugin::query()->lockForUpdate()->find($id);
            abort_unless($current !== null && $current->state === Plugin::ENABLED && $current->verified
                && hash_equals($current->runtimeFingerprint(), $plugin->runtimeFingerprint()) && ! Plugins::safeMode(), 503);
            DB::table('plugin_webhook_inbox')->insertOrIgnore([
                'plugin_id' => $id,
                'endpoint' => $endpoint,
                'event_key' => $key,
                'body_hash' => $digest,
                'payload' => Crypt::encryptString($body),
                'status' => 'received',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $receipt = DB::table('plugin_webhook_inbox')->where('plugin_id', $id)->where('endpoint', $endpoint)->where('event_key', $key)->first();
            abort_if($receipt === null, 503);
            abort_unless(hash_equals((string) $receipt->body_hash, $digest), 409);
        });

        return response()->json(['accepted' => true], 202);
    }
}
