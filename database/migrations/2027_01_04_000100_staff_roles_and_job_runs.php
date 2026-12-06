<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (Admin Control Center).
 *
 * staff_roles: roles a full admin makes, with their own permissions. Existing
 * admins keep admin_role null (full admin) or "moderator"; nothing changes
 * for them.
 *
 * job_runs: one row per queued job that ran (name, queue, how long it waited
 * and took, and how it ended), kept 14 days, for the job manager. Never the
 * job's data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('name', 60);
            $table->string('description', 255)->nullable();
            $table->json('permissions');
            $table->timestamps();
        });

        Schema::create('job_runs', function (Blueprint $table) {
            $table->id();
            $table->string('job_id', 64)->nullable();
            $table->string('name', 120);
            $table->string('queue', 40);
            $table->string('status', 12);
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->unsignedInteger('wait_ms')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->index(['started_at']);
            $table->index(['name', 'started_at']);
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_runs');
        Schema::dropIfExists('staff_roles');
    }
};
