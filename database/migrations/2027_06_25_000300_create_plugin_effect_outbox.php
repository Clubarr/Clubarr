<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_effect_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('plugin_id', 83);
            $table->unsignedBigInteger('receipt_id');
            $table->string('kind', 60);
            $table->string('reference', 128);
            $table->string('effect_key', 64)->unique();
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->index(['plugin_id', 'status'], 'plugin_effect_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_effect_outbox');
    }
};
