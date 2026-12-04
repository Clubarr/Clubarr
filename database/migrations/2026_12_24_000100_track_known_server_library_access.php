<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_accounts', function (Blueprint $table): void {
            $table->boolean('library_access_known')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('server_accounts', function (Blueprint $table): void {
            $table->dropColumn('library_access_known');
        });
    }
};
