<?php

namespace App\Console\Commands;

use App\Commerce\CommerceMode;
use App\Commerce\Reconciliation\ReferenceSweep;
use Illuminate\Console\Command;

final class ReconcileCommerce extends Command
{
    protected $signature = 'clubarr:commerce-reconcile';

    protected $description = 'Re-fetch Commerce payments from the gateways and queue differences for review';

    public function handle(CommerceMode $mode, ReferenceSweep $sweep): int
    {
        if ($mode->enabled() || $mode->obligations() !== []) {
            $sweep->run();
        }

        return self::SUCCESS;
    }
}
