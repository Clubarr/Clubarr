<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: where each playback came from (IP, LAN, country when the admin
 * turned geolocation on), on which device, and the media devices each
 * member uses. IPs are cleared after the retention the admin sets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('play_sessions', function (Blueprint $table) {
            $table->string('ip', 45)->nullable();
            $table->boolean('local')->nullable();
            $table->string('country', 2)->nullable();
            $table->string('device_id', 120)->nullable();
            $table->string('control_id', 64)->nullable();
            $table->index(['source', 'ended_at', 'last_seen_at']); // the enforcer's live playbacks, every minute
        });
        Schema::create('member_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->string('device_key', 64); // sha256 of server + device id (or client + name)
            $table->string('name', 120)->nullable();
            $table->string('client', 80)->nullable();
            $table->string('platform', 80)->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('last_country', 2)->nullable();
            $table->boolean('trusted')->default(false);
            $table->boolean('blocked')->default(false);
            $table->unsignedInteger('plays')->default(0);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['user_id', 'device_key']);
            $table->index('media_server_id');
            $table->index('last_seen_at');
        });
        // Optional, local IP-to-country data the admin imports (clubarr:geo-import); never fetched by Clubarr.
        Schema::create('geo_ranges', function (Blueprint $table) {
            $table->id();
            $table->string('ip_from', 32); // 16 bytes as hex (IPv4 as ::ffff:a.b.c.d), so text order is address order
            $table->string('ip_to', 32);
            $table->string('country', 2);
            $table->index('ip_from');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_ranges');
        Schema::dropIfExists('member_devices');
        Schema::table('play_sessions', function (Blueprint $table) {
            $table->dropIndex(['source', 'ended_at', 'last_seen_at']);
            $table->dropColumn(['ip', 'local', 'country', 'device_id', 'control_id']);
        });
    }
};
