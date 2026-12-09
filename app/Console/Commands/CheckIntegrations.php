<?php

namespace App\Console\Commands;

use App\Integrations\IntegrationHealthMonitor;
use Illuminate\Console\Command;

class CheckIntegrations extends Command
{
    protected $signature = 'clubarr:check-integrations {--global-only}';

    protected $description = 'Check configured service connections without changing remote data';

    public function handle(IntegrationHealthMonitor $monitor): int
    {
        $monitor->run(! $this->option('global-only'));

        return self::SUCCESS;
    }
}
