<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Webhook secret rotation (sandbox matrix §11): the previous Stripe secret or PayPal webhook id keeps verifying for 24 hours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_gateway_accounts', function (Blueprint $table) {
            $table->text('previous_webhook_secret')->nullable(); // encrypted
            $table->timestamp('previous_webhook_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commerce_gateway_accounts', fn (Blueprint $table) => $table->dropColumn(['previous_webhook_secret', 'previous_webhook_expires_at']));
    }
};
