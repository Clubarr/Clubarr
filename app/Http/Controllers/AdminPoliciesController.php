<?php

namespace App\Http\Controllers;

use App\Models\AccessPolicy;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\PlaySession;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Security\Rules;
use App\Security\StreamingLimits;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Access policies (security.manage). New ones start in monitor mode; sanctions are opt-in per policy and globally. */
final class AdminPoliciesController
{
    public function index(Request $request): Response
    {
        return Inertia::render('AdminPolicies', $this->layout($request) + [
            'policies' => AccessPolicy::query()->orderByDesc('enabled')->orderBy('scope')->orderByDesc('priority')->get()->map(fn (AccessPolicy $p) => $this->row($p)),
            'catalogue' => $this->catalogue(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $policy = AccessPolicy::query()->create($this->validated($request) + ['created_by' => $request->user()->id]);
        Audit::log('security.policy_created', null, ['policy' => $policy->name, 'mode' => $policy->mode]);

        return back()->with('success', __('Policy saved. It starts by watching only (monitor mode).'));
    }

    public function update(Request $request, AccessPolicy $policy): RedirectResponse
    {
        $data = $this->validated($request, $policy);
        $was = $policy->only(['mode', 'enabled', 'dry_run']);
        $policy->update($data);
        Audit::log('security.policy_updated', null, ['policy' => $policy->name, 'from' => $was, 'to' => $policy->only(['mode', 'enabled', 'dry_run'])]);

        return back()->with('success', __('Policy saved.'));
    }

    public function toggle(Request $request, AccessPolicy $policy): RedirectResponse
    {
        $policy->update(['enabled' => ! $policy->enabled]);
        Audit::log('security.policy_'.($policy->enabled ? 'enabled' : 'disabled'), null, ['policy' => $policy->name]);

        return back()->with('success', $policy->enabled ? __('Policy on.') : __('Policy off.'));
    }

    public function destroy(AccessPolicy $policy): RedirectResponse
    {
        $policy->delete();
        Audit::log('security.policy_deleted', null, ['policy' => $policy->name]);

        return back()->with('success', __('Policy deleted. Its events and history are kept.'));
    }

    /** Jellyfin and Emby: set the transcode, Direct Stream and bitrate rules on members' server users now. */
    public function applyLimits(StreamingLimits $limits): RedirectResponse
    {
        $result = $limits->applyAll();
        Audit::log('security.limits_pushed', null, ['members' => $result['members'], 'failed' => count($result['failed'])]);

        return back()->with('success', __('Applied for :count members.', ['count' => $result['members']]).($result['failed'] === [] ? '' : ' '.__('Failed: :list', ['list' => implode('; ', array_slice($result['failed'], 0, 5))])));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?AccessPolicy $policy = null): array
    {
        $actions = array_merge(AccessPolicy::ACTIONS, array_keys(app(Extensions::class)->enforcementActions()));
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in([AccessPolicy::MONITOR, AccessPolicy::ENFORCE])],
            'dry_run' => ['required', 'boolean'],
            'scope' => ['required', Rule::in(AccessPolicy::SCOPES)],
            'scope_id' => ['nullable', 'integer'],
            'scope_value' => ['nullable', Rule::in(['timed', 'unlimited'])],
            'priority' => ['required', 'integer', 'min:-1000', 'max:1000'],
            'rules' => ['required', 'array'],
            'exempt_user_ids' => ['nullable', 'array', 'max:500'], 'exempt_user_ids.*' => ['integer', Rule::exists('users', 'id')],
            'actions' => ['required', 'array'],
            'actions.ladder' => ['required', 'array', 'min:1', 'max:10'],
            'actions.ladder.*.at' => ['required', 'integer', 'min:1', 'max:100'],
            'actions.ladder.*.do' => ['required', 'array', 'min:1', 'max:8'], 'actions.ladder.*.do.*' => ['string', Rule::in($actions)],
            'actions.grace_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'actions.cooldown_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'actions.suspend_hours' => ['required', 'integer', 'min:1', 'max:8760'],
            'actions.allow_sanctions' => ['required', 'boolean'],
            'actions.approval' => ['required', 'boolean'],
        ]);
        [$rules, $errors] = Rules::clean($d['rules']);
        $scopeOk = match ($d['scope']) {
            'global' => true,
            'server' => MediaServer::query()->whereKey($d['scope_id'] ?? 0)->exists(),
            'group' => MemberGroup::query()->whereKey($d['scope_id'] ?? 0)->exists(),
            'member' => User::query()->whereKey($d['scope_id'] ?? 0)->where('is_admin', false)->exists(),
            'membership' => ($d['scope_value'] ?? null) !== null,
            default => false,
        };
        if (! $scopeOk) {
            $errors[] = __('Choose what the policy covers.');
        }
        if ($rules === []) {
            $errors[] = __('Set at least one rule.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['rules' => $errors]);
        }
        // A brand-new policy only watches, whatever was sent: switching to enforce is a separate, deliberate edit.
        $mode = $policy === null ? AccessPolicy::MONITOR : $d['mode'];
        $ladder = collect((array) $d['actions']['ladder'])->map(fn ($s) => ['at' => (int) $s['at'], 'do' => array_values(array_unique($s['do']))])->sortBy('at')->unique('at')->values()->all();

        return ['name' => $d['name'], 'enabled' => $d['enabled'], 'mode' => $mode, 'dry_run' => $d['dry_run'], 'scope' => $d['scope'],
            'scope_id' => in_array($d['scope'], ['server', 'group', 'member'], true) ? (int) $d['scope_id'] : null, 'scope_value' => $d['scope'] === 'membership' ? $d['scope_value'] : null,
            'priority' => $d['priority'], 'rules' => $rules, 'exempt_user_ids' => array_values(array_unique(array_map('intval', $d['exempt_user_ids'] ?? []))) ?: null,
            'actions' => ['ladder' => $ladder] + array_map(fn ($v) => is_bool($v) ? $v : (int) $v, array_diff_key($d['actions'], ['ladder' => 1]))];
    }

    /** @return array<string, mixed> */
    private function row(AccessPolicy $p): array
    {
        $target = match ($p->scope) {
            'server' => MediaServer::query()->whereKey($p->scope_id)->value('name'),
            'group' => MemberGroup::query()->whereKey($p->scope_id)->value('name'),
            'member' => User::query()->whereKey($p->scope_id)->value('name'),
            'membership' => $p->scope_value === 'timed' ? __('Members with an end date') : __('Members without an end date'),
            default => __('Everyone'),
        };

        return ['id' => $p->id, 'name' => $p->name, 'enabled' => $p->enabled, 'mode' => $p->mode, 'dryRun' => $p->dry_run, 'scope' => $p->scope, 'scopeId' => $p->scope_id,
            'scopeValue' => $p->scope_value, 'target' => $target, 'priority' => $p->priority, 'rules' => $p->rules, 'actions' => $p->actions + AccessPolicy::defaultActions(),
            'exempt' => User::query()->whereIn('id', (array) $p->exempt_user_ids)->get(['id', 'name'])->all(),
            'urls' => ['update' => route('filament.admin.studio.security.policies.update', $p), 'toggle' => route('filament.admin.studio.security.policies.toggle', $p),
                'delete' => route('filament.admin.studio.security.policies.delete', $p)]];
    }

    /** @return array<string, mixed> */
    private function catalogue(): array
    {
        $plugins = app(Extensions::class)->enforcementActions();

        return [
            'rules' => collect(Rules::labels())->map(fn ($label, $key) => ['key' => $key, 'label' => __($label), 'type' => Rules::CATALOGUE[$key][1] ?? 'plugin'])->values(),
            'enforcement' => Rules::matrix(),
            'actions' => collect(AccessPolicy::ACTIONS)->map(fn ($a) => ['key' => $a, 'sanction' => in_array($a, AccessPolicy::SANCTIONS, true)])
                ->concat(collect($plugins)->map(fn ($p, $k) => ['key' => $k, 'label' => $p['label'], 'sanction' => false])->values())->values(),
            'defaults' => AccessPolicy::defaultActions(),
            'servers' => MediaServer::query()->orderBy('name')->get(['id', 'name', 'type'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value]),
            'groups' => MemberGroup::query()->orderBy('name')->get(['id', 'name']),
            'members' => User::query()->where('is_admin', false)->orderBy('name')->limit(1000)->get(['id', 'name']),
            'libraries' => PlaySession::query()->whereNotNull('library')->distinct()->orderBy('library')->limit(200)->pluck('library'),
            'sanctionsOn' => app(SiteSettings::class)->get('security_auto_sanctions') === '1',
            'timezone' => (string) config('clubarr.timezone', 'UTC'),
            'storeUrl' => route('filament.admin.studio.security.policies.store'),
            'applyLimitsUrl' => route('filament.admin.studio.security.policies.apply-limits'),
        ];
    }

    /** @return array<string, mixed> */
    private function layout(Request $request): array
    {
        $layout = StudioLayout::for($request->user(), 'security');
        $layout['urls'] += ['security' => route('filament.admin.studio.security'), 'securityHistory' => route('filament.admin.studio.security.history'),
            'policies' => route('filament.admin.studio.security.policies'), 'securitySettings' => route('filament.admin.studio.security.settings')];

        return $layout;
    }
}
