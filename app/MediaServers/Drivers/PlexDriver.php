<?php

namespace App\MediaServers\Drivers;

use App\MediaServers\Contracts\ChangesLibraries;
use App\MediaServers\Contracts\ChecksRequestPlayback;
use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\ListsRecentlyAdded;
use App\MediaServers\Contracts\MediaServerDriver;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Contracts\SearchesLibrary;
use App\MediaServers\Contracts\SharesWithPlexAccounts;
use App\MediaServers\Data\LibraryData;
use App\MediaServers\Data\PlexIdentity;
use App\MediaServers\Data\RecentItem;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\Data\ServerInfo;
use App\MediaServers\Data\SessionData;
use App\MediaServers\MediaServerException;
use App\MediaServers\PlexShareException;
use App\MediaServers\ServerHttp;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Services\SiteSettings;

/**
 * Plex: members have their own plex.tv account, and the server owner shares
 * libraries with it (plex.tv's sharing API, as Plex Web uses it). The key is
 * the owner's Plex token. Tokens always go in headers, never in addresses.
 */
class PlexDriver implements ChangesLibraries, ChecksRequestPlayback, ControlsSessions, ListsRecentlyAdded, MediaServerDriver, ReadsSessions, SearchesLibrary, SharesWithPlexAccounts
{
    private ServerHttp $local;

    private ServerHttp $plexTv;

    private ServerHttp $clients;

    public function __construct(private MediaServer $server)
    {
        $headers = self::plexHeaders() + ['X-Plex-Token' => $server->api_key];
        $this->local = new ServerHttp($server->url, $headers, $server->name);
        $this->plexTv = new ServerHttp('https://plex.tv', $headers, 'plex.tv');
        $this->clients = new ServerHttp('https://clients.plex.tv', $headers, 'plex.tv');
    }

    /** @return array<string, string> */
    public static function plexHeaders(): array
    {
        return [
            'X-Plex-Product' => 'Clubarr',
            'X-Plex-Version' => (string) config('clubarr.version'),
            'X-Plex-Client-Identifier' => app(SiteSettings::class)->plexClientId(),
            'X-Plex-Platform' => 'Web',
            'X-Plex-Device-Name' => 'Clubarr',
        ];
    }

    public function test(): ServerInfo
    {
        $root = $this->local->json('GET', '/')['MediaContainer'] ?? [];
        if (empty($root['machineIdentifier'])) {
            throw new MediaServerException(__(':name answered, but not like Plex does. Check the address.', ['name' => $this->server->name]));
        }
        $owner = $this->plexTv->json('GET', '/api/v2/user');
        $this->remember(['machine_id' => (string) $root['machineIdentifier'], 'owner_username' => (string) ($owner['username'] ?? '')]);

        return new ServerInfo((string) ($root['friendlyName'] ?? $this->server->name), isset($root['version']) ? (string) $root['version'] : null, (string) $root['machineIdentifier']);
    }

