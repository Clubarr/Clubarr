<?php

namespace App\MediaServers\Drivers;

use App\Enums\ServerType;
use App\MediaServers\Contracts\ChangesLibraries;
use App\MediaServers\Contracts\ChecksRequestPlayback;
use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\CreatesUsers;
use App\MediaServers\Contracts\LimitsStreaming;
use App\MediaServers\Contracts\ListsRecentlyAdded;
use App\MediaServers\Contracts\MediaServerDriver;
use App\MediaServers\Contracts\MessagesSessions;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Contracts\ReadsWatchHistory;
use App\MediaServers\Contracts\SearchesLibrary;
use App\MediaServers\Contracts\VerifiesLogins;
use App\MediaServers\Data\LibraryData;
use App\MediaServers\Data\RecentItem;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\Data\ServerInfo;
use App\MediaServers\Data\SessionData;
use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Jellyfin and Emby share most of their API (both come from Media Browser).
 * The differences are in the two drivers that extend this one.
 */
abstract class MediaBrowserDriver implements ChangesLibraries, ChecksRequestPlayback, ControlsSessions, CreatesUsers, LimitsStreaming, ListsRecentlyAdded, MediaServerDriver, MessagesSessions, ReadsSessions, ReadsWatchHistory, SearchesLibrary, VerifiesLogins
{
    protected ServerHttp $http;

    public function __construct(protected MediaServer $server)
    {
        $this->http = new ServerHttp($server->url, [
            'Authorization' => 'MediaBrowser Token="'.$server->api_key.'"',
            'X-Emby-Token' => $server->api_key,
        ], $server->name);
    }

    /** The ID a library has in a user's EnabledFolders. */
    abstract protected function folderPolicyId(array $folder): string;

    /** Makes the user with this password; returns the new user's ID. */
    abstract protected function newUser(string $username, string $password): string;

    public function test(bool $strict = false): ServerInfo
    {
        $info = $this->http->json('GET', '/System/Info');
        if ($strict && (! is_string($info['Id'] ?? null) || trim($info['Id']) === '')) {
            throw new MediaServerException('Missing server identifier.');
        }
        if (empty($info['Id']) && empty($info['ServerName'])) {
            throw new MediaServerException(__(':name answered, but not like :type does. Check the address.', ['name' => $this->server->name, 'type' => $this->server->type->label()]));
        }

        return new ServerInfo((string) ($info['ServerName'] ?? $this->server->name), isset($info['Version']) ? (string) $info['Version'] : null, isset($info['Id']) ? (string) $info['Id'] : null);
    }

    public function libraries(bool $strict = false): array
    {
        $response = $this->http->json('GET', '/Library/MediaFolders');
        $items = $response['Items'] ?? null;
        if (! is_array($items) || ! array_is_list($items) || count(array_filter($items, 'is_array')) !== count($items)) {
            throw new MediaServerException('The server did not return a complete library list.');
        }

        if ($strict && isset($response['TotalRecordCount']) && $response['TotalRecordCount'] !== count($items)) {
            throw new MediaServerException('Incomplete catalogue.');
        }

        return array_map(fn (array $folder) => new LibraryData($this->folderPolicyId($folder), (string) ($folder['Name'] ?? ''), $folder['CollectionType'] ?? null), $items);
    }

