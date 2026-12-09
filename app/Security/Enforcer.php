<?php

namespace App\Security;

use App\Analytics\ActivityCollector;
use App\Analytics\VerifiedNativeSessions;
use App\Enums\AccountStatus;
use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Contracts\MessagesSessions;
use App\MediaServers\Contracts\ReadsSessions;
use App\MediaServers\Data\SessionData;
use App\Models\AccessPolicy;
use App\Models\AuditLog;
use App\Models\EnforcementAction;
use App\Models\MediaServer;
use App\Models\MemberDevice;
use App\Models\PlaySession;
use App\Models\Plugin;
use App\Models\SecurityEvent;
use App\Models\ServerAccount;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use App\Services\Audit;
use App\Services\MemberAdmin;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use App\Support\MemberNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns broken access rules into security events and, step by step, into
 * the actions the policy names. Built to avoid wrong sanctions:
 * - a new policy only watches (monitor mode); a dry-run records what it would do;
 * - a violation must last the grace period, and a policy acts at most once per cooldown;
 * - each repeat in 30 days climbs one step of the policy's ladder;
 * - suspending or revoking needs the global switch, the policy's own
 *   allow_sanctions, and (unless turned off) an admin's approval;
 * - one suspension per member a day; a run that would sanction more than
 *   MAX_SANCTIONS members holds them all for approval and alerts the admins;
 * - admins and exempt members are never covered.
 * Every step is an enforcement_actions row and an audit entry (which feeds
 * workflows, webhooks and the admin alert channels).
 */
final class Enforcer
{
    public const MAX_SANCTIONS = 5;

    /** @var list<array{user: User, policy: AccessPolicy, event: SecurityEvent, action: string, violation: array<string, mixed>}> */
    private array $sanctions = [];

    public function __construct(private PolicyEngine $engine) {}

    /** @return array{events: int, actions: int} */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        $this->engine->forget();
        $this->sanctions = [];
        $snapshot = ActivityCollector::live();
        $fresh = ActivityCollector::fresh($snapshot);
        $eligible = MediaServer::query()->where('is_enabled', true)->where('monitoring_source', '!=', 'tracearr')->get()->filter(function (MediaServer $server) use ($snapshot, $fresh): bool {
            if ($snapshot['at'] === null && $server->monitoring_since === null && $server->tracearr_server_id === null && $server->monitoring_source === 'auto') {
                return true; // legacy installations before the first snapshot
            }
            $observation = ActivityCollector::observation($server, $snapshot, $fresh);

            return $observation['state'] === 'ok' && $observation['source'] === 'native';
        })->modelKeys();
        $live = PlaySession::query()->where('source', PlaySession::SOURCE_LIVE)->whereNull('ended_at')->whereNotNull('user_id')
            ->whereIn('media_server_id', $eligible)->where('last_seen_at', '>=', $now->copy()->subSeconds(ActivityCollector::interval() * 3))->get();
        if ($snapshot['at'] !== null) {
            $live = app(VerifiedNativeSessions::class)->filter($live, $snapshot);
        }
        $live = $live->groupBy('user_id');
        $users = User::query()->with('groups')->whereIn('id', $live->keys())->where('is_admin', false)->whereNull('disabled_at')->get();
        $events = 0;
        $actions = 0;
        foreach ($users as $user) {
            $sessions = $live[$user->id];
            $actions += $this->blockedDevices($user, $sessions, $now);
            foreach ($this->engine->violations($user, $sessions, $now) as $violation) {
                $events++;
                $actions += $this->handle($user, $violation, $now);
            }
        }
        $actions += $this->applySanctions($now);

