<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_servers', function (Blueprint $table) {
            $table->json('inactivity_rules')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('inactivity_exempt')->default(false);
            $table->timestamp('inactivity_grace_until')->nullable();
        });
        Schema::table('member_groups', function (Blueprint $table) {
            $table->boolean('inactivity_exempt')->default(false);
        });
        Schema::table('server_accounts', function (Blueprint $table) {
            $table->timestamp('inactive_warned_at')->nullable();
            $table->timestamp('inactive_paused_at')->nullable();
            $table->timestamp('inactivity_grace_until')->nullable();
        });
        Schema::table('waitlist_entries', function (Blueprint $table) {
            $table->string('queue_key', 32)->default('shared');
            $table->foreignId('media_server_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('returning_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->boolean('priority')->default(false);
            $table->timestamp('delivery_failed_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->unique(['email', 'queue_key']);
        });
        Schema::table('waitlist_entries', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });
    }

    public function down(): void
    {
        // Earlier versions allow only one waitlist record per email.
        DB::table('waitlist_entries')->where('queue_key', '!=', 'shared')->delete();
        Schema::table('waitlist_entries', function (Blueprint $table) {
            $table->unique('email');
            $table->dropUnique(['email', 'queue_key']);
            $table->dropConstrainedForeignId('media_server_id');
            $table->dropConstrainedForeignId('returning_user_id');
            $table->dropColumn(['queue_key', 'priority', 'delivery_failed_at', 'queued_at']);
        });
        Schema::table('server_accounts', fn (Blueprint $table) => $table->dropColumn(['inactive_warned_at', 'inactive_paused_at', 'inactivity_grace_until']));
        Schema::table('member_groups', fn (Blueprint $table) => $table->dropColumn('inactivity_exempt'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['inactivity_exempt', 'inactivity_grace_until']));
        Schema::table('media_servers', fn (Blueprint $table) => $table->dropColumn('inactivity_rules'));
    }
};
