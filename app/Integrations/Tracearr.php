<?php

namespace App\Integrations;

use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;

/**
 * Tracearr's public API (a "trr_pub_" key, Settings → Data & API in
 * Tracearr): what plays now, stopping a stream, plays, and what was added.
 * Tracearr watches Plex, Jellyfin and Emby (and Silo from Tracearr 3.3).
 */
class Tracearr implements WatchSource
{
    private ServerHttp $http;

    public function __construct(string $url, string $key)
    {
        $this->http = new ServerHttp($url, ['Authorization' => 'Bearer '.$key], 'Tracearr');
    }

    /** The client from Settings, or null when Tracearr is not set up. */
    public static function fromSettings(): ?self
    {
        $credentials = IntegrationEngine::credentials(IntegrationProvider::Tracearr);

        return $credentials === null ? null : new self($credentials['url'], $credentials['key']);
    }

    /** @return list<array<string, mixed>> the media servers Tracearr watches */
    public function servers(): array
    {
        return array_values(array_filter($this->http->json('GET', '/api/v2/public/servers')['data'] ?? [], 'is_array'));
    }

    /** @return list<array<string, mixed>> every stream now: id, server_type, username, media_title, show_title, started_at, device, player */
    public function streams(): array
    {
        return array_values(array_filter($this->http->json('GET', '/api/v2/public/streams')['data'] ?? [], 'is_array'));
    }