        return ['events' => $events, 'actions' => $actions];
    }

    /** @param  array<string, mixed>  $violation */
    private function handle(User $user, array $violation, Carbon $now): int
    {
        /** @var AccessPolicy $policy */
        $policy = $violation['policy'];
        $event = $this->event($user, 'violation', $violation['rule'], $policy, $violation['server_id'], $violation['message'], [
            'rule' => Rules::labels()[$violation['rule']] ?? $violation['rule'], 'message' => $violation['message'], 'policy' => $policy->name, 'mode' => $policy->mode, 'dry_run' => $policy->dry_run,
            'sessions' => collect((array) $violation['sessions'])->map(fn (PlaySession $s) => ['id' => $s->id, 'title' => $s->title, 'device' => $s->device, 'client' => $s->client, 'server' => $s->media_server_id])->all(),
        ], $now);
        $episodeStart = Carbon::parse((string) ($event->details['episode_started_at'] ?? $event->first_seen_at));
        if ($episodeStart->diffInMinutes($now, true) < (int) $policy->action('grace_minutes', 2)) {
            return 0; // not long enough yet: a blip (a client reconnecting) is not a violation
        }
        if (($event->details['acted_episode'] ?? null) === $episodeStart->toIso8601String()) {
            return 0; // this episode was acted on already
        }
        $last = EnforcementAction::query()->where('user_id', $user->id)->where('access_policy_id', $policy->id)->whereNotIn('action', ['record'])
            ->where('status', '!=', EnforcementAction::SKIPPED) // a step that could not be taken does not start a cooldown
            ->where('created_at', '>=', $now->copy()->subMinutes((int) $policy->action('cooldown_minutes', 60)))->exists();
        if ($last) {
            return 0;
        }
        // Repeats of this same problem (rule and server) in 30 days: earlier cases plus this case's episodes. Breaking two rules at once is not two repeats.
        $repeats = (int) SecurityEvent::query()->where('fingerprint', $event->fingerprint)->where('last_seen_at', '>=', $now->copy()->subDays(30))->sum('count');
        $step = collect((array) $policy->action('ladder', []))->filter(fn ($s) => is_array($s) && (int) ($s['at'] ?? 1) <= $repeats)->sortBy('at')->last();
        $event->forceFill(['details' => ['acted_episode' => $episodeStart->toIso8601String(), 'step' => (int) ($step['at'] ?? 1), 'repeats' => (int) $repeats] + (array) $event->details])->save();
        $done = 0;
        foreach ((array) ($step['do'] ?? ['record']) as $action) {
            $done += $this->act((string) $action, $user, $policy, $event, $violation, $now);
        }

        return $done;
    }

    /** @param  array<string, mixed>  $violation */
    private function act(string $action, User $user, AccessPolicy $policy, SecurityEvent $event, array $violation, Carbon $now): int
    {
        $status = $policy->mode !== AccessPolicy::ENFORCE ? EnforcementAction::MONITOR : ($policy->dry_run ? EnforcementAction::DRY_RUN : null);
        if ($status === null && in_array($action, AccessPolicy::SANCTIONS, true)) {
            if (app(SiteSettings::class)->get('security_auto_sanctions') !== '1' || ! $policy->action('allow_sanctions', false)) {
                $this->record($action, EnforcementAction::SKIPPED, $user, $policy, $event, __('Automatic sanctions are off (Settings → Security and the policy).'));

                return 1;
            }
            $this->sanctions[] = compact('user', 'policy', 'event', 'action', 'violation');

            return 0; // decided together at the end of the run (the many-at-once guard)
        }
        if ($status !== null) {
            $this->record($action, $status, $user, $policy, $event, __('Would :action (:mode).', ['action' => str_replace('_', ' ', $action), 'mode' => $status === EnforcementAction::MONITOR ? __('monitor mode') : __('dry-run')]));

            return 1;
        }
        try {
            [$state, $reason, $details] = $this->perform($action, $user, $policy, $event, $violation);
        } catch (Throwable $e) {
            [$state, $reason, $details] = [EnforcementAction::FAILED, mb_substr($e->getMessage(), 0, 300), []];
        }
        $this->record($action, $state, $user, $policy, $event, $reason, $details);

        return 1;
    }

    /**
     * @param  array<string, mixed>  $violation
     * @return array{0: string, 1: string, 2: array<string, mixed>}
     */
    private function perform(string $action, User $user, AccessPolicy $policy, SecurityEvent $event, array $violation): array
    {
        $why = $event->title;
        switch ($action) {
            case 'record':
                return [EnforcementAction::DONE, __('Recorded.'), []];
            case 'warn_member':
                MemberRequests::tell($user, fn () => __('About your streaming'), fn () => __('Your streaming broke a rule of the club: :why. Please keep to the rules, or the club may act.', ['why' => $violation['message']]), MemberNotifications::ACCESS);
                foreach ($violation['sessions'] as $session) {
                    $server = MediaServer::query()->find($session->media_server_id);
                    $driver = $server?->driver();
                    if ($server !== null && $driver instanceof MessagesSessions && $driver instanceof ReadsSessions) {
                        rescue(function () use ($server, $driver, $session, $user, $violation) {
                            $control = $this->verifiedControl($server, $driver, $session, $user);
                            if ($control !== null) {
                                $driver->messageSession($control, (string) app(SiteSettings::class)->get('site_name'), $violation['message']);
                            }
                        }, report: false);
                    }
                }

                return [EnforcementAction::DONE, __('Member told.'), []];
            case 'notify_admins':
                Audit::log('security.admin_notified', $user, ['event' => $event->id, 'title' => $why]);

                return [EnforcementAction::DONE, __('Admins told through the alert channels.'), []];
            case 'stop_stream':
                $stopped = [];
                $cannot = [];
                foreach ($violation['sessions'] as $session) {
                    $server = MediaServer::query()->find($session->media_server_id);
                    $driver = $server?->driver();
                    $control = $server !== null && $driver instanceof ControlsSessions && $driver instanceof ReadsSessions
                        ? $this->verifiedControl($server, $driver, $session, $user) : null;
                    if ($driver instanceof ControlsSessions && $control !== null) {
                        $driver->stopSession($control, $violation['message']);
                        $stopped[] = $session->title;
                    } else {
                        $cannot[] = ($server->name ?? '?').': '.__('this server can\'t stop streams; watched only');
                    }
                }

                return [$stopped === [] ? EnforcementAction::SKIPPED : EnforcementAction::DONE,
                    $stopped === [] ? implode('; ', $cannot) : __('Stopped: :titles', ['titles' => implode(', ', $stopped)]), ['stopped' => $stopped, 'not_possible' => $cannot]];
            case 'require_approval':
                $event->forceFill(['details' => ['needs_review' => true] + (array) $event->details])->save();

                return [EnforcementAction::AWAITING, __('Waiting for an admin to review.'), []];
            default:
                $plugin = app(Extensions::class)->enforcementActions()[$action] ?? null;
                if ($plugin === null) {
                    return [EnforcementAction::SKIPPED, __('Unknown action.'), []];
                }

                return [EnforcementAction::DONE, mb_substr((string) ($plugin['run'])($user, $event, $violation), 0, 300), []];
        }
    }

    /** Only a fresh, unique native playback and active account can authorize a remote control. */
    private function verifiedControl(MediaServer $server, ReadsSessions $driver, PlaySession $play, User $user): ?string
    {
        if (! $server->is_enabled || $server->monitoring_source === 'tracearr' || $play->user_id !== $user->id || $play->control_id === null) {
            return null;
        }
        $matches = collect($driver->sessions())->filter(fn (SessionData $session) => $session->key === $play->session_key);
        $current = $matches->count() === 1 ? $matches->first() : null;
        if ($current === null || $current->userId === null || $current->controlId === '' || $current->controlId !== $play->control_id) {
            return null;
        }
        $accounts = ServerAccount::query()->where('media_server_id', $server->id)->where('remote_id', $current->userId)->get();
        $account = $accounts->count() === 1 ? $accounts->first() : null;
        if ($account === null || $account->remote_id !== $current->userId || $account->user_id !== $user->id || $account->status !== AccountStatus::Active) {
            return null;
        }

        return $current->controlId;
    }

    /** Suspensions and revocations of this run: held for approval when the policy wants it or too many members at once. */
    private function applySanctions(Carbon $now): int
    {
        $members = collect($this->sanctions)->pluck('user.id')->unique();
        $held = $members->count() > self::MAX_SANCTIONS;
        if ($held) {
            Audit::log('security.sweep_held', null, ['members' => $members->count(), 'limit' => self::MAX_SANCTIONS]);
        }
        $count = 0;
        foreach ($this->sanctions as ['user' => $user, 'policy' => $policy, 'event' => $event, 'action' => $action]) {
            $count++;
            if ($held || $policy->action('approval', true)) {
                $this->record($action, EnforcementAction::AWAITING, $user, $policy, $event, $held ? __('Held: more than :n members at once.', ['n' => self::MAX_SANCTIONS]) : __('Waiting for an admin\'s approval.'));

                continue;
            }
            $this->sanction($action, $user, $policy, $event, $now);
        }

        return $count;
    }

    /** Suspends or revokes now (also when an admin approves a held action). */
    public function sanction(string $action, User $user, ?AccessPolicy $policy, ?SecurityEvent $event, Carbon $now, ?EnforcementAction $approved = null, ?User $by = null): EnforcementAction
    {
        // A held action an admin approved is closed whatever happens next, so it never comes back to the queue.
        $close = fn (string $status) => $approved?->forceFill(['status' => $status, 'decided_by' => $by?->id, 'decided_at' => $now])->save();
        $skip = function (string $reason) use ($action, $user, $policy, $event, $close) {
            $close('declined');

            return $this->record($action, EnforcementAction::SKIPPED, $user, $policy, $event, $reason);
        };
        if ($user->is_admin) {
            return $skip(__('Admins are never sanctioned.'));
        }
        $recent = EnforcementAction::query()->where('user_id', $user->id)->where('action', 'suspend')->where('status', EnforcementAction::DONE)->where('created_at', '>=', $now->copy()->subDay())->exists();
        if ($action === 'suspend' && $recent) {
            return $skip(__('Already suspended once in the last 24 hours.'));
        }
        if ($action === 'suspend' && $user->disabled_at !== null) {
            // Someone already disabled them: a suspension here would later "reactivate" what an admin decided.
            return $skip(__('Already disabled; not suspended again.'));
        }
        try {
            $admin = app(MemberAdmin::class);
            // Our own disable entry: the first after this point (MemberAdmin writes it before the slow server calls), never a later admin's.
            $before = (int) AuditLog::query()->max('id');
            $failed = $user->disabled_at === null ? $admin->disable($user) : [];
            $ownDisable = AuditLog::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->where('action', 'member.disabled')->where('id', '>', $before)->min('id');
            if ($action === 'revoke') {
                $user->forceFill(['access_expires_at' => $now])->save();
            }
            DB::table('sessions')->where('user_id', $user->id)->delete(); // signed out of Clubarr everywhere
            $until = $action === 'suspend' ? $now->copy()->addHours(max(1, (int) ($policy?->action('suspend_hours', 24) ?? 24))) : null;
            // Disabled in Clubarr even when a server refused: recorded as done (with its end), so the reactivation still finds it.
            $applied = $user->fresh()?->disabled_at !== null;
            $reason = ($until ? __('Suspended until :time.', ['time' => $until->toDayDateTimeString()]) : __('Access revoked.')).($failed === [] ? '' : ' '.__('Some servers failed: :list', ['list' => implode('; ', $failed)]));
            $row = $this->record($action, $applied ? EnforcementAction::DONE : EnforcementAction::FAILED, $user, $policy, $event, $reason, ['approved' => $approved?->id, 'disable_audit_id' => $ownDisable, 'failed' => $failed], $until, $by);
            Audit::log('security.sanction_applied', $user, ['action' => $action, 'until' => $until?->toIso8601String(), 'policy' => $policy?->name, 'event' => $event?->id], $by?->id);
            $close('approved');

            return $row;
        } catch (Throwable $e) {
            $close('approved');

            return $this->record($action, EnforcementAction::FAILED, $user, $policy, $event, mb_substr($e->getMessage(), 0, 300));
        }
    }

    /** Ends suspensions whose time is up, unless someone suspended the member again by hand since. */
    public function reactivate(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;
        foreach (EnforcementAction::query()->with('user')->where('action', 'suspend')->where('status', EnforcementAction::DONE)->whereNull('reverted_at')->where('until', '<=', $now)->get() as $suspension) {
            $user = $suspension->user;
            $suspension->forceFill(['reverted_at' => $now])->save();
            if ($user === null || $user->disabled_at === null) {
                continue;
            }
            // Any disable after the suspension's own (by an admin, a workflow, inactivity) means it stays as they left it.
            $own = (int) ($suspension->details['disable_audit_id'] ?? 0);
            $byHand = $own === 0 || AuditLog::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->where('action', 'member.disabled')->where('id', '>', $own)->exists();
            if ($byHand || $user->hasAccessExpired()) {
                continue;
            }
            app(MemberAdmin::class)->enable($user);
            $this->record('reactivate', EnforcementAction::DONE, $user, null, $suspension->event, __('Suspension over; access back.'));
            Audit::log('security.reactivated', $user, ['suspension' => $suspension->id]);
            $count++;
        }

        return $count;
    }

    /**
     * A stream on a device the admin blocked is stopped where the server allows it, and always recorded.
     *
     * @param  Collection<int, PlaySession>  $sessions
     */
    private function blockedDevices(User $user, Collection $sessions, Carbon $now): int
    {
        $blocked = MemberDevice::query()->where('user_id', $user->id)->where('blocked', true)->pluck('device_key')->all();
        $count = 0;
        foreach ($sessions as $session) {
            if (! in_array(MemberDevice::keyFor($session->media_server_id, $session->device_id, $session->client, $session->device), $blocked, true)) {
                continue;
            }
            $event = $this->event($user, 'device', 'blocked_device', null, $session->media_server_id, __('Plays on a blocked device (:device)', ['device' => $session->device ?? $session->client ?? '?']),
                ['device' => $session->device, 'client' => $session->client, 'title' => $session->title], $now);
            $acted = (array) ($event->details['acted_sessions'] ?? []);
            if (in_array($session->id, $acted, true)) {
                continue;
            }
            $event->forceFill(['details' => ['acted_sessions' => array_slice([...$acted, $session->id], -50)] + (array) $event->details])->save();
            $server = MediaServer::query()->find($session->media_server_id);
            $driver = $server?->driver();
            if ($server !== null && $driver instanceof ControlsSessions && $driver instanceof ReadsSessions) {
                try {
                    $control = $this->verifiedControl($server, $driver, $session, $user);
                    if ($control !== null) {
                        $driver->stopSession($control, __('This device is blocked.'));
                        $this->record('stop_stream', EnforcementAction::DONE, $user, null, $event, __('Stopped on a blocked device.'));
                    } else {
                        $this->record('stop_stream', EnforcementAction::SKIPPED, $user, null, $event, __('This server can\'t stop streams; watched only.'));
                    }
                } catch (Throwable $e) {
                    $this->record('stop_stream', EnforcementAction::FAILED, $user, null, $event, mb_substr($e->getMessage(), 0, 300));
                }
            } else {
                $this->record('stop_stream', EnforcementAction::SKIPPED, $user, null, $event, __('This server can\'t stop streams; watched only.'));
            }
            $count++;
        }

        return $count;
    }

    /**
     * One event per problem: seen again, it counts up instead of piling up.
     *
     * @param  array<string, mixed>  $details
     */
    public function event(User $user, string $type, string $rule, ?AccessPolicy $policy, ?int $serverId, string $message, array $details, Carbon $now, int $risk = 0, string $severity = 'warning'): SecurityEvent
    {
        $fingerprint = hash('sha256', implode('|', [$type, $user->id, $policy?->id, $rule, $serverId]));
        $event = SecurityEvent::query()->where('fingerprint', $fingerprint)->whereIn('status', [SecurityEvent::OPEN, SecurityEvent::ACKNOWLEDGED])->first();
        // Live violations are seen every minute; sharing and sign-in cases are looked at hourly or rarely, so a new episode needs a longer pause.
        $gap = in_array($type, ['violation', 'device'], true) ? ActivityCollector::interval() * 3 : 6 * 3600;
        if ($event !== null) {
            $again = $event->last_seen_at->getTimestamp() < $now->getTimestamp() - $gap; // a new episode of the same problem
            $event->forceFill(['last_seen_at' => $now, 'risk' => max($event->risk, $risk), 'count' => $event->count + ($again ? 1 : 0),
                'details' => array_merge((array) $event->details, $details, $again ? ['episode_started_at' => $now->toIso8601String(), 'episodes' => (int) ($event->details['episodes'] ?? 1) + 1] : [])])->save();
            $this->tellPlugins($event);

            return $event;
        }
        $event = SecurityEvent::query()->create(['user_id' => $user->id, 'access_policy_id' => $policy?->id, 'media_server_id' => $serverId, 'type' => $type, 'rule' => $rule,
            'severity' => $severity, 'risk' => $risk, 'status' => SecurityEvent::OPEN, 'fingerprint' => $fingerprint, 'title' => mb_substr($user->name.': '.$message, 0, 200),
            'details' => $details + ['episode_started_at' => $now->toIso8601String(), 'episodes' => 1], 'first_seen_at' => $now, 'last_seen_at' => $now]);
        Audit::log(match ($type) {
            'sharing' => 'security.sharing_suspected', 'device' => 'security.blocked_device', default => 'security.violation'
        }, $user,
            ['event' => $event->id, 'rule' => $rule, 'policy' => $policy?->name, 'message' => $message, 'risk' => $risk]);
        $this->tellPlugins($event);

        return $event;
    }

    private function tellPlugins(SecurityEvent $event): void
    {
        foreach (app(Extensions::class)->securityHandlers() as $handler) {
            try {
                ($handler['handler'])($event);
            } catch (Throwable $e) {
                if (($plugin = Plugin::query()->find($handler['plugin'])) !== null) {
                    PluginManager::fail($plugin, $e, 'security event');
                }
            }
        }
    }

    /** @param  array<string, mixed>  $details */
    private function record(string $action, string $status, ?User $user, ?AccessPolicy $policy, ?SecurityEvent $event, string $reason, array $details = [], ?Carbon $until = null, ?User $by = null): EnforcementAction
    {
        $row = EnforcementAction::query()->create(['security_event_id' => $event?->id, 'user_id' => $user?->id, 'access_policy_id' => $policy?->id, 'action' => $action,
            'status' => $status, 'reason' => mb_substr($reason, 0, 300), 'details' => $details ?: null, 'until' => $until, 'decided_by' => $by?->id, 'decided_at' => $by ? now() : null]);
        if (! in_array($status, [EnforcementAction::MONITOR, EnforcementAction::DRY_RUN], true) && $action !== 'record') {
            Audit::log('security.action', $user, ['action' => $action, 'status' => $status, 'policy' => $policy?->name, 'event' => $event?->id, 'reason' => mb_substr($reason, 0, 200)], $by?->id);
        }

        return $row;
    }
}
