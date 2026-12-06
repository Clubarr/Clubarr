<?php

namespace App\Console\Commands;

use App\Automation\Scheduler;
use Illuminate\Console\Command;

class RunWorkflows extends Command
{
    protected $signature = 'clubarr:workflows';

    protected $description = 'Start scheduled workflows, resume waiting runs and pick up runs a restart left behind';

    public function handle(Scheduler $scheduler): int
    {
        $counts = $scheduler->tick(now());
        if (array_sum($counts) > 0) {
            $this->info(sprintf('Started %d, held for approval %d, resumed %d, recovered %d.', $counts['started'], $counts['held'], $counts['resumed'], $counts['recovered']));
        }

        return self::SUCCESS;
    }
}
