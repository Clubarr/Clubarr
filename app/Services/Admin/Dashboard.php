<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Http\Middleware\AuthorizeAdminRoute;
use App\Models\AccessRequest;
use App\Models\AuditLog;
use App\Models\ClubPost;
use App\Models\ExtensionRequest;
use App\Models\Invitation;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\Wish;
use App\Services\Backups;
use App\Services\Checks;
use App\Services\Health\SystemHealth;
use App\Services\Jobs\JobManager;
use App\Services\MemberControlCenter;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The Admin Control Center's dashboard: real numbers from the database and
 * the health snapshot, each part only for staff who may see it, and one
 * list of what needs the admin, worst first, each with where to fix it.
 */
final class Dashboard
{
    public function __construct(private User $admin) {}

    public function can(string $permission): bool
    {
        return AdminRole::can($this->admin, $permission);
    }

    /** @return array<string, mixed>|null */
    public function memberships(): ?array
    {
        if (! $this->can(Permission::MEMBERS_VIEW)) {
            return null;
        }
        $now = now();
        $members = fn () => User::members()->whereNull('disabled_at');
        $active = $members()->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', $now))
            ->whereHas('serverAccounts', fn ($q) => $q->where('status', AccountStatus::Active))->count();
        $upcoming = $members()->whereBetween('access_expires_at', [$now, $now->copy()->addDays(30)])->orderBy('access_expires_at')->limit(6)
            ->get(['id', 'name', 'access_expires_at']);

        return [
            'active' => $active,
            'expired' => $members()->where('access_expires_at', '<=', $now)->count(),
            'expiring7' => $members()->whereBetween('access_expires_at', [$now, $now->copy()->addDays(7)])->count(),
            'expiring30' => $members()->whereBetween('access_expires_at', [$now, $now->copy()->addDays(30)])->count(),
            'paused' => $members()->where(fn ($q) => $q->whereNotNull('inactive_paused_at')->orWhereNotNull('self_paused_at'))->count(),
            'disabled' => User::members()->whereNotNull('disabled_at')->count(),
            'pendingActivation' => ServerAccount::where('status', AccountStatus::Pending)->count(),
            'new30' => User::members()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
            'upcoming' => $upcoming->map(fn (User $user) => [
                'id' => $user->id, 'name' => $user->name, 'ends' => $user->access_expires_at?->toIso8601String(),
                'url' => $this->can(Permission::MEMBERS_MANAGE) ? route('filament.admin.studio.members.detail', $user) : null,
            ])->all(),
            'url' => route('filament.admin.studio.members'),
        ];
    }

