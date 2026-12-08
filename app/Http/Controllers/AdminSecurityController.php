<?php

namespace App\Http\Controllers;

use App\Models\AccessPolicy;
use App\Models\EnforcementAction;
use App\Models\KnownDevice;
use App\Models\MemberDevice;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Security\Enforcer;
use App\Security\Geo;
use App\Security\PersonalData;
use App\Security\PolicyEngine;
use App\Security\SecurityCenter;
use App\Security\SharingDetector;
use App\Services\Audit;
use App\Services\MemberAdmin;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** The Security Center (security.manage): events, cases, enforcement history, members' devices and sessions, settings. */
final class AdminSecurityController
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(['open', 'acknowledged', 'resolved', 'dismissed', 'active'])], 'type' => ['nullable', Rule::in(['violation', 'sharing', 'device', 'login'])],
            'severity' => ['nullable', Rule::in(['info', 'warning', 'critical'])], 'q' => ['nullable', 'string', 'max:100']]);
        $status = $filters['status'] ?? 'active';
        $view = new SecurityCenter;
        $events = SecurityEvent::query()->with(['user', 'policy'])
            ->when($status === 'active', fn ($q) => $q->whereIn('status', [SecurityEvent::OPEN, SecurityEvent::ACKNOWLEDGED]), fn ($q) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))->when($filters['severity'] ?? null, fn ($q, $s) => $q->where('severity', $s))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%'))))
            ->orderByDesc('risk')->latest('last_seen_at')->paginate(30)->withQueryString();
        $risk = collect((array) Cache::get(SharingDetector::RISK_CACHE, []))->sortByDesc('score')->take(10);
        $names = User::query()->whereIn('id', $risk->keys())->pluck('name', 'id');

        return Inertia::render('AdminSecurity', $this->layout($request, 'security') + [
            'filters' => ['status' => $status] + $filters,
            'kpis' => $view->kpis(),
            'events' => $events->through(fn (SecurityEvent $e) => $view->event($e) + ['urls' => $this->eventUrls($e)]),
            'awaiting' => EnforcementAction::query()->with('user')->where('status', EnforcementAction::AWAITING)->latest('id')->limit(50)->get()
                ->map(fn ($a) => $view->action($a) + ['memberUrl' => $a->user_id ? route('filament.admin.studio.security.member', $a->user_id) : null, 'approveUrl' => in_array($a->action, ['suspend', 'revoke'], true) ? route('filament.admin.studio.security.actions.decide', [$a, 'approve']) : null,
                    'declineUrl' => route('filament.admin.studio.security.actions.decide', [$a, 'decline'])]),
            'risk' => $risk->map(fn ($r, $id) => ['member' => ['id' => $id, 'name' => $names[$id] ?? '?'], 'score' => $r['score'], 'signals' => count($r['signals']), 'observedAt' => $r['at'] ?? null,
                'url' => route('filament.admin.studio.security.member', $id)])->values(),
            'widgets' => collect(app(Extensions::class)->securityWidgets())->map(function (array $w, string $key) {
                try {
                    return ['key' => $key, 'label' => $w['label'], 'data' => (array) ($w['data'])(), 'error' => null];
                } catch (Throwable) {
                    return ['key' => $key, 'label' => $w['label'], 'data' => null, 'error' => __('This card could not load.')];
                }
            })->values(),
        ]);
    }

    public function history(Request $request): Response
    {
        $view = new SecurityCenter;
        $action = $request->validate(['action' => ['nullable', 'string', 'max:40'], 'status' => ['nullable', 'string', 'max:16']]);

        return Inertia::render('AdminSecurityHistory', $this->layout($request, 'security') + [
            'filters' => $action,
            'actions' => EnforcementAction::query()->with('user')->when($action['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
                ->when($action['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(50)->withQueryString()->through(fn ($a) => $view->action($a)),
        ]);
    }

    /** One member: the rules that apply, risk, devices, sessions and history. IPs masked unless revealed (audited). */
    public function member(Request $request, User $member, PolicyEngine $engine): Response
    {
        $this->mayHandle($request, $member);
        $reveal = $request->boolean('reveal');
        if ($reveal) {
            Audit::log('security.ip_revealed', $member);
        }

        return Inertia::render('AdminSecurityMember', $this->layout($request, 'security') + SecurityCenter::revealing($reveal)->member($member, $engine) + [
            'memberUrls' => ['self' => route('filament.admin.studio.security.member', $member), 'reveal' => route('filament.admin.studio.security.member', [$member, 'reveal' => 1]),
                'sanction' => route('filament.admin.studio.security.member.sanction', $member), 'signOut' => route('filament.admin.studio.security.member.sign-out', $member),
                'export' => route('filament.admin.studio.security.member.export', $member), 'forget' => route('filament.admin.studio.security.member.forget', $member),
                'device' => route('filament.admin.studio.security.device', ['device' => '__id__', 'op' => '__op__']),
                'session' => route('filament.admin.studio.security.member.session', $member),
                'admin' => route('filament.admin.studio.members.detail', $member)],
            'geo' => Geo::enabled(),
        ]);
    }

    public function decideEvent(Request $request, SecurityEvent $event, string $status): RedirectResponse
    {
        abort_unless(in_array($status, [SecurityEvent::ACKNOWLEDGED, SecurityEvent::RESOLVED, SecurityEvent::DISMISSED, SecurityEvent::OPEN], true), 404);
        $this->mayHandleIfAdmin($request, $event->user); // e.g. an admin's sign-in lock: not for custom-role staff to dismiss
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $event->forceFill(['status' => $status, 'handled_by' => $request->user()->id, 'handled_at' => now(), 'note' => $note ?? $event->note])->save();
        Audit::log('security.event_'.$status, $event->user, ['event' => $event->id, 'note' => $note]);

        return back()->with('success', __('Saved.'));
    }

    /** Approves (runs) or declines a held suspension/revocation, or closes a review step. */
    public function decideAction(Request $request, EnforcementAction $action, string $decision, Enforcer $enforcer): RedirectResponse
    {
        abort_unless(in_array($decision, ['approve', 'decline'], true) && $action->status === EnforcementAction::AWAITING, 404);
        $this->mayHandleIfAdmin($request, $action->user);
        if ($decision === 'decline') {
            $action->forceFill(['status' => EnforcementAction::DECLINED, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
            Audit::log('security.action_declined', $action->user, ['action' => $action->action, 'id' => $action->id]);

            return back()->with('success', __('Declined. Nothing was done.'));
        }
        abort_unless(in_array($action->action, ['suspend', 'revoke'], true) && $action->user !== null, 422);
        $done = $enforcer->sanction($action->action, $action->user, $action->access_policy_id ? AccessPolicy::query()->find($action->access_policy_id) : null, $action->event, now(), $action, $request->user());

        return back()->with('success', $done->status === EnforcementAction::DONE ? __('Done: :reason', ['reason' => $done->reason]) : __('Not done: :reason', ['reason' => $done->reason]));
    }

    /** An admin's own decision: suspend (hours), revoke, or reactivate a member. */
    public function sanction(Request $request, User $member, Enforcer $enforcer): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['suspend', 'revoke', 'reactivate'])], 'hours' => ['nullable', 'integer', 'min:1', 'max:8760'], 'reason' => ['nullable', 'string', 'max:300']]);
        abort_if($member->is_admin, 422, __('Admins are not sanctioned here.'));
        if ($data['action'] === 'reactivate') {
            app(MemberAdmin::class)->enable($member);
            EnforcementAction::query()->where('user_id', $member->id)->where('action', 'suspend')->where('status', EnforcementAction::DONE)->whereNull('reverted_at')->update(['reverted_at' => now()]);
            EnforcementAction::query()->create(['user_id' => $member->id, 'action' => 'reactivate', 'status' => EnforcementAction::DONE, 'reason' => $data['reason'] ?? __('By an admin.'), 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            Audit::log('security.reactivated', $member, ['by' => 'admin']);

            return back()->with('success', __(':name can watch again.', ['name' => $member->name]));
        }
        $policy = new AccessPolicy(['name' => __('Admin decision'), 'actions' => ['suspend_hours' => (int) ($data['hours'] ?? 24)]]);
        // An unsaved policy carries the hours the admin chose; nothing is stored for it.
        $done = $enforcer->sanction($data['action'], $member, $policy, null, now(), null, $request->user());
        if ($done->status === EnforcementAction::DONE && ($data['reason'] ?? '') !== '') {
            $done->forceFill(['reason' => mb_substr($data['reason'].' — '.$done->reason, 0, 300)])->save();
        }

        return back()->with('success', $done->status === EnforcementAction::DONE ? __('Done.') : __('Not done: :reason', ['reason' => $done->reason]));
    }

    public function device(Request $request, MemberDevice $device, string $op): RedirectResponse
    {
        $this->mayHandle($request, $device->user);
        abort_unless(in_array($op, ['trust', 'untrust', 'block', 'unblock', 'forget'], true), 404);
        if ($op === 'forget') {
            $device->delete();
        } else {
            $device->forceFill(match ($op) {
                'trust' => ['trusted' => true, 'blocked' => false], 'untrust' => ['trusted' => false], 'block' => ['blocked' => true, 'trusted' => false], default => ['blocked' => false]
            })->save();
        }
        Audit::log('security.device_'.$op, $device->user, ['device' => $device->name ?? $device->client]);

        return back()->with('success', __('Saved.'));
    }

    public function endSession(Request $request, User $member): RedirectResponse
    {
        $this->mayHandle($request, $member);
        $hash = $request->validate(['id' => ['required', 'string', 'size:64']])['id'];
        if (! SecurityCenter::endWebSession($member, $hash)) {
            throw ValidationException::withMessages(['id' => __('That browser session is no longer available.')]);
        }
        Audit::log('security.session_ended', $member);

        return back()->with('success', __('Signed out on that browser.'));
    }

    public function signOutEverywhere(Request $request, User $member): RedirectResponse
    {
        $this->mayHandle($request, $member);
        DB::table('sessions')->where('user_id', $member->id)->delete();
        $member->forceFill(['remember_token' => null])->save();
        KnownDevice::query()->where('user_id', $member->id)->delete();
        Audit::log('security.signed_out_everywhere', $member);

        return back()->with('success', __(':name is signed out everywhere.', ['name' => $member->name]));
    }

    public function export(Request $request, User $member): JsonResponse
    {
        $this->mayHandle($request, $member);
        Audit::log('security.data_exported', $member, ['by' => 'admin']);

        return response()->json(PersonalData::export($member), 200, ['Content-Disposition' => 'attachment; filename="clubarr-data-'.$member->id.'.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Forgets the member's security data: devices, IPs and locations of plays, security events and enforcement history. */
    public function forget(Request $request, User $member): RedirectResponse
    {
        $this->mayHandle($request, $member);
        PersonalData::forgetSecurityData($member);
        Audit::log('security.data_forgotten', $member);

        return back()->with('success', __('Security data for :name was deleted.', ['name' => $member->name]));
    }

    public function settings(Request $request): Response
    {
        $s = app(SiteSettings::class);

        return Inertia::render('AdminSecuritySettings', $this->layout($request, 'security') + [
            'settings' => ['geo' => Geo::enabled(), 'geoRows' => Geo::rows(), 'autoSanctions' => $s->get('security_auto_sanctions') === '1', 'maskIps' => $s->get('security_mask_ips') !== '0',
                'ipDays' => (int) $s->get('security_ip_retention_days'), 'deviceDays' => (int) $s->get('security_device_retention_days'), 'eventDays' => (int) $s->get('security_event_retention_days'),
                'sharing' => SharingDetector::settings()],
            'saveUrl' => route('filament.admin.studio.security.settings.save'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $d = $request->validate(['geo' => ['required', 'boolean'], 'autoSanctions' => ['required', 'boolean'], 'maskIps' => ['required', 'boolean'],
            'ipDays' => ['required', 'integer', 'min:1', 'max:3650'], 'deviceDays' => ['required', 'integer', 'min:1', 'max:3650'], 'eventDays' => ['required', 'integer', 'min:1', 'max:3650'],
            'sharing' => ['required', 'array'], 'sharing.*' => ['integer', 'min:0', 'max:100000']]);
        if ($d['geo'] && Geo::rows() === 0) {
            throw ValidationException::withMessages(['geo' => __('Import a country file first (clubarr:geo-import); see the Security docs.')]);
        }
        $s = app(SiteSettings::class);
        $before = $s->get('security_auto_sanctions');
        $s->set(['security_geo' => $d['geo'] ? '1' : '0', 'security_auto_sanctions' => $d['autoSanctions'] ? '1' : '0', 'security_mask_ips' => $d['maskIps'] ? '1' : '0',
            'security_ip_retention_days' => (string) $d['ipDays'], 'security_device_retention_days' => (string) $d['deviceDays'], 'security_event_retention_days' => (string) $d['eventDays'],
            'security_sharing' => json_encode(array_intersect_key(array_map('intval', $d['sharing']), SharingDetector::settings()))]);
        Audit::log('security.settings_saved', null, ['auto_sanctions' => $d['autoSanctions'], 'geo' => $d['geo'], 'changed_sanctions' => $before !== ($d['autoSanctions'] ? '1' : '0')]);

        return back()->with('success', __('Security settings saved.'));
    }

    /** Staff given security.manage in a custom role handle members, not admins: only full admins handle other admins. */
    private function mayHandle(Request $request, ?User $member): void
    {
        abort_if($member === null || ($member->is_admin && ! AdminRole::full($request->user())), 404);
    }

    /** Like mayHandle, for items that may have no member (system-wide events). */
    private function mayHandleIfAdmin(Request $request, ?User $member): void
    {
        abort_if($member !== null && $member->is_admin && ! AdminRole::full($request->user()), 404);
    }

    /** @return array<string, ?string> */
    private function eventUrls(SecurityEvent $e): array
    {
        $to = fn (string $s) => route('filament.admin.studio.security.events.decide', [$e, $s]);

        return ['acknowledge' => $e->status === SecurityEvent::OPEN ? $to(SecurityEvent::ACKNOWLEDGED) : null, 'resolve' => $e->isActive() ? $to(SecurityEvent::RESOLVED) : null,
            'dismiss' => $e->isActive() ? $to(SecurityEvent::DISMISSED) : null, 'reopen' => $e->isActive() ? null : $to(SecurityEvent::OPEN),
            'member' => $e->user_id ? route('filament.admin.studio.security.member', $e->user_id) : null];
    }

    /** @return array<string, mixed> */
    private function layout(Request $request, string $current): array
    {
        $layout = StudioLayout::for($request->user(), $current);
        $layout['urls'] += ['security' => route('filament.admin.studio.security'), 'securityHistory' => route('filament.admin.studio.security.history'),
            'policies' => route('filament.admin.studio.security.policies'), 'securitySettings' => route('filament.admin.studio.security.settings')];

        return $layout;
    }
}
