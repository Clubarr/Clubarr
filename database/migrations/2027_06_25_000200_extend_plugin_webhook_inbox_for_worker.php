<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plugin_webhook_inbox', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 40)->nullable();
            $table->index(['status', 'next_attempt_at'], 'plugin_webhook_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('plugin_webhook_inbox', function (Blueprint $table) {
            $table->dropIndex('plugin_webhook_due_idx');
            $table->dropColumn(['attempts', 'next_attempt_at', 'processed_at', 'last_error']);
        });
    }
};
