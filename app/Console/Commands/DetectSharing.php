<?php

namespace App\Console\Commands;

use App\Security\SharingDetector;
use Illuminate\Console\Command;

/** Hourly: scores each member for signs of account sharing; opens a case for review above the threshold with two or more signals. */
class DetectSharing extends Command
{
    protected $signature = 'clubarr:detect-sharing';

    protected $description = 'Score members for possible account sharing (never sanctions by itself)';

    public function handle(SharingDetector $detector): int
    {
        $result = $detector->run();
        $this->info("{$result['members']} members scored, {$result['events']} cases.");

        return self::SUCCESS;
    }
}
