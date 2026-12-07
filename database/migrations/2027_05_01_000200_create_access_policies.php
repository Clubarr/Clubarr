<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: access policies (rules per scope, monitor mode by default),
 * the security events they and the sharing detection raise, and every
 * enforcement step taken (or that would have been, in monitor mode or a
 * dry-run).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->boolean('enabled')->default(true);
            $table->string('mode', 10)->default('monitor'); // monitor | enforce
            $table->boolean('dry_run')->default(false);
            $table->string('scope', 12)->default('global'); // global | server | group | membership | member
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('scope_value', 20)->nullable(); // membership: timed | unlimited
            $table->integer('priority')->default(0);
            $table->json('rules');
            $table->json('actions');
            $table->json('exempt_user_ids')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['enabled', 'scope']);
            $table->index('created_by');
        });
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('access_policy_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('media_server_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30); // violation | sharing | device | login
            $table->string('rule', 60)->nullable();
            $table->string('severity', 10)->default('warning');
            $table->unsignedTinyInteger('risk')->default(0);
            $table->string('status', 12)->default('open'); // open | acknowledged | resolved | dismissed
            $table->string('fingerprint', 64);
            $table->string('title', 200);
            $table->json('details')->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['fingerprint', 'status']);
            $table->index(['status', 'last_seen_at']);
            $table->index(['user_id', 'type']);
            $table->index('access_policy_id');
            $table->index('media_server_id');
            $table->index('handled_by');
        });
        Schema::create('enforcement_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('access_policy_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('status', 16); // done | monitor | dry_run | skipped | failed | awaiting | approved | declined | reverted
            $table->string('reason', 300)->nullable();
            $table->json('details')->nullable();
            $table->timestamp('until')->nullable(); // a suspension's end
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'action', 'created_at']);
            $table->index(['status', 'until']);
            $table->index('security_event_id');
            $table->index('access_policy_id');
            $table->index('decided_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enforcement_actions');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('access_policies');
    }
};
