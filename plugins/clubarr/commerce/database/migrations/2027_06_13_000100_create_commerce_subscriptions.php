<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shared subscription schema (revision 4 §4.2, §4.7), owned by the gateway lifecycle (Claude) and read by
 * the entitlement side (ChatGPT). active_slot is 1 while a subscription holds the member's slot in its product
 * line, NULL otherwise: unique(user, line, slot) then allows one active row on SQLite, MariaDB and PostgreSQL.
 * last_payment_id gets its foreign key with the F9 payment ledger (separate migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->index('commerce_subs_user_idx')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_id')->index('commerce_subs_order_idx')->constrained('commerce_orders')->restrictOnDelete();
            $table->foreignId('price_id')->index('commerce_subs_price_idx')->constrained('commerce_prices')->restrictOnDelete();
            $table->foreignId('product_line_id')->nullable()->index('commerce_subs_line_idx')->constrained('commerce_product_lines')->restrictOnDelete();
            $table->foreignId('gateway_account_id')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('provider_subscription_ref', 190)->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('active_slot')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            // Increases with every status transition; status events are keyed and ordered by it.
            $table->unsignedInteger('status_version')->default(0);
            $table->timestamp('trial_ends_at')->nullable();
            $table->foreignId('scheduled_price_id')->nullable()->index('commerce_subs_sched_price_idx')->constrained('commerce_prices')->restrictOnDelete();
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedBigInteger('last_payment_id')->nullable()->index('commerce_subs_last_payment_idx');
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway_account_id', 'provider_subscription_ref'], 'commerce_subs_provider_uq');
            $table->unique(['user_id', 'product_line_id', 'active_slot'], 'commerce_subs_slot_uq');
            $table->index(['status', 'current_period_end'], 'commerce_subs_status_end_idx');
        });

        Schema::create('commerce_subscription_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('commerce_subscriptions')->restrictOnDelete();
            $table->foreignId('from_price_id')->index('commerce_sub_changes_from_idx')->constrained('commerce_prices')->restrictOnDelete();
            $table->foreignId('to_price_id')->index('commerce_sub_changes_to_idx')->constrained('commerce_prices')->restrictOnDelete();
            $table->string('mode', 12)->default('at_renewal');
            $table->string('status', 12)->default('scheduled');
            $table->unsignedTinyInteger('active_slot')->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->foreignId('requested_by')->nullable()->index('commerce_sub_changes_by_idx')->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['subscription_id', 'active_slot'], 'commerce_sub_changes_slot_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_subscription_changes');
        Schema::dropIfExists('commerce_subscriptions');
    }
};
