<?php

use App\Services\CommerceRetirementGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Keep historical migration identities and rollback support. Only empty
    // financial schema is retired; core entitlement and plugin SDK tables stay.
    private const RETIRED = [
        '2027_06_01_000100_create_commerce_catalogue.php',
        '2027_06_02_000100_create_commerce_gateways.php',
        '2027_06_03_000100_create_commerce_tax_rates.php',
        '2027_06_03_000200_create_commerce_billing_profiles.php',
        '2027_06_03_000300_create_commerce_orders.php',
        '2027_06_03_000400_create_commerce_consents_and_trials.php',
        '2027_06_04_000100_create_commerce_capacity.php',
        '2027_06_10_000100_add_presentation_to_commerce_products.php',
        '2027_06_11_000100_add_paid_invitation_columns.php',
        '2027_06_12_000100_create_commerce_reconciliation.php',
        '2027_06_13_000100_create_commerce_subscriptions.php',
        '2027_06_14_000100_create_commerce_price_gateway_refs.php',
        '2027_06_14_000200_add_terms_hash_to_commerce_price_gateway_refs.php',
        '2027_06_15_000100_add_subscription_cancel_reason_and_reminders.php',
        '2027_06_16_000100_extend_commerce_subscription_changes.php',
        '2027_06_17_000100_create_commerce_promotions.php',
        '2027_06_17_120000_create_commerce_deletion_holds.php',
        '2027_06_18_000100_create_commerce_documents.php',
        '2027_06_19_000100_retain_commerce_subscriptions_after_account_deletion.php',
        '2027_06_20_000100_create_commerce_credit_notes.php',
        '2027_06_21_000100_add_previous_webhook_secret_to_gateway_accounts.php',
        '2027_06_22_000100_create_commerce_payments.php',
        '2027_06_22_000200_link_subscription_payments.php',
        '2027_06_23_000100_create_commerce_refunds.php',
        '2027_06_24_000100_create_commerce_disputes.php',
        '2027_06_24_000200_create_commerce_dispute_order_holds.php',
        '2027_06_24_000300_create_commerce_dispute_actions.php',
    ];

    public function up(): void
    {
        app(CommerceRetirementGuard::class)->assertSafe(DB::connection());
        foreach (array_reverse(self::RETIRED) as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->down();
        }
        if (array_filter(Schema::getTableListing(null, false), fn (string $table) => str_starts_with($table, 'commerce_')) !== []) {
            throw new RuntimeException('Unexpected legacy Commerce tables remain. Restore the pre-update backup.');
        }
    }

    public function down(): void
    {
        // Recreate empty historical schema solely so migrate:reset and rollback
        // remain reversible. This does not reinstall the payment runtime.
        foreach (self::RETIRED as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
        }
    }
};
