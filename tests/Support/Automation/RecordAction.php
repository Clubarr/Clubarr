<?php

namespace Tests\Support\Automation;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Models\WorkflowRun;
use App\Services\Audit;

/**
 * Test-only action: remembers each call; can fail a number of times first,
 * fail for good, write an audit entry, and count as destructive.
 */
final class RecordAction extends Action
{
    /** @var list<array{node: string, member: int|null}> */
    public static array $calls = [];

    /** @var array<string, int> failures left per label */
    public static array $failures = [];

    public function __construct(private bool $destructive = false, private string $key = 'test.record') {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'Record';
    }

    public function destructive(): bool
    {
        return $this->destructive;
    }

    public function settings(): array
    {
        return [['name' => 'label', 'label' => 'Label', 'type' => 'text', 'required' => true]];
    }

    public function run(RunContext $context, array $config): array
    {
        $label = (string) $config['label'];
        if ((self::$failures[$label] ?? 0) > 0) {
            self::$failures[$label]--;
            throw new ActionFailed('Server did not answer');
        }
        if (($config['fail'] ?? null) === 'permanent') {
            throw ActionFailed::permanent('Member has no account');
        }
        self::$calls[] = ['node' => $label, 'member' => $context->member()?->id];
        if ($config['stop_run'] ?? false) {
            WorkflowRun::query()->whereKey($context->run->id)->update(['status' => WorkflowRun::CANCELLED]);
        }
        if (isset($config['log'])) {
            Audit::log((string) $config['log']);
        }

        return ['summary' => 'Recorded '.$label];
    }

    public function preview(RunContext $context, array $config): string
    {
        return 'Would record '.$config['label'];
    }

    public static function reset(): void
    {
        self::$calls = [];
        self::$failures = [];
    }
}
