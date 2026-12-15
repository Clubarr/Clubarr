<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\Access\AccessCoordinator;
use App\Services\AccessManager;
use App\Services\Audit;

/** Ends the member's access now, the way an expiry does: every server user is disabled (and kept). */
final class EndAccess extends OnMember
{
    public function key(): string
    {
        return 'action.end_access';
    }

    public function label(): string
    {
        return 'End access';
    }

    public function description(): string
    {
        return 'End the member\'s access now and disable their users on every server, as when access expires.';
    }

    public function destructive(): bool
    {
        return true;
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        if (! AccessCoordinator::managed($member->id)
            && ($member->access_expires_at === null || $member->access_expires_at->isFuture())) {
            $member->forceFill(['access_expires_at' => now()])->save();
        }
        $this->failures(app(AccessManager::class)->disableAll($member, 'access ended'));
        Audit::log('member.access_ended', $member, ['by' => 'workflow']);

        return ['summary' => __('Access ended for :name', ['name' => $member->name])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $member = $context->memberOrFail();

        return __('Would end :name\'s access and disable :count server users', ['name' => $member->name, 'count' => $member->serverAccounts()->where('status', 'active')->count()]);
    }
}
