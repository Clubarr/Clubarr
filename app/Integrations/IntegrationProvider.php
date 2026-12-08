<?php

namespace App\Integrations;

use App\Enums\ServerType;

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
