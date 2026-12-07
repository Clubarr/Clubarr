<?php

namespace Clubarr\Example;

use App\Automation\Action;
use App\Automation\RunContext;
use App\Services\Audit;

/** A workflow step a plugin adds: keys start with "plugin.". */
final class NoteAction extends Action
{
    public function key(): string
    {
        return 'plugin.clubarr.example.note';
    }

    public function label(): string
    {
        return 'Write a note in the log (example plugin)';
    }

    public function description(): string
    {
        return 'Adds a line to the audit log, about the member when the run has one.';
    }

    public function category(): string
    {
        return 'plugins';
    }

    public function settings(): array
    {
        return [['name' => 'note', 'label' => 'Note', 'type' => 'text', 'required' => true, 'max' => 200]];
    }

    public function run(RunContext $context, array $config): array
    {
        Audit::log('plugin.example.note', $context->member(), ['note' => mb_substr((string) $config['note'], 0, 200), 'workflow' => $context->run->workflow->name]);

        return ['summary' => 'Noted: '.mb_substr((string) $config['note'], 0, 100)];
    }

    public function preview(RunContext $context, array $config): string
    {
        return 'Would note: '.mb_substr((string) $config['note'], 0, 100);
    }
}
