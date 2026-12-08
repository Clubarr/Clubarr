<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ignored_remote_accounts', function (Blueprint $table) {
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->string('account_key', 64);
            $table->primary(['media_server_id', 'account_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ignored_remote_accounts');
    }
};
