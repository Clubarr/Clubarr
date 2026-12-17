<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('source', 24);
            $table->string('source_ref', 190);
            $table->foreignId('invitation_template_id')->nullable()->index()->constrained('invitations')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 16);
            $table->string('ended_reason', 100)->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source', 'source_ref'], 'member_entitlement_source_uq');
            $table->index(['user_id', 'status', 'ends_at'], 'member_entitlement_access_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_entitlements');
    }
};
