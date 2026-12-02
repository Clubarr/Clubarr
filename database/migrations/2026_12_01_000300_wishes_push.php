<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wishes (titles members want, with votes) and push notifications (the
 * browsers that may get them, and the short messages they fetch).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('open')->index(); // open | added | declined
            $table->string('answer', 500)->nullable();
            $table->unsignedInteger('votes')->default(0);
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('wish_votes', function (Blueprint $table) {
            $table->foreignId('wish_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['wish_id', 'user_id']);
        });
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
        });
        Schema::create('push_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('body', 300);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('wish_votes');
        Schema::dropIfExists('wishes');
    }
};
