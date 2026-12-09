<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_servers', function (Blueprint $table) {
            $table->string('monitoring_source', 20)->default('auto');
            $table->uuid('tracearr_server_id')->nullable()->unique();
            $table->timestamp('monitoring_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_servers', function (Blueprint $table) {
            $table->dropUnique(['tracearr_server_id']);
            $table->dropColumn(['monitoring_source', 'tracearr_server_id', 'monitoring_since']);
        });
    }
};
