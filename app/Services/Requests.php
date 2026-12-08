<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Integrations\Seerr;
use App\MediaServers\Contracts\ChecksRequestPlayback;
use App\MediaServers\MediaServerException;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Members' requests through Overseerr/Jellyseerr, with the limit from their
 * invitation (requests per 7 days). The request is made as the member's own
 * Seerr user, found by their Jellyfin/Emby or Plex user.
 */
class Requests
{
    public const WINDOW_DAYS = 7;

    public function __construct(private ?Seerr $seerr = null)
    {
        $this->seerr ??= Seerr::fromSettings();
    }

    public function enabled(): bool
    {
        return $this->seerr !== null;
    }

    public function usesSeerr(): bool
    {
        return match (app(SiteSettings::class)->get('request_provider')) {
            'seerr' => true,
            'arr' => false,
            default => $this->enabled() && app(DirectRequests::class)->sharedSources() === [],
        };
    }

    public function availableFor(?User $user): bool
    {
        return $user?->seerr_access === true && ($this->usesSeerr() ? $this->enabled() : app(DirectRequests::class)->targets($user)->isNotEmpty());
    }

    public function configured(): bool
    {
        return $this->usesSeerr() ? $this->enabled() : app(DirectRequests::class)->sharedSources() !== [];
    }

    /** @return array{allowed: bool, limit: ?int, remaining: ?int, state: string, seerr: bool, servers: list<array{id: int, name: string, state: string, types: list<string>}>} */
    public function accessSummary(User $member): array
    {
        $active = $member->disabled_at === null && ! $member->hasAccessExpired();
        $direct = app(DirectRequests::class);
        $accounts = $member->loadMissing('serverAccounts.mediaServer')->serverAccounts;
        $types = $this->usesSeerr() ? [] : array_keys($direct->sharedSources());
        $servers = $accounts->map(fn (ServerAccount $account) => [
            'id' => $account->media_server_id,
            'name' => $account->mediaServer->name,
            'state' => match (true) {
                ! $account->mediaServer->is_enabled => 'unavailable',
                default => $account->status->value,
            },
            'types' => $types,
        ])->sortBy('name')->values();
        $seerr = $this->usesSeerr() && $this->enabled();
        $remaining = $member->seerr_access ? $this->remaining($member) : null;
        $state = match (true) {
            ! $member->seerr_access => 'not_allowed',
            ! $active => 'inactive',
            ! $accounts->contains('status', AccountStatus::Active) => 'no_access',
            ! $seerr && ($this->usesSeerr() || $direct->targets($member)->isEmpty()) => 'no_destination',
            $remaining === 0 => 'quota_exhausted',
            default => 'enabled',
        };

        return [
            'allowed' => $member->seerr_access,
            'limit' => $member->request_limit,
            'remaining' => $remaining,
            'state' => $state,
            'seerr' => $seerr,
            'servers' => $servers->all(),
        ];
    }

    /** @return list<array{id: int, name: string, access: string, connections: list<string>, blockedBy: ?string}> */
    public function serverAccess(User $member): array
    {
        $types = $this->usesSeerr() && $this->enabled() ? ['seerr']
            : ($this->usesSeerr() ? [] : array_keys(app(DirectRequests::class)->sharedSources()));
        $accounts = $member->loadMissing('serverAccounts')->serverAccounts->keyBy('media_server_id');

        return MediaServer::query()->orderBy('name')->get()->map(function (MediaServer $server) use ($member, $accounts, $types): array {
            $account = $accounts->get($server->id);
            $access = match (true) {
                ! $server->is_enabled => __('Server disabled'),
                $account === null => __('No linked media account'),
                default => $account->status->label(),
            };

            return [
                'id' => $server->id,
                'name' => $server->name,
                'access' => $access,
                'connections' => array_map(fn (string $type) => match ($type) {
                    'movie' => 'Radarr', 'tv' => 'Sonarr', default => 'Seerr'
                }, $types),
                'blockedBy' => match (true) {
                    $member->disabled_at !== null || $member->hasAccessExpired() => __('Membership inactive'),
                    ! $member->seerr_access => __('Request permission off'),
                    ! $server->is_enabled || $account?->status !== AccountStatus::Active => __('Media access required'),
                    $types === [] => __('No shared request source'),
                    default => null,
                },
            ];
        })->all();
    }

