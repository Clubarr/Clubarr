<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: API keys with scopes and their own request limit. Keys made
 * before keep exactly what they could do (scopes null: read, and invite
 * when they could invite).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->json('scopes')->nullable();
            $table->unsignedInteger('rate_limit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropColumn(['scopes', 'rate_limit']);
        });
    }
};
