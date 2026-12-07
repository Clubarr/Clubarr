<?php

namespace App\Console\Commands;

use App\Analytics\ActivityAggregator;
use App\Analytics\ActivityCollector;
use App\Analytics\ActivityImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled every 30 seconds; collects only when the chosen interval has
 * passed. Each hour it also sums today and yesterday and reads the history
 * of servers without a sessions API (Silo).
 */
class CollectActivity extends Command
{
    protected $signature = 'clubarr:collect-activity {--force : Collect now, whatever the interval}';

    protected $description = 'Read what plays on the media servers for live activity and statistics';

    public function handle(ActivityCollector $collector, ActivityAggregator $aggregator, ActivityImport $import): int
    {
        $now = now();
        $last = (int) Cache::get('clubarr:activity:collected_at', 0);
        if (! $this->option('force') && $now->getTimestamp() - $last < ActivityCollector::interval() - 5) {
            return self::SUCCESS;
        }
        $collector->collect($now);
        if (Cache::add('clubarr:activity:hourly:'.$now->format('YmdH'), true, now()->addHours(2))) {
            $import->fromServerHistory();
            $aggregator->day($now->copy()->subDay());
            $aggregator->day($now);
        }

        return self::SUCCESS;
    }
}
