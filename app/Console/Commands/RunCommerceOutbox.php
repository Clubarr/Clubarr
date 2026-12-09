<?php

namespace App\Console\Commands;

use App\Commerce\Support\Outbox;
use Illuminate\Console\Command;

final class RunCommerceOutbox extends Command
{
    protected $signature = 'clubarr:commerce-outbox';

    protected $description = 'Run due Commerce side effects (outbox) with retries';

    public function handle(Outbox $outbox): int
    {
        $outbox->runDue();

        return self::SUCCESS;
    }
}
