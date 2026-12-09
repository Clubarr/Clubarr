<?php

namespace App\MediaServers\Drivers;

use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\MediaServerDriver;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Contracts\ReadsWatchHistory;
use App\MediaServers\Contracts\ShowsPosters;
use App\MediaServers\Contracts\UsesClaimLinks;
use App\MediaServers\Data\Claim;
use App\MediaServers\Data\LibraryData;
use App\MediaServers\Data\RecentItem;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\Data\ServerInfo;
use App\MediaServers\Data\SessionData;
use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use App\MediaServers\SessionsUnavailable;
use App\Models\MediaServer;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Silo (API v2): the member makes their own user on a one-time claim link.
 * Account changes use Silo's edit guard (ETag + If-Match), and Silo
 * administrators are never changed.
 */
class SiloDriver implements ControlsSessions, MediaServerDriver, ReadsSessions, ReadsWatchHistory, ShowsPosters, UsesClaimLinks
{
    private ServerHttp $http;

    private ?string $profileId = null;

    public function __construct(private MediaServer $server)
    {
        $this->http = new ServerHttp($server->url, ['Authorization' => 'Bearer '.$server->api_key], $server->name);
    }

    public function test(): ServerInfo
    {
        // Needs admin rights, so a key without them shows up here.
        $this->http->json('GET', '/api/v2/admin/invitations/capabilities');

        return new ServerInfo($this->server->name);
    }

    /** Native account-scoped playback observations, never a partial list. */
    public function sessions(): array
    {
        try {
            $capabilities = $this->http->json('GET', '/api/v2/admin/sessions/capabilities');
            if (($capabilities['available'] ?? null) === false) {
                throw new SessionsUnavailable('Silo does not currently offer live session observations.');
            }
            if (($capabilities['available'] ?? null) !== true) {
                throw new MediaServerException('Silo did not return valid session capabilities.');
            }
            $rows = [];
            $controlIds = [];
            $cursor = null;
            $seen = [];
            do {
                $page = $this->http->json('GET', '/api/v2/admin/sessions', ['limit' => 200] + ($cursor !== null ? ['cursor' => $cursor] : []));
                if (! is_array($page['items'] ?? null) || ! array_is_list($page['items']) || ! is_bool($page['page']['has_more'] ?? null)) {
                    throw new MediaServerException('Silo returned an incomplete session list.');
                }
                foreach ($page['items'] as $row) {
                    if (! is_array($row) || ! is_string($row['session_id'] ?? null) || $row['session_id'] === '' || ! is_bool($row['is_paused'] ?? null)) {
                        throw new MediaServerException('Silo returned an invalid session.');
                    }
                    $session = $this->session($row);
                    if (isset($rows[$session->key])) {
                        throw new MediaServerException('Silo returned duplicate sessions.');
                    }
                    $rows[$session->key] = $session;
                    if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $row['session_id']) === 1) {
                        $controlIds[$session->key] = $row['session_id'];
                    }
                }
                $cursor = $page['page']['has_more'] ? ($page['page']['next_cursor'] ?? null) : null;
                if ($page['page']['has_more'] && (! is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= 49 || count($rows) >= 10000)) {
                    throw new MediaServerException('Silo did not return the complete session list.');
                }
                if ($cursor !== null) {
                    $seen[$cursor] = true;
                }
            } while ($cursor !== null);

            if ($controlIds !== [] && $this->canTerminate()) {
                foreach ($rows as $session) {
                    $session->controlId = $controlIds[$session->key] ?? null;
                }
            }

