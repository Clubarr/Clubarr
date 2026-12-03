<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_requests', function (Blueprint $table) {
            $table->json('imported_episodes')->nullable();
            $table->json('playable_episodes')->nullable();
            $table->boolean('email_when_ready')->default(false);
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('ready_read_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_requests', fn (Blueprint $table) => $table->dropColumn([
            'imported_episodes', 'playable_episodes', 'email_when_ready', 'ready_at', 'ready_read_at',
        ]));
    }
};
