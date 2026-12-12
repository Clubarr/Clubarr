<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** R11 cancellation reason on the subscription, R5 reminder days per product line (revision 4 §4.18). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_subscriptions', function (Blueprint $table) {
            $table->string('cancel_reason', 40)->nullable();
            $table->text('cancel_comment')->nullable(); // encrypted cast
        });
        Schema::table('commerce_product_lines', function (Blueprint $table) {
            // null: the default (7 days for yearly plans, off otherwise); 0: off.
            $table->unsignedSmallInteger('renewal_reminder_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commerce_product_lines', fn (Blueprint $table) => $table->dropColumn('renewal_reminder_days'));
        Schema::table('commerce_subscriptions', fn (Blueprint $table) => $table->dropColumn(['cancel_reason', 'cancel_comment']));
    }
};
