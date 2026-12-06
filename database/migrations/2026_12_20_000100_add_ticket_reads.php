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
        Schema::table('ticket_messages', function (Blueprint $table) {
            // MySQL/MariaDB dropped their own index for the ticket_id foreign key when this one (starting with
            // ticket_id) came; give it back before removing this one, or they refuse.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->index('ticket_id');
            }
            $table->dropIndex('ticket_messages_incoming_index');
        });
        Schema::dropIfExists('ticket_reads');
    }
};
