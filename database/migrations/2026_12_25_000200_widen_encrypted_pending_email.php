<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * invitations.pending_email is stored encrypted (about 250 characters and
 * more), but was a 190-character string. SQLite ignores that length, so it
 * worked there; PostgreSQL and MariaDB refused a member's invitation that
 * waits for approval. A text column, like every other encrypted one. The
 * values are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', fn (Blueprint $table) => $table->text('pending_email')->nullable()->change());
    }

    public function down(): void
    {
        // Not narrowed again: encrypted values don't fit in 190 characters.
    }
};
