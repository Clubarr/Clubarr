<?php

namespace App\Integrations;

use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use App\Models\MediaServer;
use Illuminate\Support\Facades\Cache;

final class ArrRequests
{
    private readonly ServerHttp $http;

    public function __construct(private readonly string $type, string $address, string $key)
    {
        $this->http = new ServerHttp(rtrim($address, '/').'/api/v3', ['X-Api-Key' => $key], $type === 'movie' ? 'Radarr' : 'Sonarr');
    }

    public static function forServer(MediaServer $server, string $type): ?self
    {
        $settings = IntegrationEngine::arrConnection($server, $type);

        return is_array($settings) && ! empty($settings['profile']) && ! empty($settings['root'])
            ? new self($type, (string) $settings['url'], (string) $settings['key']) : null;
    }

    /** @return array{profiles: list<array{id: int, name: string}>, roots: list<string>} */
    public function options(): array
    {
        return [
            'profiles' => array_values(array_map(fn ($profile) => ['id' => (int) $profile['id'], 'name' => (string) $profile['name']], $this->http->json('GET', '/qualityprofile'))),
            'roots' => array_values(array_map(fn ($root) => (string) $root['path'], $this->http->json('GET', '/rootfolder'))),
        ];
    }

    /** @return list<array> */
    public function search(string $query): array
    {
        $titles = $this->http->json('GET', $this->path().'/lookup', ['term' => $query]);

        return array_values(array_filter($titles, fn ($title) => is_array($title) && $this->titleId($title) > 0));
    }

