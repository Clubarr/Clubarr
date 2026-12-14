<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->string('banner_type', 16)->default('info');
            $table->boolean('banner_dismissible')->default(false);
            $table->timestamp('banner_starts_at')->nullable();
        });
        Schema::create('announcement_dismissals', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['announcement_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_dismissals');
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn(['banner_type', 'banner_dismissible', 'banner_starts_at']);
        });
    }
};
