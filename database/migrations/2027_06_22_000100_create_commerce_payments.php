<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** F9: provider payment facts retained independently of the member and fulfilment. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained('commerce_orders')->restrictOnDelete();
            $table->foreignId('gateway_account_id')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('provider_payment_ref', 190);
            $table->string('status', 32);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->unsignedBigInteger('fee_minor')->nullable();
            $table->string('raw_status', 100);
            $table->timestamp('last_fetched_at');
            $table->timestamps();
            $table->unique(['gateway_account_id', 'provider_payment_ref'], 'commerce_payments_provider_uq');
            $table->index(['currency', 'created_at'], 'commerce_payments_currency_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_payments');
    }
};
