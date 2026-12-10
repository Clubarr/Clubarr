<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R8 retention: a subscription's history (order, provider reference, periods, documents) outlives the
 * member's account, so user_id becomes nullable and is cleared on deletion. The safety RESTRICT gave for
 * subscriptions that could still charge moves to a fail-closed User::deleting guard (AppServiceProvider).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('commerce_subscriptions')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Subscriptions of deleted accounts exist; restoring NOT NULL would lose their history.');
        }
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
