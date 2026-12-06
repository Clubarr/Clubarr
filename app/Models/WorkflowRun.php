<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One run of a workflow.
 *
 * @property int $id
 * @property int $workflow_id
 * @property int $workflow_version_id
 * @property string $status
 * @property string $trigger
 * @property int|null $event_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $idempotency_key
 * @property bool $dry_run
 * @property int $depth
 * @property int|null $parent_run_id
 * @property array<string, mixed>|null $context
 * @property list<string>|null $cursor
 * @property Carbon|null $resume_at
 * @property string|null $error
 * @property int|null $started_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Workflow $workflow
 * @property-read WorkflowVersion $version
 * @property-read Model|null $subject
 */
class WorkflowRun extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const WAITING = 'waiting';

    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** Still to finish: picked up again after a restart. */
    public const OPEN = [self::QUEUED, self::RUNNING, self::WAITING, self::AWAITING_APPROVAL];

    protected $fillable = ['workflow_id', 'workflow_version_id', 'status', 'trigger', 'event_id', 'subject_type', 'subject_id', 'idempotency_key',
        'dry_run', 'depth', 'parent_run_id', 'context', 'cursor', 'resume_at', 'started_by'];

    protected function casts(): array
    {
        return ['dry_run' => 'boolean', 'depth' => 'integer', 'context' => 'array', 'cursor' => 'array', 'resume_at' => 'datetime',
            'approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /** @return BelongsTo<WorkflowVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'workflow_version_id');
    }

    /** @return HasMany<WorkflowRunStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowRunStep::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
