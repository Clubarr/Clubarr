<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        Schema::table('access_exceptions', function (Blueprint $table) {
            $table->dropColumn('revoked_at');
        });
    }
};
