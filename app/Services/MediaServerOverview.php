<?php

namespace App\Services;

use App\Analytics\ActivityCollector;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Contracts\ReadsSessions;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\ServerCheck;
use App\Models\User;
use App\Services\Health\Heartbeats;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Read-only control center: persisted health, seats and permitted cached activity. */
final class MediaServerOverview
{
    private const STATUSES = ['all', 'online', 'attention', 'stale', 'unchecked', 'disabled'];

    /** @return array<string, mixed> */
    public function for(User $admin, string $search, string $status, string $type): array
    {
        $status = in_array($status, self::STATUSES, true) ? $status : 'all';
        $type = ServerType::tryFrom($type)->value ?? '';
        $cutoff = now()->subMinutes(15);
        $canViewLive = AdminRole::can($admin, Permission::STATISTICS_LIVE);
        $snapshot = $canViewLive ? ActivityCollector::live() : ['at' => null, 'servers' => [], 'sessions' => []];
        $fresh = self::fresh($snapshot);

        // Only configuration metadata for global counts; no member or session payload.
        $all = MediaServer::query()->get(['id', 'type', 'is_enabled', 'last_checked_at', 'last_error']);
        $states = $all->mapWithKeys(fn (MediaServer $server) => [$server->id => self::status($server, $cutoff)]);
        $counts = $states->countBy();
        $observations = [];
        foreach ($all as $server) {
            $observations[$server->id] = self::observation($server, $snapshot, $canViewLive, $fresh);
        }
        $measured = collect($observations)->where('activityState', 'ok');

        $query = self::query()->orderBy('name')->orderBy('id');
        if ($search !== '') {
            $query->where('name', 'like', '%'.$search.'%');
        }
        if ($status !== 'all') {
            $query->whereKey($states->filter(fn ($state) => $state === $status)->keys()->all());
        }
        if ($type !== '') {
            $query->where('type', $type);
        }
        $records = $query->paginate(20)->withQueryString()->through(fn (MediaServer $server) => self::row(
            $server, $cutoff, $observations[$server->id] ?? ['activityState' => 'unknown', 'streams' => null],
        ));

        return [
            'search' => $search, 'status' => $status, 'type' => $type, 'types' => ServerType::options(),
            'records' => $records, 'canViewLive' => $canViewLive, 'collectedAt' => $fresh ? $snapshot['at'] : null,
            'totals' => [
                'servers' => $all->count(), 'online' => $counts->get('online', 0),
                'attention' => $counts->get('attention', 0), 'stale' => $counts->get('stale', 0),
                'unchecked' => $counts->get('unchecked', 0), 'disabled' => $counts->get('disabled', 0),
                'accounts' => ServerAccount::query()->count(),
                'streams' => $measured->isEmpty() ? null : $measured->sum('streams'),
                'measuredServers' => $measured->count(), 'enabledServers' => $all->where('is_enabled', true)->count(),
            ],
            'createUrl' => route('filament.admin.studio.servers.new'),
        ];
    }

    /** @return Builder<MediaServer> */
    private static function query(): Builder
    {
        $latest = ServerCheck::query()->whereColumn('media_server_id', 'media_servers.id')->latest('checked_at')->orderByDesc('id')->limit(1);

        return MediaServer::query()->withCount([
            'libraries',
            'accounts as active_accounts_count' => fn ($q) => $q->where('status', AccountStatus::Active),
            'accounts as pending_accounts_count' => fn ($q) => $q->where('status', AccountStatus::Pending),
            'accounts as disabled_accounts_count' => fn ($q) => $q->where('status', AccountStatus::Disabled),
        ])->addSelect([
            'response_ms' => (clone $latest)->select('response_ms'),
            'response_checked_at' => (clone $latest)->select('checked_at'),
        ]);
    }

    /** @param array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>} $snapshot */
    private static function fresh(array $snapshot): bool
    {
        $timestamp = is_string($snapshot['at']) ? strtotime($snapshot['at']) : false;

        return $timestamp !== false && $timestamp <= now()->getTimestamp()
            && $timestamp >= now()->getTimestamp() - (ActivityCollector::interval() * 2 + 30);
    }

    /**
     * @param  array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>}  $snapshot
     * @return array{activityState: string, streams: int|null}
     */
    private static function observation(MediaServer $server, array $snapshot, bool $canViewLive, bool $fresh): array
    {
        $sample = $snapshot['servers'][$server->id] ?? [];
        $state = match (true) {
            ! $canViewLive => 'restricted',
            ! $server->is_enabled => 'disabled',
            ! $server->type->can(ReadsSessions::class) => 'unsupported',
            $snapshot['at'] === null => 'unknown',
            ! $fresh => 'stale',
            ($sample['state'] ?? null) === 'failed' => 'failed',
            ($sample['state'] ?? null) === 'ok' && is_int($sample['streams'] ?? null) && $sample['streams'] >= 0 => 'ok',
            default => 'unknown',
        };

        return ['activityState' => $state, 'streams' => $state === 'ok' ? (int) $sample['streams'] : null];
    }

    /**
     * @param  array{at: string|null, servers: array<int, array<string, mixed>>, sessions: list<array<string, mixed>>}  $snapshot
     * @return array<string, mixed>
     */
    public function detail(MediaServer $server, array $snapshot, bool $canViewLive): array
    {
        $current = self::query()->findOrFail($server->id);

        return self::row($current, now()->subMinutes(15), self::observation($current, $snapshot, $canViewLive, self::fresh($snapshot)));
    }

    /**
     * @param  array{activityState: string, streams: int|null}  $observation
     * @return array<string, mixed>
     */
    private static function row(MediaServer $server, Carbon $cutoff, array $observation): array
    {
        $active = (int) $server->getAttribute('active_accounts_count');
        $pending = (int) $server->getAttribute('pending_accounts_count');
        $held = Waitlist::held($server);
        $occupied = $active + $pending + $held;
        $sync = Heartbeats::last('sync:'.$server->id);
        $latency = $server->getAttribute('response_ms');
        $responseAt = $server->getAttribute('response_checked_at');
        $state = self::status($server, $cutoff);
        $version = $server->settings['version'] ?? null;

        return [
            'id' => $server->id, 'name' => $server->name, 'type' => $server->type->value, 'provider' => $server->type->label(),
            'status' => $state, 'enabled' => $server->is_enabled,
            'version' => is_string($version) ? mb_substr($version, 0, 80) : null,
            'checkedAt' => $server->last_checked_at?->toIso8601String(),
            'syncedAt' => $sync === null ? null : Carbon::createFromTimestamp($sync)->toIso8601String(),
            'responseMs' => $state === 'online' && $responseAt !== null && Carbon::parse($responseAt)->gte($cutoff) && is_numeric($latency) ? (int) $latency : null,
            'capacity' => $server->capacity, 'active' => $active, 'pending' => $pending,
            'disabled' => (int) $server->getAttribute('disabled_accounts_count'), 'held' => $held, 'occupied' => $occupied,
            'full' => $server->capacity !== null && $occupied >= $server->capacity,
            'libraries' => (int) $server->getAttribute('libraries_count'),
            'manage' => route('filament.admin.studio.servers.dashboard', $server),
        ] + $observation;
    }

    private static function status(MediaServer $server, Carbon $cutoff): string
    {
        return match (true) {
            ! $server->is_enabled => 'disabled',
            $server->last_checked_at === null => 'unchecked',
            $server->last_error !== null => 'attention',
            $server->last_checked_at->lt($cutoff) => 'stale',
            default => 'online',
        };
    }
}
