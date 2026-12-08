<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Integrations\ArrRequests;
use App\MediaServers\Contracts\ChecksRequestPlayback;
use App\MediaServers\Contracts\SearchesLibrary;
use App\MediaServers\MediaServerException;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\Wish;
use App\Notifications\RequestedMediaReady;
use App\Support\CatalogPoster;
use App\Support\InLocale;
use App\Support\MemberNotifications;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;

final class DirectRequests
{
    /** @return Collection<int, MediaServer> */
    public function targets(User $member): Collection
    {
        if (! $member->seerr_access || ! $member->hasActiveAccess()
            || ! $member->serverAccounts()->where('status', AccountStatus::Active)->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->exists()) {
            return new Collection;
        }

        return new Collection(collect($this->sharedSources())->unique('id')->values()->all());
    }

    /** @return array<string, MediaServer> */
    public function sharedSources(): array
    {
        $settings = app(SiteSettings::class);
        $servers = MediaServer::query()->where('is_enabled', true)->whereNotNull('request_settings')->orderBy('id')->get();
        $sources = [];
        foreach (['movie', 'tv'] as $type) {
            $eligible = $servers->filter(fn (MediaServer $server) => ArrRequests::forServer($server, $type) !== null);
            $preferred = (int) $settings->get('request_'.$type.'_server');
            $server = $preferred > 0 ? $eligible->find($preferred) : $eligible->first();
            if ($server !== null) {
                $sources[$type] = $server;
            }
        }

        return $sources;
    }

    /** @return list<string> */
    public function types(MediaServer $server): array
    {
        return array_values(array_filter(['movie', 'tv'], fn (string $type) => ArrRequests::forServer($server, $type) !== null));
    }

    /** @return list<int> */
    public function destinationIds(): array
    {
        return MediaServer::query()->where('is_enabled', true)->whereNotNull('request_settings')->get()
            ->filter(fn (MediaServer $server) => $this->types($server) !== [])->modelKeys();
    }

    public function enabled(): bool
    {
        return $this->destinationIds() !== [];
    }

    public function server(User $member, int $id, string $type): MediaServer
    {
        $source = $this->sharedSources()[$type] ?? null;

        return $source !== null && $source->id === $id && $this->targets($member)->contains($source)
            ? $source
            : throw new MediaServerException(__('That is not the active request source for this content type.'), 403);
    }

    /** @return list<array> */
    public function search(MediaServer $server, string $query, string $type): array
    {
        if ($query === '') {
            return [];
        }
        $arr = $this->connection($server, $type);
        $titles = array_slice($arr->search($query), 0, 24);
        if ($titles === []) {
            return [];
        }

        $ids = array_map($arr->titleId(...), $titles);
        try {
            $records = $arr->libraryRecords($ids);
        } catch (MediaServerException) {
            $records = null;
        }

        $queued = MediaRequest::query()->where('type', $type)->whereIn('arr_title_id', $ids)
            ->whereIn('status', MediaRequest::ACTIVE)->get()->groupBy('arr_title_id');

        return array_map(function (array $title) use ($arr, $type, $records, $queued, $server): array {
            $id = $arr->titleId($title);
            app(RequestArtwork::class)->primeArr($server, $type, $title);
            $record = $records[$id] ?? null;
            $state = $records === null ? 'unknown' : $this->catalogueState($type, $record ?? $title);
            $pending = $queued->get($id);
            $inProgress = false;
            if ($pending !== null && $state !== 'available') {
                if ($type === 'movie') {
                    $state = 'queued';
                } else {
                    $inProgress = true;
                    if ($records !== null) {
                        try {
                            $availability = $this->arrAvailability($type, $id, $arr, $record, $pending);
                            $state = $availability['seasons'] === [] ? $availability['state'] : $state;
                            $inProgress = $availability['inProgress'];
                        } catch (MediaServerException) {
                            $state = 'unknown';
                        }
                    }
                }
            }

            return [
                'type' => $type, 'tmdb' => $id, 'idKind' => MediaRequest::idKind($type, true),
                'title' => (string) ($title['title'] ?? ''), 'year' => (int) ($title['year'] ?? 0),
                'state' => $state, 'inProgress' => $inProgress && $state !== 'queued',
                'poster' => CatalogPoster::url(CatalogPoster::fromArr($title['images'] ?? [])),
            ];
        }, $titles);
    }

