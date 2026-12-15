<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_exceptions', function (Blueprint $table) {
            $table->bigInteger('revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('access_exceptions')->whereNotNull('revoked_at')->exists()) {
            throw new RuntimeException('Rollback would reactivate revoked access exceptions.');
        }

        Schema::table('access_exceptions', function (Blueprint $table) {
            $table->dropColumn('revoked_at');
        });
    }
};
