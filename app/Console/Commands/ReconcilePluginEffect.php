<?php

namespace App\Console\Commands;

use App\Models\Plugin;
use App\Plugins\Plugins;
use App\Plugins\Sdk\EffectIntent;
use App\Plugins\Sdk\Extensions;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ReconcilePluginEffect extends Command
{
    protected $signature = 'clubarr:plugin-effect-reconcile {plugin} {effect}';

    protected $description = 'Check an ambiguous plugin effect without replaying it';

    public function handle(): int
    {
        $pluginId = (string) $this->argument('plugin');
        $id = (string) $this->argument('effect');
        if (! ctype_digit($id) || Plugins::safeMode()) {
            return self::FAILURE;
        }
        $plugin = Plugin::query()->find($pluginId);
        $row = DB::table('plugin_effect_outbox')->where('id', $id)->where('plugin_id', $pluginId)->where('status', 'review')->first();
        if ($row === null || $plugin === null || ! $plugin->verified || $plugin->state !== Plugin::ENABLED || $plugin->type !== 'extension') {
            return self::FAILURE;
        }
        $registration = app(Extensions::class)->effectReconcilerFor($pluginId, (string) $row->kind);
        if ($registration === null || ! hash_equals($registration['fingerprint'], $plugin->runtimeFingerprint())) {
            return self::FAILURE;
        }
        try {
            $confirmed = ($registration['handler'])(new EffectIntent((string) $row->effect_key, (string) $row->kind, (string) $row->reference)) === true;
        } catch (Throwable) {
            $confirmed = false;
        }
        if (! $confirmed) {
            $this->warn('Completion is not verified; the effect remains in review.');

            return self::FAILURE;
        }
        $changed = DB::transaction(function () use ($id, $pluginId, $registration): bool {
            $current = Plugin::query()->lockForUpdate()->find($pluginId);
            if (Plugins::safeMode() || $current === null || ! $current->verified || $current->state !== Plugin::ENABLED
                || ! hash_equals($registration['fingerprint'], $current->runtimeFingerprint())) {
                return false;
            }

            return DB::table('plugin_effect_outbox')->where('id', $id)->where('plugin_id', $pluginId)->where('status', 'review')
                ->update(['status' => 'done', 'updated_at' => now()]) === 1;
        });
        if (! $changed) {
            return self::FAILURE;
        }
        Audit::log('plugin.effect_reconciled', null, ['plugin' => $pluginId, 'effect' => $id]);

        return self::SUCCESS;
    }
}