    public function recentlyAdded(?array $libraryIds, int $limit): array
    {
        $items = [];
        $folders = array_filter($this->http->json('GET', '/Library/MediaFolders')['Items'] ?? [], 'is_array');
        foreach (array_slice(array_values($folders), 0, 12) as $folder) {
            if ($libraryIds !== null && ! in_array($this->folderPolicyId($folder), $libraryIds, true)) {
                continue;
            }
            $found = $this->http->json('GET', '/Items', [
                'ParentId' => (string) ($folder['Id'] ?? ''), 'Recursive' => 'true', 'IncludeItemTypes' => 'Movie,Episode',
                'SortBy' => 'DateCreated', 'SortOrder' => 'Descending', 'Limit' => $limit * 2, 'Fields' => 'DateCreated,ProductionYear',
            ])['Items'] ?? [];
            foreach (array_filter($found, 'is_array') as $item) {
                $episode = ($item['Type'] ?? '') === 'Episode';
                $ref = (string) ($episode ? ($item['SeriesId'] ?? '') : ($item['Id'] ?? ''));
                $title = (string) ($episode ? ($item['SeriesName'] ?? '') : ($item['Name'] ?? ''));
                $added = strtotime((string) ($item['DateCreated'] ?? '')) ?: 0;
                if ($ref !== '' && $title !== '' && preg_match('/^[A-Za-z0-9-]{1,64}$/', $ref) && $added > ($items[$ref]->addedAt ?? -1)) {
                    $items[$ref] = new RecentItem($ref, $title, $episode ? null : (isset($item['ProductionYear']) ? (int) $item['ProductionYear'] : null), $added);
                }
            }
        }
        usort($items, fn (RecentItem $a, RecentItem $b) => $b->addedAt <=> $a->addedAt);

        return array_slice($items, 0, $limit);
    }

