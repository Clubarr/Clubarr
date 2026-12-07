<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\MemberAdmin;
use Illuminate\Support\Carbon;

/** Adds days to the member's access, from its end (or from today when it has ended). */
final class ExtendAccess extends OnMember
{
    public function key(): string
    {
        return 'action.extend_access';
    }

    public function label(): string
    {
        return 'Extend access';
    }

    public function description(): string
    {
        return 'Add days to the member\'s access, counted from its end, or from today when it has ended.';
    }

    public function settings(): array
    {
        return [['name' => 'days', 'label' => 'Days', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 3650, 'default' => 30]];
    }

    private function until(RunContext $context, array $config): ?Carbon
    {
        $ends = $context->memberOrFail()->access_expires_at;

        return $ends === null ? null : ($ends->isFuture() ? $ends->copy() : now())->addDays((int) $config['days']);
    }

    public function run(RunContext $context, array $config): array
    {
        $member = $context->memberOrFail();
        $until = $this->until($context, $config);
        if ($until === null) {
            return ['summary' => __(':name has no end date; nothing to extend', ['name' => $member->name])];
        }
        $this->failures(app(MemberAdmin::class)->setEnd($member, $until));

        return ['summary' => __('Access until :date', ['date' => $until->translatedFormat('j F Y')])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $until = $this->until($context, $config);

        return $until === null ? __('Nothing to do: no end date') : __('Would extend access until :date', ['date' => $until->translatedFormat('j F Y')]);
    }
}
