<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A provider plan fixes what is charged: reuse it only for identical terms (amount, currency, interval, count, trial). */
return new class extends Migration
{
    public function up(): void
    {
        // Rows without terms cannot be matched safely; plans are recreated on demand (dev/sandbox only so far).
        DB::table('commerce_price_gateway_refs')->delete();
        Schema::table('commerce_price_gateway_refs', function (Blueprint $table) {
            $table->char('terms_hash', 64)->default('');
        });
        Schema::table('commerce_price_gateway_refs', function (Blueprint $table) {
            $table->index('price_id', 'commerce_price_refs_price_idx'); // keeps the price FK indexed (MariaDB 1553)
            $table->dropUnique('commerce_price_refs_uq');
            $table->unique(['price_id', 'gateway_account_id', 'terms_hash'], 'commerce_price_refs_terms_uq');
        });
    }

    public function down(): void
    {
        DB::table('commerce_price_gateway_refs')->delete();
        Schema::table('commerce_price_gateway_refs', function (Blueprint $table) {
            $table->unique(['price_id', 'gateway_account_id'], 'commerce_price_refs_uq');
            $table->dropUnique('commerce_price_refs_terms_uq');
            $table->dropIndex('commerce_price_refs_price_idx');
        });
        Schema::table('commerce_price_gateway_refs', function (Blueprint $table) {
            $table->dropColumn('terms_hash');
        });
    }
};
