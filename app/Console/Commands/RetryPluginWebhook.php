<?php

namespace App\Console\Commands;

use App\Models\Plugin;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RetryPluginWebhook extends Command
{
    protected $signature = 'clubarr:plugin-webhook-retry {plugin} {receipt}';

    protected $description = 'Requeue one failed local-only verified webhook receipt after operator investigation';

    public function handle(): int
    {
        $pluginId = (string) $this->argument('plugin');
        $receiptId = (string) $this->argument('receipt');
        if (! ctype_digit($receiptId) || Plugins::safeMode()) {
            return self::FAILURE;
        }
        $changed = DB::transaction(function () use ($pluginId, $receiptId): bool {
            $plugin = Plugin::query()->lockForUpdate()->find($pluginId);
            if ($plugin === null || ! $plugin->verified || $plugin->state !== Plugin::ENABLED || $plugin->type !== 'extension' || Plugins::safeMode()) {
                return false;
            }
            $row = DB::table('plugin_webhook_inbox')->where('id', $receiptId)->where('plugin_id', $pluginId)->where('status', 'failed')->lockForUpdate()->first();
            if ($row === null) {
                return false;
            }
            $handler = app(Extensions::class)->webhookHandlerFor($pluginId, (string) $row->endpoint);
            if ($handler === null || $handler['version'] !== $plugin->version || $handler['checksum'] !== $plugin->checksum) {
                return false;
            }

            return DB::table('plugin_webhook_inbox')->where('id', $receiptId)->where('plugin_id', $pluginId)->where('status', 'failed')
                ->update(['status' => 'received', 'attempts' => 0, 'next_attempt_at' => now(), 'last_error' => null, 'updated_at' => now()]) === 1;
        });
        if (! $changed) {
            $this->error('No eligible failed receipt was requeued.');

            return self::FAILURE;
        }
        Audit::log('plugin.webhook_requeued', null, ['plugin' => $pluginId, 'receipt' => $receiptId]);

        return self::SUCCESS;
    }
}
