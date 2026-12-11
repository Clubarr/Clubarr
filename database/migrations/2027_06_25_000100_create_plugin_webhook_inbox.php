<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_webhook_inbox', function (Blueprint $table) {
            $table->id();
            $table->string('plugin_id', 83);
            $table->string('endpoint', 60);
            $table->string('event_key', 64);
            $table->string('body_hash', 64);
            $table->longText('payload');
            $table->string('status', 20)->default('received');
            $table->timestamps();
            $table->unique(['plugin_id', 'endpoint', 'event_key'], 'plugin_webhook_event_uq');
            $table->index(['plugin_id', 'status'], 'plugin_webhook_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_webhook_inbox');
    }
};
