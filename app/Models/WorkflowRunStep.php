<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What one node did in a run.
 *
 * @property int $id
 * @property int $workflow_run_id
 * @property string $node_id
 * @property string $type
 * @property string $status
 * @property int $attempt
 * @property array<string, mixed>|null $output
 * @property string|null $error
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class WorkflowRunStep extends Model
{
    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const RETRYING = 'retrying';

    public const WAITING = 'waiting';

    public const SKIPPED = 'skipped';

    public const PREVIEW = 'preview';

    public $timestamps = false;

    protected $fillable = ['workflow_run_id', 'node_id', 'type', 'status', 'attempt', 'output', 'error', 'next_attempt_at', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['attempt' => 'integer', 'output' => 'array', 'next_attempt_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
