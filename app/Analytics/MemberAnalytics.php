<?php

namespace App\Analytics;

use App\Enums\AccountStatus;
use App\Models\AuditLog;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\ServerAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Members over a period, and one member's own activity. Admins are not members here. */
final class MemberAnalytics
{
    /** @return Builder<User> */
    private function members(): Builder
    {
        return User::query()->where('is_admin', false);
    }

    /** @return Builder<User> active now: not disabled, access not ended */
    private function active(): Builder
    {
        return $this->members()->whereNull('disabled_at')->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()));
    }

    /** @return array<string, mixed> */
    public function summary(Period $period): array
    {
        $total = $this->members()->count();
        $active = $this->active()->count();
        $started = $this->members()->whereNotNull('onboarding')->count();
        // Of those with access when the period began, how many still have it.
        $base = $this->members()->where('created_at', '<', $period->from)->whereNull('disabled_at')
            ->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', $period->from));
        $baseCount = (clone $base)->count();
        $kept = (clone $base)->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', $period->to))->count();
        $plays = PlaySession::query()->where('started_at', '>=', $period->from)->where('started_at', '<', $period->to)->whereNotNull('user_id');

        return [
            'period' => $period->toArray(),
            'totals' => [
                'members' => $total, 'active' => $active, 'inactive' => $total - $active,
                'new' => $this->members()->whereBetween('created_at', [$period->from, $period->to])->count(),
                'ended' => $this->members()->whereBetween('access_expires_at', [$period->from, $period->to])->count(),
                'endingSoon' => $this->members()->whereBetween('access_expires_at', [now(), now()->addDays(30)])->count(),
                'watching' => (clone $plays)->distinct()->count('user_id'),
                'retention' => $baseCount === 0 ? null : (int) round(100 * $kept / $baseCount),
                'onboarding' => $started === 0 ? null : (int) round(100 * $this->members()->whereNotNull('onboarding->completed_at')->count() / $started),
            ],
            'growth' => $this->growth($period),
            'endingSoon' => $this->members()->whereBetween('access_expires_at', [now(), now()->addDays(30)])->orderBy('access_expires_at')->limit(10)->get(['id', 'name', 'access_expires_at'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'at' => $u->access_expires_at?->toIso8601String()])->all(),
            'recent' => $this->members()->whereNotNull('last_seen_at')->orderByDesc('last_seen_at')->limit(10)->get(['id', 'name', 'last_seen_at'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'at' => $u->last_seen_at?->toIso8601String()])->all(),
            'watchers' => (clone $plays)->selectRaw('user_id, count(*) as plays, sum(watched_ms) as ms')->groupBy('user_id')->orderByDesc('plays')->limit(10)->toBase()->get()
                ->map(fn ($r) => ['id' => (int) $r->user_id, 'plays' => (int) $r->plays, 'hours' => $r->ms === null ? null : round((int) $r->ms / 3_600_000, 1)])
                ->pipe(fn ($rows) => $this->named($rows->all())),
            'requesters' => MediaRequest::query()->whereBetween('created_at', [$period->from, $period->to])->selectRaw('user_id, count(*) as requests')->groupBy('user_id')
                ->orderByDesc('requests')->limit(10)->toBase()->get()->map(fn ($r) => ['id' => (int) $r->user_id, 'requests' => (int) $r->requests])->pipe(fn ($rows) => $this->named($rows->all())),
            'servers' => MediaServer::query()->orderBy('name')->withCount(['accounts as members' => fn ($q) => $q->where('status', AccountStatus::Active)])->get(['id', 'name', 'type'])
                ->map(fn (MediaServer $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value, 'members' => (int) $s->getAttribute('members')])->all(),
        ];
    }

    /** @return list<array{label: string, joined: int}> per week, or per day for short periods */
    private function growth(Period $period): array
    {
        $bucket = Sql::day('created_at');
        $rows = $this->members()->whereBetween('created_at', [$period->from, $period->to])->selectRaw("{$bucket} as label, count(*) as n")->groupBy('label')->orderBy('label')->pluck('n', 'label');

        return $rows->map(fn ($n, $label) => ['label' => (string) $label, 'joined' => (int) $n])->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function named(array $rows): array
    {
        $names = User::query()->whereIn('id', array_column($rows, 'id'))->pluck('name', 'id');

        return array_map(fn (array $r) => $r + ['name' => $names[$r['id']] ?? '?'], $rows);
    }

    /** One member's activity, for their admin profile and (own data only) their page. @return array<string, mixed> */
    public function member(User $member, Period $period): array
    {
        $plays = PlaySession::query()->where('user_id', $member->id);
        $inPeriod = (clone $plays)->where('started_at', '>=', $period->from)->where('started_at', '<', $period->to);
        $totals = (clone $inPeriod)->selectRaw('count(*) as plays, sum(watched_ms) as ms')->toBase()->first();

        return [
            'period' => $period->toArray(),
            'totals' => [
                'plays' => (int) ($totals->plays ?? 0),
                'hours' => isset($totals->ms) ? round((int) $totals->ms / 3_600_000, 1) : null,
                'requests' => MediaRequest::query()->where('user_id', $member->id)->whereBetween('created_at', [$period->from, $period->to])->count(),
                'allPlays' => (clone $plays)->count(),
            ],
            'recent' => (clone $plays)->with('mediaServer:id,name')->latest('started_at')->limit(25)->get()->map(fn (PlaySession $p) => [
                'title' => $p->title, 'episode' => $p->episode, 'type' => $p->media_type, 'server' => $p->mediaServer->name, 'at' => $p->started_at->toIso8601String(),
                'minutes' => $p->watched_ms === null ? null : (int) round($p->watched_ms / 60000), 'device' => $p->client ?? $p->platform, 'decision' => $p->decision,
            ])->all(),
            'devices' => (clone $inPeriod)->whereNotNull('client')->selectRaw('client as name, count(*) as plays')->groupBy('client')->orderByDesc('plays')->limit(5)->toBase()->get()
                ->map(fn ($r) => ['name' => (string) $r->name, 'plays' => (int) $r->plays])->all(),
            'titles' => (clone $inPeriod)->selectRaw('title as name, count(*) as plays')->groupBy('title')->orderByDesc('plays')->limit(5)->toBase()->get()
                ->map(fn ($r) => ['name' => (string) $r->name, 'plays' => (int) $r->plays])->all(),
            'heatmap' => (clone $inPeriod)->selectRaw(Sql::weekday('started_at').' as wd, '.Sql::hour('started_at').' as h, count(*) as n')->groupBy('wd', 'h')->toBase()->get()
                ->map(fn ($r) => [(int) $r->wd, (int) $r->h, (int) $r->n])->all(),
            'requests' => MediaRequest::query()->where('user_id', $member->id)->latest('created_at')->limit(10)->get(['id', 'title', 'type', 'status', 'created_at', 'ready_at'])
                ->map(fn (MediaRequest $r) => ['title' => $r->title, 'type' => $r->type, 'status' => $r->status, 'at' => $r->created_at->toIso8601String(), 'readyAt' => $r->ready_at?->toIso8601String()])->all(),
            'accounts' => ServerAccount::query()->with('mediaServer:id,name,type')->where('user_id', $member->id)->get()
                ->map(fn (ServerAccount $a) => ['server' => $a->mediaServer->name, 'type' => $a->mediaServer->type->value, 'status' => $a->status->value, 'username' => $a->remote_username])->all(),
        ];
    }

    /** Membership events from the log, for the admin profile. @return list<array{action: string, at: string}> */
    public function events(User $member): array
    {
        return AuditLog::query()->where('subject_type', $member->getMorphClass())->where('subject_id', $member->id)
            ->where(fn ($q) => $q->where('action', 'like', 'member.%')->orWhere('action', 'like', 'account.%')->orWhere('action', 'like', 'extension.%'))
            ->latest('id')->limit(20)->get(['action', 'created_at'])->map(fn (AuditLog $e) => ['action' => $e->action, 'at' => $e->created_at->toIso8601String()])->all();
    }
}
