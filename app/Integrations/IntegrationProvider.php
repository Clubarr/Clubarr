<?php

namespace App\Integrations;

use App\Enums\ServerType;
use App\MediaServers\Contracts\ChangesLibraries;
use App\MediaServers\Contracts\ChecksRequestPlayback;
use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\CreatesUsers;
use App\MediaServers\Contracts\LimitsStreaming;
use App\MediaServers\Contracts\ListsRecentlyAdded;
use App\MediaServers\Contracts\MessagesSessions;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Contracts\ReadsWatchHistory;
use App\MediaServers\Contracts\SearchesLibrary;
use App\MediaServers\Contracts\SharesWithPlexAccounts;
use App\MediaServers\Contracts\ShowsPosters;
use App\MediaServers\Contracts\UsesClaimLinks;
use App\MediaServers\Contracts\VerifiesLogins;

/** The built-in integration catalogue. Media driver capabilities remain in ServerType. */
enum IntegrationProvider: string
{
    case Plex = 'plex';
    case Jellyfin = 'jellyfin';
    case Emby = 'emby';
    case Silo = 'silo';
    case Seerr = 'seerr';
    case Sonarr = 'sonarr';
    case Radarr = 'radarr';
    case Tracearr = 'tracearr';
    case Tautulli = 'tautulli';
    case Discord = 'discord';

    public function mediaType(): ?ServerType
    {
        return ServerType::tryFrom($this->value);
    }

    public function label(): string
    {
        return $this->mediaType()?->label() ?? self::globalApiOptions()[$this->value] ?? 'Discord';
    }

    /**
     * Implemented adapter features, not a promise of remote permissions or runtime availability.
     *
     * @return list<string>
     */
    public function capabilities(): array
    {
        $type = $this->mediaType();
        if ($type === null) {
            return ['connection_test', ...match ($this) {
                self::Seerr => ['catalogue_search', 'requests', 'request_decisions', 'member_mapping'],
                self::Sonarr, self::Radarr => ['catalogue_search', 'requests', 'download_queue', 'download_refresh'],
                self::Tracearr, self::Tautulli => ['live_sessions', 'watch_history', 'terminate_sessions', 'recently_added', 'posters'],
                self::Discord => ['account_linking', 'member_roles', 'direct_messages', 'slash_commands'],
                default => [],
            }];
        }

        $capabilities = ['connection_test', 'libraries', 'accounts'];
        foreach ([
            'change_libraries' => ChangesLibraries::class,
            'request_playback' => ChecksRequestPlayback::class,
            'terminate_sessions' => ControlsSessions::class,
            'create_users' => CreatesUsers::class,
            'stream_limits' => LimitsStreaming::class,
            'recently_added' => ListsRecentlyAdded::class,
            'session_messages' => MessagesSessions::class,
            'live_sessions' => ReadsSessions::class,
            'watch_history' => ReadsWatchHistory::class,
            'library_search' => SearchesLibrary::class,
            'plex_shares' => SharesWithPlexAccounts::class,
            'posters' => ShowsPosters::class,
            'claim_links' => UsesClaimLinks::class,
            'verify_logins' => VerifiesLogins::class,
        ] as $capability => $contract) {
            if ($type->can($contract)) {
                $capabilities[] = $capability;
            }
        }

        return $capabilities;
    }

    /** @return array<string, string> Global URL/key integrations, in admin display order. */
    public static function globalApiOptions(): array
    {
        return [
            self::Tracearr->value => 'Tracearr',
            self::Tautulli->value => 'Tautulli',
            self::Seerr->value => 'Seerr',
            self::Sonarr->value => 'Sonarr',
            self::Radarr->value => 'Radarr',
        ];
    }
}