    /**
     * What plays now, from the server's /status/sessions (owner token).
     * Plex gives no transcode reason; that stays null.
     *
     * @return list<SessionData>
     */
    public function sessions(): array
    {
        $found = [];
        foreach ($this->local->json('GET', '/status/sessions')['MediaContainer']['Metadata'] ?? [] as $row) {
            if (! is_array($row) || ! isset($row['sessionKey'])) {
                continue;
            }
            $media = (array) ($row['Media'][0] ?? []);
            $transcode = is_array($row['TranscodeSession'] ?? null) ? $row['TranscodeSession'] : null;
            $player = (array) ($row['Player'] ?? []);
            $decision = $transcode === null ? SessionData::DIRECT_PLAY
                : (in_array('transcode', [$transcode['videoDecision'] ?? null, $transcode['audioDecision'] ?? null], true) ? SessionData::TRANSCODE : SessionData::DIRECT_STREAM);
            $episode = ($row['type'] ?? '') === 'episode' && isset($row['parentIndex'], $row['index']) ? sprintf('S%02dE%02d', $row['parentIndex'], $row['index']).' · '.($row['title'] ?? '') : null;
            $thumb = (string) (($row['type'] ?? '') === 'episode' ? ($row['grandparentThumb'] ?? $row['thumb'] ?? '') : ($row['thumb'] ?? ''));
            $found[] = new SessionData(
                key: mb_substr('plex:'.$row['sessionKey'].':'.($row['ratingKey'] ?? ''), 0, 120),
                userId: isset($row['User']['id']) ? (string) $row['User']['id'] : null,
                username: isset($row['User']['title']) ? (string) $row['User']['title'] : null,
                title: (string) ($row['grandparentTitle'] ?? $row['title'] ?? ''),
                show: isset($row['grandparentTitle']) ? (string) $row['grandparentTitle'] : null,
                episode: $episode,
                type: isset($row['type']) ? (string) $row['type'] : null,
                posterRef: preg_match('#^/library/metadata/\d+/(thumb|art)/\d+$#', $thumb) ? $thumb : null,
                positionMs: isset($row['viewOffset']) ? (int) $row['viewOffset'] : null,
                durationMs: isset($row['duration']) ? (int) $row['duration'] : null,
                state: isset($player['state']) ? (string) $player['state'] : null,
                client: isset($player['product']) ? (string) $player['product'] : null,
                device: isset($player['title']) ? (string) $player['title'] : null,
                platform: isset($player['platform']) ? (string) $player['platform'] : null,
                videoCodec: $transcode['videoCodec'] ?? ($media['videoCodec'] ?? null),
                audioCodec: $transcode['audioCodec'] ?? ($media['audioCodec'] ?? null),
                height: isset($media['height']) ? (int) $media['height'] : null,
                bitrateKbps: isset($media['bitrate']) ? (int) $media['bitrate'] : null,
                bandwidthKbps: isset($row['Session']['bandwidth']) ? (int) $row['Session']['bandwidth'] : null,
                decision: $decision,
                hardware: $transcode === null ? null : ! empty($transcode['transcodeHwEncoding']) || ! empty($transcode['transcodeHwDecoding']),
                library: isset($row['librarySectionTitle']) ? (string) $row['librarySectionTitle'] : null,
                ip: SessionData::cleanIp($player['address'] ?? null),
                deviceId: isset($player['machineIdentifier']) ? mb_substr((string) $player['machineIdentifier'], 0, 120) : null,
                local: isset($player['local']) ? (bool) $player['local'] : SessionData::isLocalIp(SessionData::cleanIp($player['address'] ?? null)),
                controlId: isset($row['Session']['id']) && preg_match('/^[A-Za-z0-9-]{1,64}$/', (string) $row['Session']['id']) ? (string) $row['Session']['id'] : null,
            );
        }

        return $found;
    }

    /** Needs Plex Pass on the server owner's account; Plex answers 401/403 otherwise. */
    public function stopSession(string $controlId, string $reason): void
    {
        $this->local->send('GET', '/status/sessions/terminate', ['sessionId' => $controlId, 'reason' => mb_substr($reason, 0, 200)]);
    }

    public function sessionPoster(string $ref): ?array
    {
        if (! preg_match('#^/library/metadata/\d+/(thumb|art)/\d+$#', $ref)) {
            return null;
        }
        $response = $this->local->send('GET', '/photo/:/transcode', ['url' => $ref, 'width' => 240, 'height' => 360, 'minSize' => 1]);
        $type = (string) $response->header('Content-Type');

        return str_starts_with($type, 'image/') ? [$type, $response->body()] : null;
    }

    /** Libraries with plex.tv's IDs, which the sharing API needs. */
    public function libraries(): array
    {
        $sections = $this->plexTv->json('GET', '/api/v2/servers/'.rawurlencode($this->machineId()))['librarySections'] ?? [];

        return array_values(array_map(fn (array $s) => new LibraryData((string) $s['id'], (string) ($s['title'] ?? ''), $s['type'] ?? null),
            array_filter($sections, fn ($s) => is_array($s) && isset($s['id']))));
    }

