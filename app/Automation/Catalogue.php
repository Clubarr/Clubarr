<?php

namespace App\Automation;

use App\Automation\Nodes\Flow\Delay;
use App\Automation\Nodes\Flow\Stop;
use App\Automation\Nodes\Triggers\EventTrigger;
use App\Automation\Nodes\Triggers\ManualTrigger;
use App\Automation\Nodes\Triggers\MembershipWindowTrigger;
use App\Automation\Nodes\Triggers\ScheduleTrigger;

/** The node types Clubarr ships. */
final class Catalogue
{
    /** @return list<class-string<Node>> */
    public static function nodes(): array
    {
        return [
            EventTrigger::class, ScheduleTrigger::class, MembershipWindowTrigger::class, ManualTrigger::class,
            Delay::class, Stop::class,
        ];
    }
}