            return array_values($rows);
        } catch (MediaServerException $error) {
            if (in_array($error->status, [404, 501], true)) {
                throw new SessionsUnavailable('This Silo version does not expose live sessions.', $error->status);
            }

            throw $error;
        }
    }

    private function canTerminate(): bool
    {
        if ($this->server->setting('silo_session_control', false) !== true) {
            return false;
        }
        try {
            $capabilities = $this->http->json('GET', '/api/v2/admin/sessions/command-capabilities');

            return ($capabilities['available'] ?? null) === true && ($capabilities['terminate_revokes_authority'] ?? null) === true
                && is_array($capabilities['actions'] ?? null) && in_array('terminate', $capabilities['actions'], true);
        } catch (MediaServerException) {
            return false;
        }
    }

    public function stopSession(string $controlId, string $reason): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $controlId) !== 1 || ! $this->canTerminate()) {
            throw new MediaServerException('Silo session termination is not enabled or supported.');
        }
        $receipt = $this->http->json('POST', '/api/v2/admin/sessions/'.rawurlencode($controlId).'/terminate', json: ['reason' => mb_substr($reason, 0, 500)]);
        if (($receipt['session_id'] ?? null) !== $controlId || ($receipt['authority_revoked'] ?? null) !== true || ($receipt['durable_state'] ?? null) !== 'stopped') {
            throw new MediaServerException('Silo did not confirm durable playback revocation.');
        }
    }

    public static function sessionKey(string $id): string
    {
        return 'silo:'.hash('sha256', $id);
    }

    /** @param  array<string, mixed>  $row */
    private function session(array $row): SessionData
    {
        $text = static fn (mixed $value, int $max = 250): ?string => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
        $number = static fn (mixed $value): ?int => is_numeric($value) && is_finite((float) $value) && $value >= 0 && $value <= 2147483647 ? (int) round((float) $value) : null;
        $ms = static fn (mixed $value): ?int => is_numeric($value) && is_finite((float) $value) && $value >= 0 && $value <= 2147483 ? (int) round((float) $value * 1000) : null;
        $type = $text($row['media_type'] ?? null, 20);
        $title = $text($row['media_title'] ?? null) ?? '?';
        $show = $type === 'episode' ? $text($row['series_title'] ?? null) : null;
        $season = $number($row['season_number'] ?? null);
        $episode = $number($row['episode_number'] ?? null);
        $decision = match ($row['effective_play_method'] ?? null) {
            'direct' => SessionData::DIRECT_PLAY,
            'remux', 'direct_stream' => SessionData::DIRECT_STREAM,
            'transcode' => SessionData::TRANSCODE,
            default => null,
        };
        $resolution = $text($row['target_resolution'] ?? null, 20);
        $height = $resolution !== null && preg_match('/^(\\d{1,5})p$/D', $resolution, $match) ? (int) $match[1] : $number($row['source_video_height'] ?? null);
        $accel = $text($row['transcode_hw_accel'] ?? null, 30);
        $hardware = match ($accel) {
            'vaapi', 'qsv', 'cuda', 'nvenc', 'videotoolbox', 'amf', 'd3d11va', 'vulkan' => true,
            'none', 'software' => false,
            default => null,
        };
        $ip = SessionData::cleanIp($row['client_ip'] ?? null);
        $item = $text($row['media_item_id'] ?? null, 64);
        $user = $row['user_id'] ?? null;

        return new SessionData(
            key: self::sessionKey($row['session_id']),
            userId: is_string($user) && preg_match('/^[1-9][0-9]*$/D', $user) ? $user : null,
            username: $text($row['username'] ?? null, 120),
            title: $show ?? $title,
            show: $show,
            episode: $type === 'episode' ? ($season !== null && $episode !== null ? sprintf('S%02dE%02d · ', $season, $episode) : '').$title : null,
            type: $type,
            posterRef: $item !== null && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $item) ? $item : null,
            positionMs: $ms($row['position_seconds'] ?? null),
            durationMs: $ms($row['file_duration'] ?? null),
            state: $row['is_paused'] ? 'paused' : 'playing',
            client: $text($row['client_name'] ?? null, 80),
            platform: $text($row['device_platform'] ?? null, 80),
            videoCodec: $text($row['target_video_codec'] ?? $row['source_video_codec'] ?? null, 30),
            audioCodec: $text($row['target_audio_codec'] ?? $row['source_audio_codec'] ?? null, 30),
            height: $height === 0 ? null : $height,
            bitrateKbps: $number($row['stream_bitrate_kbps'] ?? null),
            decision: $decision,
            hardware: $hardware,
            ip: $ip,
            deviceId: $text($row['device_id'] ?? null, 120),
            local: match ($row['stream_location'] ?? null) {
                'local' => true,
                'remote' => false,
                default => null,
            },
        );
    }

    public function sessionPoster(string $ref): ?array
    {
        $image = $this->poster($ref);

        return $image === null ? null : [$image['type'], $image['body']];
    }

    public function libraries(): array
    {
        return array_values(array_map(fn (array $l) => new LibraryData((string) $l['id'], (string) ($l['name'] ?? '')),
            array_filter($this->http->json('GET', '/api/v2/libraries')['items'] ?? [], fn ($l) => is_array($l) && isset($l['id']))));
    }

    public function users(): array
    {
        return array_map(fn (array $a) => $this->remoteUser($a), $this->pages('/api/v2/admin/users', requireCompleteList: true));
    }

    public function observedUser(string $remoteId): ?RemoteUser
    {
        try {
            $user = $this->http->json('GET', '/api/v2/admin/users/'.rawurlencode($remoteId));
        } catch (MediaServerException $error) {
            if ($error->status === 404) {
                return null;
            }

            throw $error;
        }
        if ((string) ($user['id'] ?? '') !== $remoteId || ! is_bool($user['enabled'] ?? null)) {
            throw new MediaServerException(__('The server did not return this account’s status.'));
        }

        return $this->remoteUser($user);
    }

    public function createClaim(?array $libraryIds): Claim
    {
        $body = ['delivery' => 'link', 'role' => 'user', 'note' => 'Clubarr'];
        if ($libraryIds !== null) {
            $body['library_ids'] = array_values(array_map('strval', $libraryIds));
        }
        $answer = $this->http->json('POST', '/api/v2/admin/invitations', json: $body);
        $id = $answer['invitation']['id'] ?? null;
        $url = (string) ($answer['claim_url'] ?? '');
        if ($id === null || ! str_starts_with($url, 'http')) {
            throw new MediaServerException(__(':name did not return an invitation link.', ['name' => $this->server->name]));
        }

        return new Claim((string) $id, $url);
    }

    public function claimedUser(string $claimId): ?RemoteUser
    {
        $invitation = $this->findClaim($claimId);
        if (($invitation['status'] ?? '') === 'accepted' && ! empty($invitation['accepted_user_id'])) {
            return $this->remoteUser($this->http->json('GET', '/api/v2/admin/users/'.rawurlencode((string) $invitation['accepted_user_id'])));
        }

        return null;
    }

    public function claimState(string $claimId): string
    {
        $invitation = $this->findClaim($claimId, requireCompleteList: true);
        if ($invitation === null) {
            return 'missing';
        }
        $status = (string) ($invitation['status'] ?? '');
        if ($status === 'accepted') {
            return 'accepted';
        }
        $expires = strtotime((string) ($invitation['expires_at'] ?? ''));

        return in_array($status, ['expired', 'revoked', 'cancelled', 'canceled'], true)
            || ($expires !== false && $expires <= now()->timestamp) ? 'expired' : 'waiting';
    }

    private function findClaim(string $claimId, bool $requireCompleteList = false): ?array
    {
        foreach ($this->pages('/api/v2/admin/invitations', $requireCompleteList) as $invitation) {
            if ((string) ($invitation['id'] ?? '') === $claimId) {
                return $invitation;
            }
        }

        return null;
    }

    public function passwordResetLink(string $remoteId): string
    {
        $this->ordinaryUser($remoteId);
        $url = (string) ($this->http->json('POST', '/api/v2/admin/users/'.rawurlencode($remoteId).'/password-reset', json: ['delivery' => 'link'])['reset_url'] ?? '');
        if (! str_starts_with($url, 'http')) {
            throw new MediaServerException(__(':name did not return a password link.', ['name' => $this->server->name]));
        }

        return $url;
    }

    public function disable(string $remoteId, string $username): void
    {
        $this->guarded('PUT', $remoteId, ['enabled' => false]);
    }

    public function enable(string $remoteId, string $username, ?array $libraryIds): void
    {
        $this->guarded('PUT', $remoteId, ['enabled' => true]);
    }

    public function delete(string $remoteId, string $username): void
    {
        $this->guarded('DELETE', $remoteId);
    }

    /** A change under Silo's edit guard; a stale ETag is read again once. */
    private function guarded(string $method, string $remoteId, ?array $body = null): void
    {
        for ($attempt = 1; ; $attempt++) {
            $response = $this->http->send('GET', '/api/v2/admin/users/'.rawurlencode($remoteId));
            if ((string) ($response->json('role') ?? '') === 'admin') {
                throw new MediaServerException(__('Clubarr does not change administrators of :name.', ['name' => $this->server->name]), 403);
            }
            $etag = (string) $response->header('ETag');
            if ($etag === '') {
                throw new MediaServerException(__(':name sent no ETag, so the user can\'t be changed safely.', ['name' => $this->server->name]));
            }
            try {
                $this->http->send($method, '/api/v2/admin/users/'.rawurlencode($remoteId), json: $body, headers: ['If-Match' => $etag]);

                return;
            } catch (MediaServerException $e) {
                if ($e->status !== 412 || $attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    private function ordinaryUser(string $remoteId): void
    {
        if (($this->http->json('GET', '/api/v2/admin/users/'.rawurlencode($remoteId))['role'] ?? '') === 'admin') {
            throw new MediaServerException(__('Clubarr does not change administrators of :name.', ['name' => $this->server->name]), 403);
        }
    }

    /** @return list<array<string, mixed>> every item of a cursor-paged list */
    /**
     * Every play Silo recorded for the user (admin:monitor:read), newest
     * first: real watching time where Silo measured it.
     */
    public function watched(string $remoteId, int $limit = 300): array
    {
        $plays = [];
        foreach ($this->history($remoteId, $limit) as $play) {
            $started = strtotime((string) ($play['started_at'] ?? '')) ?: 0;
            if ($started === 0) {
                continue;
            }
            $ended = strtotime((string) ($play['ended_at'] ?? '')) ?: $started;
            $duration = (float) ($play['duration_seconds'] ?? 0);
            $seconds = ! empty($play['measured']) && isset($play['played_seconds']) ? (float) $play['played_seconds'] : (float) ($play['watched_seconds'] ?? max(0, $ended - $started));
            $seconds = $duration > 0 ? min($seconds, $duration) : $seconds;
            $episode = ($play['media_type'] ?? '') === 'episode';
            $plays[] = [
                'started_at' => gmdate('Y-m-d\TH:i:s\Z', $started),
                'session_id' => is_string($play['session_id'] ?? null) ? $play['session_id'] : null,
                'measured_duration' => ($play['measured'] ?? null) === true && is_numeric($play['played_seconds'] ?? null),
                'duration_ms' => (int) round(1000 * max(0, $seconds)),
                'media_type' => $episode ? 'episode' : (($play['media_type'] ?? '') === 'movie' ? 'movie' : 'other'),
                'media_title' => (string) ($play['media_title'] ?? ''),
                'show_title' => $episode ? (string) ($play['series_title'] ?? '') : null,
                'platform' => trim((string) ($play['client_name'] ?? '')) ?: trim((string) ($play['device_platform'] ?? '')),
                'percent_complete' => ! empty($play['completed']) ? 100 : ($duration > 0 ? (int) round(100 * min(1, (float) ($play['watched_seconds'] ?? 0) / $duration)) : 0),
                'watched' => ! empty($play['completed']),
                'item' => (string) ($play['media_item_id'] ?? ''),
            ];
        }

        return $plays;
    }

    /** Silo has no "similar" in its API (yet): none. */
    public function similar(string $remoteId, string $itemId, int $limit = 12): array
    {
        return [];
    }

    /** From the history: what was left part-way (3 to 90 percent) and not finished since. */
    public function resume(string $remoteId, int $limit = 12): array
    {
        $seen = $items = [];
        foreach ($this->watched($remoteId, 200) as $play) {
            $title = $play['media_type'] === 'episode' ? (string) $play['show_title'] : $play['media_title'];
            if ($title === '' || isset($seen[$title])) {
                continue;
            }
            $seen[$title] = true;
            if (! $play['watched'] && $play['percent_complete'] >= 3 && $play['percent_complete'] <= 90 && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $play['item'])) {
                $items[] = new RecentItem($play['item'], $title, null, $play['percent_complete']);
            }
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    /**
     * A catalog item's poster (a show's for an episode). Catalog reads act as
     * the key owner's main profile; Silo's own signed image routes get the
     * key, any other address (object storage) is fetched without it, and
     * never with redirects.
     */
    public function poster(string $ref): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $ref) || ($profile = $this->profileId()) === '') {
            return null;
        }
        $item = $this->http->json('GET', '/api/v2/catalog/items/'.$ref, ['image_size' => 'small'], headers: ['X-Profile-Id' => $profile]);
        $url = (string) ($item['series_poster_url'] ?? '') ?: (string) ($item['poster_url'] ?? '');
        try {
            if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
                $response = $this->http->send('GET', $url, headers: ['Accept' => 'image/*']);
            } elseif (preg_match('~^https://~i', $url)) {
                $response = Http::timeout(10)->withoutRedirecting()->withHeaders(['Accept' => 'image/*'])->get($url);
            } else {
                return null;
            }
        } catch (Throwable) {
            return null;
        }
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        return $response->status() === 200 && in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) ? ['type' => $type, 'body' => $response->body()] : null;
    }

    /** @return list<array<string, mixed>> the user's plays, newest first, only theirs whatever the filter did */
    private function history(string $remoteId, int $max): array
    {
        $plays = [];
        $cursor = null;
        $seen = [];
        for ($pageNumber = 0; $pageNumber < 20; $pageNumber++) {
            $page = $this->http->json('GET', '/api/v2/admin/playback-history', ['user_id' => $remoteId, 'limit' => min(200, max(1, $max - count($plays)))] + ($cursor !== null ? ['cursor' => $cursor] : []));
            foreach ($page['items'] ?? [] as $play) {
                if (is_array($play) && (string) ($play['user_id'] ?? '') === $remoteId) {
                    $plays[] = $play;
                }
            }
            if (count($plays) >= $max || empty($page['page']['has_more'])) {
                return array_slice($plays, 0, $max);
            }
            $cursor = $page['page']['next_cursor'] ?? null;
            if (! is_string($cursor) || $cursor === '' || isset($seen[$cursor])) {
                throw new MediaServerException('Invalid Silo playback history cursor.');
            }
            $seen[$cursor] = true;
        }

        throw new MediaServerException('Silo playback history exceeded the page limit.');
    }

    /** The key owner's main profile without a PIN, which catalog reads act as; "" when there is none. */
    private function profileId(): string
    {
        if ($this->profileId === null) {
            $this->profileId = '';
            foreach ($this->http->json('GET', '/api/v2/profiles')['items'] ?? [] as $profile) {
                if (is_array($profile) && ! empty($profile['is_primary']) && empty($profile['has_pin'])) {
                    $this->profileId = (string) ($profile['id'] ?? '');
                }
            }
        }

        return $this->profileId;
    }

    private function pages(string $path, bool $requireCompleteList = false): array
    {
        $items = [];
        $cursor = null;
        $seenCursors = [];
        $users = $path === '/api/v2/admin/users';
        do {
            $page = $this->http->json('GET', $path, ['limit' => 200] + ($cursor !== null ? ['cursor' => $cursor] : []));
            if ($requireCompleteList && (! is_array($page['items'] ?? null) || ! array_is_list($page['items']))) {
                throw new MediaServerException($users ? 'Silo did not return its user list.' : __('Silo did not return its invitation list. The existing link was kept.'));
            }
            foreach ($page['items'] ?? [] as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                } elseif ($requireCompleteList) {
                    throw new MediaServerException($users ? 'Silo returned an invalid user list.' : __('Silo did not return the complete invitation list. The existing link was kept.'));
                }
            }
            $more = ! empty($page['page']['has_more']);
            $next = $more ? ($page['page']['next_cursor'] ?? null) : null;
            if ($requireCompleteList && $more && (! is_string($next) || $next === '' || in_array($next, $seenCursors, true) || count($items) >= 50000 || count($seenCursors) >= 250)) {
                throw new MediaServerException($users ? 'Silo did not return the complete user list.' : __('Silo did not return the complete invitation list. The existing link was kept.'));
            }
            if (is_string($next)) {
                $seenCursors[] = $next;
            }
            $cursor = $next;
        } while ($cursor !== null && count($items) < 50000);

        return $items;
    }

    private function remoteUser(array $account): RemoteUser
    {
        return new RemoteUser((string) ($account['id'] ?? ''), (string) ($account['username'] ?? ''), $account['email'] ?? null,
            ($account['role'] ?? '') === 'admin', ! ($account['enabled'] ?? true));
    }
}