    public function similar(string $remoteId, string $itemId, int $limit = 12): array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $remoteId) || ! preg_match('/^[A-Za-z0-9-]{1,64}$/', $itemId)) {
            return [];
        }
        $found = $this->http->json('GET', '/Items/'.$itemId.'/Similar', ['userId' => $remoteId, 'Limit' => min(24, max(1, $limit)), 'Fields' => 'ProductionYear'])['Items'] ?? [];
        $items = [];
        foreach (array_filter($found, 'is_array') as $item) {
            $ref = (string) ($item['Id'] ?? '');
            if ($ref !== '' && preg_match('/^[A-Za-z0-9-]{1,64}$/', $ref) && in_array($item['Type'] ?? '', ['Movie', 'Series'], true)) {
                $items[] = new RecentItem($ref, (string) ($item['Name'] ?? ''), isset($item['ProductionYear']) ? (int) $item['ProductionYear'] : null, 0);
            }
        }

        return $items;
    }

    public function verifyLogin(string $username, string $password): ?RemoteUser
    {
        // Without the server's key: this is the member signing in, as an app would.
        $client = 'MediaBrowser Client="Clubarr", Device="Clubarr", DeviceId="clubarr-link", Version="'.config('clubarr.version').'"';
        $plain = new ServerHttp($this->server->url, ['Authorization' => $client], $this->server->name);
        try {
            $answer = $plain->json('POST', '/Users/AuthenticateByName', json: ['Username' => $username, 'Pw' => $password]);
        } catch (MediaServerException $e) {
            if (in_array($e->getCode(), [400, 401, 403, 404], true)) {
                return null;
            }

            throw $e;
        }
        $user = is_array($answer['User'] ?? null) ? $answer['User'] : null;
        if ($user === null || empty($user['Id'])) {
            return null;
        }
        // Ends the session just made; the member signs in to their apps themselves.
        try {
            if (is_string($answer['AccessToken'] ?? null)) {
                (new ServerHttp($this->server->url, ['Authorization' => $client.', Token="'.$answer['AccessToken'].'"', 'X-Emby-Token' => $answer['AccessToken']], $this->server->name))->send('POST', '/Sessions/Logout');
            }
        } catch (Throwable) {
        }

        return $this->remoteUser($user);
    }

    public function searchLibrary(ServerAccount $account, string $query, bool $withProviderIds = false): ?array
    {
        $remote = $this->verifiedLibraryUser($account);
        if ($remote === null) {
            return null;
        }
        $found = $this->http->json('GET', '/Users/'.$remote.'/Items', [
            'SearchTerm' => $query, 'Recursive' => 'true', 'IncludeItemTypes' => 'Movie,Series', 'Limit' => 20,
        ] + ($withProviderIds ? ['Fields' => 'ProviderIds,MediaSources,RecursiveItemCount'] : []))['Items'] ?? null;
        if (! is_array($found)) {
            return null;
        }
        $items = [];
        foreach (array_filter($found, 'is_array') as $item) {
            $id = (string) ($item['Id'] ?? '');
            $title = trim((string) ($item['Name'] ?? ''));
            $type = $item['Type'] ?? '';
            if ($title !== '' && preg_match('/^[A-Za-z0-9-]{1,64}$/', $id) && in_array($type, ['Movie', 'Series'], true)
                && (! $withProviderIds || (empty($item['IsVirtualItem']) && ($item['LocationType'] ?? null) !== 'Virtual'
                    && ($type === 'Movie' ? ! empty($item['MediaSources']) : (int) ($item['RecursiveItemCount'] ?? 0) > 0)))) {
                $items[$id] = ['id' => $id, 'title' => $title, 'type' => $type === 'Movie' ? 'movie' : 'series',
                    'year' => isset($item['ProductionYear']) ? (int) $item['ProductionYear'] : null, 'watch' => $this->server->watchUrl()];
                if ($withProviderIds) {
                    $items[$id]['providerId'] = (int) ($item['ProviderIds'][$type === 'Movie' ? 'Tmdb' : 'Tvdb'] ?? 0);
                    $base = explode('#', $this->server->openUrl(), 2)[0];
                    $web = preg_match('~/web/index\.html$~i', $base) ? $base
                        : (preg_match('~/web/?$~i', $base) ? rtrim($base, '/').'/index.html' : rtrim($base, '/').'/web/index.html');
                    $items[$id]['watch'] = $web.($this->server->type === ServerType::Emby ? '#!/item?id=' : '#/details?id=').rawurlencode($id);
                }
            }
        }

        return array_slice(array_values($items), 0, 20);
    }

    public function playableRequestEpisodes(ServerAccount $account, MediaRequest $request, array $imported): ?array
    {
        $remote = $this->verifiedLibraryUser($account);
        if ($remote === null) {
            return null;
        }

        $movie = $request->type === 'movie';
        $type = $movie ? 'Movie' : 'Series';
        $provider = $movie ? 'Tmdb' : 'Tvdb';
        $items = $this->http->json('GET', '/Users/'.$remote.'/Items', [
            'SearchTerm' => $request->title, 'Recursive' => 'true', 'IncludeItemTypes' => $type,
            'Fields' => 'ProviderIds,MediaSources', 'Limit' => 50,
        ])['Items'] ?? null;
        if (! is_array($items)) {
            return null;
        }

        $playable = [];
        foreach (array_filter($items, 'is_array') as $item) {
            $id = (string) ($item['Id'] ?? '');
            if (($item['Type'] ?? null) !== $type || (string) ($item['ProviderIds'][$provider] ?? '') !== (string) $request->arr_title_id
                || ! preg_match('/^[A-Za-z0-9-]{1,64}$/', $id)) {
                continue;
            }
            if ($movie && ! empty($item['MediaSources']) && empty($item['IsVirtualItem']) && ($item['LocationType'] ?? null) !== 'Virtual') {
                return [0];
            }
            if (! $movie) {
                $episodes = $this->http->json('GET', '/Shows/'.$id.'/Episodes', [
                    'UserId' => $remote, 'Season' => $request->season_number, 'IsMissing' => 'false', 'Fields' => 'MediaSources',
                ])['Items'] ?? [];
                foreach (array_filter($episodes, 'is_array') as $episode) {
                    $number = (int) ($episode['IndexNumber'] ?? 0);
                    if ((int) ($episode['ParentIndexNumber'] ?? 0) === $request->season_number && in_array($number, $imported, true)
                        && empty($episode['IsVirtualItem']) && ($episode['LocationType'] ?? null) !== 'Virtual' && ! empty($episode['MediaSources'])) {
                        $playable[$number] = $number;
                    }
                }
            }
        }

        return array_values($playable);
    }

    private function verifiedLibraryUser(ServerAccount $account): ?string
    {
        $remote = (string) $account->remote_id;
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $remote)) {
            return null;
        }
        $user = $this->http->json('GET', '/Users/'.$remote);
        $policy = $user['Policy'] ?? [];
        if (($user['Id'] ?? null) !== $remote || ($policy['IsDisabled'] ?? null) !== false || ($policy['IsAdministrator'] ?? null) !== false) {
            return null;
        }
        // Confirm configured restrictions still hold on the media server.
        if ($account->library_ids !== null && (($policy['EnableAllFolders'] ?? null) !== false
            || ! is_array($policy['EnabledFolders'] ?? null)
            || array_diff($policy['EnabledFolders'], $account->library_ids) !== [])) {
            return null;
        }

        return $remote;
    }

    /**
     * What plays now, from /Sessions (Jellyfin and Emby share the format).
     *
     * @return list<SessionData>
     */
    public function sessions(): array
    {
        $found = [];
        foreach ($this->http->json('GET', '/Sessions', ['ActiveWithinSeconds' => 960]) as $session) {
            $item = is_array($session) ? ($session['NowPlayingItem'] ?? null) : null;
            if (! is_array($item) || empty($item['Id'])) {
                continue;
            }
            $play = (array) ($session['PlayState'] ?? []);
            $transcode = is_array($session['TranscodingInfo'] ?? null) ? $session['TranscodingInfo'] : null;
            $streams = array_filter((array) ($item['MediaStreams'] ?? []), 'is_array');
            $video = collect($streams)->firstWhere('Type', 'Video');
            $audio = collect($streams)->firstWhere('Type', 'Audio');
            $method = (string) ($play['PlayMethod'] ?? '');
            $reasons = $transcode['TranscodeReasons'] ?? null;
            $bitrate = $transcode['Bitrate'] ?? ($item['MediaSources'][0]['Bitrate'] ?? ($video['BitRate'] ?? null));
            $hardware = $transcode === null ? null : (isset($transcode['HardwareAccelerationType']) ? $transcode['HardwareAccelerationType'] !== '' && $transcode['HardwareAccelerationType'] !== 'none' : null);
            $episode = $item['Type'] === 'Episode' && isset($item['ParentIndexNumber'], $item['IndexNumber']) ? sprintf('S%02dE%02d', $item['ParentIndexNumber'], $item['IndexNumber']).' · '.($item['Name'] ?? '') : null;
            $found[] = new SessionData(
                key: mb_substr((string) ($session['Id'] ?? '').':'.$item['Id'], 0, 120),
                userId: isset($session['UserId']) ? (string) $session['UserId'] : null,
                username: isset($session['UserName']) ? (string) $session['UserName'] : null,
                title: (string) ($item['SeriesName'] ?? $item['Name'] ?? ''),
                show: isset($item['SeriesName']) ? (string) $item['SeriesName'] : null,
                episode: $episode,
                type: match ($item['Type'] ?? '') {
                    'Movie' => 'movie', 'Episode' => 'episode', 'Audio' => 'track', default => strtolower((string) ($item['Type'] ?? '')) ?: null
                },
                posterRef: (string) ($item['SeriesId'] ?? $item['Id']),
                positionMs: isset($play['PositionTicks']) ? intdiv((int) $play['PositionTicks'], 10000) : null,
                durationMs: isset($item['RunTimeTicks']) ? intdiv((int) $item['RunTimeTicks'], 10000) : null,
                state: ($play['IsPaused'] ?? false) ? 'paused' : 'playing',
                client: isset($session['Client']) ? (string) $session['Client'] : null,
                device: isset($session['DeviceName']) ? (string) $session['DeviceName'] : null,
                platform: isset($session['DeviceType']) ? (string) $session['DeviceType'] : null,
                videoCodec: $transcode['VideoCodec'] ?? ($video['Codec'] ?? null),
                audioCodec: $transcode['AudioCodec'] ?? ($audio['Codec'] ?? null),
                height: isset($transcode['Height']) ? (int) $transcode['Height'] : (isset($video['Height']) ? (int) $video['Height'] : null),
                bitrateKbps: is_numeric($bitrate) ? intdiv((int) $bitrate, 1000) : null,
                decision: match ($method) {
                    'DirectPlay' => SessionData::DIRECT_PLAY, 'DirectStream' => SessionData::DIRECT_STREAM, 'Transcode' => SessionData::TRANSCODE, default => null
                },
                transcodeReason: $reasons === null ? null : mb_substr(is_array($reasons) ? implode(', ', $reasons) : (string) $reasons, 0, 200),
                hardware: $hardware,
                ip: SessionData::cleanIp($session['RemoteEndPoint'] ?? null),
                deviceId: isset($session['DeviceId']) ? mb_substr((string) $session['DeviceId'], 0, 120) : null,
                local: SessionData::isLocalIp(SessionData::cleanIp($session['RemoteEndPoint'] ?? null)),
                controlId: isset($session['Id']) && preg_match('/^[A-Za-z0-9-]{1,64}$/', (string) $session['Id']) ? (string) $session['Id'] : null,
            );
        }

        return $found;
    }

    public function sessionPoster(string $ref): ?array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $ref)) {
            return null;
        }
        $response = $this->http->send('GET', '/Items/'.$ref.'/Images/Primary', ['fillHeight' => 360, 'quality' => 85]);
        $type = (string) $response->header('Content-Type');

        return str_starts_with($type, 'image/') ? [$type, $response->body()] : null;
    }

    /** @return list<string> users currently playing a media item */
    public function playingUsers(): array
    {
        $users = [];
        foreach ($this->http->json('GET', '/Sessions') as $session) {
            if (is_array($session) && ! empty($session['NowPlayingItem']) && ! empty($session['UserId'])) {
                $users[] = (string) $session['UserId'];
            }
        }

        return array_values(array_unique($users));
    }

    public function watched(string $remoteId, int $limit = 300): array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $remoteId)) {
            return [];
        }
        $found = $this->http->json('GET', '/Users/'.$remoteId.'/Items', [
            'Recursive' => 'true', 'IsPlayed' => 'true', 'IncludeItemTypes' => 'Movie,Episode', 'SortBy' => 'DatePlayed',
            'SortOrder' => 'Descending', 'Limit' => min(1000, max(1, $limit)), 'EnableUserData' => 'true',
        ])['Items'] ?? [];
        $plays = [];
        foreach (array_filter($found, 'is_array') as $item) {
            $at = strtotime((string) ($item['UserData']['LastPlayedDate'] ?? '')) ?: 0;
            if ($at === 0) {
                continue;
            }
            $episode = ($item['Type'] ?? '') === 'Episode';
            $plays[] = [
                'started_at' => gmdate('Y-m-d\TH:i:s\Z', $at),
                'duration_ms' => (int) (((int) ($item['RunTimeTicks'] ?? 0)) / 10000),
                'media_type' => $episode ? 'episode' : 'movie',
                'media_title' => (string) ($item['Name'] ?? ''),
                'show_title' => $episode ? (string) ($item['SeriesName'] ?? '') : null,
                'item' => (string) ($episode ? ($item['SeriesId'] ?? '') : ($item['Id'] ?? '')),
            ];
        }

        return $plays;
    }

    public function resume(string $remoteId, int $limit = 12): array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $remoteId)) {
            return [];
        }
        $found = $this->http->json('GET', '/Users/'.$remoteId.'/Items/Resume', ['Limit' => min(50, max(1, $limit)), 'MediaTypes' => 'Video', 'EnableUserData' => 'true'])['Items'] ?? [];
        $items = [];
        foreach (array_filter($found, 'is_array') as $item) {
            $episode = ($item['Type'] ?? '') === 'Episode';
            $ref = (string) ($episode ? ($item['SeriesId'] ?? '') : ($item['Id'] ?? ''));
            $title = (string) ($episode ? ($item['SeriesName'] ?? '') : ($item['Name'] ?? ''));
            if ($ref !== '' && $title !== '' && preg_match('/^[A-Za-z0-9-]{1,64}$/', $ref) && ! isset($items[$ref])) {
                $items[$ref] = new RecentItem($ref, $title, null, (int) round((float) ($item['UserData']['PlayedPercentage'] ?? 0)));
            }
        }

        return array_values($items);
    }

    public function poster(string $ref): ?array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,64}$/', $ref)) {
            return null;
        }
        $response = $this->http->send('GET', '/Items/'.$ref.'/Images/Primary', ['maxHeight' => 450, 'quality' => 85]);
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        return in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) ? ['type' => $type, 'body' => $response->body()] : null;
    }

    public function users(): array
    {
        $items = $this->http->json('GET', '/Users');
        if (! array_is_list($items) || count(array_filter($items, 'is_array')) !== count($items)) {
            throw new MediaServerException('The server did not return a complete user list.');
        }

        return array_map(fn (array $user) => $this->remoteUser($user), $items);
    }

    public function createUser(string $username, string $password, ?array $libraryIds): RemoteUser
    {
        // Who has this name before: a "make the user" that times out may still have made it on the server.
        $before = $this->idsNamed($username);
        try {
            $id = $this->newUser($username, $password);
        } catch (MediaServerException $e) {
            // No status: no answer at all (refused, dropped, timed out). The server may have made it anyway.
            if ($e->status === null && $before !== null) {
                $this->removeHalfMade($username, $before);
            }

            throw $e;
        }
        try {
            $policy = $this->policy($id);
            $policy['IsAdministrator'] = false;
            $policy['IsDisabled'] = false;
            $this->http->send('POST', '/Users/'.rawurlencode($id).'/Policy', json: $this->withLibraries($policy, $libraryIds));
        } catch (Throwable $e) {
            // No half-made user with access to everything: remove it again.
            try {
                $this->http->send('DELETE', '/Users/'.rawurlencode($id));
            } catch (Throwable) {
                // Reported below.
            }

            throw $e instanceof MediaServerException ? $e : new MediaServerException($e->getMessage());
        }

        return new RemoteUser($id, $username);
    }

    /**
     * Ids of the users with this name now (case does not matter, as on the server); null when the list
     * can't be read, and then nothing is ever removed afterwards (a user can't be shown to be new).
     *
     * @return list<string>|null
     */
    private function idsNamed(string $username): ?array
    {
        try {
            return array_values(array_map(fn (RemoteUser $user) => $user->id,
                array_filter($this->users(), fn (RemoteUser $user) => mb_strtolower($user->username) === mb_strtolower($username))));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * After "make the user" failed without an answer (connection dropped, timed out): a user with this name
     * that was not there before was made by that call, with the server's default access and no password
     * Clubarr knows. It is removed, so nothing is left behind and the name is free to try again.
     *
     * @param  list<string>  $before
     */
    private function removeHalfMade(string $username, array $before): void
    {
        try {
            foreach ($this->users() as $user) {
                if (mb_strtolower($user->username) === mb_strtolower($username) && ! in_array($user->id, $before, true) && ! $user->isAdmin) {
                    $this->http->send('DELETE', '/Users/'.rawurlencode($user->id));
                    Log::warning('Clubarr: '.$this->server->name.': removed user "'.$username.'", made by a call that got no answer.');
                }
            }
        } catch (Throwable $e) {
            Log::warning('Clubarr: '.$this->server->name.': could not check for a half-made user "'.$username.'": '.class_basename($e));
        }
    }

    public function setPassword(string $remoteId, string $password): void
    {
        $this->ordinaryUser($remoteId, false);
        $this->http->send('POST', '/Users/'.rawurlencode($remoteId).'/Password', json: ['CurrentPw' => '', 'NewPw' => $password, 'ResetPassword' => false]);
    }

    public function setLibraries(string $remoteId, ?array $libraryIds): void
    {
        $policy = $this->ordinaryUser($remoteId)['Policy'] ?? [];
        $this->http->send('POST', '/Users/'.rawurlencode($remoteId).'/Policy', json: $this->withLibraries($policy, $libraryIds));
    }

    public function disable(string $remoteId, string $username): void
    {
        $this->setDisabled($remoteId, true);
    }

    public function enable(string $remoteId, string $username, ?array $libraryIds): void
    {
        $this->setDisabled($remoteId, false);
    }

    public function delete(string $remoteId, string $username): void
    {
        $this->ordinaryUser($remoteId);
        $this->http->send('DELETE', '/Users/'.rawurlencode($remoteId));
    }

    public function stopSession(string $controlId, string $reason): void
    {
        if ($reason !== '') {
            try {
                $this->messageSession($controlId, (string) config('app.name', 'Clubarr'), $reason);
            } catch (MediaServerException) {
                // the message is a courtesy; stopping is what matters
            }
        }
        $this->http->send('POST', '/Sessions/'.rawurlencode($controlId).'/Playing/Stop');
    }

    public function messageSession(string $controlId, string $header, string $text): void
    {
        $this->http->send('POST', '/Sessions/'.rawurlencode($controlId).'/Message', json: ['Header' => mb_substr($header, 0, 60), 'Text' => mb_substr($text, 0, 300), 'TimeoutMs' => 15000]);
    }

    public function limitStreaming(string $remoteId, array $limits): void
    {
        $policy = $this->ordinaryUser($remoteId)['Policy'] ?? [];
        if (array_key_exists('transcode', $limits)) {
            $policy['EnableVideoPlaybackTranscoding'] = (bool) $limits['transcode'];
            $policy['EnableAudioPlaybackTranscoding'] = (bool) $limits['transcode'];
        }
        if (array_key_exists('direct_stream', $limits)) {
            $policy['EnablePlaybackRemuxing'] = (bool) $limits['direct_stream'];
        }
        if (array_key_exists('max_bitrate_kbps', $limits)) {
            $policy['RemoteClientBitrateLimit'] = (int) ($limits['max_bitrate_kbps'] ?? 0) * 1000; // 0 = no limit
        }
        $this->http->send('POST', '/Users/'.rawurlencode($remoteId).'/Policy', json: $policy);
    }

    private function setDisabled(string $remoteId, bool $disabled): void
    {
        $policy = $this->ordinaryUser($remoteId)['Policy'] ?? [];
        $policy['IsDisabled'] = $disabled;
        $this->http->send('POST', '/Users/'.rawurlencode($remoteId).'/Policy', json: $policy);
    }

    /** Read the exact policy being updated. Never merge against a stale observation. */
    public function applyVerifiedPolicy(string $remoteId, array $expected, bool $enabled, ?array $libraries, callable $authorize): void
    {
        $path = '/Users/'.rawurlencode($remoteId);
        $user = $this->http->json('GET', $path);
        if ($libraries === [] || $this->accessFromUser($user, $remoteId, true) !== $expected) {
            throw new MediaServerException('Access changed during reconciliation.');
        }
        $policy = $this->withLibraries($user['Policy'], $libraries);
        $policy['IsDisabled'] = ! $enabled;
        $authorize();
        $this->http->send('POST', $path.'/Policy', json: $policy);
    }

    /** The user, refusing a server administrator. */
    protected function ordinaryUser(string $remoteId, bool $writesPolicy = true): array
    {
        if ($writesPolicy && $this->server->exists && ServerAccount::query()->join('access_member_states as authority', 'authority.user_id', '=', 'server_accounts.user_id')
            ->where('media_server_id', $this->server->id)->where('remote_id', $remoteId)->where('authority.authority', '!=', 'legacy')->exists()) {
            throw new MediaServerException('Access Engine owns this account.');
        }
        $user = $this->http->json('GET', '/Users/'.rawurlencode($remoteId));
        if (! empty($user['Policy']['IsAdministrator'])) {
            throw new MediaServerException(__('Clubarr does not change administrators of :name.', ['name' => $this->server->name]), 403);
        }

        return $user;
    }

    protected function policy(string $remoteId): array
    {
        $policy = $this->http->json('GET', '/Users/'.rawurlencode($remoteId))['Policy'] ?? null;
        if (! is_array($policy)) {
            throw new MediaServerException(__(':name did not return the new user\'s settings.', ['name' => $this->server->name]));
        }

        return $policy;
    }

    /** @return array{enabled: bool, all: ?bool, libraries: list<string>}|null */
    public function observedAccess(string $remoteId, bool $strict = false): ?array
    {
        try {
            $user = $this->http->json('GET', '/Users/'.rawurlencode($remoteId));
        } catch (MediaServerException $error) {
            if ($error->status === 404) {
                return null;
            }

            throw $error;
        }

        return $this->accessFromUser($user, $remoteId, $strict);
    }

    /** @return array{enabled: bool, all: ?bool, libraries: list<string>} */
    private function accessFromUser(array $user, string $remoteId, bool $strict): array
    {
        $policy = $user['Policy'] ?? [];
        if (($user['Id'] ?? null) !== $remoteId || ! is_bool($policy['IsDisabled'] ?? null)) {
            throw new MediaServerException(__('The server did not return this account’s policy.'));
        }
        $all = $policy['EnableAllFolders'] ?? null;
        if ($strict) {
            if (($policy['IsAdministrator'] ?? null) !== false || ! is_bool($all)) {
                throw new MediaServerException('The server did not establish an ordinary account with a known library scope.');
            }
            $libraries = [];
            if (! $all) {
                $folders = $policy['EnabledFolders'] ?? null;
                if (! is_array($folders) || ! array_is_list($folders)) {
                    throw new MediaServerException('The server did not return a complete library selection.');
                }
                foreach ($folders as $folder) {
                    if (! is_string($folder) || trim($folder) === '') {
                        throw new MediaServerException('The server returned an invalid library identifier.');
                    }
                    $libraries[] = $folder;
                }
                $libraries = array_values(array_unique($libraries));
                sort($libraries, SORT_STRING);
            }

            return ['enabled' => ! $policy['IsDisabled'], 'all' => $all, 'libraries' => $libraries];
        }

        return [
            'enabled' => ! $policy['IsDisabled'],
            'all' => $all === true ? true : ($all === false && is_array($policy['EnabledFolders'] ?? null) ? false : null),
            'libraries' => $all === false && is_array($policy['EnabledFolders'] ?? null)
                ? array_values(array_map('strval', array_filter($policy['EnabledFolders'], 'is_scalar'))) : [],
        ];
    }

    /** @param array<int, string>|null $libraryIds */
    private function withLibraries(array $policy, ?array $libraryIds): array
    {
        $policy['EnableAllFolders'] = $libraryIds === null;
        $policy['EnabledFolders'] = $libraryIds === null ? [] : array_values(array_map('strval', $libraryIds));

        return $policy;
    }

    private function remoteUser(array $user): RemoteUser
    {
        return new RemoteUser((string) ($user['Id'] ?? ''), (string) ($user['Name'] ?? ''), null,
            ! empty($user['Policy']['IsAdministrator']), ! empty($user['Policy']['IsDisabled']),
            strtotime((string) ($user['LastActivityDate'] ?? '')) ?: null);
    }

    /** Reads why a new user could not be made; a taken name is told apart. */
    protected function createFailed(MediaServerException $e, string $username): MediaServerException
    {
        $taken = $e->status === 400 && stripos($e->getMessage(), 'already') !== false;

        return $taken ? new MediaServerException(__('The user name ":name" is taken on :server. Choose another.', ['name' => $username, 'server' => $this->server->name]), 400, true) : $e;
    }
}
