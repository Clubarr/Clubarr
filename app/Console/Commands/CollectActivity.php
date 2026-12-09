<?php

namespace App\Console\Commands;

use App\Analytics\ActivityAggregator;
use App\Analytics\ActivityCollector;
use App\Analytics\TracearrEventHints;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled every 30 seconds; collects only when the chosen interval has
 * passed. Each hour it also sums today and yesterday. Silo's history is read
 * by clubarr:import-activity --history (hourly, on its own).
 */
class CollectActivity extends Command
{
    protected $signature = 'clubarr:collect-activity {--force : Collect now, whatever the interval}';

    protected $description = 'Read what plays on the media servers for live activity and statistics';

    public function handle(ActivityCollector $collector, ActivityAggregator $aggregator): int
    {
        $now = now();
        $last = (int) Cache::get('clubarr:activity:collected_at', 0);
        $hint = Cache::has(TracearrEventHints::DIRTY) && $now->getTimestamp() - $last >= 25;
        if (! $this->option('force') && ! $hint && $now->getTimestamp() - $last < ActivityCollector::interval() - 5) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('clubarr:activity:collect-lock', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            Cache::forget(TracearrEventHints::DIRTY);
            $collector->collect($now);
            if (Cache::add('clubarr:activity:hourly:'.$now->format('YmdH'), true, now()->addHours(2))) {
                $aggregator->day($now->copy()->subDay());
                $aggregator->day($now);
            }
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
