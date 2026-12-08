<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MediaRequest;
use App\Models\User;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Local Clubarr request records, not a live view of external download queues. */
final class RequestControlCenter
{
    private const STATES = ['queued', 'processing', 'partial', 'available', 'declined', 'cancelled', 'expired'];

    /** @return array<string, mixed> */
    public function for(User $admin, Request $request): array
    {
        $base = MediaRequest::query();
        $statusCounts = (clone $base)->whereNotNull('arr_title_id')->selectRaw('status, count(*) as n')
            ->groupBy('status')->pluck('n', 'status');
        $pipeline = [];
        foreach (self::STATES as $status) {
            $pipeline[$status] = (int) ($statusCounts[$status] ?? 0);
        }
        $seerr = (clone $base)->whereNull('arr_title_id')->count();
        $pipeline['seerr'] = $seerr;
        $pipeline['unknown'] = (int) $statusCounts->sum() - array_sum(array_intersect_key($pipeline, array_flip(self::STATES)));
        $quota = (clone $base)->whereNull('wish_id')->toBase()
            ->selectRaw('COALESCE(SUM(COALESCE(cost, 1)), 0) as units, COALESCE(SUM(COALESCE(refunded_units, 0)), 0) as refunded')->first();
        $units = (int) ($quota->units ?? 0);
        $refunded = (int) ($quota->refunded ?? 0);
        $totals = [
            'requests' => array_sum($pipeline),
            'active' => $pipeline['queued'] + $pipeline['processing'] + $pipeline['partial'],
            'available' => $pipeline['available'],
            'ready' => (clone $base)->whereNotNull('arr_title_id')->whereNotNull('ready_at')->count(),
            'attention' => $this->attention(clone $base)->count(),
            'seerr' => $seerr,
            'wishes' => (clone $base)->whereNotNull('wish_id')->count(),
            'units' => $units, 'refunded' => $refunded, 'netUnits' => max(0, $units - $refunded),
        ];

        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $status = $this->filter($request, 'status', [...self::STATES, 'seerr', 'unknown', 'attention']);
        $source = $this->filter($request, 'source', ['radarr', 'sonarr', 'seerr', 'unknown']);
        $origin = $this->filter($request, 'origin', ['member', 'wish']);
        $type = $this->filter($request, 'type', ['movie', 'tv']);
        $rows = clone $base;
        if ($search !== '') {
            $rows->where('title', 'like', '%'.$search.'%');
        }
        if ($type !== '') {
            $rows->where('type', $type);
        }
        if ($origin === 'wish') {
            $rows->whereNotNull('wish_id');
        } elseif ($origin === 'member') {
            $rows->whereNull('wish_id');
        }
        if ($source === 'seerr') {
            $rows->whereNull('arr_title_id');
        } elseif ($source === 'radarr' || $source === 'sonarr') {
            $rows->whereNotNull('arr_title_id')->where('type', $source === 'radarr' ? 'movie' : 'tv');
        } elseif ($source === 'unknown') {
            $rows->whereNotNull('arr_title_id')->whereNotIn('type', ['movie', 'tv']);
        }
        if ($status === 'attention') {
            $this->attention($rows);
        } elseif ($status === 'seerr') {
            $rows->whereNull('arr_title_id');
        } elseif ($status === 'unknown') {
            $rows->whereNotNull('arr_title_id')->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', self::STATES));
        } elseif ($status !== '') {
            $rows->whereNotNull('arr_title_id')->where('status', $status);
        }
        $canViewMembers = AdminRole::can($admin, Permission::MEMBERS_VIEW);
        if ($canViewMembers) {
            $rows->with('user:id,name,is_admin');
        }
        $records = $rows->latest('id')->paginate(25, ['id', 'title', 'type', 'arr_title_id', 'user_id', 'wish_id', 'server_name', 'status', 'season_number', 'episode_numbers', 'cost', 'refunded_units', 'last_error', 'ready_at', 'created_at'], 'request_page')
            ->withQueryString()->through(fn (MediaRequest $entry) => $this->row($admin, $entry, $canViewMembers));

        $requests = app(Requests::class);

        return [
            'policy' => ['provider' => $requests->usesSeerr() ? 'seerr' : 'arr', 'configured' => $requests->configured(), 'windowDays' => Requests::WINDOW_DAYS],
            'totals' => $totals, 'pipeline' => $pipeline, 'records' => $records,
            'filters' => compact('search', 'status', 'source', 'origin', 'type'),
            'links' => [
                'self' => route('filament.admin.studio.requests.queue'),
                'settings' => AdminRole::can($admin, Permission::INTEGRATIONS) ? route('filament.admin.studio.requests.settings') : null,
                'analytics' => AdminRole::can($admin, Permission::STATISTICS) ? route('filament.admin.studio.analytics.requests') : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function detail(User $admin, MediaRequest $entry): array
    {
        $direct = $entry->arr_title_id !== null;
        $canViewMembers = AdminRole::can($admin, Permission::MEMBERS_VIEW);
        $audit = null;
        if (AdminRole::can($admin, Permission::AUDIT)) {
            $audit = AuditLog::query()->where('subject_type', $entry->getMorphClass())->where('subject_id', $entry->id)
                ->whereIn('action', ['request.queued', 'request.quota_returned', 'request.retry_scheduled'])
                ->latest('id')->limit(30)->get()->map(fn (AuditLog $log) => [
                    'action' => $log->action, 'at' => $log->created_at->toIso8601String(),
                ])->all();
        }

        return [
            'summary' => $this->row($admin, $entry, $canViewMembers),
            'policy' => $entry->wish_id === null && $canViewMembers && (! $entry->user->is_admin || AdminRole::full($admin))
                ? $this->policy($entry->user) : null,
            'downloadUrl' => $direct && in_array($entry->type, ['movie', 'tv'], true) && $entry->media_server_id !== null
                ? route('filament.admin.studio.requests.queue.download', $entry) : null,
            'requestedEpisodes' => $direct ? $entry->episode_numbers : null,
            'importedEpisodes' => $direct ? $entry->imported_episodes : null,
            'playableEpisodes' => $direct ? $entry->playable_episodes : null,
            'fulfilled' => $direct ? $entry->fulfilled_units : null,
            'readyAt' => $direct ? $entry->ready_at?->toIso8601String() : null,
            'deadline' => $direct ? $entry->expires_at?->toIso8601String() : null,
            'nextCheck' => $direct ? $entry->next_check_at?->toIso8601String() : null,
            'error' => ! $direct || $entry->last_error === null ? null : match ($entry->last_error) {
                'send' => __('Arr could not accept this request.'),
                'check' => __('Clubarr could not read import progress from Arr.'),
                default => __('An unclassified request error was recorded.'),
            },
            'retryUrl' => self::canRetry($entry) ? route('filament.admin.studio.requests.queue.retry', $entry) : null,
            'audit' => $audit,
            'backUrl' => route('filament.admin.studio.requests.queue'),
        ];
    }

    /**
     * Current saved rules, not a reconstruction of the policy when the request was submitted.
     *
     * @return array<string, mixed>
     */
    private function policy(User $member): array
    {
        $groups = $member->groups()->get();
        $defaults = app(GroupRules::class)->requestDefaults($groups);
        $overrides = $member->request_overrides ?? [];
        $requests = app(Requests::class);
        $access = $requests->accessSummary($member);
        $field = fn (string $key, bool|int|null $value): array => [
            'value' => $value,
            'source' => in_array($key, $overrides, true) ? 'override' : (array_key_exists($key, $defaults) ? 'group' : 'member'),
            'groupDefault' => $defaults[$key] ?? null,
            'groups' => $groups->filter(fn ($group) => $group->{$key} !== null)->pluck('name')->sort()->values()->all(),
        ];

        return [
            'access' => $field('seerr_access', $member->seerr_access),
            'quota' => $field('request_limit', $member->request_limit),
            'remaining' => $requests->remaining($member),
            'state' => $access['state'],
            'provider' => $requests->usesSeerr() ? 'seerr' : 'arr',
            'configured' => $requests->configured(),
            'memberUrl' => route('filament.admin.studio.members.detail', $member).'#request-access',
        ];
    }

    public static function canRetry(MediaRequest $entry): bool
    {
        return $entry->arr_title_id !== null && $entry->last_error !== null
            && in_array($entry->status, MediaRequest::ACTIVE, true) && $entry->expires_at?->isFuture() === true;
    }

    /**
     * @param  Builder<MediaRequest>  $query
     * @return Builder<MediaRequest>
     */
    private function attention(Builder $query): Builder
    {
        return $query->whereNotNull('arr_title_id')
            ->where(fn ($row) => $row->whereNotNull('last_error')->orWhereIn('status', ['expired', 'cancelled']));
    }

    /** @param list<string> $options */
    private function filter(Request $request, string $key, array $options): string
    {
        $value = $request->string($key)->value();

        return in_array($value, $options, true) ? $value : '';
    }

    /** @return array<string, mixed> */
    private function row(User $admin, MediaRequest $entry, bool $canViewMembers): array
    {
        $direct = $entry->arr_title_id !== null;
        $member = $canViewMembers && (! $entry->user->is_admin || AdminRole::full($admin)) ? $entry->user->name : null;

        return [
            'id' => $entry->id, 'title' => $entry->title, 'type' => $entry->type,
            'detailUrl' => route('filament.admin.studio.requests.queue.detail', $entry),
            'source' => ! $direct ? 'seerr' : match ($entry->type) {
                'movie' => 'radarr', 'tv' => 'sonarr', default => 'unknown',
            },
            'status' => ! $direct ? 'seerr' : (in_array($entry->status, self::STATES, true) ? $entry->status : 'unknown'),
            'origin' => $entry->wish_id === null ? 'member' : 'wish',
            'member' => $member, 'server' => $entry->server_name, 'season' => $entry->season_number,
            'episodes' => count($entry->episode_numbers ?? []),
            'cost' => $entry->cost, 'refunded' => $entry->refunded_units,
            'ready' => $direct && $entry->ready_at !== null,
            'attention' => $direct && ($entry->last_error !== null || in_array($entry->status, ['expired', 'cancelled'], true)),
            'createdAt' => $entry->created_at->toIso8601String(),
        ];
    }
}
