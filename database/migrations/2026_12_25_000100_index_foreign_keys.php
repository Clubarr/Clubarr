<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An index on every foreign key that has none. SQLite and PostgreSQL don't
 * make one by themselves (MySQL/MariaDB do), so lookups by these columns
 * read the whole table, and deleting a member or a server had to scan every
 * table that points at it. Only adds indexes: no data changes, and an index
 * that already exists on the column (with any name) is left alone.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> table => columns */
    private const KEYS = [
        'access_requests' => ['decided_by', 'invitation_id', 'renew_of', 'template_id'],
        'announcements' => ['created_by', 'media_server_id'],
        'api_keys' => ['created_by'],
        'audit_logs' => ['actor_id'],
        'claims' => ['created_by'],
        'club_posts' => ['user_id'],
        'club_reports' => ['user_id'],
        'extension_requests' => ['decided_by', 'user_id'],
        'extra_users' => ['user_id'],
        'invitation_media_server' => ['media_server_id'],
        'invitation_progress' => ['user_id'],
        'invitations' => ['created_by', 'member_group_id', 'wizard_bundle_id'],
        'maintenances' => ['created_by', 'media_server_id'],
        'media_requests' => ['playback_server_id', 'wish_id'],
        'member_group_user' => ['user_id'],
        'movie_night_user' => ['user_id'],
        'movie_nights' => ['created_by', 'media_server_id'],
        'newsletters' => ['created_by'],
        'push_messages' => ['user_id'],
        'push_subscriptions' => ['user_id'],
        'sent_mails' => ['user_id'],
        'server_accounts' => ['invitation_id'],
        'server_checks' => ['media_server_id'],
        'ticket_messages' => ['user_id'],
        'ticket_reads' => ['user_id'],
        'tickets' => ['access_request_id', 'assigned_to', 'media_server_id', 'user_id'],
        'waitlist_entries' => ['invitation_id', 'media_server_id', 'returning_user_id'],
        'wish_votes' => ['user_id'],
        'wishes' => ['user_id'],
        'wizard_steps' => ['media_server_id', 'wizard_bundle_id'],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $missing = array_values(array_filter($columns, fn (string $column) => Schema::hasColumn($table, $column) && ! $this->leads($table, $column)));
            if ($missing === []) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($table, $missing) {
                foreach ($missing as $column) {
                    $blueprint->index($column, $this->name($table, $column));
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::KEYS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                $name = $this->name($table, $column);
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
                }
            }
        }
    }

    /** Is there an index whose first column is this one (so lookups by it already use an index)? */
    private function leads(string $table, string $column): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['columns'][0] ?? null) === $column) {
                return true;
            }
        }

        return false;
    }

    private function name(string $table, string $column): string
    {
        return $table.'_'.$column.'_fk_index';
    }
};
