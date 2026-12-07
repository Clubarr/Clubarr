<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (Intelligent Automation).
 *
 * workflows: a named automation, off until an admin turns it on. trigger_type
 * and trigger_key copy the active version's trigger so an audit entry finds
 * its workflows with one indexed query.
 *
 * workflow_versions: every save is a new, unchanged graph (nodes and edges,
 * never secrets); runs keep the version they ran.
 *
 * workflow_runs: one run of a workflow for one event or schedule slot.
 * idempotency_key is unique, so the same event never runs a workflow twice.
 * cursor holds the nodes still to run, so a run goes on after a restart.
 *
 * workflow_run_steps: what each node did in a run (one row per node,
 * updated on retries).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('enabled')->default(false);
            $table->unsignedBigInteger('active_version_id')->nullable();
            $table->string('trigger_type', 20)->nullable();
            $table->string('trigger_key', 80)->nullable();
            $table->string('template_key', 60)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['enabled', 'trigger_type', 'trigger_key']);
            $table->index('created_by');
        });

        Schema::create('workflow_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->json('graph');
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['workflow_id', 'number']);
            $table->index('created_by');
        });

        Schema::create('workflow_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_version_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('trigger', 20);
            $table->unsignedBigInteger('event_id')->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('idempotency_key', 191)->unique();
            $table->boolean('dry_run')->default(false);
            $table->unsignedTinyInteger('depth')->default(0);
            $table->foreignId('parent_run_id')->nullable()->constrained('workflow_runs')->nullOnDelete();
            $table->json('context')->nullable();
            $table->json('cursor')->nullable();
            $table->timestamp('resume_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'resume_at']);
            $table->index(['workflow_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['created_at']);
            $table->index('workflow_version_id');
            $table->index('parent_run_id');
            $table->index('started_by');
            $table->index('approved_by');
        });

        Schema::create('workflow_run_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_run_id')->constrained()->cascadeOnDelete();
            $table->string('node_id', 64);
            $table->string('type', 64);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->json('output')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unique(['workflow_run_id', 'node_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_run_steps');
        Schema::dropIfExists('workflow_runs');
        Schema::dropIfExists('workflow_versions');
        Schema::dropIfExists('workflows');
    }
};
