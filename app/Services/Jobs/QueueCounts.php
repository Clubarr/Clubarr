<?php

namespace App\Services\Jobs;

use App\Jobs\QueueNames;
use Illuminate\Support\Facades\DB;

final class QueueCounts
{
    /** @return array<string, array{waiting: int, delayed: int, running: int, oldest: ?int}> */
    public static function current(int $now): array
    {
        $rows = DB::table('jobs')->whereIn('queue', QueueNames::all())
            ->selectRaw('queue, count(case when reserved_at is null and available_at <= ? then 1 end) as waiting, count(case when reserved_at is null and available_at > ? then 1 end) as delayed_count, count(reserved_at) as running, min(case when reserved_at is null and available_at <= ? then available_at end) as oldest', [$now, $now, $now])
            ->groupBy('queue')->get()->keyBy('queue');
        $out = [];
        foreach (QueueNames::all() as $queue) {
            $row = $rows->get($queue);
            $out[$queue] = ['waiting' => (int) ($row->waiting ?? 0), 'delayed' => (int) ($row->delayed_count ?? 0), 'running' => (int) ($row->running ?? 0), 'oldest' => isset($row->oldest) ? (int) $row->oldest : null];
        }

        return $out;
    }

    /** @return array<string, int> */
    public static function failed(): array
    {
        return DB::table('failed_jobs')->whereIn('queue', QueueNames::all())->selectRaw('queue, count(*) as n')
            ->groupBy('queue')->pluck('n', 'queue')->map(fn ($n) => (int) $n)->all();
    }
}