    /** Plex's recently added; a member's libraries are matched by name (plex.tv and the server number them differently). */
    public function recentlyAdded(?array $libraryIds, int $limit): array
    {
        $names = $libraryIds === null ? null : $this->server->libraries()->whereIn('external_id', $libraryIds)->pluck('name')->all();
        $found = $this->local->json('GET', '/library/recentlyAdded', ['X-Plex-Container-Start' => 0, 'X-Plex-Container-Size' => $limit * 3])['MediaContainer']['Metadata'] ?? [];
        $items = [];
        foreach (array_filter($found, 'is_array') as $item) {
            if ($names !== null && ! in_array((string) ($item['librarySectionTitle'] ?? ''), $names, true)) {
                continue;
            }
            $show = in_array($item['type'] ?? '', ['episode', 'season'], true);
            $thumb = (string) ($show ? ($item['grandparentThumb'] ?? $item['parentThumb'] ?? '') : ($item['thumb'] ?? ''));
            $title = (string) ($show ? ($item['grandparentTitle'] ?? $item['parentTitle'] ?? '') : ($item['title'] ?? ''));
            $key = (string) ($show ? ($item['grandparentRatingKey'] ?? $item['parentRatingKey'] ?? '') : ($item['ratingKey'] ?? ''));
            if ($title === '' || ! self::isPosterPath($thumb) || isset($items[$key]) || ! in_array($item['type'] ?? '', ['movie', 'episode', 'season'], true)) {
                continue;
            }
            $items[$key] = new RecentItem($thumb, $title, $show ? null : (isset($item['year']) ? (int) $item['year'] : null), (int) ($item['addedAt'] ?? 0));
        }

        return array_slice(array_values($items), 0, $limit);
    }

    public function searchLibrary(ServerAccount $account, string $query, bool $withProviderIds = false): ?array
    {
        $access = $this->libraryAccess($account);
        if ($access === null) {
            return null;
        }
        [$client, $sections, $machine] = $access;
        $matches = $this->libraryMatches($client, $sections, $query);
        if ($matches === null) {
            return null;
        }

        $details = collect();
        if ($withProviderIds && $matches !== []) {
            $keys = array_column($matches, 'ratingKey');
            $metadata = $client->json('GET', '/library/metadata/'.implode(',', $keys), ['includeGuids' => 1])['MediaContainer']['Metadata'] ?? [];
            $details = collect(array_filter($metadata, 'is_array'))->keyBy('ratingKey');
            $matches = array_values(array_filter($matches, function (array $item) use ($details): bool {
                $detail = $details->get($item['ratingKey']);

                return $item['type'] === 'movie' ? ! empty($detail['Media']) : (int) ($detail['leafCount'] ?? 0) > 0;
            }));
        }

        return array_map(fn (array $item) => [
            'id' => (string) $item['ratingKey'], 'title' => (string) $item['title'],
            'type' => $item['type'] === 'movie' ? 'movie' : 'series',
            'year' => isset($item['year']) ? (int) $item['year'] : null,
            'watch' => 'https://app.plex.tv/desktop/#!/server/'.rawurlencode($machine).'/details?key='.rawurlencode('/library/metadata/'.$item['ratingKey']),
        ] + ($withProviderIds ? ['providerId' => $this->providerId($details->get($item['ratingKey']), $item['type'])] : []), array_slice($matches, 0, 20));
    }

    private function providerId(array $detail, string $type): int
    {
        $prefix = $type === 'movie' ? 'tmdb://' : 'tvdb://';
        foreach (array_column(array_filter($detail['Guid'] ?? [], 'is_array'), 'id') as $id) {
            if (is_string($id) && str_starts_with($id, $prefix)) {
                return (int) substr($id, strlen($prefix));
            }
        }

        return 0;
    }

