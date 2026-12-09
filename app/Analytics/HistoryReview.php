<?php

namespace App\Analytics;

use App\Models\PlaySession;

/** Possible overlaps are review candidates, never proof of a shared playback ID. */
final class HistoryReview
{
    /** @return array{pairs: list<array<string, mixed>>, truncated: bool} */
    public function review(?int $server = null): array
    {
        $base = PlaySession::query()->whereNotNull('user_id')->whereNotNull('ended_at')
            ->where('started_at', '>=', now()->subDays(7))
            ->when($server !== null, fn ($query) => $query->where('media_server_id', $server))
            ->orderByDesc('started_at')->orderByDesc('id');
        $columns = ['id', 'media_server_id', 'user_id', 'source', 'title', 'show', 'episode', 'media_type', 'started_at', 'ended_at'];
        $tracearr = (clone $base)->where('source', 'tracearr')->limit(501)->get($columns);
        if ($tracearr->isEmpty()) {
            return ['pairs' => [], 'truncated' => false];
        }
        $native = (clone $base)->whereIn('source', ['live', 'history'])
            ->whereIn('media_server_id', $tracearr->pluck('media_server_id')->unique())
            ->whereIn('user_id', $tracearr->pluck('user_id')->unique())->limit(3001)->get($columns);
        $truncated = $tracearr->count() > 500 || $native->count() > 3000;
        $groups = $native->take(3000)->groupBy(fn (PlaySession $play) => $this->key($play));
        $pairs = [];
        foreach ($tracearr->take(500) as $trace) {
            foreach ($groups->get($this->key($trace), collect()) as $play) {
                if ($trace->ended_at === null || $play->ended_at === null
                    || abs($trace->started_at->getTimestamp() - $play->started_at->getTimestamp()) > 300
                    || $trace->started_at->gte($play->ended_at) || $play->started_at->gte($trace->ended_at)) {
                    continue;
                }
                if (count($pairs) >= 100) {
                    return ['pairs' => $pairs, 'truncated' => true];
                }
                $pairs[] = ['native_id' => $play->id, 'tracearr_id' => $trace->id, 'server_id' => $trace->media_server_id,
                    'member_id' => $trace->user_id, 'title' => $trace->title, 'native_source' => $play->source,
                    'native_at' => $play->started_at->toIso8601String(), 'tracearr_at' => $trace->started_at->toIso8601String()];
            }
        }

        return ['pairs' => $pairs, 'truncated' => $truncated];
    }

    private function key(PlaySession $play): string
    {
        return serialize([$play->media_server_id, $play->user_id, $play->media_type, $play->title, $play->show, $play->episode]);
    }
}
