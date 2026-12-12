<?php

namespace App\Console\Commands;

use App\Commerce\CommerceMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Read-only inventory, not authorization to remove the legacy payment runtime. */
final class CommerceRetirementCheck extends Command
{
    protected $signature = 'clubarr:commerce-retirement-check {--json : Output machine-readable aggregate counts}';

    protected $description = 'Check legacy Commerce data and outstanding work before retirement';

    public function handle(): int
    {
        try {
            $report = $this->inventory();
        } catch (Throwable) {
            $report = ['can_remove_runtime' => false, 'error' => 'Legacy inventory unavailable; do not remove the runtime.'];
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));
        } else {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            $this->line('Read-only preflight. Verify a backup and reconcile legacy records before removing runtime code.');
        }

        return $report['can_remove_runtime'] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, mixed> */
    private function inventory(): array
    {
        $tables = Schema::getTableListing(null, false);
        foreach (['commerce_orders', 'commerce_subscriptions', 'commerce_outbox', 'commerce_webhook_events', 'commerce_refunds', 'commerce_disputes', 'commerce_dispute_actions', 'commerce_reconciliation_items', 'member_entitlements', 'invitations', 'plugins', 'settings', 'plugin_webhook_inbox', 'plugin_effect_outbox'] as $required) {
            if (! in_array($required, $tables, true)) {
                throw new \RuntimeException('Incomplete legacy schema.');
            }
        }

        $commerce = [];
        foreach ($tables as $table) {
            if (str_starts_with($table, 'commerce_')) {
                $commerce[$table] = DB::table($table)->count();
            }
        }
        ksort($commerce);

        $ids = ['clubarr/commerce', 'clubarr/commerce-preview', 'clubarr/commerce-runtime-candidate'];
        $inbox = DB::table('plugin_webhook_inbox')->whereIn('plugin_id', $ids);
        $effects = DB::table('plugin_effect_outbox')->whereIn('plugin_id', $ids);
        $pending = [
            'commerce_outbox' => DB::table('commerce_outbox')->where('status', '!=', 'done')->count(),
            'commerce_webhook_events' => DB::table('commerce_webhook_events')->whereIn('status', ['received', 'failed'])->count(),
            'plugin_webhook_inbox' => (clone $inbox)->where('status', '!=', 'processed')->count(),
            'plugin_effect_outbox' => (clone $effects)->where('status', '!=', 'done')->count(),
        ];
        $shared = [
            'member_entitlements' => DB::table('member_entitlements')->count(),
            'financial_entitlements' => DB::table('member_entitlements')->whereIn('source', ['manual_paid', 'order', 'subscription', 'zero_total', 'gift', 'trial'])->count(),
            'linked_invitations' => DB::table('invitations')->whereNotNull('order_item_id')->count(),
        ];
        $legacy = [
            'plugin_records' => DB::table('plugins')->whereIn('id', $ids)->count(),
            'settings' => DB::table('settings')->where('key', 'like', 'commerce_%')->orWhere('key', 'internal_commerce_plugin_setup')->count(),
            'plugin_webhook_receipts' => $inbox->count(),
            'plugin_effect_records' => $effects->count(),
        ];
        $obligations = app(CommerceMode::class)->obligations();

        return [
            'can_remove_runtime' => array_sum($commerce) === 0
                && array_sum($pending) === 0
                && array_sum($legacy) === 0
                && $shared['financial_entitlements'] === 0
                && $shared['linked_invitations'] === 0
                && $obligations === [],
            'commerce_tables' => $commerce,
            'pending' => $pending,
            'shared' => $shared,
            'legacy' => $legacy,
            'obligations' => $obligations,
        ];
    }
}
