<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_requests', fn (Blueprint $table) => $table->foreignId('wish_id')->nullable()->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('media_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('wish_id'));
    }
};
