<?php

namespace App\Security;

use App\Models\AuditLog;
use App\Models\EnforcementAction;
use App\Models\KnownDevice;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the Security Center shows: real numbers from Clubarr's own data,
 * with IP addresses masked unless an admin with security.manage reveals
 * them (which is audited).
 */
final class SecurityCenter
{
    public function __construct(private bool $reveal = false) {}

    public static function revealing(bool $reveal): self
    {
        return new self($reveal || app(SiteSettings::class)->get('security_mask_ips') === '0');
    }

    public function ip(?string $ip): ?string
    {
        return $this->reveal ? $ip : Network::mask($ip);
    }

    /** @return array<string, int> */
    public function kpis(): array
    {
        $active = [SecurityEvent::OPEN, SecurityEvent::ACKNOWLEDGED];

        return [
            'openEvents' => SecurityEvent::query()->whereIn('status', $active)->count(),
            'violations7d' => SecurityEvent::query()->where('type', 'violation')->where('last_seen_at', '>=', now()->subDays(7))->count(),
            'sharingCases' => SecurityEvent::query()->where('type', 'sharing')->whereIn('status', $active)->count(),
            'highRisk' => count(array_filter(Cache::get(SharingDetector::RISK_CACHE, []), fn ($r) => (int) ($r['score'] ?? 0) >= SharingDetector::settings()['threshold'])),
            'suspended' => EnforcementAction::query()->where('action', 'suspend')->where('status', EnforcementAction::DONE)->whereNull('reverted_at')->where('until', '>', now())->whereNotNull('user_id')->distinct()->count('user_id'),
            'disabledMembers' => User::query()->where('is_admin', false)->whereNotNull('disabled_at')->count(),
            'awaitingApproval' => EnforcementAction::query()->where('status', EnforcementAction::AWAITING)->count(),
            'newDevices7d' => MemberDevice::query()->where('first_seen_at', '>=', now()->subDays(7))->count(),
            'failedSignIns24h' => AuditLog::query()->where('action', 'auth.failed')->where('created_at', '>=', now()->subDay())->count(),
            'activeStreams' => PlaySession::query()->where('source', PlaySession::SOURCE_LIVE)->whereNull('ended_at')->where('last_seen_at', '>=', now()->subMinutes(5))->count(),
            'webSessions' => DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', now()->subHours(2)->getTimestamp())->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function event(SecurityEvent $event): array
    {
        return ['id' => $event->id, 'type' => $event->type, 'rule' => $event->rule, 'severity' => $event->severity, 'risk' => $event->risk, 'status' => $event->status,
            'title' => $event->title, 'count' => $event->count, 'first' => $event->first_seen_at->toIso8601String(), 'last' => $event->last_seen_at->toIso8601String(),
            'member' => $event->user ? ['id' => $event->user->id, 'name' => $event->user->name] : null, 'policy' => $event->policy?->name, 'note' => $event->note,
            'handledAt' => $event->handled_at?->toIso8601String(), 'needsReview' => (bool) ($event->details['needs_review'] ?? false),
            'signals' => $event->details['signals'] ?? null, 'message' => $event->details['message'] ?? null, 'mode' => $event->details['mode'] ?? null,
            'sessions' => $event->details['sessions'] ?? null];
    }

    /** @return array<string, mixed> */
    public function action(EnforcementAction $action): array
    {
        return ['id' => $action->id, 'action' => $action->action, 'status' => $action->status, 'reason' => $action->reason, 'at' => $action->created_at?->toIso8601String(),
            'until' => $action->until?->toIso8601String(), 'reverted' => $action->reverted_at?->toIso8601String(), 'member' => $action->user ? ['id' => $action->user->id, 'name' => $action->user->name] : null,
            'eventId' => $action->security_event_id];
    }

    /** @return array<string, mixed> one member: the rules that apply, risk, devices, sessions and history */
    public function member(User $user, PolicyEngine $engine): array
    {
        $servers = $user->serverAccounts()->with('mediaServer')->get()->map(fn ($a) => $a->mediaServer)->filter()->unique('id')->values();
        $rules = fn (?int $server) => collect($engine->effective($user, $server)['rules'])->map(fn (array $r, string $key) => ['rule' => $key, 'label' => __(Rules::labels()[$key] ?? $key),
            'value' => $r['value'], 'policy' => $r['policy']->name, 'policyId' => $r['policy']->id, 'scope' => $r['policy']->scope, 'mode' => $r['policy']->mode, 'dryRun' => $r['policy']->dry_run])->values()->all();

        return [
            'member' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'disabled' => $user->disabled_at?->toIso8601String(), 'admin' => (bool) $user->is_admin,
                'membership' => PolicyEngine::membership($user), 'groups' => $user->groups()->pluck('name')->all()],
            'rules' => ['all' => $rules(null), 'servers' => $servers->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value, 'rules' => $rules($s->id)])->all()],
            'risk' => SharingDetector::risk($user),
            'riskObservedAt' => Cache::get(SharingDetector::RISK_CACHE, [])[$user->id]['at'] ?? null,
            'devices' => MemberDevice::query()->with('mediaServer:id,name')->where('user_id', $user->id)->orderByDesc('last_seen_at')->limit(100)->get()->map(fn (MemberDevice $d) => [
                'id' => $d->id, 'name' => $d->name, 'client' => $d->client, 'platform' => $d->platform, 'server' => $d->mediaServer->name ?? null, 'ip' => $this->ip($d->last_ip),
                'country' => $d->last_country, 'trusted' => $d->trusted, 'blocked' => $d->blocked, 'plays' => $d->plays, 'first' => $d->first_seen_at->toIso8601String(), 'last' => $d->last_seen_at->toIso8601String(),
            ])->all(),
            'browsers' => KnownDevice::query()->where('user_id', $user->id)->orderByDesc('last_used_at')->get()->map(fn (KnownDevice $d) => ['id' => $d->id, 'name' => $d->name, 'last' => $d->last_used_at?->toIso8601String()])->all(),
            'sessions' => self::webSessions($user, $this),
            'streams' => PlaySession::query()->with('mediaServer:id,name')->where('user_id', $user->id)->where('source', PlaySession::SOURCE_LIVE)->latest('started_at')->limit(50)->get()->map(fn (PlaySession $p) => [
                'id' => $p->id, 'title' => $p->title, 'server' => $p->mediaServer->name ?? null, 'device' => $p->device, 'client' => $p->client, 'ip' => $this->ip($p->ip), 'local' => $p->local,
                'country' => $p->country, 'decision' => $p->decision, 'started' => $p->started_at->toIso8601String(), 'live' => $p->ended_at === null && $p->last_seen_at->gt(now()->subMinutes(5)),
            ])->all(),
            'events' => SecurityEvent::query()->with(['user', 'policy'])->where('user_id', $user->id)->latest('last_seen_at')->limit(50)->get()->map(fn ($e) => $this->event($e))->all(),
            'actions' => EnforcementAction::query()->with('user')->where('user_id', $user->id)->latest('id')->limit(50)->get()->map(fn ($a) => $this->action($a))->all(),
            'revealed' => $this->reveal,
        ];
    }

    /** @return list<array<string, mixed>> the member's signed-in browsers (database sessions), without their contents */
    public static function webSessions(User $user, self $view): array
    {
        return DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(50)->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => ['id' => hash('sha256', (string) $s->id), 'ip' => $view->ip($s->ip_address), 'agent' => mb_substr((string) $s->user_agent, 0, 160),
                'last' => Carbon::createFromTimestamp((int) $s->last_activity)->toIso8601String(), 'current' => $s->id === session()->getId()])->values()->all();
    }

    /** Ends one of the member's browser sessions, found by the hash shown (the session id itself never leaves the server). */
    public static function endWebSession(User $user, string $hash): bool
    {
        foreach (DB::table('sessions')->where('user_id', $user->id)->pluck('id') as $id) {
            if (hash_equals(hash('sha256', (string) $id), $hash)) {
                return DB::table('sessions')->where('id', $id)->delete() === 1;
            }
        }

        return false;
    }
}
