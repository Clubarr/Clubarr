<?php

namespace App\Plugins\Sdk;

use App\Plugins\Plugins;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final readonly class VerifiedWebhookReceipt
{
    public function __construct(
        public int $id,
        public string $pluginId,
        public string $endpoint,
        public string $eventKey,
        public string $body,
    ) {}

    /**
     * Stage a post-commit effect reference, never perform remote I/O here.
     * The reference is a stable local intent ID, not a payment payload or secret.
     */
    public function deferEffect(string $kind, string $reference): bool
    {
        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/D', $kind)
            || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,127}$/D', $reference)) {
            throw new RuntimeException('Invalid effect kind or reference.');
        }
        if (Plugins::safeMode() || DB::transactionLevel() < 1
            || ! DB::table('plugin_webhook_inbox')->where('id', $this->id)
                ->where('plugin_id', $this->pluginId)->where('endpoint', $this->endpoint)
                ->where('event_key', $this->eventKey)->where('status', 'received')->where('attempts', '>', 0)->exists()) {
            throw new RuntimeException('Effects require a verified receipt transaction.');
        }

        return DB::table('plugin_effect_outbox')->insertOrIgnore([
            'plugin_id' => $this->pluginId,
            'receipt_id' => $this->id,
            'kind' => $kind,
            'reference' => $reference,
            'effect_key' => hash('sha256', $this->pluginId.':'.$kind.':'.$reference),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
