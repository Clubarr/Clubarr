<?php

namespace App\Console\Commands;

use App\Analytics\Monitor;
use Illuminate\Console\Command;

class RunMonitor extends Command
{
    protected $signature = 'clubarr:monitor';

    protected $description = 'Check the alert thresholds: open, count and resolve alerts';

    public function handle(Monitor $monitor): int
    {
        $result = $monitor->run(now());
        if ($result['opened'] + $result['resolved'] > 0) {
            $this->info("Opened {$result['opened']}, resolved {$result['resolved']}, open {$result['open']}.");
        }

        return self::SUCCESS;
    }
}