    /**
     * @param  Builder<User>  $members
     */
    public function directoryStatus(Builder $members, ?string $filter): void
    {
        $configured = $this->configured();
        $hasDestination = fn ($accounts) => $accounts->where('status', AccountStatus::Active)
            ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))
            ->when(! $configured, fn ($query) => $query->whereRaw('1 = 0'));
        $now = now();
        $usage = MediaRequest::query()->whereNull('wish_id')->whereColumn('user_id', 'users.id')
            ->where('created_at', '>=', $now->copy()->subDays(self::WINDOW_DAYS))
            ->selectRaw('COALESCE(SUM(cost - refunded_units), 0)');
        $members->withExists(['serverAccounts as request_destination' => $hasDestination])
            ->addSelect(['request_usage' => $usage]);

        if ($filter === null) {
            return;
        }
        $members->where('seerr_access', $filter !== 'off');
        if ($filter === 'off') {
            return;
        }
        if ($filter === 'blocked') {
            $members->where(fn ($query) => $query->whereNotNull('disabled_at')
                ->orWhere('access_expires_at', '<', $now)->orWhereDoesntHave('serverAccounts', $hasDestination));

            return;
        }
        $members->whereNull('disabled_at')->where(fn ($query) => $query->whereNull('access_expires_at')
            ->orWhere('access_expires_at', '>=', $now))->whereHas('serverAccounts', $hasDestination);
        if ($filter === 'exhausted') {
            $members->whereNotNull('request_limit')->where('request_limit', '<=', $usage);

            return;
        }
        $members->where(fn ($query) => $query->whereNull('request_limit')->orWhere('request_limit', '>', $usage));
    }

    /** @return array{state: string, remaining: ?int, limit: ?int} */
    public function directoryRow(User $member): array
    {
        $limit = $member->request_limit;
        $remaining = $limit === null ? null : max(0, $limit - (int) $member->getAttribute('request_usage'));
        $state = match (true) {
            ! $member->seerr_access => 'off',
            $member->disabled_at !== null || $member->hasAccessExpired() => 'inactive',
            ! $member->getAttribute('request_destination') => 'blocked',
            $remaining === 0 => 'exhausted',
            default => 'ready',
        };

        return ['state' => $state, 'remaining' => $remaining, 'limit' => $limit];
    }

    /** How many more the member may request now; null = no limit. */
    public function remaining(User $user): ?int
    {
        if ($user->request_limit === null) {
            return null;
        }

        $used = $user->mediaRequests()->whereNull('wish_id')->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->sum(DB::raw('cost - refunded_units'));

        return max(0, $user->request_limit - (int) $used);
    }

    /** The member's Seerr user (looked up once, then kept). */
    public function seerrUser(User $user): int
    {
        if (! $user->seerr_access || $this->seerr === null) {
            throw new MediaServerException(__('Requests are not part of your access.'));
        }
        if ($user->seerr_user_id !== null) {
            return $user->seerr_user_id;
        }
        $kind = $this->seerr->mediaServerType();
        $types = match ($kind) {
            'plex' => [ServerType::Plex],
            'jellyfin', 'emby' => [ServerType::Jellyfin, ServerType::Emby],
            default => [],
        };
        $account = $user->serverAccounts()->with('mediaServer')->whereNotNull('remote_id')->get()
            ->first(fn ($a) => in_array($a->mediaServer->type, $types, true));
        $id = $account !== null ? $this->seerr->userFor($kind === 'plex' ? 'plex' : 'jellyfin', (string) $account->remote_id) : null;
        if ($id === null) {
            throw new MediaServerException(__('Your user could not be found in the request service. Ask the person who invited you.'));
        }
        $user->forceFill(['seerr_user_id' => $id])->saveQuietly();

        return $id;
    }

    /** @return list<array> */
    public function search(User $user, string $query): array
    {
        $query = trim(mb_substr($query, 0, 100));

        return $query === '' || $this->seerr === null ? [] : $this->seerr->search($this->seerrUser($user), $query);
    }

    /** Requests a title; throws with a reason the member can read. */
    public function request(User $user, string $type, int $tmdb, ?string $submissionKey = null): void
    {
        if (! in_array($type, ['movie', 'tv'], true) || $tmdb <= 0) {
            throw new MediaServerException(__('That title can\'t be requested.'));
        }
        try {
            Cache::lock('clubarr:request-quota:'.$user->id, 180)->block(2, function () use ($user, $type, $tmdb, $submissionKey): void {
                $user->refresh();
                $saved = $submissionKey === null ? null : $user->mediaRequests()->where('submission_key', $submissionKey)->first();
                if ($saved !== null) {
                    if ($saved->arr_title_id !== null || $saved->type !== $type || $saved->tmdb_id !== $tmdb || $saved->wish_id !== null) {
                        throw new MediaServerException(__('This submission reference belongs to a different request.'));
                    }

                    return;
                }
                if ($this->seerr === null || ! $user->hasActiveAccess() || ! $user->seerr_access) {
                    throw new MediaServerException(__('Requests need active access.'));
                }
                if (($left = $this->remaining($user)) !== null && $left <= 0) {
                    throw new MediaServerException(__('You have used your :count requests for this week.', ['count' => (int) $user->request_limit]));
                }
                $title = $this->seerr->title($type, $tmdb);
                if ($title === null) {
                    throw new MediaServerException(__('That title can\'t be requested.'));
                }
                if ($title['state'] !== 'none') {
                    throw new MediaServerException(match ($title['state']) {
                        'available' => __('This title is already available.'),
                        'partial' => __('Part of this series is already available.'),
                        default => __('This title has already been requested.'),
                    });
                }
                $seerrId = $this->seerr->request($this->seerrUser($user), $type, $tmdb);
                $made = MediaRequest::create(['user_id' => $user->id, 'submission_key' => $submissionKey, 'type' => $type, 'tmdb_id' => $tmdb,
                    'title' => mb_substr($title['title'], 0, 250), 'seerr_request_id' => $seerrId]);
                Audit::log('request.made', $user, ['title' => $title['title'], 'type' => $type, 'request' => $made->id]);
            });
        } catch (LockTimeoutException) {
            throw new MediaServerException(__('Another request is being processed. Try again in a moment.'));
        }
    }

    public function visibleFor(User $member): bool
    {
        return $this->availableFor($member) || ($member->seerr_access && $member->mediaRequests()->whereNull('wish_id')->exists());
    }

    /** @return list<array{id: string, name: string}> */
    public function historyDestinations(User $member): array
    {
        $destinations = $member->mediaRequests()->whereNull('wish_id')->whereNotNull('arr_title_id')->groupBy('media_server_id')
            ->with('mediaServer:id,name')->selectRaw('media_server_id, MAX(server_name) as server_name')->get()
            ->map(fn (MediaRequest $request) => [
                'id' => (string) ($request->media_server_id ?? 'removed'),
                'name' => (string) ($request->mediaServer->name ?? $request->server_name ?? __('Removed server')),
            ])->sortBy('name')->values()->all();
        if ($this->enabled()) {
            $destinations[] = ['id' => 'seerr', 'name' => 'Seerr'];
        }

        return $destinations;
    }

    public function unreadReady(User $member): int
    {
        if (! $member->seerr_access || ! $member->hasActiveAccess()) {
            return 0;
        }

        return $member->mediaRequests()->whereNotNull('ready_at')->whereNull('ready_read_at')
            ->whereIn(DB::raw('COALESCE(playback_server_id, media_server_id)'), $member->serverAccounts()->where('status', AccountStatus::Active)
                ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->select('media_server_id'))->count();
    }

    /** @return list<array> the member's recent requests with title and status */
    public function recent(User $user, int $limit = 20, string $destination = 'all', bool $includeSeerr = true): array
    {
        $watchable = $user->hasActiveAccess() ? $user->serverAccounts()->where('status', AccountStatus::Active)
            ->with('mediaServer')->get()->filter(fn ($account) => $account->mediaServer->is_enabled)->keyBy('media_server_id') : collect();
        $direct = [];
        if ($destination !== 'seerr') {
            $query = $user->mediaRequests()->whereNull('wish_id')->whereNotNull('arr_title_id');
            if ($destination === 'removed') {
                $query->whereNull('media_server_id');
            } elseif ($destination !== 'all') {
                $query->where('media_server_id', (int) $destination);
            }
            $direct = $query->with('mediaServer')->latest('created_at')->latest('id')->limit($limit)->get()
                ->map(fn (MediaRequest $request) => $this->directHistory($request, $watchable->get($request->playback_server_id ?? $request->media_server_id ?? 0)))->all();
        }

        if (! $includeSeerr || $this->seerr === null || ! in_array($destination, ['all', 'seerr'], true)) {
            return $direct;
        }
        $mine = $user->mediaRequests()->whereNull('arr_title_id')->whereNull('wish_id')->latest('created_at')->limit($limit)->get()->keyBy(fn ($r) => $r->type.$r->tmdb_id);
        try {
            $rows = $this->seerr->requestsOf($this->seerrUser($user), $limit);
            foreach ($rows as $index => &$row) {
                $art = app(RequestArtwork::class)->get($row['type'], $row['tmdb']);
                $row['title'] = $mine[$row['type'].$row['tmdb']]->title ?? $art['title'] ?? '#'.$row['tmdb'];
                $row['poster'] = $art['poster'];
                $row['year'] = $art['year'];
                $row['key'] = 'seerr-'.$index;
                $row['idKind'] = 'tmdb';
                $row['server'] = 'Seerr';
            }
            unset($row);
        } catch (MediaServerException) {
            // Seerr isn't answering: the member's requests are still theirs. Show what Clubarr saved,
            // marked stale, with the status unknown (only Seerr knows it), never an empty list.
            $rows = $mine->values()->map(function (MediaRequest $request): array {
                $art = app(RequestArtwork::class)->cached($request->type, $request->tmdb_id);

                return [
                    'type' => $request->type, 'tmdb' => (int) $request->tmdb_id, 'idKind' => 'tmdb', 'title' => $request->title,
                    'date' => $request->created_at->toIso8601String(), 'status' => 'unknown',
                    'key' => 'saved-'.$request->id, 'server' => 'Seerr', 'stale' => true,
                    'poster' => $art['poster'], 'year' => $art['year'],
                ];
            })->all();
        }

        return collect([...$direct, ...$rows])->sortByDesc('date')->take($limit)->values()->all();
    }

    private function directHistory(MediaRequest $request, ?ServerAccount $account): array
    {
        $playable = $account === null ? [] : ($request->playable_episodes ?? []);
        $imported = $request->imported_episodes ?? [];
        $closed = in_array($request->status, ['expired', 'cancelled'], true);
        $status = match (true) {
            count($playable) >= $request->cost => 'available',
            $closed => $request->status,
            $playable !== [] => 'partial_ready',
            $request->fulfilled_units > 0 => 'imported',
            default => $request->status,
        };
        $episodes = [];
        if ($request->type === 'tv') {
            foreach ($request->episode_numbers ?? [] as $number) {
                $episodes[] = ['number' => $number, 'status' => match (true) {
                    in_array($number, $playable, true) => 'ready',
                    in_array($number, $imported, true) => 'imported',
                    $closed && ($request->imported_episodes !== null || $request->refunded_units === $request->cost) => 'refunded',
                    $request->status === 'queued' => 'queued',
                    $closed, $request->fulfilled_units > 0 && $request->imported_episodes === null => 'unknown',
                    default => 'pending',
                }];
            }
        }

        $art = app(RequestArtwork::class)->get($request->type, (int) $request->arr_title_id, $request->mediaServer, true);

        return [
            'poster' => $art['poster'], 'year' => $art['year'],
            'key' => 'arr-'.$request->id, 'anchor' => 'request-'.$request->id, 'title' => $request->title, 'status' => $status,
            'type' => $request->type, 'tmdb' => (int) $request->arr_title_id, 'idKind' => MediaRequest::idKind($request->type, true),
            'server' => $account?->mediaServer->name ?? $request->server_name, 'season' => $request->type === 'tv' ? $request->season_number : null,
            'cost' => $request->cost, 'fulfilled' => $request->fulfilled_units, 'refund' => $request->refunded_units,
            'playable' => count($playable), 'episodes' => $episodes,
            'canVerify' => $account !== null && $account->remote_id !== null && $account->mediaServer->type->can(ChecksRequestPlayback::class),
            'watch' => $playable !== [] ? $account->mediaServer->watchUrl() : null,
            'watchLink' => $playable !== [] ? route('filament.app.studio.requests.watch', $request->id) : null,
            'open' => $account !== null && $request->fulfilled_units > 0 && $playable === [] ? $account->mediaServer->watchUrl() : null,
            'readUrl' => $playable !== [] && $request->ready_at !== null && $request->ready_read_at === null
                ? route('filament.app.studio.requests.read', $request->id) : null,
            'deadline' => $request->expires_at?->translatedFormat('j M Y, H:i'), 'date' => $request->created_at->toIso8601String(),
        ];
    }
}
