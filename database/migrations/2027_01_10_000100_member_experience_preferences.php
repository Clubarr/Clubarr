<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: what a member chooses for themselves. All three are empty for
 * existing members, which means exactly what 0.31 did: the site's language,
 * every notification on, and no onboarding to finish.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 8)->nullable();
            $table->json('notification_preferences')->nullable();
            $table->json('onboarding')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locale', 'notification_preferences', 'onboarding']);
        });
    }
};
