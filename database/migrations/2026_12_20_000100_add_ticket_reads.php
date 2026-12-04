<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_reads', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('message_id');
            $table->primary(['ticket_id', 'user_id']);
        });
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->index(['ticket_id', 'from_staff', 'id'], 'ticket_messages_incoming_index');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_messages', fn (Blueprint $table) => $table->dropIndex('ticket_messages_incoming_index'));
        Schema::dropIfExists('ticket_reads');
    }
};
