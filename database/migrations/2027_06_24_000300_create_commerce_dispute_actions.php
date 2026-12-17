<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_dispute_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('commerce_disputes')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('revision');
            $table->string('action', 16);
            $table->string('status', 16);
            $table->string('idempotency_key', 64)->unique();
            $table->string('provider_status', 32)->nullable();
            $table->timestamps();
            $table->unique(['dispute_id', 'revision'], 'commerce_dispute_action_revision_uq');
            $table->index(['dispute_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_dispute_actions');
    }
};
