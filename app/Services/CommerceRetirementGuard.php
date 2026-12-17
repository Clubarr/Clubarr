<?php

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/** Historical-data safety gate only: no payment processing, writes or provider calls. */
final class CommerceRetirementGuard
{
    /** @return array<string, mixed> */
    public function inventory(Connection $connection): array
    {
        $schema = $connection->getSchemaBuilder();
        $tables = $schema->getTableListing(null, false);
        $commerce = [];
        foreach ($tables as $table) {
            if (str_starts_with($table, 'commerce_')) {
                $commerce[$table] = $connection->table($table)->count();
            }
        }
        ksort($commerce);

        $ids = ['clubarr/commerce', 'clubarr/commerce-preview', 'clubarr/commerce-runtime-candidate'];
        $legacy = [];
        foreach (['plugins' => 'id', 'plugin_webhook_inbox' => 'plugin_id', 'plugin_effect_outbox' => 'plugin_id'] as $table => $column) {
            $legacy[$table] = in_array($table, $tables, true) ? $connection->table($table)->whereIn($column, $ids)->count() : 0;
        }
        $legacy['settings'] = in_array('settings', $tables, true) ? $connection->table('settings')
            ->where(fn ($query) => $query->where('key', 'like', 'commerce_%')->orWhere('key', 'internal_commerce_plugin_setup'))
            ->count() : 0;

        foreach (['jobs', 'failed_jobs'] as $table) {
            $legacy[$table] = in_array($table, $tables, true) && $schema->hasColumn($table, 'payload')
                ? $connection->table($table)->where('payload', 'like', '%Commerce%')->count() : 0;
        }

        $shared = ['member_entitlements' => 0, 'financial_entitlements' => 0, 'linked_invitations' => 0];
        if (in_array('member_entitlements', $tables, true)) {
            $shared['member_entitlements'] = $connection->table('member_entitlements')->count();
            $shared['financial_entitlements'] = $connection->table('member_entitlements')
                ->whereIn('source', ['manual_paid', 'order', 'subscription', 'zero_total', 'gift', 'trial'])->count();
        }
        if (in_array('invitations', $tables, true) && $schema->hasColumn('invitations', 'order_item_id')) {
            $shared['linked_invitations'] = $connection->table('invitations')
                ->where(fn ($query) => $query->whereNotNull('order_item_id')->orWhere('source', '!=', 'manual')
                    ->orWhereNotNull('bound_user_id')->orWhereNotNull('recipient_email_hash')->orWhereNotNull('claim_token_hash')
                    ->orWhereNotNull('claimed_by')->orWhereNotNull('claimed_at')->orWhereNotNull('delivery'))->count();
        }

        return [
            'can_remove_runtime' => array_sum($commerce) === 0 && array_sum($legacy) === 0
                && $shared['financial_entitlements'] === 0 && $shared['linked_invitations'] === 0,
            'commerce_tables' => $commerce,
            'legacy' => $legacy,
            'shared' => $shared,
        ];
    }

    public function assertSafe(Connection $connection): void
    {
        if (! $this->inventory($connection)['can_remove_runtime']) {
            throw new RuntimeException('Legacy Commerce data or settings remain. Keep the original database and previous Clubarr image; back up and reconcile the records before upgrading or restoring.');
        }
    }
}
