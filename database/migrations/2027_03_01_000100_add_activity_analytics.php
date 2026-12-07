<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 (Analytics & Monitoring).
 *
 * play_sessions: one row per playback Clubarr saw (or imported from
 * Tracearr/Tautulli, or from a server's history). watched_ms is null when the
 * source does not say how long was watched. Removed with the member.
 *
 * activity_samples: per server and collection tick, how many streams and how
 * they played; kept short, for peaks and the time of day.
 *
 * activity_daily: per server and day, the numbers long ranges need.
 *
 * server_checks: how long the check took and why it failed; media_servers
 * remembers the version the server last reported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('play_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('session_key', 140);
            $table->string('remote_user', 120)->nullable();
            $table->string('title', 250);
            $table->string('show', 250)->nullable();
            $table->string('episode', 250)->nullable();
            $table->string('media_type', 20)->nullable();
            $table->string('poster_ref', 200)->nullable();
            $table->string('library', 120)->nullable();
            $table->string('client', 80)->nullable();
            $table->string('device', 120)->nullable();
            $table->string('platform', 80)->nullable();
            $table->string('decision', 20)->nullable();
            $table->string('transcode_reason', 200)->nullable();
            $table->boolean('hardware')->nullable();
            $table->string('video_codec', 30)->nullable();
            $table->string('audio_codec', 30)->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('bitrate_kbps')->nullable();
            $table->unsignedInteger('bandwidth_kbps')->nullable();
            $table->unsignedInteger('peak_bandwidth_kbps')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->unsignedBigInteger('position_ms')->nullable();
            $table->unsignedBigInteger('watched_ms')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('ended_at')->nullable();
            $table->unique(['media_server_id', 'session_key', 'started_at']);
            $table->index('started_at');
            $table->index(['user_id', 'started_at']);
            $table->index(['media_server_id', 'ended_at']);
        });

        Schema::create('activity_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sampled_at');
            $table->unsignedSmallInteger('streams');
            $table->unsignedSmallInteger('transcodes');
            $table->unsignedSmallInteger('direct_streams');
            $table->unsignedSmallInteger('direct_plays');
            $table->unsignedInteger('bandwidth_kbps');
            $table->index('sampled_at');
            $table->index(['media_server_id', 'sampled_at']);
        });

        Schema::create('activity_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('plays');
            $table->unsignedBigInteger('watched_ms');
            $table->unsignedInteger('users');
            $table->unsignedSmallInteger('peak_streams');
            $table->unsignedInteger('transcodes');
            $table->unsignedInteger('direct_streams');
            $table->unsignedInteger('direct_plays');
            $table->unsignedInteger('peak_bandwidth_kbps');
            $table->unique(['date', 'media_server_id']);
            $table->index('media_server_id');
        });

        Schema::table('server_checks', function (Blueprint $table) {
            $table->unsignedInteger('response_ms')->nullable();
            $table->string('error', 300)->nullable();
        });

        Schema::table('media_servers', function (Blueprint $table) {
            $table->string('version', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_servers', function (Blueprint $table) {
            $table->dropColumn('version');
        });
        Schema::table('server_checks', function (Blueprint $table) {
            $table->dropColumn(['response_ms', 'error']);
        });
        Schema::dropIfExists('activity_daily');
        Schema::dropIfExists('activity_samples');
        Schema::dropIfExists('play_sessions');
    }
};
