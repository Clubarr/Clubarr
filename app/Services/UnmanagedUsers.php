<?php

namespace App\Services;

use App\MediaServers\Data\RemoteUser;
use App\Models\MediaServer;
use Illuminate\Support\Facades\DB;

final class UnmanagedUsers
{
    private static function key(MediaServer $server, string $remote): string
    {
        return hash('sha256', $server->type->value.'|'.$server->url.'|'.$remote);
    }

    /** @return array<string, true> */
    public static function ignored(MediaServer $server): array
    {
        return array_fill_keys(DB::table('ignored_remote_accounts')->where('media_server_id', $server->id)->pluck('account_key')->all(), true);
    }

    /** @param  array<string, true>  $ignored */
    public static function isIgnored(MediaServer $server, string $remote, array $ignored): bool
    {
        return isset($ignored[self::key($server, $remote)]);
    }

    public static function setIgnored(MediaServer $server, string $remote, bool $ignore): void
    {
        $identity = ['media_server_id' => $server->id, 'account_key' => self::key($server, $remote)];
        if ($ignore) {
            DB::table('ignored_remote_accounts')->insertOrIgnore($identity);
        } else {
            DB::table('ignored_remote_accounts')->where($identity)->delete();
        }
    }

    /** @param  list<RemoteUser>  $users  verified, unlinked non-admin accounts */
    public static function observe(MediaServer $server, array $users): int
    {
        $ignored = self::ignored($server);
        $count = count(array_filter($users, fn (RemoteUser $user) => ! self::isIgnored($server, $user->id, $ignored)));
        $current = $server->fresh();
        if ($current !== null && $current->type === $server->type && $current->url === $server->url && $current->api_key === $server->api_key && $current->is_enabled) {
            MediaServer::whereKey($server->id)->update(['settings' => json_encode(array_merge($current->settings ?? [], ['unlinked' => $count, 'unlinked_observed_at' => now()->toIso8601String()]))]);
        }

        return $count;
    }
}
