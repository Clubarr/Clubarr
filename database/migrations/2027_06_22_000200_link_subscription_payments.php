<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_payments', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable()->index()->constrained('commerce_subscriptions')->restrictOnDelete();
            // Period boundaries, not inferred charge timestamps.
            $table->unsignedBigInteger('period_start_epoch')->nullable();
            $table->unsignedBigInteger('period_end_epoch')->nullable();
        });
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->foreign('last_payment_id')->references('id')->on('commerce_payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['last_payment_id']);
        });
        Schema::table('commerce_payments', function (Blueprint $table) {
            $table->dropForeign(['subscription_id']);
        });
        Schema::table('commerce_payments', function (Blueprint $table) {
            $table->dropIndex(['subscription_id']);
        });
        Schema::table('commerce_payments', function (Blueprint $table) {
            $table->dropColumn(['subscription_id', 'period_start_epoch', 'period_end_epoch']);
        });
    }
};
