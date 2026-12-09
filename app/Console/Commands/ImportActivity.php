<?php

namespace App\Console\Commands;

use App\Analytics\ActivityAggregator;
use App\Analytics\ActivityImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ImportActivity extends Command
{
    protected $signature = 'clubarr:import-activity {--days=90 : How far back to read Tracearr or Tautulli} {--history : Only the history of servers without a sessions API (Silo), then today}';

    protected $description = 'Import play history from Tracearr or Tautulli and from servers\' own history (Silo), then sum the days';

    public function handle(ActivityImport $import, ActivityAggregator $aggregator): int
    {
        $lock = Cache::lock('clubarr:activity:import-lock', 3600);
        if (! $lock->get()) {
            $this->info('Another history import is running.');

            return self::SUCCESS;
        }
        try {
            return $this->runImport($import, $aggregator);
        } finally {
            $lock->release();
        }
    }

    private function runImport(ActivityImport $import, ActivityAggregator $aggregator): int
    {
        if ($this->option('history')) {
            $added = $import->fromServerHistory();
            $aggregator->day(now()->subDay());
            $aggregator->day(now());
            $this->info("Imported {$added} plays from server history.");

            return self::SUCCESS;
        }
        $days = max(1, min(730, (int) $this->option('days')));
        $added = $import->fromWatchSource($days) + $import->fromServerHistory();
        for ($i = $days; $i >= 0; $i--) {
            $aggregator->day(now()->subDays($i));
        }
        $this->info("Imported {$added} plays; summed {$days} days.");

        return self::SUCCESS;
    }
}
