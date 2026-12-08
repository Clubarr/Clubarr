<?php

namespace App\Analytics;

use App\Models\ActivityDaily;
use App\Models\ActivitySample;
use App\Models\MediaServer;
use App\Models\PlaySession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What was watched, from stored plays and samples only. A number the data
 * can't give is null ("not available"), never 0: watch time counts only
 * plays whose source knew it, and peaks need collected samples.
 */
final class MediaAnalytics
{
    /** @return array<string, mixed> */
    public function summary(Period $period, ?int $server = null): array
    {
        return Cache::remember('clubarr:analytics:media:v2:'.$period->key().':'.($server ?? 'all'), 600, function () use ($period, $server) {
            $facts = $this->playFacts($period, $server);

            return [
                'period' => $period->toArray(),
                'totals' => $this->totalsWithFacts($period, $server, $facts),
                'coverage' => ['watchTimeKnown' => $facts['known'], 'plays' => $facts['plays']],
                'previous' => $this->totals($period->previous(), $server),
                'trend' => $this->trend($period, $server),
                'heatmap' => $this->heatmap($period, $server),
                'titles' => $this->top($period, $server, 'title', 10, true),
                'libraries' => $this->top($period, $server, 'library', 8),
                'devices' => $this->top($period, $server, 'client', 8),
                'platforms' => $this->top($period, $server, 'platform', 8),
                'decisions' => $this->decisions($period, $server),
                'servers' => $this->servers($period),
                'sources' => $this->plays($period, $server)->selectRaw('source, count(*) as plays')->groupBy('source')->pluck('plays', 'source')->map(fn ($n) => (int) $n)->all(),
            ];
        });
    }

    /** @return array{plays: int, known: int, hours: ?float, users: int} */
    private function playFacts(Period $period, ?int $server): array
    {
        $row = $this->plays($period, $server)->selectRaw('count(*) as plays, count(watched_ms) as known, sum(watched_ms) as ms, count(distinct user_id) as members, count(distinct case when user_id is null then remote_user end) as guests')->toBase()->first();

        return ['plays' => (int) ($row->plays ?? 0), 'known' => (int) ($row->known ?? 0), 'hours' => isset($row->ms) ? round((int) $row->ms / 3_600_000, 1) : null,
            'users' => (int) ($row->members ?? 0) + (int) ($row->guests ?? 0)];
    }

    /** @return Builder<PlaySession> */
    private function plays(Period $period, ?int $server): Builder
    {
        return PlaySession::query()->where('started_at', '>=', $period->from)->where('started_at', '<', $period->to)
            ->when($server, fn ($q) => $q->where('media_server_id', $server));
    }

    /** @return array<string, int|float|null> */
    public function totals(Period $period, ?int $server = null): array
    {
        return $this->totalsWithFacts($period, $server, $this->playFacts($period, $server));
    }

    /**
     * @param  array{plays: int, known: int, hours: ?float, users: int}  $facts
     * @return array<string, int|float|null>
     */
    private function totalsWithFacts(Period $period, ?int $server, array $facts): array
    {
        $samples = ActivitySample::query()->where('sampled_at', '>=', $period->from)->where('sampled_at', '<', $period->to)->when($server, fn ($q) => $q->where('media_server_id', $server));
        $peaks = DB::query()->fromSub((clone $samples)->selectRaw('sampled_at, sum(streams) as streams, sum(bandwidth_kbps) as bandwidth')->groupBy('sampled_at'), 'ticks')
            ->selectRaw('max(streams) as streams, max(bandwidth) as bandwidth')->first();
        $hasSamples = isset($peaks->streams);

        return [
            'plays' => $facts['plays'],
            'hours' => $facts['hours'],
            'users' => $facts['users'],
            // Concurrency is per tick across servers: the busiest tick.
            'peakStreams' => isset($peaks->streams) ? (int) $peaks->streams : null,
            'peakBandwidthKbps' => isset($peaks->bandwidth) ? (int) $peaks->bandwidth : null,
            'avgBandwidthKbps' => $hasSamples ? (int) round((float) (clone $samples)->where('streams', '>', 0)->avg('bandwidth_kbps')) : null,
        ];
    }

