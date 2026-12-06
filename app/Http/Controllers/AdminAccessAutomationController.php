<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\MemberGroup;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Audit;
use App\Services\InactivityAutomation;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AdminAccessAutomationController
{
    private const SIGNALS = ['any', 'playback', 'portal'];

    public function show(Request $request, InactivityAutomation $automation, SiteSettings $settings): Response
    {
        $admin = $this->admin($request);
        $template = Waitlist::template();
        $destinations = $template?->mediaServers->modelKeys() ?? [];
        $waiting = WaitlistEntry::whereIn('status', ['waiting', 'review'])->get(['media_server_id', 'delivery_failed_at', 'status', 'queue_key']);
        $servers = MediaServer::withCount([
            'accounts as warned' => fn ($query) => $query->where('status', AccountStatus::Active)
                ->where(fn ($warned) => $warned->whereNotNull('inactive_warned_at')
                    ->orWhereHas('user', fn ($member) => $member->whereNotNull('inactive_warned_at')->whereNull('disabled_at'))),
        ])->orderBy('name')->get()->map(function (MediaServer $server) use ($waiting, $destinations, $automation) {
            $queue = $waiting->filter(fn (WaitlistEntry $entry) => $entry->media_server_id === $server->id
                || ($entry->queue_key === 'shared' && in_array($server->id, $destinations, true)));
            $taken = $server->seatsTaken();
            $held = Waitlist::held($server);

            return [
                'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(), 'taken' => $taken, 'held' => $held,
                'capacity' => $server->capacity, 'warned' => (int) $server->getAttribute('warned'), 'waiting' => $queue->count(),
                'failed' => $queue->whereNotNull('delivery_failed_at')->count(), 'review' => $queue->where('status', 'review')->count(),
                'rules' => $server->inactivity_rules ?? [], 'effective' => $automation->rules($server),
                'status' => match (true) {
                    ! $server->is_enabled => 'disabled',
                    $server->last_error !== null => 'offline',
                    ! in_array($server->id, $destinations, true) => 'no_template',
                    $server->capacity !== null && $taken + $held >= $server->capacity => 'full',
                    default => 'open',
                },
                'saveUrl' => route('filament.admin.studio.automation.server', $server),
            ];
        });
        $member = User::members()->find($request->integer('member'));
        $preview = $request->boolean('preview');

        return Inertia::render('AdminAccessAutomation', StudioLayout::for($admin, 'management') + [
            'servers' => $servers,
            'groups' => MemberGroup::orderBy('name')->get()->map(fn (MemberGroup $group) => [
                'name' => $group->name, 'exempt' => $group->inactivity_exempt, 'url' => route('filament.admin.studio.automation.group', $group),
            ]),
            'member' => $member === null ? null : $this->memberDetails($member),
            'options' => [
                'inactive_days' => (int) $settings->get('inactive_days'), 'inactivity_scope' => $settings->get('inactivity_scope'),
                'inactivity_mode' => $settings->get('inactivity_mode'), 'inactivity_warning_days' => (int) $settings->get('inactivity_warning_days'),
                'inactivity_signal' => $settings->get('inactivity_signal'), 'waitlist_auto_invite' => Waitlist::autoInviteEnabled(),
                'waitlist_per_server' => Waitlist::perServer(), 'waitlist_hold_hours' => Waitlist::hours(), 'waitlist_return_mode' => $settings->get('waitlist_return_mode'),
            ],
            'preview' => $preview,
            'decisions' => $preview ? $this->preview($automation) : [],
            'saveUrl' => route('filament.admin.studio.automation.save'),
            'previewUrl' => route('filament.admin.studio.automation', ['preview' => 1]),
            'waitingUrl' => route('filament.admin.studio.waitlist'),
            'templateUrl' => route('filament.admin.studio.settings', ['tab' => 'waitlist']),
        ]);
    }

    private function preview(InactivityAutomation $automation): array
    {
        $rows = [];
        foreach ($automation->assessments() as ['member' => $member, 'account' => $account, 'result' => $result]) {
            if (in_array($result['state'], ['off', 'active'], true)) {
                continue;
            }
            $rows[] = $result + [
                'id' => $member->id.'-'.($account->id ?? 0), 'name' => $member->name, 'server' => $account?->mediaServer->name,
                'account' => $account?->id,
                'pauseUrl' => route('filament.admin.studio.automation.pause', $member),
                'graceUrl' => route('filament.admin.studio.automation.grace', $member),
                'memberUrl' => route('filament.admin.studio.automation', ['member' => $member->id]),
            ];
            if (count($rows) >= 200) {
                break;
            }
        }

        return $rows;
    }

    private function memberDetails(User $member): array
    {
        return [
            'name' => $member->name, 'exempt' => $member->inactivity_exempt, 'graceUntil' => $member->inactivity_grace_until?->toIso8601String(),
            'graceUrl' => route('filament.admin.studio.automation.grace', $member),
        ];
    }

    public function save(Request $request, SiteSettings $settings): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'inactive_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'inactivity_scope' => ['required', Rule::in(['membership', 'server'])],
            'inactivity_mode' => ['required', Rule::in(['automatic', 'approval', 'preview'])],
            'inactivity_warning_days' => ['required', 'integer', 'min:1', 'max:90'],
            'inactivity_signal' => ['required', Rule::in(self::SIGNALS)],
            'waitlist_auto_invite' => ['required', 'boolean'],
            'waitlist_per_server' => ['required', 'boolean'],
            'waitlist_hold_hours' => ['required', 'integer', Rule::in([24, 48, 72])],
            'waitlist_return_mode' => ['required', Rule::in(['queue', 'priority', 'review'])],
        ]);
        $values = array_map(fn ($value) => is_bool($value) ? ($value ? '1' : '0') : (string) $value, $data);
        $ruleKeys = ['inactive_days', 'inactivity_scope', 'inactivity_warning_days', 'inactivity_signal'];
        $changed = collect($ruleKeys)->contains(fn (string $key) => $settings->get($key) !== $values[$key]);
        $settings->set($values);
        if ($changed) {
            User::members()->whereNotNull('inactive_warned_at')->update(['inactive_warned_at' => null]);
            ServerAccount::whereNotNull('inactive_warned_at')->update(['inactive_warned_at' => null]);
        }
        Audit::log('settings.saved', null, ['keys' => array_keys($data)]);

        return $this->done(__('Automation settings saved.'));
    }

    public function server(Request $request, MediaServer $server): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'warning' => ['nullable', 'integer', 'min:1', 'max:90'],
            'activity' => ['nullable', Rule::in(self::SIGNALS)],
        ]);
        $rules = [
            'days' => isset($data['days']) ? (int) $data['days'] : null,
            'warning' => isset($data['warning']) ? (int) $data['warning'] : null,
            'activity' => $data['activity'] ?? null,
        ];
        if ($server->inactivity_rules !== $rules) {
            $server->forceFill(['inactivity_rules' => $rules])->save();
            $server->accounts()->whereNotNull('inactive_warned_at')->update(['inactive_warned_at' => null]);
        }
        Audit::log('server.inactivity_rules_saved', $server);

        return $this->done(__('Server rule saved.'));
    }

    public function group(Request $request, MemberGroup $group): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate(['exempt' => ['required', 'boolean']]);
        $group->forceFill(['inactivity_exempt' => $data['exempt']])->save();
        Audit::log('group.inactivity_exception_changed', $group, $data);

        return $this->done(__('Group exception saved.'));
    }

    public function grace(Request $request, User $member): RedirectResponse
    {
        $this->admin($request);
        abort_if($member->is_admin, 404);
        $data = $request->validate([
            'account' => ['nullable', 'integer'],
            'days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'exempt' => ['sometimes', 'boolean'],
        ]);
        $target = $this->account($member, $data['account'] ?? null) ?? $member;
        if (array_key_exists('days', $data)) {
            $days = (int) $data['days'];
            $target->forceFill(['inactivity_grace_until' => $days > 0 ? now()->addDays($days) : null, 'inactive_warned_at' => null]);
        }
        if ($target instanceof User && array_key_exists('exempt', $data)) {
            $target->inactivity_exempt = $data['exempt'];
        }
        $target->save();
        Audit::log('member.inactivity_exception_changed', $member, $data);

        return $this->done(__('Inactivity exception saved.'));
    }

    public function pause(Request $request, User $member, InactivityAutomation $automation): RedirectResponse
    {
        $this->admin($request);
        abort_if($member->is_admin, 404);
        $data = $request->validate(['account' => ['nullable', 'integer']]);
        $changed = $automation->pause($member, $this->account($member, $data['account'] ?? null));

        return $this->done($changed ? __('Access paused.') : __('Access could not be paused. Refresh the preview to see the current decision.'));
    }

    private function account(User $member, ?int $id): ?ServerAccount
    {
        return $id === null ? null : $member->serverAccounts()->findOrFail($id);
    }

    private function admin(Request $request, string $permission = Permission::SETTINGS): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && AdminRole::can($user, $permission), 403);

        return $user;
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('notice', $message);

        return back(303);
    }
}
