<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tickets: conversations with members (and with people who applied, through
 * a private link). The old "problems" become tickets with their answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('access_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_name', 100)->nullable();
            $table->string('guest_email', 190)->nullable();
            $table->char('guest_token_hash', 64)->nullable()->unique();
            $table->foreignId('media_server_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20)->default('other');
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open'); // open (waits for an admin) | answered (waits for them) | closed
            $table->string('subject', 150);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_staff')->default(false);
            $table->text('body');
            $table->string('via', 10)->default('web'); // web | mail
            $table->timestamp('created_at')->nullable();
        });

        if (Schema::hasTable('problem_reports')) {
            foreach (DB::table('problem_reports')->orderBy('id')->get() as $report) {
                $id = DB::table('tickets')->insertGetId([
                    'user_id' => $report->user_id, 'media_server_id' => $report->media_server_id, 'category' => 'playback', 'subject' => $report->subject,
                    'status' => $report->status === 'closed' ? 'closed' : ($report->replied_at ? 'answered' : 'open'),
                    'last_activity_at' => $report->replied_at ?? $report->created_at, 'created_at' => $report->created_at, 'updated_at' => $report->updated_at,
                ]);
                DB::table('ticket_messages')->insert(['ticket_id' => $id, 'user_id' => $report->user_id, 'from_staff' => false, 'body' => $report->body, 'created_at' => $report->created_at]);
                if ($report->reply) {
                    DB::table('ticket_messages')->insert(['ticket_id' => $id, 'from_staff' => true, 'body' => $report->reply, 'created_at' => $report->replied_at ?? $report->updated_at]);
                }
            }
            Schema::drop('problem_reports');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
    }
};
