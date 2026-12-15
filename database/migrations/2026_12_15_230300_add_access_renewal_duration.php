<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_memberships', function (Blueprint $table) {
            $table->unsignedBigInteger('renewal_duration_seconds')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('access_memberships')->where('auto_renew', true)->exists()) {
            throw new RuntimeException('Disable access renewals before dropping their duration.');
        }

        Schema::table('access_memberships', function (Blueprint $table) {
            $table->dropColumn('renewal_duration_seconds');
        });
    }
};
