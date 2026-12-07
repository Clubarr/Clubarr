<?php

namespace App\Automation;

use App\MediaServers\Contracts\ChangesLibraries;
use App\MediaServers\Contracts\CreatesUsers;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Contracts\ReadsWatchHistory;
use App\MediaServers\Contracts\SharesWithPlexAccounts;
use App\MediaServers\Contracts\UsesClaimLinks;
use App\MediaServers\DriverFactory;
use App\Models\MediaServer;

/**
 * What a media server can do, read from the interfaces its driver
 * implements: nothing is assumed. Every server can be checked, list its
 * users and libraries, and disable, enable and remove a user.
 *
 * Plex invites by sharing with a Plex account and changes libraries; Jellyfin
 * and Emby create users, set passwords and change libraries; Silo makes
 * users through a claim link and sets libraries only when the link is made.
 */
final class Capabilities
{
    public const BASE = ['users.list', 'users.disable', 'users.enable', 'users.delete', 'libraries.list'];

    public const LABELS = [
        'users.list' => 'List users', 'users.disable' => 'Disable a user', 'users.enable' => 'Enable a user', 'users.delete' => 'Remove a user',
        'libraries.list' => 'List libraries', 'users.create' => 'Create users', 'users.password' => 'Set passwords', 'users.share' => 'Invite by Plex share',
        'users.claim' => 'Invite by claim link', 'libraries.set' => 'Change library access', 'history.read' => 'Read watch history', 'sessions.read' => 'Read live sessions',
    ];

    /** @var array<string, list<string>> */
    private static array $cache = [];

    /** @return list<string> */
    public static function for(MediaServer $server): array
    {
        return self::$cache[$server->type->value] ??= self::of(app(DriverFactory::class)->for($server));
    }

    public static function has(MediaServer $server, string $capability): bool
    {
        return in_array($capability, self::for($server), true);
    }

    /** @return list<string> */
    private static function of(object $driver): array
    {
        return array_merge(self::BASE, array_keys(array_filter([
            'users.create' => $driver instanceof CreatesUsers,
            'users.password' => $driver instanceof CreatesUsers,
            'users.share' => $driver instanceof SharesWithPlexAccounts,
            'users.claim' => $driver instanceof UsesClaimLinks,
            'libraries.set' => $driver instanceof ChangesLibraries,
            'history.read' => $driver instanceof ReadsWatchHistory,
            'sessions.read' => $driver instanceof ReadsSessions,
        ])));
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
