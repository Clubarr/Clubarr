<?php

namespace App\Analytics;

use App\Models\ActivityDaily;
use App\Models\ActivitySample;
use App\Models\MediaServer;
use App\Models\PlaySession;
use Illuminate\Support\Carbon;

/** Sums a day of play_sessions and samples per server into activity_daily (again and again: it replaces the day). */
final class ActivityAggregator
{
    public function day(Carbon $day): int
    {
        $from = $day->copy()->startOfDay();
        $to = $from->copy()->addDay();
        $count = 0;
        foreach (MediaServer::query()->pluck('id') as $server) {
            $plays = PlaySession::query()->where('media_server_id', $server)->where('started_at', '>=', $from)->where('started_at', '<', $to);
            $samples = ActivitySample::query()->where('media_server_id', $server)->where('sampled_at', '>=', $from)->where('sampled_at', '<', $to);
            $total = (clone $plays)->count();
            $peak = (int) (clone $samples)->max('streams');
            if ($total === 0 && $peak === 0) {
                continue;
            }
            $decisions = (clone $plays)->selectRaw('decision, count(*) as n')->groupBy('decision')->pluck('n', 'decision');
            ActivityDaily::query()->updateOrCreate(['date' => $from->toDateString(), 'media_server_id' => $server], [
                'plays' => $total, 'watched_ms' => (int) (clone $plays)->sum('watched_ms'),
                'users' => (clone $plays)->whereNotNull('user_id')->distinct()->count('user_id') + (clone $plays)->whereNull('user_id')->whereNotNull('remote_user')->distinct()->count('remote_user'),
                'peak_streams' => $peak, 'transcodes' => (int) ($decisions['transcode'] ?? 0), 'direct_streams' => (int) ($decisions['direct_stream'] ?? 0),
                'direct_plays' => (int) ($decisions['direct_play'] ?? 0), 'peak_bandwidth_kbps' => (int) (clone $samples)->max('bandwidth_kbps'),
            ]);
            $count++;
        }

        return $count;
    }
}
