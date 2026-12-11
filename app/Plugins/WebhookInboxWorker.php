<?php

namespace App\Plugins;

use App\Models\Plugin;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\VerifiedWebhookReceipt;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Local database effects and receipt completion commit together.
 * Consumers must use the same connection and must not perform remote I/O.
 */
final class WebhookInboxWorker
{
    public function run(): void
    {
        if (Plugins::safeMode()) {
            return;
        }
        foreach ($this->due()->orderBy('id')->limit(100)->get(['id', 'plugin_id']) as $row) {
            $this->process((int) $row->id, (string) $row->plugin_id);
        }
    }

    private function due(): Builder
    {
        return DB::table('plugin_webhook_inbox')->where('status', 'received')
            ->where(fn (Builder $query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
    }

    private function process(int $id, string $pluginId): void
    {
        DB::transaction(function () use ($id, $pluginId): void {
            $plugin = Plugin::query()->lockForUpdate()->find($pluginId);
            $receipt = $this->due()->where('id', $id)->where('plugin_id', $pluginId)->lockForUpdate()->first();
            if ($receipt === null || Plugins::safeMode()) {
                return;
            }
            $registration = app(Extensions::class)->webhookHandlerFor($pluginId, (string) $receipt->endpoint);
            if ($plugin === null || ! $plugin->verified || $plugin->state !== Plugin::ENABLED || $plugin->type !== 'extension'
                || $registration === null || $registration['version'] !== $plugin->version || $registration['checksum'] !== $plugin->checksum) {
                DB::table('plugin_webhook_inbox')->where('id', $id)->update(['next_attempt_at' => now()->addMinutes(5)]);

                return;
            }
            $attempt = (int) $receipt->attempts + 1;
            // Acquire the write lock before invoking the consumer, including on SQLite.
            if ($this->due()->where('id', $id)->where('attempts', $receipt->attempts)->update(['attempts' => $attempt, 'updated_at' => now()]) !== 1) {
                return;
            }
            try {
                DB::transaction(function () use ($registration, $receipt, $id, $pluginId): void {
                    $body = Crypt::decryptString((string) $receipt->payload);
                    if (! hash_equals((string) $receipt->body_hash, hash('sha256', $body))) {
                        throw new RuntimeException('Receipt integrity failure.');
                    }
                    ($registration['handler'])(new VerifiedWebhookReceipt($id, $pluginId, (string) $receipt->endpoint, (string) $receipt->event_key, $body));
                });
            } catch (Throwable) {
                // The inner transaction rolled back the handler's local writes.
                DB::table('plugin_webhook_inbox')->where('id', $id)->update([
                    'status' => $attempt >= 5 ? 'failed' : 'received',
                    'next_attempt_at' => $attempt >= 5 ? null : now()->addMinutes(2 ** $attempt),
                    'last_error' => 'handler_failed',
                    'updated_at' => now(),
                ]);

                return;
            }
            DB::table('plugin_webhook_inbox')->where('id', $id)->update([
                'status' => 'processed',
                'processed_at' => now(),
                'next_attempt_at' => null,
                'last_error' => null,
                'updated_at' => now(),
            ]);
        });
    }
}
