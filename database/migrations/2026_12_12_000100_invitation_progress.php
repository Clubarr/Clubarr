<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How far someone got with an invitation: opened, account made, and then
 * (from the server accounts) waiting for Plex or Silo, or done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitation_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('own_account')->default(false); // added to an account that already existed
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('account_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['invitation_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_progress');
    }
};
