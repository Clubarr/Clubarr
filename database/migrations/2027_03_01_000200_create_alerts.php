<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: the alert center. One row per problem while it lasts (a
 * fingerprint keeps one open row per server, integration or rule), with
 * when it began, was last seen, acknowledged and resolved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('rule', 40);
            $table->string('fingerprint', 191);
            $table->string('severity', 10);
            $table->string('status', 15);
            $table->string('title', 200);
            $table->string('detail', 500)->nullable();
            $table->json('meta')->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('opened_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->index(['status', 'rule']);
            $table->index(['fingerprint', 'status']);
            $table->index('opened_at');
            $table->index('acknowledged_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