    /** @return array<string, mixed>|null */
    public function admissions(): ?array
    {
        $invitations = $this->can(Permission::INVITATIONS);
        $admissions = $this->can(Permission::ADMISSIONS);
        if (! $invitations && ! $admissions) {
            return null;
        }
        $now = now();

        return [
            'invitations' => $invitations ? [
                'open' => Invitation::usable()->count(),
                'awaitingApproval' => Invitation::where('awaiting_approval', true)->whereNull('revoked_at')->count(),
                'expiring7' => Invitation::usable()->whereBetween('expires_at', [$now, $now->copy()->addDays(7)])->count(),
                'used30' => ServerAccount::whereNotNull('invitation_id')->where('created_at', '>=', $now->copy()->subDays(30))->distinct()->count('user_id'),
                'url' => route('filament.admin.studio.invitations'),
            ] : null,
            'waitlist' => $admissions ? [
                'waiting' => WaitlistEntry::where('status', 'waiting')->count(),
                'review' => WaitlistEntry::where('status', 'review')->count(),
                'invited' => WaitlistEntry::where('status', 'invited')->count(),
                'failed' => WaitlistEntry::whereNotNull('delivery_failed_at')->count(),
                'applications' => AccessRequest::where('status', 'pending')->count(),
                'url' => route('filament.admin.studio.waitlist'),
                'applicationsUrl' => route('filament.admin.studio.applications'),
            ] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    public function requests(): ?array
    {
        if (! $this->can(Permission::REQUESTS) && ! $this->can(Permission::INTEGRATIONS) && ! $this->can(Permission::SUPPORT)) {
            return null;
        }
        $statuses = MediaRequest::query()->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)->all();

        return [
            'active' => array_sum(array_intersect_key($statuses, array_flip(MediaRequest::ACTIVE))),
            'statuses' => $statuses,
            'failing' => MediaRequest::whereNotNull('last_error')->whereIn('status', MediaRequest::ACTIVE)->count(),
            'last30' => MediaRequest::where('created_at', '>=', now()->subDays(30))->count(),
            'openWishes' => Wish::where('status', 'open')->count(),
            'weeks' => $this->weekly(MediaRequest::query()->where('created_at', '>=', now()->startOfWeek()->subWeeks(11))->pluck('created_at')),
            'url' => $this->can(Permission::REQUESTS) ? route('filament.admin.studio.requests.queue') : null,
        ];
    }

    /** @return array<string, mixed>|null */
    public function growth(): ?array
    {
        if (! $this->can(Permission::MEMBERS_VIEW)) {
            return null;
        }
        $first = now()->startOfWeek()->subWeeks(11);
        $weeks = $this->weekly(User::members()->where('created_at', '>=', $first)->pluck('created_at'));
        $total = User::members()->where('created_at', '<', $first)->count();
        foreach ($weeks as $i => $week) {
            $total += $week['value'];
            $weeks[$i]['total'] = $total;
        }

        return ['weeks' => $weeks];
    }

    /** @return list<array<string, mixed>>|null */
    public function servers(): ?array
    {
        if (! $this->can(Permission::SERVERS) && ! $this->can(Permission::SYSTEM)) {
            return null;
        }
        $members = ServerAccount::query()->where('status', AccountStatus::Active)->select('media_server_id', DB::raw('COUNT(*) as total'))
            ->groupBy('media_server_id')->pluck('total', 'media_server_id');
        $health = [];
        $snapshot = app(SystemHealth::class)->snapshot();
        foreach ((array) ($snapshot['components']['media_servers']['servers'] ?? []) as $row) {
            if (is_array($row) && isset($row['id'])) {
                $health[(int) $row['id']] = $row;
            }
        }

        return MediaServer::query()->orderBy('name')->get(['id', 'name', 'type', 'is_enabled', 'last_checked_at', 'last_error'])
            ->map(fn (MediaServer $server) => [
                'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
                'status' => $health[$server->id]['status'] ?? 'warn',
                'lastChecked' => $server->last_checked_at?->toIso8601String(),
                'lastSynced' => $health[$server->id]['last_synced_at'] ?? null,
                'error' => $server->last_error === null ? null : mb_substr((string) $server->last_error, 0, 200),
                'members' => (int) ($members[$server->id] ?? 0),
                'url' => $this->can(Permission::SERVERS) ? route('filament.admin.studio.servers.edit', $server) : null,
            ])->all();
    }

    /**
     * What needs the admin, worst first: "critical" (something is broken),
     * "warning" (will break or is late), "task" (someone waits for an answer).
     *
     * @param  array<string, mixed>|null  $health
     * @return list<array{level: string, title: string, detail: string, url: ?string, action: ?string}>
     */
    public function attention(?array $health): array
    {
        $rows = [];
        $add = function (string $level, string $title, string $detail, ?string $url, ?string $action = null) use (&$rows) {
            $rows[] = compact('level', 'title', 'detail', 'url', 'action');
        };
        if ($health !== null) {
            $c = $health['components'];
            foreach ($c['queue']['workers'] ?? [] as $worker) {
                if (! $worker['running']) {
                    $add('critical', __('A queue worker is not running'), __('Queues :queues: mails, alerts and messages wait until it runs again.', ['queues' => implode(', ', $worker['queues'])]),
                        route('filament.admin.studio.jobs'), __('Open jobs'));
                }
            }
            if ($c['scheduler']['initializing'] ?? false) {
                $add('info', __('Scheduler initializing'), __('Waiting for the first scheduler heartbeat.'), route('filament.admin.studio.system'), __('Open system health'));
            } elseif (($c['scheduler']['status'] ?? 'ok') === 'fail') {
                $add('critical', __('The scheduler does not seem to run'), __('Checks, syncs, reminders and backups only run with the scheduler.'), route('filament.admin.studio.system'), __('Open system health'));
            }
            if (($c['database']['status'] ?? 'ok') !== 'ok') {
                $add(($c['database']['status'] ?? '') === 'fail' ? 'critical' : 'warning', __('The database needs attention'),
                    ($c['database']['migrations_pending'] ?? 0) > 0 ? __(':count migration(s) have not run.', ['count' => $c['database']['migrations_pending']]) : __('It answers slowly or could not be read.'),
                    route('filament.admin.studio.system'), __('Open system health'));
            }
            if (in_array($c['disk']['status'] ?? 'ok', ['warn', 'fail'], true)) {
                $add($c['disk']['status'] === 'fail' ? 'critical' : 'warning', __('Disk space is running low'),
                    __(':percent% used where the database and backups are.', ['percent' => $c['disk']['used_percent'] ?? '?']), route('filament.admin.studio.system'), __('Open system health'));
            }
            if (($c['queue']['failed_last_24h'] ?? 0) > 0) {
                $add('warning', trans_choice(':count job failed in the last 24 hours|:count jobs failed in the last 24 hours', $c['queue']['failed_last_24h']),
                    __('See what went wrong and retry them.'), route('filament.admin.studio.jobs', ['tab' => 'failed']), __('Review'));
            }
            if ($c['backups']['awaiting_first'] ?? false) {
                $add('info', __('Awaiting first backup'), __('The first scheduled backup is not overdue.'), $this->can(Permission::BACKUPS_VIEW) ? route('filament.admin.studio.backups') : null, __('Open backups'));
            } elseif (($c['backups']['status'] ?? 'ok') === 'warn') {
                $add('warning', __('No recent backup'), ($c['backups']['newest_at'] ?? null) === null ? __('There is no backup yet.') : __('The newest backup is :hours hours old.', ['hours' => $c['backups']['age_hours']]),
                    $this->can(Permission::BACKUPS_VIEW) ? route('filament.admin.studio.backups') : null, __('Open backups'));
            }
            if (($health['update']['available'] ?? false) === true) {
                $add('info', __('Clubarr :version is available', ['version' => $health['update']['latest']]), __('You run :version.', ['version' => $health['update']['current']]), $health['update']['url'], __('Release notes'));
            }
        }
        if ($this->can(Permission::SYSTEM)) {
            foreach (app(Checks::class)->all() as $check) {
                if (! $this->mayOpenCheck($check['url'])) {
                    continue;
                }
                if ($check['level'] === 'bad') {
                    $add('critical', $check['title'], $check['detail'], $check['url'], __('Open'));
                } elseif ($check['level'] === 'info') {
                    $add('info', $check['title'], $check['detail'], $check['url'], __('Open'));
                } elseif ($check['level'] === 'todo' && ! str_contains($check['title'], 'scheduler')) {
                    $add('task', $check['title'], $check['detail'], $check['url'], __('Open'));
                }
            }
        }
        if ($this->can(Permission::MEMBERS_VIEW)) {
            $expiring = User::query();
            app(MemberControlCenter::class)->filter($expiring, 'expiring', now());
            if (($n = $expiring->count()) > 0) {
                $add('warning', trans_choice(':count member expires within 7 days|:count members expire within 7 days', $n),
                    __('Review upcoming membership end dates.'), route('filament.admin.studio.members', ['lifecycle' => 'expiring']), __('Review members'));
            }
        }
        if ($this->can(Permission::ADMISSIONS)) {
            if (($n = AccessRequest::where('status', 'pending')->count()) > 0) {
                $add('task', trans_choice(':count application waits|:count applications wait', $n), __('People who applied wait for an answer.'), route('filament.admin.studio.applications'), __('Review'));
            }
            if (($n = WaitlistEntry::whereNotNull('delivery_failed_at')->count()) > 0) {
                $add('warning', __('Waiting list email failed'), trans_choice(':count invitation needs a retry.|:count invitations need a retry.', $n), route('filament.admin.studio.waitlist'), __('Retry'));
            }
            if (($n = WaitlistEntry::where('status', 'review')->count()) > 0) {
                $add('task', trans_choice(':count person on the waiting list needs review|:count people on the waiting list need review', $n), __('They wait for you before they get an invitation.'), route('filament.admin.studio.waitlist'), __('Review'));
            }
        }
        if ($this->can(Permission::INVITATIONS) && ($n = Invitation::where('awaiting_approval', true)->whereNull('revoked_at')->count()) > 0) {
            $add('task', trans_choice(':count member invitation waits for approval|:count member invitations wait for approval', $n), __('Members invited friends.'), route('filament.admin.studio.invitations'), __('Review'));
        }
        if ($this->can(Permission::SUPPORT)) {
            if (($n = Ticket::query()->where('status', 'open')->count()) > 0) {
                $add('task', trans_choice(':count support conversation is open|:count support conversations are open', $n), __('Members wait for an answer.'), route('filament.admin.studio.tickets'), __('Answer'));
            }
            if (($n = ExtensionRequest::where('status', 'pending')->count()) > 0) {
                $add('task', trans_choice(':count request for more time|:count requests for more time', $n), __('Members asked to keep their access longer.'), route('filament.admin.studio.extensions'), __('Decide'));
            }
        }
        if ($this->can(Permission::COMMUNITY) && ($n = ClubPost::where('reports', '>', 0)->count()) > 0) {
            $add('task', trans_choice(':count reported club post|:count reported club posts', $n), __('Members reported these posts.'), route('filament.admin.studio.club-posts', ['filter' => 'reported']), __('Moderate'));
        }

        $order = ['critical' => 0, 'warning' => 1, 'task' => 2, 'info' => 3];
        $unique = collect($rows)->unique('title')->values()->all();
        usort($unique, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);

        return $unique;
    }

    /** Legacy checks are shared with the system page; do not expose another
     * permission's diagnostic or action in the dashboard.
     */
    private function mayOpenCheck(?string $url): bool
    {
        if ($url === null) {
            return true;
        }

        $target = Request::create($url, 'GET');
        $origin = Request::create(route('filament.admin.studio.overview'));
        if ($target->getSchemeAndHttpHost() !== $origin->getSchemeAndHttpHost()) {
            return false;
        }
        try {
            $name = Route::getRoutes()->match($target)->getName();
        } catch (HttpExceptionInterface) {
            return false;
        }
        if ($name === null || ! str_starts_with($name, 'filament.admin.studio.')) {
            return false;
        }

        return match ($permission = AuthorizeAdminRoute::permissionFor($name)) {
            AuthorizeAdminRoute::ANY => true,
            AuthorizeAdminRoute::FULL, null => AdminRole::full($this->admin),
            default => $this->can($permission),
        };
    }

    /** @return array<string, mixed>|null */
    public function jobs(): ?array
    {
        if (! $this->can(Permission::SYSTEM)) {
            return null;
        }
        $manager = app(JobManager::class);

        return ['queues' => $manager->queues(), 'daily' => $manager->daily(14), 'url' => route('filament.admin.studio.jobs')];
    }

    /** @return list<array<string, mixed>>|null */
    public function activity(): ?array
    {
        if (! $this->can(Permission::AUDIT) && ! $this->can(Permission::MEMBERS_VIEW)) {
            return null;
        }

        return AuditLog::with('actor:id,name')->latest('id')->limit(10)->get()->map(fn (AuditLog $event) => [
            'id' => $event->id, 'action' => $event->action, 'actor' => $event->actor?->name, 'at' => $event->created_at->toIso8601String(),
        ])->all();
    }

    /** @return list<array{label: string, url: string, icon: string}> */
    public function quickActions(): array
    {
        $actions = [
            [Permission::INVITATIONS, __('New invitation'), route('filament.admin.studio.invitations'), 'ticket'],
            [Permission::MEMBERS_CREATE, __('Add member'), route('filament.admin.studio.members.new'), 'user-plus'],
            [Permission::COMMUNITY, __('Message members'), route('filament.admin.studio.announcements'), 'megaphone'],
            [Permission::BACKUPS_MANAGE, __('Back up now'), route('filament.admin.studio.backups'), 'database'],
            [Permission::SERVERS, __('Add media server'), route('filament.admin.studio.servers.new'), 'server'],
            [Permission::SYSTEM, __('System health'), route('filament.admin.studio.system'), 'activity'],
        ];

        return array_values(array_map(fn ($a) => ['label' => $a[1], 'url' => $a[2], 'icon' => $a[3]], array_filter($actions, fn ($a) => $this->can($a[0]))));
    }

    /** @return array<string, mixed>|null the backup state for the dashboard tile */
    public function backups(): ?array
    {
        if (! $this->can(Permission::BACKUPS_VIEW) || ! Backups::supported()) {
            return null;
        }
        $list = Backups::list();

        return ['newest' => isset($list[0]) ? now()->setTimestamp($list[0]['time'])->toIso8601String() : null, 'count' => count($list),
            'url' => route('filament.admin.studio.backups')];
    }

    /**
     * @param  iterable<Carbon|null>  $dates
     * @return list<array{label: string, start: string, value: int}> the last 12 weeks, oldest first
     */
    private function weekly(iterable $dates): array
    {
        $first = now()->startOfWeek()->subWeeks(11);
        $counts = [];
        foreach ($dates as $date) {
            if ($date !== null) {
                $key = Carbon::parse($date)->startOfWeek()->toDateString();
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        $weeks = [];
        for ($i = 0; $i < 12; $i++) {
            $week = $first->copy()->addWeeks($i);
            $weeks[] = ['label' => $week->translatedFormat('j M'), 'start' => $week->toDateString(), 'value' => $counts[$week->toDateString()] ?? 0];
        }

        return $weeks;
    }
}