    public function playableRequestEpisodes(ServerAccount $account, MediaRequest $request, array $imported): ?array
    {
        $access = $this->libraryAccess($account);
        if ($access === null) {
            return null;
        }
        [$client, $sections] = $access;
        $matches = $this->libraryMatches($client, $sections, $request->title);
        if ($matches === null) {
            return null;
        }

        $movie = $request->type === 'movie';
        $expectedType = $movie ? 'movie' : 'show';
        $guid = ($movie ? 'tmdb://' : 'tvdb://').$request->arr_title_id;
        $playable = [];
        foreach (array_slice(array_values(array_filter($matches, fn (array $item) => $item['type'] === $expectedType)), 0, 5) as $item) {
            $path = '/library/metadata/'.$item['ratingKey'];
            $detail = $client->json('GET', $path, ['includeGuids' => 1])['MediaContainer']['Metadata'][0] ?? [];
            if ((string) ($detail['ratingKey'] ?? '') !== (string) $item['ratingKey']
                || ! in_array($guid, array_column(array_filter($detail['Guid'] ?? [], 'is_array'), 'id'), true)) {
                continue;
            }
            if ($movie && ! empty($detail['Media'])) {
                return [0];
            }
            if (! $movie) {
                $episodes = $client->json('GET', $path.'/allLeaves')['MediaContainer']['Metadata'] ?? [];
                foreach (array_filter($episodes, 'is_array') as $episode) {
                    $number = (int) ($episode['index'] ?? 0);
                    if ((int) ($episode['parentIndex'] ?? 0) === $request->season_number && in_array($number, $imported, true) && ! empty($episode['Media'])) {
                        $playable[$number] = $number;
                    }
                }
            }
        }

        return array_values($playable);
    }

    /** @return array{ServerHttp, list<string>|null, string}|null */
    private function libraryAccess(ServerAccount $account): ?array
    {
        $share = collect($this->shares())->first(fn (array $row) => (string) ($row['invitedId'] ?? $row['invited']['id'] ?? '') === $account->remote_id);
        $shareId = (string) ($share['id'] ?? '');
        if (! ctype_digit($shareId)) {
            return null;
        }

        $machine = $this->machineId();
        $path = '/api/servers/'.rawurlencode($machine).'/shared_servers';
        $xml = $this->sharedServerXml($path);
        $token = '';
        foreach ($xml->SharedServer ?? [] as $entry) {
            if ((string) $entry['id'] === $shareId && (string) $entry['userID'] === $account->remote_id) {
                $token = (string) $entry['accessToken'];
                break;
            }
        }
        if ($token === '' || hash_equals($this->server->api_key, $token)) {
            return null;
        }

        $sections = null;
        if ($account->library_ids !== null) {
            $detail = $this->sharedServerXml($path.'/'.$shareId);
            $entry = $detail?->getName() === 'SharedServer' ? $detail : ($detail?->SharedServer[0] ?? null);
            if ($entry === null || (string) $entry['id'] !== $shareId) {
                return null;
            }
            $sections = [];
            foreach ($entry->Section as $section) {
                if ((string) $section['shared'] === '1' && in_array((string) $section['id'], $account->library_ids, true)) {
                    $sections[] = (string) $section['key'];
                }
            }
        }

        // Query PMS with the accepted share token so Plex enforces its own content filters.
        $client = new ServerHttp($this->server->url, self::plexHeaders() + ['X-Plex-Token' => $token], $this->server->name);

        return [$client, $sections, $machine];
    }

    /** @param list<string>|null $sections
     * @return list<array>|null
     */
    private function libraryMatches(ServerHttp $client, ?array $sections, string $query): ?array
    {
        $container = $client->json('GET', '/hubs/search', ['query' => $query, 'limit' => 20])['MediaContainer'] ?? null;
        if (! is_array($container)) {
            return null;
        }
        $hubs = $container['Hub'] ?? [];
        $items = [];
        foreach (array_filter($hubs, 'is_array') as $hub) {
            foreach (array_filter($hub['Metadata'] ?? [], 'is_array') as $item) {
                $id = (string) ($item['ratingKey'] ?? '');
                $title = trim((string) ($item['title'] ?? ''));
                $type = $item['type'] ?? '';
                $sectionId = (string) ($item['librarySectionID'] ?? $hub['librarySectionID'] ?? '');
                if ($title === '' || ! ctype_digit($id) || ! in_array($type, ['movie', 'show'], true)
                    || ! ctype_digit($sectionId) || ($sections !== null && ! in_array($sectionId, $sections, true))) {
                    continue;
                }

                $items[$id] = $item;
            }
        }

        return array_values($items);
    }

