<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invitations V3 for paid and gift invitations (architecture revision 4 §4.4). Additive; existing invitations stay "manual". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->string('source', 20)->default('manual');
            $table->foreignId('order_item_id')->nullable()->constrained('commerce_order_items')->restrictOnDelete();
            $table->foreignId('bound_user_id')->nullable()->index('invitations_bound_user_idx')->constrained('users')->nullOnDelete();
            $table->char('recipient_email_hash', 64)->nullable();
            $table->char('claim_token_hash', 64)->nullable();
            $table->foreignId('claimed_by')->nullable()->index('invitations_claimed_by_idx')->constrained('users')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->string('delivery', 10)->nullable();
            $table->unique('order_item_id', 'invitations_order_item_uq');
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            // MariaDB/MySQL: the foreign key uses the unique index, so it goes first.
            $table->dropForeign(['order_item_id']);
            $table->dropUnique('invitations_order_item_uq');
            $table->dropForeign(['bound_user_id']);
            $table->dropForeign(['claimed_by']);
            $table->dropIndex('invitations_bound_user_idx');
            $table->dropIndex('invitations_claimed_by_idx');
            $table->dropColumn(['source', 'order_item_id', 'bound_user_id', 'recipient_email_hash', 'claim_token_hash', 'claimed_by', 'claimed_at', 'delivery']);
        });
    }
};
