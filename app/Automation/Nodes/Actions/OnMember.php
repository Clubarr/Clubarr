<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Support\Permission;

/** An action on the member the run is about. */
abstract class OnMember extends Action
{
    public function permissions(): array
    {
        return [Permission::MEMBERS_MANAGE];
    }

    public function category(): string
    {
        return 'membership';
    }

    public function subject(): string
    {
        return 'user';
    }

    /** @param list<string> $failed servers that refused, from MemberAdmin/AccessManager */
    protected function failures(array $failed): void
    {
        if ($failed !== []) {
            throw new ActionFailed(implode('; ', array_map(fn ($f) => mb_substr((string) $f, 0, 120), $failed)));
        }
    }
}
