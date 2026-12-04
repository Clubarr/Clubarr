<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_requests', fn (Blueprint $table) => $table->foreignId('playback_server_id')->nullable()->constrained('media_servers')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('media_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('playback_server_id'));
    }
};
