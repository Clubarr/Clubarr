<?php

namespace App\Console\Commands;

use App\Security\Enforcer;
use Illuminate\Console\Command;

/** Every minute: checks what plays now against the access policies, and ends suspensions whose time is up. */
class EnforcePolicies extends Command
{
    protected $signature = 'clubarr:enforce-policies';

    protected $description = 'Check live playback against access policies and lift ended suspensions';

    public function handle(Enforcer $enforcer): int
    {
        $back = $enforcer->reactivate();
        $result = $enforcer->run();
        $this->info("{$result['events']} violations, {$result['actions']} actions, {$back} suspensions ended.");

        return self::SUCCESS;
    }
}
