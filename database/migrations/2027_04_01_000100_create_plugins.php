<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: installed plugins (their files live in the plugins folder, in
 * /config in Docker) and the errors they caused. config is encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugins', function (Blueprint $table) {
            $table->string('id', 83)->primary();
            $table->string('name', 80);
            $table->string('version', 40);
            $table->string('type', 12);
            $table->string('state', 12);
            $table->string('source', 300);
            $table->boolean('verified')->default(false);
            $table->json('manifest');
            $table->text('config')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->foreignId('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'state']);
            $table->index('installed_by');
        });

        Schema::create('plugin_errors', function (Blueprint $table) {
            $table->id();
            $table->string('plugin_id', 83);
            $table->string('message', 500);
            $table->string('context', 200)->nullable();
            $table->timestamp('created_at');
            $table->index(['plugin_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_errors');
        Schema::dropIfExists('plugins');
    }
};
