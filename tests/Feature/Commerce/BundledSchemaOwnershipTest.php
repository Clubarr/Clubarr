<?php

namespace Tests\Feature\Commerce;

use Illuminate\Database\Migrations\Migrator;
use Tests\TestCase;

class BundledSchemaOwnershipTest extends TestCase
{
    public function test_financial_migrations_are_discovered_from_the_bundled_runtime_without_renaming_history(): void
    {
        $migrator = app(Migrator::class);
        $core = database_path('migrations');
        $bundled = base_path('plugins/clubarr/commerce/database/migrations');

        $this->assertContains($bundled, $migrator->paths());
        $files = $migrator->getMigrationFiles([$core, ...$migrator->paths()]);

        $financial = [
            '2027_06_01_000100_create_commerce_catalogue',
            '2027_06_02_000100_create_commerce_gateways',
            '2027_06_03_000100_create_commerce_tax_rates',
            '2027_06_03_000200_create_commerce_billing_profiles',
            '2027_06_03_000300_create_commerce_orders',
            '2027_06_03_000400_create_commerce_consents_and_trials',
            '2027_06_04_000100_create_commerce_capacity',
            '2027_06_10_000100_add_presentation_to_commerce_products',
            '2027_06_12_000100_create_commerce_reconciliation',
            '2027_06_13_000100_create_commerce_subscriptions',
            '2027_06_14_000100_create_commerce_price_gateway_refs',
            '2027_06_14_000200_add_terms_hash_to_commerce_price_gateway_refs',
            '2027_06_15_000100_add_subscription_cancel_reason_and_reminders',
            '2027_06_16_000100_extend_commerce_subscription_changes',
            '2027_06_17_000100_create_commerce_promotions',
            '2027_06_17_120000_create_commerce_deletion_holds',
            '2027_06_18_000100_create_commerce_documents',
            '2027_06_19_000100_retain_commerce_subscriptions_after_account_deletion',
            '2027_06_20_000100_create_commerce_credit_notes',
            '2027_06_21_000100_add_previous_webhook_secret_to_gateway_accounts',
            '2027_06_22_000100_create_commerce_payments',
            '2027_06_22_000200_link_subscription_payments',
            '2027_06_23_000100_create_commerce_refunds',
            '2027_06_24_000100_create_commerce_disputes',
            '2027_06_24_000200_create_commerce_dispute_order_holds',
            '2027_06_24_000300_create_commerce_dispute_actions',
        ];

        foreach ($financial as $name) {
            $this->assertSame($bundled.'/'.$name.'.php', $files[$name] ?? null);
            $this->assertFileDoesNotExist($core.'/'.$name.'.php');
        }

        foreach ([
            '2027_06_05_000100_create_member_entitlements',
            '2027_06_11_000100_add_paid_invitation_columns',
            '2027_06_25_000100_create_plugin_webhook_inbox',
            '2027_06_25_000200_extend_plugin_webhook_inbox_for_worker',
            '2027_06_25_000300_create_plugin_effect_outbox',
            '2027_06_26_000100_adopt_bundled_commerce',
        ] as $name) {
            $this->assertSame($core.'/'.$name.'.php', $files[$name] ?? null);
        }

        $names = array_keys($files);
        $sorted = $names;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $names);
    }
}
