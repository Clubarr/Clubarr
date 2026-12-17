<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_payment_transaction_refs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->index()->constrained('commerce_payments')->restrictOnDelete();
            $table->foreignId('gateway_account_id')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('type', 32);
            $table->string('provider_ref', 190);
            $table->timestamps();
            $table->unique(['gateway_account_id', 'type', 'provider_ref'], 'commerce_payment_refs_account_uq');
        });

        Schema::create('commerce_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gateway_account_id')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->index()->constrained('commerce_payments')->restrictOnDelete();
            $table->string('provider_dispute_ref', 190);
            $table->string('match_state', 16);
            $table->string('status', 32);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 100)->nullable();
            $table->timestamp('response_due_at')->nullable();
            $table->timestamp('provider_updated_at')->nullable();
            $table->string('fingerprint', 64);
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamp('last_fetched_at');
            $table->timestamps();
            $table->unique(['gateway_account_id', 'provider_dispute_ref'], 'commerce_disputes_provider_uq');
            $table->index(['gateway_account_id', 'status', 'created_at'], 'commerce_disputes_sweep_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_disputes');
        Schema::dropIfExists('commerce_payment_transaction_refs');
    }
};
