<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Provider-side product and plan/price references per price and gateway account (revision 4 §4.1), e.g. PayPal plans. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_price_gateway_refs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_id')->constrained('commerce_prices')->restrictOnDelete();
            $table->foreignId('gateway_account_id')->index('commerce_price_refs_account_idx')->constrained('commerce_gateway_accounts')->restrictOnDelete();
            $table->string('provider_product_ref', 190)->nullable();
            $table->string('provider_price_ref', 190);
            // Everything the provider plan charges (amount, currency, interval, count, trial): a plan is reused only for identical terms.
            $table->char('terms_hash', 64);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['price_id', 'gateway_account_id', 'terms_hash'], 'commerce_price_refs_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_price_gateway_refs');
    }
};
