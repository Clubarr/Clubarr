<?php

namespace App\Console\Commands;

use App\Plugins\EffectOutboxWorker;
use Illuminate\Console\Command;

final class ProcessPluginEffects extends Command
{
    protected $signature = 'clubarr:plugin-effects';

    protected $description = 'Process pending plugin effect intents without replaying ambiguous effects';

    public function handle(EffectOutboxWorker $worker): int
    {
        $worker->run();

        return self::SUCCESS;
    }
}
