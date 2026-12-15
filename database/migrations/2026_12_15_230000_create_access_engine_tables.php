<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 40);
            $table->string('source_id', 120);
            $table->string('price_kind', 16);
            $table->string('status', 16)->default('active');
            // UTC Unix seconds; null start is reserved for legacy imports.
            $table->bigInteger('starts_at')->nullable();
            $table->bigInteger('ends_at')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->boolean('is_trial')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->json('legacy_snapshot')->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'ends_at']);
        });

        Schema::create('access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->string('library_id')->nullable();
            // SQL unique constraints allow duplicate NULLs; use a non-null scope key.
            $table->string('scope_key', 64);
            $table->timestamps();
            $table->unique(['access_membership_id', 'media_server_id', 'scope_key'], 'access_grants_scope_unique');
            $table->index('media_server_id');
        });

        Schema::create('access_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('library_id')->nullable();
            $table->string('effect', 8);
            $table->text('reason');
            $table->bigInteger('starts_at');
            $table->bigInteger('ends_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['user_id', 'media_server_id']);
            $table->index('media_server_id');
            $table->index('created_by');
            $table->index('ends_at');
        });

        Schema::create('access_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 40);
            $table->string('source_id', 120);
            $table->string('kind', 40);
            $table->index('user_id');
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_events');
        Schema::dropIfExists('access_exceptions');
        Schema::dropIfExists('access_grants');
        Schema::dropIfExists('access_memberships');
    }
};
