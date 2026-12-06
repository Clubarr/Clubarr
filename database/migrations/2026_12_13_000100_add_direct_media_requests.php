<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_servers', function (Blueprint $table) {
            $table->text('request_settings')->nullable();
        });
        Schema::table('media_requests', function (Blueprint $table) {
            $table->foreignId('media_server_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('arr_title_id')->nullable();
            $table->string('server_name')->nullable();
            $table->unsignedInteger('season_number')->nullable();
            $table->json('episode_numbers')->nullable();
            $table->unsignedInteger('cost')->default(1);
            $table->unsignedInteger('fulfilled_units')->default(0);
            $table->unsignedInteger('refunded_units')->default(0);
            $table->string('status', 20)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('next_check_at')->nullable()->index();
            $table->index(['media_server_id', 'type', 'arr_title_id', 'season_number'], 'media_requests_destination_index');
        });
    }

    public function down(): void
    {
        // The foreign key first: MySQL/MariaDB use the destination index for it and refuse to drop that index before.
        Schema::table('media_requests', fn (Blueprint $table) => $table->dropForeign(['media_server_id']));
        Schema::table('media_requests', function (Blueprint $table) {
            $table->dropIndex('media_requests_destination_index');
            $table->dropIndex(['next_check_at']);
            $table->dropColumn('media_server_id');
            $table->dropColumn(['arr_title_id', 'server_name', 'season_number', 'episode_numbers', 'cost', 'fulfilled_units', 'refunded_units', 'status', 'expires_at', 'next_check_at']);
        });
        Schema::table('media_servers', fn (Blueprint $table) => $table->dropColumn('request_settings'));
    }
};
