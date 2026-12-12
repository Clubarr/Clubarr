<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reconciliation (revision 4 §4.10). Findings only; unmatched or mismatched payments never change orders automatically. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_reconciliation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gateway_account_id')->index('commerce_recon_runs_account_idx')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('scope', 12);
            $table->string('cursor', 190)->nullable();
            $table->string('status', 12)->default('running');
            $table->json('counts')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['scope', 'status', 'finished_at'], 'commerce_recon_runs_scope_idx');
        });

        Schema::create('commerce_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->index('commerce_recon_items_run_idx')->constrained('commerce_reconciliation_runs')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->index('commerce_recon_items_order_idx')->constrained('commerce_orders')->restrictOnDelete();
            $table->string('provider_ref', 190);
            $table->string('kind', 20);
            $table->string('finding', 20);
            $table->json('details')->nullable();
            $table->string('review_status', 10)->default('none');
            $table->foreignId('resolved_by')->nullable()->index('commerce_recon_items_resolver_idx')->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['review_status', 'created_at'], 'commerce_recon_items_review_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_reconciliation_items');
        Schema::dropIfExists('commerce_reconciliation_runs');
    }
};
