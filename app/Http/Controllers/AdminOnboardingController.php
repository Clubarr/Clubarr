<?php

namespace App\Http\Controllers;

use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\User;
use App\Models\WizardBundle;
use App\Models\WizardStep;
use App\Services\Audit;
use App\Services\GroupRules;
use App\Services\WizardSteps;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AdminOnboardingController
{
    public function groups(Request $request): Response
    {
        $admin = $this->admin($request, Permission::MEMBERS_GROUPS);

        return Inertia::render('AdminOnboarding', StudioLayout::for($admin, 'member-groups') + [
            'records' => MemberGroup::withCount('users')->orderBy('name')->paginate(20)
                ->through(fn (MemberGroup $group) => $group->only(['id', 'name', 'color', 'no_end', 'max_streams', 'request_limit', 'seerr_access', 'users_count']) + [
                    'url' => route('filament.admin.studio.groups.save', $group),
                    'membersUrl' => route('filament.admin.studio.members', ['group_filter' => $group->id]),
                ]),
            'colors' => MemberGroup::COLORS,
            'saveUrl' => route('filament.admin.studio.groups.save'),
            'sections' => $this->sections(),
        ]);
    }

    public function saveGroup(Request $request, GroupRules $rules, ?MemberGroup $group = null): RedirectResponse
    {
        $this->admin($request, Permission::MEMBERS_GROUPS);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('member_groups')->ignore($group?->id)],
            'color' => ['required', Rule::in(MemberGroup::COLORS)],
            'no_end' => ['required', 'boolean'], 'seerr_access' => ['nullable', 'boolean'],
            'max_streams' => ['nullable', 'integer', 'between:1,50'], 'request_limit' => ['nullable', 'integer', 'between:0,1000'],
        ]);
        if ($group === null) {
            $group = MemberGroup::create($data);
            Audit::log('group.created', $group, ['name' => $group->name]);
        } else {
            $group->update($data);
            Audit::log('group.updated', $group, ['name' => $group->name]);
            $rules->applyToGroup($group);
        }

        return $this->done(__('Member group saved.'));
    }

    public function removeGroup(Request $request, MemberGroup $group): RedirectResponse
    {
        $this->admin($request, Permission::MEMBERS_GROUPS);
        $group->delete();
        Audit::log('group.deleted', null, ['name' => $group->name]);

        return $this->done(__('Member group deleted.'));
    }

    public function bundles(Request $request): Response
    {
        $admin = $this->admin($request);

        return Inertia::render('AdminOnboarding', StudioLayout::for($admin, 'wizard-bundles') + [
            'records' => WizardBundle::withCount('steps')->orderBy('name')->paginate(20)
                ->through(fn (WizardBundle $bundle) => $bundle->only(['id', 'name', 'steps_count']) + [
                    'url' => route('filament.admin.studio.bundles.save', $bundle),
                    'stepsUrl' => route('filament.admin.studio.wizard', ['bundle' => $bundle->id]),
                ]),
            'saveUrl' => route('filament.admin.studio.bundles.save'),
            'sections' => $this->sections(),
        ]);
    }

    public function saveBundle(Request $request, ?WizardBundle $bundle = null): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('wizard_bundles')->ignore($bundle?->id)]]);
        $bundle ??= new WizardBundle;
        $bundle->fill($data)->save();

        return $this->done(__('Guide bundle saved.'));
    }

    public function removeBundle(Request $request, WizardBundle $bundle): RedirectResponse
    {
        $this->admin($request);
        $bundle->delete();

        return $this->done(__('Guide bundle deleted.'));
    }

    public function steps(Request $request): Response
    {
        $admin = $this->admin($request);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:120'], 'phase' => ['nullable', Rule::in(WizardStep::PHASES)],
            'server' => ['nullable', 'integer', 'min:1'], 'bundle' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($data['search'] ?? '');
        $records = WizardStep::with(['mediaServer:id,name', 'bundle:id,name'])
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->when(isset($data['phase']), fn ($query) => $query->where('phase', $data['phase']))
            ->when(isset($data['server']), fn ($query) => $query->where('media_server_id', $data['server']))
            ->when(isset($data['bundle']), fn ($query) => $query->where('wizard_bundle_id', $data['bundle']))
            ->orderBy('position')->orderBy('id')->paginate(20)->withQueryString();

        return Inertia::render('AdminOnboarding', StudioLayout::for($admin, 'wizard') + [
            'records' => $records->through(fn (WizardStep $step) => $step->only(['id', 'title', 'body', 'phase', 'media_server_id', 'wizard_bundle_id', 'button_label', 'button_url']) + [
                'server' => $step->mediaServer?->name, 'bundle' => $step->bundle?->name,
                'url' => route('filament.admin.studio.wizard.save', $step),
                'moveUrl' => route('filament.admin.studio.wizard.move', $step),
            ]),
            'filters' => ['search' => $search, 'phase' => $data['phase'] ?? '', 'server' => (int) ($data['server'] ?? 0) ?: '', 'bundle' => (int) ($data['bundle'] ?? 0) ?: ''],
            'servers' => MediaServer::orderBy('name')->get(['id', 'name']),
            'bundles' => WizardBundle::orderBy('name')->get(['id', 'name']),
            'saveUrl' => route('filament.admin.studio.wizard.save'),
            'presetUrl' => route('filament.admin.studio.wizard.preset'),
            'sections' => $this->sections(),
        ]);
    }

    public function saveStep(Request $request, ?WizardStep $step = null): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'phase' => ['required', Rule::in(WizardStep::PHASES)],
            'media_server_id' => ['nullable', 'integer', 'exists:media_servers,id'],
            'wizard_bundle_id' => ['nullable', 'integer', 'exists:wizard_bundles,id'],
            'body' => ['nullable', 'string', 'max:5000'], 'button_label' => ['nullable', 'string', 'max:60'],
            'button_url' => ['nullable', 'required_with:button_label', 'url:http,https', 'max:500'],
        ]);
        $editing = $step !== null;
        $step ??= new WizardStep(['position' => (int) WizardStep::max('position') + 1]);
        $step->fill($data)->save();
        Audit::log($editing ? 'wizard.step_updated' : 'wizard.step_created', $step, ['title' => $step->title]);

        return $this->done(__('Guide step saved.'));
    }

    public function removeStep(Request $request, WizardStep $step): RedirectResponse
    {
        $this->admin($request);
        $step->delete();
        Audit::log('wizard.step_deleted', null, ['title' => $step->title]);

        return $this->done(__('Guide step deleted.'));
    }

    public function moveStep(Request $request, WizardStep $step): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $changed = DB::transaction(function () use ($step, $data): bool {
            $steps = WizardStep::where('phase', $step->phase)->where('wizard_bundle_id', $step->wizard_bundle_id)
                ->orderBy('position')->orderBy('id')->lockForUpdate()->get(['id', 'position']);
            $from = $steps->search(fn (WizardStep $row) => $row->id === $step->id);
            if ($from === false) {
                return false;
            }
            $to = $from + ($data['direction'] === 'up' ? -1 : 1);
            if (! $steps->has($to)) {
                return false;
            }
            [$steps[$from], $steps[$to]] = [$steps[$to], $steps[$from]];
            foreach ($steps as $position => $row) {
                if ($row->position !== $position + 1) {
                    $row->update(['position' => $position + 1]);
                }
            }

            return true;
        });

        return $this->done($changed ? __('Step order updated.') : __('This step is already at the end of its group in that direction.'));
    }

    public function preset(Request $request): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'server' => ['required', 'integer', 'exists:media_servers,id'],
            'bundle' => ['nullable', 'integer', 'exists:wizard_bundles,id'],
        ]);
        $server = MediaServer::findOrFail($data['server']);
        DB::transaction(function () use ($server, $data): void {
            $position = (int) WizardStep::max('position');
            foreach (WizardSteps::preset($server->type, $server) as $step) {
                WizardStep::create($step + ['media_server_id' => $server->id, 'wizard_bundle_id' => $data['bundle'] ?? null, 'position' => ++$position]);
            }
            Audit::log('wizard.preset_added', $server, ['server' => $server->name]);
        });

        return $this->done(__('Ready-made steps added.'));
    }

    private function admin(Request $request, string $permission = Permission::SETTINGS): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::can($admin, $permission), 403);

        return $admin;
    }

    private function sections(): array
    {
        return [
            ['page' => 'member-groups', 'label' => __('Member groups'), 'url' => route('filament.admin.studio.groups')],
            ['page' => 'wizard', 'label' => __('Guide steps'), 'url' => route('filament.admin.studio.wizard')],
            ['page' => 'wizard-bundles', 'label' => __('Guide bundles'), 'url' => route('filament.admin.studio.bundles')],
        ];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('notice', $message);

        return back(303);
    }
}
