<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\MemberAdmin;

final class EnableMember extends OnMember
{
    public function key(): string
    {
        return 'action.enable_member';
    }

    public function label(): string
    {
        return 'Enable member';
    }

    public function description(): string
    {
        return 'Enable the member again; their server users are enabled while their access is active.';
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        if ($member->disabled_at === null) {
            return ['summary' => __(':name is not disabled', ['name' => $member->name])];
        }
        $this->failures(app(MemberAdmin::class)->enable($member));

        return ['summary' => __(':name enabled', ['name' => $member->name])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $member = $context->memberOrFail();

        return $member->disabled_at === null ? __('Nothing to do: not disabled') : __('Would enable :name', ['name' => $member->name]);
    }
}
