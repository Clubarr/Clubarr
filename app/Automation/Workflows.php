<?php

namespace App\Automation;

use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Models\WorkflowVersion;
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Making and changing workflows. A save always makes a new version; a
 * workflow can be turned on only while its graph is valid.
 */
final class Workflows
{
    public function __construct(private Registry $registry) {}

    /** @param array<string, mixed> $graph */
    public function create(string $name, array $graph, ?User $by = null, ?string $description = null, ?string $template = null): Workflow
    {
        return DB::transaction(function () use ($name, $graph, $by, $description, $template) {
            $workflow = new Workflow(['name' => mb_substr($name, 0, 120), 'description' => $description, 'template_key' => $template]);
            $workflow->created_by = $by?->id;
            $workflow->save();
            $this->version($workflow, $graph, $by, null);
            Audit::log('workflow.created', $workflow, ['name' => $workflow->name, 'template' => $template]);

            return $workflow;
        });
    }

    /**
     * Saves the graph as a new version. A workflow that is on stays on only
     * when the new graph is valid.
     *
     * @param  array<string, mixed>  $graph
     */
    public function save(Workflow $workflow, array $graph, ?User $by = null, ?string $note = null): WorkflowVersion
    {
        if ($workflow->enabled) {
            $this->assertValid(Graph::from($graph));
        }

        return DB::transaction(function () use ($workflow, $graph, $by, $note) {
            $version = $this->version($workflow, $graph, $by, $note);
            Audit::log('workflow.saved', $workflow, ['name' => $workflow->name, 'version' => $version->number]);

            return $version;
        });
    }

    /** Makes an earlier version the active one again (as a new version, so history stays in order). */
    public function restore(Workflow $workflow, WorkflowVersion $version, ?User $by = null): WorkflowVersion
    {
        return $this->save($workflow, $version->graph, $by, __('Restored from version :number', ['number' => $version->number]));
    }

    public function enable(Workflow $workflow): void
    {
        $this->assertValid(Graph::from($workflow->activeVersion->graph ?? []));
        $workflow->forceFill(['enabled' => true])->save();
        Audit::log('workflow.enabled', $workflow, ['name' => $workflow->name]);
    }

    public function disable(Workflow $workflow): void
    {
        DB::transaction(function () use ($workflow) {
            $workflow->forceFill(['enabled' => false])->save();
            // Runs under way stop too: nothing acts for a workflow that is off.
            $workflow->runs()->whereIn('status', WorkflowRun::OPEN)->where('dry_run', false)
                ->update(['status' => WorkflowRun::CANCELLED, 'error' => __('The workflow was turned off.'), 'finished_at' => now(), 'resume_at' => null]);
        });
        Audit::log('workflow.disabled', $workflow, ['name' => $workflow->name]);
    }

    public function assertValid(Graph $graph): void
    {
        $errors = $graph->errors($this->registry);
        if ($errors !== []) {
            throw ValidationException::withMessages(['graph' => array_merge(...array_values($errors))]);
        }
    }

    /** @param array<string, mixed> $graph */
    private function version(Workflow $workflow, array $graph, ?User $by, ?string $note): WorkflowVersion
    {
        $clean = Graph::from($graph);
        $number = (int) $workflow->versions()->max('number') + 1;
        $version = $workflow->versions()->create(['number' => $number, 'graph' => $clean->toArray(), 'note' => $note === null ? null : mb_substr($note, 0, 200), 'created_by' => $by?->id]);
        $trigger = $clean->trigger($this->registry);
        $type = $trigger === null ? null : $this->registry->get($trigger['type']);
        $workflow->forceFill([
            'active_version_id' => $version->id,
            'trigger_type' => $type instanceof Trigger ? $type->type() : null,
            'trigger_key' => $type instanceof Trigger ? $type->triggerKey($trigger['config']) : null,
        ])->save();

        return $version;
    }
}
