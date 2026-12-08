<?php

namespace App\Http\Controllers;

use App\Analytics\ActivityCollector;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\Ticket;
use App\Models\User;
use App\Plugins\Widgets;
use App\Services\Admin\Dashboard;
use App\Services\Health\SystemHealth;
use App\Support\AdminDashboardLayout;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Admin Control Center's dashboard and the global search. */
final class AdminDashboardController
{
    public function show(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $dashboard = new Dashboard($admin);
        $system = AdminRole::can($admin, Permission::SYSTEM);

        return Inertia::render('AdminHome', StudioLayout::for($admin, 'overview') + [
            'dashboardLayout' => AdminDashboardLayout::normalize($admin->admin_dashboard_layout),
            'dashboardPreferencesUrl' => route('filament.admin.studio.dashboard.preferences'),
            'quickActions' => $dashboard->quickActions(),
            'memberships' => Inertia::defer(fn () => $dashboard->memberships(), 'numbers'),
            'admissions' => Inertia::defer(fn () => $dashboard->admissions(), 'numbers'),
            'requests' => Inertia::defer(fn () => $dashboard->requests(), 'numbers'),
            'growth' => Inertia::defer(fn () => $dashboard->growth(), 'numbers'),
            'backups' => Inertia::defer(fn () => $dashboard->backups(), 'numbers'),
            'servers' => $dashboard->can(Permission::SERVERS) || $system ? Inertia::defer(fn () => $dashboard->servers(), 'health') : null,
            'health' => $system ? Inertia::defer(fn () => $this->healthSummary(), 'health') : null,
            'attention' => Inertia::defer(fn () => $dashboard->attention($system ? app(SystemHealth::class)->snapshot() : null), 'health'),
            'jobs' => $system ? Inertia::defer(fn () => $dashboard->jobs(), 'health') : null,
            'activity' => Inertia::defer(fn () => $dashboard->activity(), 'activity'),
            'pluginWidgets' => Inertia::defer(fn () => app(Widgets::class)->forAdmin($admin), 'plugins'),
            'liveDataUrl' => $dashboard->can(Permission::STATISTICS_LIVE) ? route('filament.admin.studio.analytics.live.summary') : null,
            'liveInterval' => ActivityCollector::interval(),
            'addServer' => $dashboard->can(Permission::SERVERS) && ! MediaServer::exists() ? route('filament.admin.studio.servers.new') : null,
            'auditUrl' => AdminRole::can($admin, Permission::AUDIT) ? route('filament.admin.studio.audit') : null,
        ]);
    }

    /**
     * The search in the top bar: members, invitations, servers and support
     * conversations the admin may open, at most 5 of each, ignoring case on
     * every database. Pages are found in the browser from the navigation.
     */
    public function search(Request $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $q = mb_substr(trim($request->string('q')->value()), 0, 80);
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $results = [];
        if (AdminRole::can($admin, Permission::MEMBERS_VIEW)) {
            User::query()->where(fn (Builder $w) => $w->whereLike('name', $like)->orWhereLike('email', $like))
                ->when(! AdminRole::can($admin, Permission::ADMINS), fn (Builder $w) => $w->where('is_admin', false))
                ->orderBy('name')->limit(5)->get(['id', 'name', 'email', 'is_admin', 'admin_role', 'disabled_at'])
                ->each(function (User $user) use (&$results, $admin) {
                    if (AdminRole::mayHandle($admin, $user, false)) {
                        $results[] = ['type' => 'member', 'label' => $user->name, 'detail' => $user->email, 'url' => route('filament.admin.studio.members.detail', $user)];
                    }
                });
        }
        if (AdminRole::can($admin, Permission::INVITATIONS)) {
            Invitation::query()->where('is_template', false)->whereLike('label', $like)->latest('id')->limit(5)->get(['id', 'label'])
                ->each(function (Invitation $invitation) use (&$results) {
                    $results[] = ['type' => 'invitation', 'label' => (string) $invitation->label, 'detail' => __('Invitation'), 'url' => route('filament.admin.studio.invitations.detail', $invitation)];
                });
        }
        if (AdminRole::can($admin, Permission::SERVERS)) {
            MediaServer::query()->whereLike('name', $like)->orderBy('name')->limit(5)->get(['id', 'name', 'type'])
                ->each(function (MediaServer $server) use (&$results) {
                    $results[] = ['type' => 'server', 'label' => $server->name, 'detail' => $server->type->label(), 'url' => route('filament.admin.studio.servers.edit', $server)];
                });
        }
        if (AdminRole::can($admin, Permission::SUPPORT)) {
            Ticket::query()->whereLike('subject', $like)->latest('id')->limit(5)->get(['id', 'subject', 'status'])
                ->each(function (Ticket $ticket) use (&$results) {
                    $results[] = ['type' => 'ticket', 'label' => (string) $ticket->subject, 'detail' => __('Support').' · '.$ticket->status, 'url' => route('filament.admin.studio.tickets.show', $ticket)];
                });
        }

        return response()->json(['results' => $results])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function healthSummary(): array
    {
        $snapshot = app(SystemHealth::class)->snapshot();

        $components = [];
        foreach ((array) $snapshot['components'] as $key => $part) {
            $components[] = ['key' => (string) $key, 'status' => is_array($part) ? (string) ($part['status'] ?? 'off') : 'off'];
        }

        return ['status' => $snapshot['status'], 'checked_at' => $snapshot['checked_at'], 'update' => $snapshot['update'],
            'components' => $components, 'url' => route('filament.admin.studio.system')];
    }
}
