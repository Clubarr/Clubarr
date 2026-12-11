<?php

namespace App\Plugins;

use App\Models\Plugin;
use App\Plugins\Sdk\EffectIntent;
use App\Plugins\Sdk\Extensions;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Claim before external I/O. Never automatically repeat an ambiguous effect:
 * an expired claim or a thrown handler requires provider reconciliation.
 */
final class EffectOutboxWorker
{
    public function run(): void
    {
        if (Plugins::safeMode()) {
            return;
        }

        DB::table('plugin_effect_outbox')->where('status', 'running')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'review', 'updated_at' => now()]);
        foreach (DB::table('plugin_effect_outbox')->where('status', 'pending')->orderBy('id')->limit(100)->get() as $row) {
            $id = (int) $row->id;
            $pluginId = (string) $row->plugin_id;
            $registration = app(Extensions::class)->effectHandlerFor($pluginId, (string) $row->kind);
            if ($registration === null) {
                continue;
            }

            $claimed = DB::transaction(function () use ($id, $pluginId, $registration): bool {
                $plugin = Plugin::query()->lockForUpdate()->find($pluginId);
                if (Plugins::safeMode() || $plugin === null || ! $plugin->verified || $plugin->state !== Plugin::ENABLED
                    || $plugin->type !== 'extension' || $plugin->version !== $registration['version'] || $plugin->checksum !== $registration['checksum']) {
                    return false;
                }

                return DB::table('plugin_effect_outbox')->where('id', $id)->where('plugin_id', $pluginId)->where('status', 'pending')
                    ->update(['status' => 'running', 'updated_at' => now()]) === 1;
            });

            if (! $claimed) {
                continue;
            }

            $status = 'review';
            try {
                if (! Plugins::safeMode()) {
                    ($registration['handler'])(new EffectIntent((string) $row->effect_key, (string) $row->kind, (string) $row->reference));
                    $status = 'done';
                }
            } catch (Throwable) {
                // Do not leak payment data or retry an uncertain remote outcome.
            }

            DB::table('plugin_effect_outbox')->where('id', $id)->where('status', 'running')
                ->update(['status' => $status, 'updated_at' => now()]);
        }
    }
}