    /**
     * Strict read for monitoring arbitration: malformed responses are not zero streams.
     *
     * @return array{servers: list<array<string, mixed>>, streams: list<array<string, mixed>>}
     */
    public function monitoringSnapshot(): array
    {
        return [
            'servers' => $this->monitoringServers(),
            'streams' => $this->monitoringRows('/api/v2/public/streams', 'id'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function monitoringServers(): array
    {
        return $this->monitoringRows('/api/v2/public/servers', 'server_id');
    }

    /**
     * Complete bounded correlation roster. Only documented account IDs are
     * retained; identity names, email, avatars and removed accounts are not.
     *
     * @return array<string, array{identity: string, server: string, type: string, external: string}>
     */
    public function accountCorrelations(): array
    {
        $accounts = [];
        $seen = [];
        $identities = [];
        $cursor = null;
        do {
            $page = $this->http->json('GET', '/api/v2/public/users', ['pageSize' => 100] + ($cursor === null ? [] : ['cursor' => $cursor]));
            if (! is_array($page['data'] ?? null) || ! array_is_list($page['data']) || ! is_array($page['meta'] ?? null) || ! array_key_exists('nextCursor', $page['meta'])) {
                throw new MediaServerException('Tracearr returned incomplete account correlations.');
            }
            foreach ($page['data'] as $identity) {
                if (! is_array($identity) || ! is_string($identity['id'] ?? null) || $identity['id'] === ''
                    || isset($identities[$identity['id']]) || ! is_array($identity['accounts'] ?? null) || ! array_is_list($identity['accounts'])) {
                    throw new MediaServerException('Tracearr returned invalid account correlations.');
                }
                $identities[$identity['id']] = true;
                foreach ($identity['accounts'] as $account) {
                    if (! is_array($account) || ! is_string($account['server_user_id'] ?? null) || $account['server_user_id'] === ''
                        || ! is_string($account['server_id'] ?? null) || ! is_string($account['server_type'] ?? null)
                        || ! is_string($account['external_user_id'] ?? null) || $account['external_user_id'] === ''
                        || ! array_key_exists('removed_at', $account)) {
                        throw new MediaServerException('Tracearr returned invalid account correlations.');
                    }
                    if ($account['removed_at'] !== null) {
                        continue;
                    }
                    $id = $account['server_user_id'];
                    if (isset($accounts[$id]) || count($accounts) >= 50000) {
                        throw new MediaServerException('Tracearr returned ambiguous or excessive account correlations.');
                    }
                    $accounts[$id] = ['identity' => $identity['id'], 'server' => $account['server_id'], 'type' => $account['server_type'], 'external' => $account['external_user_id']];
                }
            }
            $cursor = $page['meta']['nextCursor'];
            if (count($identities) > 10000 || ($cursor !== null && (! is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= 100))) {
                throw new MediaServerException('Tracearr did not return the complete account roster.');
            }
            if ($cursor !== null) {
                $seen[$cursor] = true;
            }
        } while ($cursor !== null);

        return $accounts;
    }

    /** @return list<array<string, mixed>> */
    private function monitoringRows(string $path, string $identity): array
    {
        $data = $this->http->json('GET', $path)['data'] ?? null;
        if (! is_array($data) || ! array_is_list($data) || count($data) > 10000) {
            throw new MediaServerException('Tracearr returned an invalid monitoring list.');
        }
        $seen = [];
        foreach ($data as $row) {
            if (! is_array($row) || ! is_string($row['server_id'] ?? null) || $row['server_id'] === ''
                || ! is_string($row[$identity] ?? null) || $row[$identity] === '' || isset($seen[$row[$identity]])) {
                throw new MediaServerException('Tracearr returned invalid monitoring identities.');
            }
            $seen[$row[$identity]] = true;
        }

        return $data;
    }

    /** Stops a stream; Plex shows $reason on the screen. */
    public function terminate(string $sessionId, string $reason): void
    {
        $this->http->send('POST', '/api/v1/public/streams/'.rawurlencode($sessionId).'/terminate', json: ['reason' => mb_substr($reason, 0, 500)]);
    }

    /** @return list<array<string, mixed>> plays since $since, newest first, at most $max */
    public function history(int $since, int $max = 3000): array
    {
        return $this->pages('/api/v2/public/history', ['since' => gmdate('Y-m-d\TH:i:s\Z', $since)], $max);
    }

    /** @return list<array<string, mixed>> movies and shows added since $since, newest first */
    public function recentlyAdded(int $since, int $max = 200): array
    {
        $rows = [];
        $cursor = null;
        do {
            $page = $this->http->json('GET', '/api/v2/public/recently-added', array_filter(['pageSize' => 100, 'cursor' => $cursor]));
            foreach ($page['data'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                if ((strtotime((string) ($row['added_at'] ?? '')) ?: 0) < $since) {
                    return $rows;
                }
                if (empty($row['removed_at']) && in_array($row['media_type'] ?? '', ['movie', 'show'], true)) {
                    $rows[] = $row;
                }
            }
            $cursor = $page['meta']['nextCursor'] ?? null;
        } while ($cursor !== null && count($rows) < $max);

        return $rows;
    }

    /** Tracearr's poster path for a title from "recently added". */
    public function addedPoster(array $row): ?string
    {
        $id = (string) ($row['rating_key'] ?? '');
        $server = (string) ($row['server_id'] ?? '');
        if ($id === '' || $server === '') {
            return null;
        }
        $path = match (strtolower((string) ($row['server_type'] ?? ''))) {
            'plex' => '/library/metadata/'.$id.'/thumb',
            'silo' => '/content/'.$id.'/poster',
            default => '/Items/'.$id.'/Images/Primary',
        };

        return '/api/v1/images/proxy?'.http_build_query(['server' => $server, 'url' => $path, 'width' => 300, 'height' => 450, 'fallback' => 'poster']);
    }

    /**
     * A poster through Tracearr's image proxy. Only that path is fetched, so
     * this can't be used to reach anything else.
     *
     * @return array{body: string, type: string}|null
     */
    public function poster(string $path): ?array
    {
        if (! str_starts_with($path, '/api/v1/images/proxy?')) {
            return null;
        }
        try {
            $response = $this->http->send('GET', $path, headers: ['Accept' => 'image/*']);
        } catch (MediaServerException) {
            return null;
        }
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        return str_starts_with($type, 'image/') && $type !== 'image/svg+xml' ? ['body' => $response->body(), 'type' => $type] : null;
    }

    /** @return list<array<string, mixed>> */
    private function pages(string $path, array $query, int $max): array
    {
        $rows = [];
        $cursor = null;
        $seen = [];
        do {
            $page = $this->http->json('GET', $path, array_filter($query + ['pageSize' => 100, 'cursor' => $cursor]));
            foreach ($page['data'] ?? [] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $cursor = $page['meta']['nextCursor'] ?? null;
            if ($cursor !== null && (! is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= 500)) {
                throw new MediaServerException('Tracearr returned invalid pagination.');
            }
            if ($cursor !== null) {
                $seen[$cursor] = true;
            }
        } while ($cursor !== null && count($rows) < $max);

        return array_slice($rows, 0, $max);
    }
}