    private function sharedServerXml(string $path): ?\SimpleXMLElement
    {
        $xml = $this->plexTv->send('GET', $path, headers: ['Accept' => 'application/xml'])->body();
        $parsed = simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $parsed === false ? null : $parsed;
    }

    public function poster(string $ref): ?array
    {
        if (! self::isPosterPath($ref)) {
            return null;
        }
        $response = $this->local->send('GET', '/photo/:/transcode', ['url' => $ref, 'width' => 300, 'height' => 450, 'minSize' => 1, 'upscale' => 1]);
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        return in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) ? ['type' => $type, 'body' => $response->body()] : null;
    }

    /** Only the server's own poster paths, e.g. /library/metadata/123/thumb/1699999999. */
    private static function isPosterPath(string $path): bool
    {
        return preg_match('~^/library/metadata/\d{1,12}/(thumb|art)/\d{1,12}$~', $path) === 1;
    }

    /** The plex.tv accounts the server is shared with. */
    public function users(): array
    {
        return array_map(function (array $share) {
            $invited = is_array($share['invited'] ?? null) ? $share['invited'] : [];

            return new RemoteUser((string) ($share['invitedId'] ?? $invited['id'] ?? ''), (string) ($invited['username'] ?? $invited['title'] ?? $share['invitedEmail'] ?? ''), $invited['email'] ?? $share['invitedEmail'] ?? null);
        }, $this->shares());
    }

    public function share(PlexIdentity $member, ?array $libraryIds): RemoteUser
    {
        $libraryIds ??= array_map(fn (LibraryData $library) => $library->id, $this->libraries());
        if ($libraryIds === [] || collect($libraryIds)->contains(fn ($id) => ! ctype_digit((string) $id) || (int) $id < 1)) {
            throw new PlexShareException('plex_libraries_unavailable', __('The Plex libraries for this invitation could not be loaded. Ask the person who invited you.'));
        }
        $machine = $this->machineId();
        try {
            $response = $this->plexTv->send('POST', '/api/servers/'.rawurlencode($machine).'/shared_servers', json: [
                'server_id' => $machine,
                'shared_server' => ['library_section_ids' => array_map('intval', $libraryIds), 'invited_email' => $member->email ?: $member->username],
                'sharing_settings' => ['allowSync' => '0', 'allowCameraUpload' => '0', 'allowChannels' => '0'],
            ], headers: ['Accept' => 'application/xml']);
        } catch (MediaServerException $error) {
            if (in_array($error->status, [400, 409, 422], true) && preg_match('/already (?:sharing|shared|invited)|already has access/i', $error->getMessage())) {
                throw new PlexShareException('plex_share_already_exists', __('This Plex account already has access or a pending invitation. Ask the admin to check the Plex share.'), $error->status);
            }
            if (in_array($error->status, [401, 403], true)) {
                throw new PlexShareException('plex_share_permission', __('Plex rejected the server credentials. Ask the admin to reconnect Plex with the server owner account.'), $error->status);
            }
            if (in_array($error->status, [400, 409, 422], true)) {
                throw new PlexShareException('plex_share_rejected', __('Plex rejected the library invitation. Ask the admin to check the Plex account and libraries.'), $error->status, $error);
            }

            throw $error;
        }

        $id = $member->id;
        if ($id === '') {
            $data = $response->json();
            $id = (string) ($data['invitedId'] ?? $data['invited_id'] ?? $data['invited']['id'] ?? '');
            if ($id === '' && str_starts_with(ltrim($response->body()), '<')) {
                $xml = simplexml_load_string($response->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $share = $xml === false ? null : ($xml->getName() === 'SharedServer' ? $xml : $xml->SharedServer[0]);
                $id = (string) ($share['invitedId'] ?? $share['invited_id'] ?? '');
            }
        }

        return new RemoteUser(ctype_digit($id) ? $id : '', $member->username, $member->email);
    }

    public function acceptShare(string $memberToken): bool
    {
        $asMember = ['X-Plex-Token' => $memberToken];
        $owner = (string) $this->server->setting('owner_username', '');
        foreach ($this->clients->json('GET', '/api/v2/shared_servers/invites/received/pending', headers: $asMember) as $invite) {
            $from = is_array($invite['owner'] ?? null) ? $invite['owner'] : [];
            $shared = $invite['sharedServers'][0]['id'] ?? null;
            /** @var array<int, mixed> $servers */
            $servers = is_array($invite['sharedServers'] ?? null) ? $invite['sharedServers'] : [];
            $ours = collect($servers)->contains(fn ($s) => ($s['machineIdentifier'] ?? null) === $this->machineId());
            if ($shared !== null && ($ours || ($owner !== '' && in_array($owner, [$from['username'] ?? null, $from['title'] ?? null], true)))) {
                $this->clients->send('POST', '/api/v2/shared_servers/'.rawurlencode((string) $shared).'/accept', headers: $asMember);

                return true;
            }
        }

        return false;
    }

    /** Plex has no "disabled": the share is removed, and made again on enable. */
    public function disable(string $remoteId, string $username): void
    {
        $this->unshare($remoteId);
    }

    public function enable(string $remoteId, string $username, ?array $libraryIds): void
    {
        $this->share(new PlexIdentity($remoteId, $username, null), $libraryIds);
    }

    /** Changes the libraries of an existing share (as Plex Web does). */
    public function setLibraries(string $remoteId, ?array $libraryIds): void
    {
        $libraryIds ??= array_map(fn (LibraryData $l) => $l->id, $this->libraries());
        $share = collect($this->shares())->first(fn ($s) => (string) ($s['invitedId'] ?? $s['invited']['id'] ?? '') === $remoteId);
        if ($share === null || ! isset($share['id'])) {
            throw new MediaServerException(__(':name is not shared with this user (any more).', ['name' => $this->server->name]));
        }
        $this->plexTv->send('PUT', '/api/servers/'.rawurlencode($this->machineId()).'/shared_servers/'.rawurlencode((string) $share['id']), json: [
            'server_id' => $this->machineId(),
            'shared_server' => ['library_section_ids' => array_map('intval', $libraryIds)],
        ]);
    }

    /** The member keeps their plex.tv account; only the share goes. */
    public function delete(string $remoteId, string $username): void
    {
        $this->unshare($remoteId);
    }

    private function unshare(string $remoteId): void
    {
        foreach ($this->shares() as $share) {
            if ((string) ($share['invitedId'] ?? $share['invited']['id'] ?? '') === $remoteId && isset($share['id'])) {
                $this->clients->send('DELETE', '/api/v2/shared_servers/'.rawurlencode((string) $share['id']));
            }
        }
    }

    /** @return list<array<string, mixed>> the accepted shares of this server */
    private function shares(): array
    {
        $machine = $this->machineId();

        return array_values(array_filter($this->clients->json('GET', '/api/v2/shared_servers/owned/accepted'),
            fn ($share) => is_array($share) && ($share['machineIdentifier'] ?? null) === $machine));
    }

    private function machineId(): string
    {
        $id = (string) $this->server->setting('machine_id', '');
        if ($id === '') {
            $id = (string) ($this->local->json('GET', '/identity')['MediaContainer']['machineIdentifier'] ?? '');
            if ($id === '') {
                throw new MediaServerException(__(':name did not tell its machine ID. Check the address.', ['name' => $this->server->name]));
            }
            $this->remember(['machine_id' => $id]);
        }

        return $id;
    }

    /** @param array<string, string> $values */
    private function remember(array $values): void
    {
        $this->server->settings = array_merge($this->server->settings ?? [], $values);
        if ($this->server->exists) {
            $this->server->saveQuietly();
        }
    }
}
