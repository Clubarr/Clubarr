<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An automation an admin built: a trigger, conditions and actions as a graph
 * in its active version. Off until enabled.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $enabled
 * @property int|null $active_version_id
 * @property string|null $trigger_type
 * @property string|null $trigger_key
 * @property string|null $template_key
 * @property int|null $created_by
 * @property-read WorkflowVersion|null $activeVersion
 */
class Workflow extends Model
{
    protected $fillable = ['name', 'description', 'template_key'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /** @return BelongsTo<WorkflowVersion, $this> */
    public function activeVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'active_version_id');
    }

    /** @return HasMany<WorkflowVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class);
    }

    /** @return HasMany<WorkflowRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(WorkflowRun::class);
    }
}
