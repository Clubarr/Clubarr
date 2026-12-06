<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\MemberAdmin;

final class DisableMember extends OnMember
{
    public function key(): string
    {
        return 'action.disable_member';
    }

    public function label(): string
    {
        return 'Disable member';
    }

    public function description(): string
    {
        return 'Disable the member, as an admin does: they can\'t watch anywhere until enabled again.';
    }

    public function destructive(): bool
    {
        return true;
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        if ($member->disabled_at !== null) {
            return ['summary' => __(':name is already disabled', ['name' => $member->name])];
        }
        $this->failures(app(MemberAdmin::class)->disable($member));

        return ['summary' => __(':name disabled', ['name' => $member->name])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $member = $context->memberOrFail();

        return $member->disabled_at !== null ? __('Nothing to do: already disabled') : __('Would disable :name on every server', ['name' => $member->name]);
    }
}
