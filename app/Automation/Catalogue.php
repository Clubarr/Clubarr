<?php

namespace App\Automation;

use App\Automation\Nodes\Actions;
use App\Automation\Nodes\Conditions;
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
            Conditions\MemberAccess::class, Conditions\MemberGroup::class, Conditions\MemberAccount::class, Conditions\ServerState::class,
            Conditions\EventField::class, Conditions\TimeWindow::class,
            Conditions\RequestQuota::class, Conditions\RequestState::class,
            Actions\ExtendAccess::class, Actions\EndAccess::class, Actions\DisableMember::class, Actions\EnableMember::class, Actions\SetInactivityGrace::class,
            Actions\DisableAccount::class, Actions\EnableAccount::class, Actions\RemoveAccount::class, Actions\SetLibraries::class, Actions\CheckAccount::class,
            Actions\SyncServer::class, Actions\InviteFromTemplate::class,
            Actions\NotifyMember::class, Actions\AlertAdmins::class, Actions\SendWebhook::class,
            Actions\DecideSeerrRequest::class, Actions\SetRequestQuota::class,
            Delay::class, Stop::class,
        ];
    }
}
