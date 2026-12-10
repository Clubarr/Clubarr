<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** F5-7 (contract revision 2): public id, immutable renewal quote, idempotency, provider reference and failure reason. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_subscription_changes', function (Blueprint $table) {
            $table->ulid('public_id')->nullable()->unique('commerce_sub_changes_public_uq');
            $table->json('quote')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique('commerce_sub_changes_idem_uq');
            $table->string('provider_change_ref', 190)->nullable();
            $table->string('failure_reason', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commerce_subscription_changes', function (Blueprint $table) {
            $table->dropUnique('commerce_sub_changes_idem_uq');
            $table->dropUnique('commerce_sub_changes_public_uq');
            $table->dropColumn(['public_id', 'quote', 'idempotency_key', 'provider_change_ref', 'failure_reason']);
        });
    }
};
