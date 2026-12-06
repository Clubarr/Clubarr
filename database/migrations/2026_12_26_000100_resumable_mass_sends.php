<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages and newsletters to many members remember how far they got (the
 * last member sent to) and who is sending them (a lease that runs out), so a
 * send stopped by a restart goes on where it stopped (see SendLease).
 *
 * Existing rows: a message with sent_at was sent before this change and is
 * finished. A newsletter still "sending" was cut off before this change;
 * who got it is not known, so it is marked sent rather than sent again.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['announcements', 'newsletters'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->unsignedBigInteger('send_cursor')->nullable();
                $blueprint->string('send_owner', 64)->nullable();
                $blueprint->timestamp('send_lease_until')->nullable();
                if ($table === 'announcements') {
                    $blueprint->timestamp('finished_at')->nullable();
                }
            });
        }
        DB::table('announcements')->whereNotNull('sent_at')->update(['finished_at' => DB::raw('sent_at')]);
        DB::table('newsletters')->where('status', 'sending')->update(['status' => 'sent', 'sent_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn(['send_cursor', 'send_owner', 'send_lease_until', 'finished_at']));
        Schema::table('newsletters', fn (Blueprint $table) => $table->dropColumn(['send_cursor', 'send_owner', 'send_lease_until']));
    }
};