    /** @return array<int, list<array{id: int, name: string, watch: string}>> */
    public function watchMatches(User $member, string $query, string $type): array
    {
        $matches = [];
        foreach ($this->playbackAccounts($member) as $account) {
            foreach ($this->catalogueLibrary($account, $query, $type) as $id => $title) {
                $matches[$id][] = ['id' => $account->media_server_id, 'name' => $account->mediaServer->name, 'watch' => $title['watch']];
            }
        }

        return $matches;
    }

    /** @return Collection<int, ServerAccount> */
    public function playbackAccounts(User $member): Collection
    {
        return $member->serverAccounts()->where('status', AccountStatus::Active)->whereNotNull('remote_id')
            ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))
            ->with('mediaServer')->orderBy('id')->get()->filter(fn (ServerAccount $account) => $account->mediaServer->type->can(ChecksRequestPlayback::class));
    }

    private function catalogueLibrary(ServerAccount $account, string $query, string $type): array
    {
        try {
            $driver = $account->mediaServer->driver();
            $items = $account->remote_id !== null && $driver instanceof SearchesLibrary
                ? $driver->searchLibrary($account, $query, withProviderIds: true) : [];
        } catch (MediaServerException) {
            return [];
        }

        return collect($items)->filter(fn (array $item) => $item['type'] === ($type === 'movie' ? 'movie' : 'series')
            && ($item['providerId'] ?? 0) > 0)->keyBy('providerId')->all();
    }

    public function watchRequest(User $member, MediaRequest $entry): ?string
    {
        if ($entry->user_id !== $member->id || ! $member->hasActiveAccess() || ! $entry->playable_episodes) {
            return null;
        }
        $account = $member->serverAccounts()->where('status', AccountStatus::Active)
            ->where('media_server_id', $entry->playback_server_id ?? $entry->media_server_id)->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))
            ->with('mediaServer')->first();
        if ($account === null) {
            return null;
        }
        $library = $this->catalogueLibrary($account, $entry->title, $entry->type);

        return $library[$entry->arr_title_id]['watch'] ?? $account->mediaServer->watchUrl();
    }

    private function catalogueState(string $type, array $record): string
    {
        if ($type === 'movie') {
            return empty($record['hasFile']) ? 'none' : 'available';
        }

        $files = 0;
        $total = 0;
        $countsKnown = true;
        foreach ($record['seasons'] ?? [] as $season) {
            if (! is_array($season) || (int) ($season['seasonNumber'] ?? 0) < 1) {
                continue;
            }
            $stats = $season['statistics'] ?? [];
            $countsKnown = $countsKnown && isset($stats['totalEpisodeCount'], $stats['episodeFileCount']);
            $files += (int) ($stats['episodeFileCount'] ?? 0);
            $total += (int) ($stats['totalEpisodeCount'] ?? 0);
        }

        return match (true) {
            $files === 0 => 'none',
            $countsKnown && $total > 0 && $files >= $total => 'available',
            default => 'partial',
        };
    }

    /** @return array{title: string, state: string, inProgress: bool, seasons: list<array{number: int, cost: int, episodes: list<int>}>} */
    public function quote(MediaServer $server, string $type, int $id, ?User $member = null): array
    {
        $arr = $this->connection($server, $type);
        $title = $arr->title($id);
        $seasons = [];
        $availability = $this->availability($type, $id, $arr, $title, $member);
        foreach ($availability['seasons'] as $season => $episodes) {
            $seasons[] = ['number' => $season, 'cost' => count($episodes), 'episodes' => $episodes];
        }

        return [
            'title' => (string) ($title['metadata']['title'] ?? ''), 'state' => $availability['state'],
            'inProgress' => $availability['inProgress'], 'seasons' => $seasons,
        ];
    }

    /**
     * What the details card shows for one title; null when the server does not know it.
     *
     * @return array{name: string, year: ?int, overview: string, poster: ?string, genres: list<string>, runtime: ?int, state: string}|null
     */
    public function details(MediaServer $server, string $type, int $id, User $member): ?array
    {
        $arr = $this->connection($server, $type);
        $title = $arr->find($id);
        if ($title === null) {
            return null;
        }
        $meta = $title['metadata'];
        $state = $this->availability($type, $id, $arr, $title, $member)['state'];
        $runtime = (int) ($meta['runtime'] ?? 0);

        return [
            'name' => (string) ($meta['title'] ?? ''), 'year' => (int) ($meta['year'] ?? 0) ?: null,
            'overview' => mb_substr(trim((string) ($meta['overview'] ?? '')), 0, 2000),
            'poster' => CatalogPoster::url(CatalogPoster::fromArr($meta['images'] ?? [])),
            'genres' => array_values(array_filter(array_map(fn ($genre) => is_string($genre) ? trim($genre) : '', (array) ($meta['genres'] ?? [])))),
            'runtime' => $runtime > 0 ? $runtime : null,
            'state' => match ($state) {
                'available', 'playable', 'aired_available' => 'available',
                'queued' => 'requested',
                'not_aired' => 'unavailable',
                default => 'requestable',
            },
        ];
    }

    public function submit(User $member, int $serverId, string $type, int $id, int $season, int $expectedCost, ?array $selection = null, bool $email = false, ?string $submissionKey = null): void
    {
        try {
            Cache::lock('clubarr:request-quota:'.$member->id, 180)->block(2, function () use ($member, $serverId, $type, $id, $season, $expectedCost, $selection, $email, $submissionKey): void {
                $member->refresh();
                $saved = $submissionKey === null ? null : $member->mediaRequests()->where('submission_key', $submissionKey)->first();
                if ($saved !== null) {
                    $sameSelection = $selection === null || ($saved->episode_numbers !== null
                        && count($selection) === count($saved->episode_numbers)
                        && array_diff($selection, $saved->episode_numbers) === []
                        && array_diff($saved->episode_numbers, $selection) === []);
                    if ($saved->wish_id !== null || $saved->arr_title_id !== $id || $saved->type !== $type
                        || $saved->media_server_id !== $serverId || $saved->season_number !== $season
                        || $saved->cost !== $expectedCost || ! $sameSelection) {
                        throw new MediaServerException(__('This submission reference belongs to a different request.'));
                    }

                    return;
                }
                $server = $this->server($member, $serverId, $type);
                $this->queue($member, $server, $type, $id, $season, $expectedCost, $selection, $email, submissionKey: $submissionKey);
            });
        } catch (LockTimeoutException) {
            throw new MediaServerException(__('Another request is being processed. Try again in a moment.'));
        }
    }

    public function wishDestination(int $serverId, string $type): MediaServer
    {
        $server = $this->sharedSources()[$type] ?? null;
        if ($server === null || $server->id !== $serverId || app(Requests::class)->usesSeerr()) {
            throw new MediaServerException(__('The shared request source is unavailable.'), 422);
        }

        return $server;
    }

    public function submitWish(User $admin, Wish $wish, MediaServer $server, string $type, int $id, int $season, int $cost): void
    {
        try {
            $this->queue($admin, $server, $type, $id, $season, $cost, null, false, $wish);
        } catch (LockTimeoutException) {
            throw new MediaServerException(__('Another request is being processed. Try again in a moment.'));
        }
    }

    private function queue(User $member, MediaServer $server, string $type, int $id, int $season, int $expectedCost, ?array $selection, bool $email, ?Wish $wish = null, ?string $submissionKey = null): void
    {
        $key = 'clubarr:request-library:'.$type.':'.$id;
        Cache::lock($key, 180)->block(2, function () use ($member, $server, $type, $id, $season, $expectedCost, $selection, $email, $wish, $submissionKey): void {
            $arr = $this->connection($server, $type);
            $title = $arr->title($id);
            $availability = $this->availability($type, $id, $arr, $title, $wish === null ? $member : null);
            $episodes = $availability['seasons'][$season] ?? [];
            if ($type === 'tv' && $selection !== null) {
                $episodes = array_values(array_intersect($episodes, $selection));
                if (count($episodes) !== count($selection)) {
                    throw new MediaServerException(__('Some of the selected episodes are already available or requested.'));
                }
            }
            $cost = count($episodes);
            if ($cost === 0 || $cost !== $expectedCost) {
                throw new MediaServerException(__('Availability changed. Check how many requests are needed again.'));
            }
            $remaining = $wish === null ? app(Requests::class)->remaining($member) : null;
            if ($remaining !== null && $remaining < $cost) {
                throw new MediaServerException(__('This selection uses :cost of your weekly requests. You have :remaining left.', compact('cost', 'remaining')));
            }

            $days = max(1, (int) app(SiteSettings::class)->get('request_expiry_days'));
            $request = $member->mediaRequests()->create([
                'wish_id' => $wish?->id, 'submission_key' => $submissionKey, 'type' => $type, 'tmdb_id' => $type === 'movie' ? $id : 0, 'arr_title_id' => $id,
                'title' => mb_substr((string) $title['metadata']['title'], 0, 250),
                'media_server_id' => $server->id, 'server_name' => $server->name, 'season_number' => $season,
                'episode_numbers' => $episodes, 'email_when_ready' => $email && $this->playbackAccounts($member)->isNotEmpty(), 'cost' => $cost, 'status' => 'queued',
                'expires_at' => now()->addDays($days), 'next_check_at' => now(),
            ]);
            Audit::log('request.queued', $request, ['server' => $server->name, 'wish' => $wish?->id, 'cost' => $cost], $member->id);
        });
    }

    public function check(MediaRequest $request): void
    {
        if ($request->arr_title_id === null || $request->arr_title_id < 1
            || ! in_array($request->type, ['movie', 'tv'], true)
            || ! in_array($request->status, [...MediaRequest::ACTIVE, ...MediaRequest::AWAITING_PLAYBACK], true)) {
            return;
        }

        if (in_array($request->status, MediaRequest::AWAITING_PLAYBACK, true)) {
            if ($request->wish_id !== null) {
                $this->checkWishPlayback($request);
            } else {
                $this->checkPlayback($request);
            }

            return;
        }

        $server = $request->mediaServer;
        $expires = $request->expires_at?->lte(now()) ?? false;
        $arr = $server !== null ? ArrRequests::forServer($server, $request->type) : null;

        if ($server === null || $arr === null
            || ($request->wish_id !== null && ! $server->is_enabled)
            || ($request->wish_id === null && $request->status === 'queued'
                && (! $request->user->seerr_access || ! $request->user->hasActiveAccess() || ! $server->is_enabled))) {
            $this->finish($request, 'cancelled', $request->fulfilled_units);

            return;
        }

        $id = (int) $request->arr_title_id;
        $retryAt = now()->addMinutes(15)->min($request->expires_at);
        if ($request->status === 'queued' && ! $expires) {
            try {
                $arr->submit($arr->title($id), $server->request_settings[$request->type] ?? [], $request->season_number, $request->episode_numbers ?? []);
                $request->update(['status' => 'processing', 'next_check_at' => $retryAt, 'last_error' => null]);
            } catch (MediaServerException) {
                $request->update(['next_check_at' => $retryAt, 'last_error' => 'send']);
            }

            return;
        }

        try {
            $imported = $this->imported($request, $arr, $arr->record($id));
        } catch (MediaServerException) {
            if ($expires) {
                $this->finish($request, 'expired', $request->fulfilled_units);
            } else {
                $request->update(['next_check_at' => $retryAt, 'last_error' => 'check']);
            }

            return;
        }

        $fulfilled = count($imported);
        $request->imported_episodes = $imported;
        $request->last_error = null;
        if ($fulfilled >= $request->cost || $expires) {
            $this->finish($request, $fulfilled >= $request->cost ? 'available' : 'expired', $fulfilled);

            return;
        }
        $request->update([
            'status' => $fulfilled > 0 ? 'partial' : 'processing',
            'fulfilled_units' => $fulfilled, 'next_check_at' => $retryAt,
        ]);
        if ($request->wish_id === null) {
            $this->checkPlayback($request);
        }
    }

    private function connection(MediaServer $server, string $type): ArrRequests
    {
        return ArrRequests::forServer($server, $type) ?? throw new MediaServerException(__('That content type is not configured for this server.'));
    }

    /** @return array{state: string, inProgress: bool, seasons: array<int, list<int>>} */
    private function availability(string $type, int $id, ArrRequests $arr, array $title, ?User $member): array
    {
        $existing = MediaRequest::query()->where('type', $type)
            ->where('arr_title_id', $id)->whereIn('status', MediaRequest::ACTIVE)->get();
        $availability = $this->arrAvailability($type, $id, $arr, $title['record'], $existing);
        $missing = $this->excludePlayable($type, $id, $title, $availability['seasons'], $member);
        if ($availability['seasons'] !== [] && $missing === []) {
            $availability['state'] = $availability['inProgress'] ? 'queued' : 'playable';
        }

        return array_replace($availability, ['seasons' => $missing]);
    }

    /**
     * @param  SupportCollection<int, MediaRequest>  $existing
     * @return array{state: string, inProgress: bool, seasons: array<int, list<int>>}
     */
    private function arrAvailability(string $type, int $id, ArrRequests $arr, ?array $record, SupportCollection $existing): array
    {
        if ($type === 'movie') {
            $available = ! empty($record['hasFile']);
            $pending = ! $available && $existing->isNotEmpty();
            $state = $available ? 'available' : ($pending ? 'queued' : 'none');

            return ['state' => $state, 'inProgress' => $pending, 'seasons' => $state === 'none' ? [0 => [0]] : []];
        }

        $requested = $existing->groupBy('season_number')
            ->map(fn ($requests) => $requests->flatMap(fn (MediaRequest $request) => $request->episode_numbers ?? [])->all());
        $seasons = [];
        $available = false;
        $pending = false;
        $today = now('UTC')->toDateString();
        foreach ($arr->episodes($id, $record) as $episode) {
            $season = (int) ($episode['seasonNumber'] ?? 0);
            $number = (int) ($episode['episodeNumber'] ?? 0);
            $aired = (string) ($episode['airDate'] ?? '');
            if ($season < 1 || $number < 1) {
                continue;
            }
            if (! empty($episode['hasFile'])) {
                $available = true;
            } elseif (in_array($number, $requested->get($season, []), true)) {
                $pending = true;
            } elseif ($aired !== '' && $aired <= $today) {
                $seasons[$season][$number] = $number;
            }
        }
        ksort($seasons);
        foreach ($seasons as &$episodes) {
            sort($episodes);
        }

        $state = match (true) {
            $seasons !== [] => $available ? 'partial' : 'none',
            $pending => 'queued',
            $available => 'aired_available',
            default => 'not_aired',
        };

        return ['state' => $state, 'inProgress' => $pending, 'seasons' => $seasons];
    }

    /** @param  array<int, list<int>>  $seasons
     * @return array<int, list<int>>
     */
    private function excludePlayable(string $type, int $id, array $title, array $seasons, ?User $member): array
    {
        if ($seasons === [] || $member === null) {
            return $seasons;
        }
        foreach ($this->playbackAccounts($member) as $account) {
            $driver = $account->mediaServer->driver();
            if (! $driver instanceof ChecksRequestPlayback) {
                continue;
            }

            foreach ($seasons as $number => $episodes) {
                if ($episodes === []) {
                    continue;
                }
                $request = new MediaRequest(['type' => $type, 'arr_title_id' => $id,
                    'title' => (string) ($title['metadata']['title'] ?? ''), 'season_number' => $number]);
                try {
                    $playable = $driver->playableRequestEpisodes($account, $request, $episodes) ?? [];
                } catch (MediaServerException) {
                    break;
                }
                $seasons[$number] = array_values(array_diff($episodes, $playable));
            }
        }

        return array_filter($seasons);
    }

    /** @return list<int> */
    private function imported(MediaRequest $request, ArrRequests $arr, ?array $record): array
    {
        if ($record === null) {
            return [];
        }
        if ($request->type === 'movie') {
            return empty($record['hasFile']) ? [] : [0];
        }

        $available = [];
        foreach ($arr->episodes((int) $request->arr_title_id, $record) as $episode) {
            $number = (int) ($episode['episodeNumber'] ?? 0);
            if ((int) ($episode['seasonNumber'] ?? 0) === $request->season_number && ! empty($episode['hasFile'])) {
                $available[$number] = $number;
            }
        }

        return array_values(array_intersect($request->episode_numbers ?? [], $available));
    }

    private function finish(MediaRequest $request, string $status, int $fulfilled): void
    {
        $refund = $request->wish_id === null ? max(0, $request->cost - $fulfilled) : 0;
        $request->update(['status' => $status, 'fulfilled_units' => $fulfilled, 'refunded_units' => $refund, 'next_check_at' => null]);
        if ($refund > 0) {
            Audit::log('request.quota_returned', $request, ['units' => $refund], null);
        }
        if ($status !== 'cancelled' && $request->wish_id === null) {
            $this->checkPlayback($request);
        } elseif ($status === 'available') {
            $this->checkWishPlayback($request);
        }
    }

    private function checkWishPlayback(MediaRequest $request): void
    {
        $server = $request->mediaServer;
        $wish = Wish::find($request->wish_id);
        if ($request->status !== 'available' || $request->ready_at !== null || $wish?->status !== 'open'
            || ! $server?->is_enabled || ! $server->type->can(ChecksRequestPlayback::class)
            || $request->expires_at?->copy()->addWeek()->isPast()) {
            $request->update(['next_check_at' => null]);

            return;
        }

        $driver = $server->driver();
        $imported = $request->imported_episodes ?? [];
        $accounts = ServerAccount::query()->where('media_server_id', $server->id)->where('status', AccountStatus::Active)
            ->whereNotNull('remote_id')->whereIn('user_id', $wish->voters()->select('users.id'))
            ->whereHas('user', fn ($query) => $query->whereNull('disabled_at')
                ->where(fn ($expiry) => $expiry->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now())))
            ->orderBy('id')->limit(3)->get();
        if ($driver instanceof ChecksRequestPlayback && $imported !== []) {
            foreach ($accounts as $account) {
                try {
                    $playable = $driver->playableRequestEpisodes($account, $request, $imported);
                } catch (MediaServerException) {
                    continue;
                }
                if ($playable !== null && count($playable) === count($imported)) {
                    $request->update(['playable_episodes' => $playable, 'ready_at' => now(), 'next_check_at' => null]);

                    return;
                }
            }
        }
        $request->update(['next_check_at' => now()->addHour()]);
    }

    private function checkPlayback(MediaRequest $request): void
    {
        $finished = in_array($request->status, MediaRequest::AWAITING_PLAYBACK, true);
        $imported = $request->imported_episodes ?? [];
        $member = $request->user;
        $accounts = $member->seerr_access && $member->hasActiveAccess()
            ? $this->playbackAccounts($member) : new Collection;

        if ($accounts->isEmpty() || $imported === [] || ($finished && $request->expires_at?->copy()->addWeek()->isPast())) {
            if ($finished && $request->next_check_at !== null) {
                $request->update(['next_check_at' => null]);
            }

            return;
        }

        $playable = null;
        $playbackServer = null;
        foreach ($accounts as $account) {
            try {
                $driver = $account->mediaServer->driver();
                $found = $driver instanceof ChecksRequestPlayback ? $driver->playableRequestEpisodes($account, $request, $imported) : null;
            } catch (MediaServerException) {
                continue;
            }
            if ($found !== null && ($playable === null || count($found) > count($playable))) {
                $playable = $found;
                $playbackServer = $account->media_server_id;
            }
            if ($playable !== null && count($playable) === count($imported)) {
                break;
            }
        }

        $ready = $finished && ($playable !== null && count($playable) === count($imported));
        if ($finished) {
            $request->next_check_at = $ready ? null : now()->addHour();
        }
        if ($playable !== null) {
            $request->playable_episodes = $playable;
            $request->playback_server_id = $playbackServer;
        }
        if (! $ready || $request->ready_at !== null) {
            $request->save();

            return;
        }

        $request->ready_at = now();
        $request->save();
        InLocale::run($member->preferredLocale(), fn () => MemberInbox::record($member, MemberNotifications::REQUEST_STATUS,
            __('Ready to watch: :title', ['title' => $request->title]), __('Your requested media is ready to watch.')));
        if ($request->email_when_ready && app(SiteSettings::class)->get('mail_enabled') === '1' && MemberNotifications::wants($member, MemberNotifications::REQUEST_STATUS, 'mail')) {
            $member->notify(new RequestedMediaReady($request->id));
        }
    }
}
