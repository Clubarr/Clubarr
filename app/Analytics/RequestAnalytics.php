<?php

namespace App\Analytics;

use App\Models\MediaRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Requests made through Clubarr (Seerr and direct to Sonarr/Radarr), from
 * media_requests. Seerr requests are saved without a status (Seerr keeps
 * it): they count as "sent to Seerr", never as approved or available.
 */
final class RequestAnalytics
{
    /** @return Builder<MediaRequest> */
    private function requests(Period $period): Builder
    {
        return MediaRequest::query()->whereNull('wish_id')->whereBetween('created_at', [$period->from, $period->to]);
    }

    /** @return array<string, mixed> */
    public function summary(Period $period): array
    {
        $rows = $this->requests($period);
        $statuses = (clone $rows)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $times = (clone $rows)->whereNotNull('ready_at')->limit(20000)->get(['created_at', 'ready_at'])
            ->map(fn (MediaRequest $r) => max(0, $r->ready_at->getTimestamp() - $r->created_at->getTimestamp()));
        $byUser = (clone $rows)->selectRaw('user_id, count(*) as requests, sum(cost) as units')->groupBy('user_id')->orderByDesc('requests')->limit(10)->toBase()->get();
        $names = User::query()->whereIn('id', $byUser->pluck('user_id'))->pluck('name', 'id');

        return [
            'period' => $period->toArray(),
            'totals' => [
                'requests' => (clone $rows)->count(),
                'previous' => $this->requests($period->previous())->count(),
                'waiting' => (int) collect(MediaRequest::ACTIVE)->sum(fn ($s) => (int) ($statuses[$s] ?? 0)),
                'available' => (int) ($statuses['available'] ?? 0),
                'declined' => (int) ($statuses['declined'] ?? 0),
                'cancelled' => (int) ($statuses['cancelled'] ?? 0),
                'expired' => (int) ($statuses['expired'] ?? 0),
                'seerr' => (int) ($statuses[''] ?? 0),
                'avgHours' => $times->isEmpty() ? null : round($times->avg() / 3600, 1),
            ],
            'statuses' => $statuses->mapWithKeys(fn ($n, $s) => [$s === '' ? 'seerr' : $s => (int) $n])->all(),
            'titles' => (clone $rows)->selectRaw('title, max(type) as type, count(distinct user_id) as members, count(*) as requests')->groupBy('title')->orderByDesc('members')->orderByDesc('requests')->limit(10)->toBase()->get()
                ->map(fn ($r) => ['title' => (string) $r->title, 'type' => $r->type, 'members' => (int) $r->members, 'requests' => (int) $r->requests])->all(),
            'members' => $byUser->map(fn ($r) => ['id' => (int) $r->user_id, 'name' => $names[$r->user_id] ?? '?', 'requests' => (int) $r->requests, 'units' => (int) $r->units])->all(),
            'sources' => (clone $rows)->selectRaw("CASE WHEN arr_title_id IS NULL THEN 'Seerr' ELSE COALESCE(server_name, 'Sonarr/Radarr') END as source, count(*) as n")->groupBy('source')->pluck('n', 'source')
                ->map(fn ($n) => (int) $n)->all(),
            'quota' => $this->quota(),
        ];
    }

    /** Members with a weekly limit and how much of it they used in the last 7 days (the same window the limit uses). @return list<array<string, mixed>> */
    private function quota(): array
    {
        $members = User::query()->where('is_admin', false)->whereNotNull('request_limit')->where('request_limit', '>', 0)->get(['id', 'name', 'request_limit']);
        $used = MediaRequest::query()->whereIn('user_id', $members->pluck('id'))->where('created_at', '>=', now()->subWeek())->whereNull('wish_id')
            ->selectRaw('user_id, sum(coalesce(cost, 1) - coalesce(refunded_units, 0)) as used')->groupBy('user_id')->pluck('used', 'user_id');

        return $members->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'limit' => (int) $u->request_limit, 'used' => max(0, (int) ($used[$u->id] ?? 0))])
            ->sortByDesc(fn ($r) => $r['used'] / max(1, $r['limit']))->take(10)->values()->all();
    }
}