    public function titleId(array $title): int
    {
        return (int) ($title[$this->type === 'movie' ? 'tmdbId' : 'tvdbId'] ?? 0);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array>
     */
    public function libraryRecords(array $ids): array
    {
        $records = [];
        foreach ($this->http->json('GET', $this->path()) as $record) {
            if (is_array($record) && in_array($id = $this->titleId($record), $ids, true)) {
                $records[$id] = $record;
            }
        }

        return $records;
    }

    /** @return array{items: list<array{title: string, status: string, detail: list<string>}>, more: bool} */
    public function queueIssues(): array
    {
        $size = 100;
        $queue = $this->http->json('GET', '/queue', [
            'page' => 1, 'pageSize' => $size, 'sortKey' => 'timeleft', 'sortDirection' => 'ascending',
        ]);
        if (! is_array($queue['records'] ?? null)) {
            throw new MediaServerException(__('The download queue is unavailable.'));
        }

        $issues = [];
        foreach (array_filter($queue['records'], 'is_array') as $row) {
            $state = (string) ($row['trackedDownloadState'] ?? $row['status'] ?? '');
            $health = strtolower((string) ($row['trackedDownloadStatus'] ?? ''));
            if (! in_array($health, ['warning', 'error'], true)
                && ! in_array(strtolower($state), ['failed', 'importfailed', 'importpending', 'stalled', 'warning', 'error'], true)
                && ! in_array(strtolower((string) ($row['status'] ?? '')), ['failed', 'stalled', 'warning', 'error'], true)) {
                continue;
            }
            /** @var array<int, mixed> $messages */
            $messages = is_array($row['statusMessages'] ?? null) ? $row['statusMessages'] : [];
            $detail = collect($messages)->filter(fn ($message) => is_array($message))
                ->flatMap(fn (array $message) => (array) ($message['messages'] ?? []))
                ->push($row['errorMessage'] ?? null)->filter(fn ($message) => is_string($message) && trim($message) !== '')
                ->map(fn (string $message) => mb_substr($message, 0, 250))->unique()->take(4)->values()->all();
            $issues[] = [
                'title' => mb_substr((string) ($row['title'] ?? __('Untitled download')), 0, 250),
                'status' => $state,
                'detail' => $detail,
            ];
        }

        return ['items' => $issues, 'more' => (int) ($queue['totalRecords'] ?? 0) > $size];
    }

    /**
     * Read-only title-level evidence. A Sonarr release may cover multiple seasons;
     * never treat a queue item or its byte progress as proof of episode import.
     *
     * @return array{state: string, scope: string, items: list<array{status: string, percent: int|null}>, more: bool}
     */
    public function downloadObservation(int $titleId): array
    {
        $scope = $this->type === 'movie' ? 'movie' : 'series';
        $record = $this->record($titleId);
        if ($record === null) {
            return ['state' => 'not_observed', 'scope' => $scope, 'items' => [], 'more' => false];
        }
        $size = 100;
        $queue = $this->http->json('GET', '/queue', [
            'page' => 1, 'pageSize' => $size, 'sortKey' => 'timeleft', 'sortDirection' => 'ascending',
        ]);
        if (! is_array($queue['records'] ?? null)) {
            throw new MediaServerException(__('The download queue is unavailable.'));
        }
        $items = [];
        $idKey = $this->type === 'movie' ? 'movieId' : 'seriesId';
        foreach (array_slice($queue['records'], 0, $size) as $row) {
            if (! is_array($row) || (int) ($row[$idKey] ?? 0) !== (int) $record['id']) {
                continue;
            }
            $raw = strtolower((string) ($row['trackedDownloadState'] ?? $row['status'] ?? ''));
            $status = in_array($raw, ['queued', 'downloading', 'paused', 'completed', 'failed', 'stalled', 'importpending', 'importfailed', 'importing', 'warning', 'error'], true) ? $raw : 'unknown';
            $total = $row['size'] ?? null;
            $left = $row['sizeleft'] ?? null;
            $percent = is_numeric($total) && is_numeric($left) && (float) $total > 0 && (float) $left >= 0 && (float) $left <= (float) $total
                ? (int) floor((1 - (float) $left / (float) $total) * 100) : null;
            $items[] = compact('status', 'percent');
        }

        return ['state' => $items === [] ? 'not_observed' : 'observed', 'scope' => $scope, 'items' => $items,
            'more' => ! is_numeric($queue['totalRecords'] ?? null) || (int) $queue['totalRecords'] > $size];
    }

    public function refreshDownloads(): void
    {
        $this->http->send('POST', '/command', json: ['name' => 'RefreshMonitoredDownloads']);
    }

    /** @return array{metadata: array, record: array|null} */
    public function title(int $id): array
    {
        return $this->find($id) ?? throw new MediaServerException(__('That title is no longer available to request.'));
    }

    /** @return array{metadata: array, record: array|null}|null */
    public function find(int $id): ?array
    {
        $record = $this->record($id);
        if ($record !== null) {
            return ['metadata' => $record, 'record' => $record];
        }
        $titles = $this->type === 'movie' ? [$this->http->json('GET', '/movie/lookup/tmdb', ['tmdbId' => $id])]
            : $this->search('tvdb:'.$id);

        foreach ($titles as $title) {
            if ($this->titleId($title) === $id) {
                return ['metadata' => $title, 'record' => null];
            }
        }

        return null;
    }

    public function record(int $id): ?array
    {
        $records = $this->http->json('GET', $this->path(), [$this->type === 'movie' ? 'tmdbId' : 'tvdbId' => $id]);
        foreach ($records as $record) {
            if (is_array($record) && $this->titleId($record) === $id && (int) ($record['id'] ?? 0) > 0) {
                return $record;
            }
        }

        return null;
    }

    /** @return list<array> */
    public function episodes(int $tvdb, ?array $record): array
    {
        if ($record !== null) {
            return $this->http->json('GET', '/episode', ['seriesId' => $record['id']]);
        }

        return Cache::remember('clubarr:sonarr:episodes:'.$tvdb, now()->addHours(2), function () use ($tvdb) {
            $metadata = (new ServerHttp('https://skyhook.sonarr.tv/v1/tvdb', [], 'Sonarr series metadata'))
                ->json('GET', '/shows/en/'.$tvdb);
            if (! is_array($metadata['episodes'] ?? null)) {
                throw new MediaServerException(__('Episode information is currently unavailable.'));
            }

            return $metadata['episodes'];
        });
    }

    public function submit(array $title, array $settings, ?int $season, array $episodes): void
    {
        $record = $title['record'];
        if ($record === null) {
            $data = $title['metadata'];
            unset($data['id'], $data['path']);
            $data['qualityProfileId'] = (int) $settings['profile'];
            $data['rootFolderPath'] = $settings['root'];
            $data['monitored'] = true;
            if ($this->type === 'tv') {
                $data['seasons'] = array_map(fn (array $row) => array_replace($row, ['monitored' => false]), $data['seasons'] ?? []);
            }
            $data['addOptions'] = $this->type === 'movie'
                ? ['searchForMovie' => false] : ['monitor' => 'none', 'searchForMissingEpisodes' => false];
            $record = $this->http->json('POST', $this->path(), json: $data);
        }
        $id = (int) ($record['id'] ?? 0);
        if ($id < 1) {
            throw new MediaServerException(__('The request service has not returned a valid record yet.'));
        }

        if ($this->type === 'movie') {
            if (empty($record['hasFile'])) {
                if (empty($record['monitored'])) {
                    $this->http->send('PUT', '/movie/'.$id, json: array_replace($record, ['monitored' => true]));
                }
                $this->http->send('POST', '/command', json: ['name' => 'MoviesSearch', 'movieIds' => [$id]]);
            }

            return;
        }

        $seasonEpisodes = array_filter(
            $this->episodes($this->titleId($record), $record),
            fn ($episode) => (int) $episode['seasonNumber'] === $season
                && in_array((int) $episode['episodeNumber'], $episodes, true) && (int) ($episode['id'] ?? 0) > 0,
        );
        if (count($seasonEpisodes) < count($episodes)) {
            throw new MediaServerException(__('Sonarr is still loading episode data.'));
        }
        $ids = array_values(array_map(fn ($episode) => (int) $episode['id'], array_filter(
            $seasonEpisodes, fn ($episode) => empty($episode['hasFile']),
        )));
        if ($ids !== []) {
            $this->http->send('PUT', '/episode/monitor', json: ['episodeIds' => $ids, 'monitored' => true]);
            $this->http->send('POST', '/command', json: ['name' => 'EpisodeSearch', 'episodeIds' => $ids]);
        }
    }

    private function path(): string
    {
        return $this->type === 'movie' ? '/movie' : '/series';
    }
}
