<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_member_states', function (Blueprint $table) {
            $table->bigInteger('due_at')->nullable()->index();
            $table->unsignedInteger('failures')->default(0);
            $table->bigInteger('claimed_at')->nullable();
        });
        Schema::table('access_account_states', function (Blueprint $table) {
            $table->json('verified')->nullable();
            $table->bigInteger('retry_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->boolean('manual_hold')->default(false);
        });
    }

    public function down(): void
    {
        if (DB::table('access_member_states')->where('authority', '!=', 'legacy')->exists()
            || DB::table('access_account_states')->whereNotNull('applied_version')->exists()) {
            throw new RuntimeException('Return managed accounts to verified legacy authority first.');
        }

        Schema::table('access_account_states', function (Blueprint $table) {
            $table->dropColumn(['verified', 'manual_hold', 'retry_at', 'attempts']);
        });
        Schema::table('access_member_states', function (Blueprint $table) {
            $table->dropIndex(['due_at']);
            $table->dropColumn(['due_at', 'failures', 'claimed_at']);
        });
    }
};
