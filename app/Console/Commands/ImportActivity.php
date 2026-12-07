<?php

namespace App\Console\Commands;

use App\Analytics\ActivityAggregator;
use App\Analytics\ActivityImport;
use Illuminate\Console\Command;

class ImportActivity extends Command
{
    protected $signature = 'clubarr:import-activity {--days=90 : How far back to read Tracearr or Tautulli}';

    protected $description = 'Import play history from Tracearr or Tautulli and from servers\' own history (Silo), then sum the days';

    public function handle(ActivityImport $import, ActivityAggregator $aggregator): int
    {
        $days = max(1, min(730, (int) $this->option('days')));
        $added = $import->fromWatchSource($days) + $import->fromServerHistory();
        for ($i = $days; $i >= 0; $i--) {
            $aggregator->day(now()->subDays($i));
        }
        $this->info("Imported {$added} plays; summed {$days} days.");

        return self::SUCCESS;
    }
}