    /** @return list<array{label: string, plays: int, hours: float|null}> per hour (one day) or per day */
    private function trend(Period $period, ?int $server): array
    {
        if ($period->days() > 90) {
            return ActivityDaily::query()->whereBetween('date', [$period->from->toDateString(), $period->to->toDateString()])->when($server, fn ($q) => $q->where('media_server_id', $server))
                ->selectRaw('date, sum(plays) as plays, sum(watched_ms) as ms')->groupBy('date')->orderBy('date')->toBase()->get()
                ->map(fn ($r) => ['label' => substr((string) $r->date, 0, 10), 'plays' => (int) $r->plays, 'hours' => round((int) $r->ms / 3_600_000, 1)])->all();
        }
        $bucket = $period->hourly() ? Sql::hourBucket('started_at') : Sql::day('started_at');

        return $this->plays($period, $server)->selectRaw("{$bucket} as label, count(*) as plays, sum(watched_ms) as ms")->groupBy('label')->orderBy('label')->toBase()->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'plays' => (int) $r->plays, 'hours' => $r->ms === null ? null : round((int) $r->ms / 3_600_000, 1)])->all();
    }

    /** @return list<array{0: int, 1: int, 2: int}> [weekday 0-6 (Sunday 0), hour 0-23, plays started] */
    private function heatmap(Period $period, ?int $server): array
    {
        return $this->plays($period, $server)->selectRaw(Sql::weekday('started_at').' as wd, '.Sql::hour('started_at').' as h, count(*) as n')->groupBy('wd', 'h')->toBase()->get()
            ->map(fn ($r) => [(int) $r->wd, (int) $r->h, (int) $r->n])->all();
    }

    /** @return list<array<string, mixed>> */
    private function top(Period $period, ?int $server, string $column, int $limit, bool $posters = false): array
    {
        $rows = $this->plays($period, $server)->whereNotNull($column)->where($column, '!=', '')
            ->selectRaw("{$column} as name, count(*) as plays, sum(watched_ms) as ms, max(media_type) as type, max(poster_ref) as poster")
            ->groupBy($column)->orderByDesc('plays')->limit($limit)->toBase()->get();

        return $rows->map(function ($r) use ($posters, $period, $server, $column) {
            $poster = null;
            if ($posters && $r->poster) {
                // The poster and its server from one row (the same title may be on several servers).
                $latest = $this->plays($period, $server)->where($column, $r->name)->whereNotNull('poster_ref')->latest('started_at')->first(['media_server_id', 'poster_ref']);
                $poster = $latest === null ? null : route('filament.admin.studio.analytics.poster', ['server' => $latest->media_server_id, 'ref' => $latest->poster_ref]);
            }

            return ['name' => (string) $r->name, 'plays' => (int) $r->plays, 'hours' => $r->ms === null ? null : round((int) $r->ms / 3_600_000, 1), 'type' => $r->type]
                + ($posters ? ['poster' => $poster] : []);
        })->all();
    }

    /** @return array<string, int> direct_play / direct_stream / transcode / unknown */
    private function decisions(Period $period, ?int $server): array
    {
        $rows = $this->plays($period, $server)->selectRaw('decision, count(*) as n')->groupBy('decision')->pluck('n', 'decision');

        return ['direct_play' => (int) ($rows['direct_play'] ?? 0), 'direct_stream' => (int) ($rows['direct_stream'] ?? 0), 'transcode' => (int) ($rows['transcode'] ?? 0),
            'unknown' => (int) $rows->filter(fn ($n, $k) => in_array($k, ['direct_play', 'direct_stream', 'transcode'], true) === false)->sum()];
    }

    /** @return list<array{id: int, name: string, type: string, plays: int, hours: float|null}> */
    private function servers(Period $period): array
    {
        $by = $this->plays($period, null)->selectRaw('media_server_id, count(*) as plays, sum(watched_ms) as ms')->groupBy('media_server_id')->toBase()->get()->keyBy('media_server_id');

        return MediaServer::query()->orderBy('name')->get(['id', 'name', 'type'])->map(fn (MediaServer $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value,
            'plays' => (int) ($by[$s->id]->plays ?? 0), 'hours' => isset($by[$s->id]) && $by[$s->id]->ms !== null ? round((int) $by[$s->id]->ms / 3_600_000, 1) : null])->all();
    }
}
