<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One saved graph of a workflow. Never changed after it is made.
 *
 * @property int $id
 * @property int $workflow_id
 * @property int $number
 * @property array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>} $graph
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property-read Workflow $workflow
 */
class WorkflowVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['number', 'graph', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['graph' => 'array'];
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }
}
