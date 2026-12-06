<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Checks;
use App\Services\SiteSettings;
use App\Services\UpdateCheck;
use App\Services\Watching;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminManagementController
{
    public function show(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        $full = AdminRole::full($admin);
        $system = AdminRole::can($admin, Permission::SYSTEM);
        $layout = StudioLayout::for($admin, 'management');

        return Inertia::render('AdminManagement', $layout + [
            'tools' => $this->tools($admin),
            'setup' => $this->setup($full),
            'metrics' => $this->metrics(),
            'liveUrl' => AdminRole::can($admin, Permission::STATISTICS_LIVE) ? route('filament.admin.studio.statistics.live') : null,
            'update' => UpdateCheck::available(),
            'attention' => $system ? Inertia::defer($this->attention(...)) : null,
            'activity' => Inertia::defer($this->activity(...)),
        ]);
    }

    /** Every admin tool, by group, with the permission it needs; each admin sees the ones they may use. */
    private function tools(User $admin): array
    {
        $groups = [
            'Members' => ['Groups' => ['groups', Permission::MEMBERS_GROUPS], 'Roles' => ['roles', Permission::ADMINS]],
            'Community' => ['Club posts' => ['club-posts', Permission::COMMUNITY], 'Movie nights' => ['movie-nights', Permission::COMMUNITY],
                'Challenges' => ['challenges', Permission::COMMUNITY]],
            'Servers' => ['Request queue' => ['requests.queue', Permission::REQUESTS], 'Maintenance' => ['maintenance', Permission::SERVERS],
                'Onboarding guide' => ['wizard', Permission::SETTINGS]],
            'Mail' => ['Mail settings' => ['mail', Permission::MAIL], 'Mail texts' => ['mail-texts', Permission::MAIL],
                'Messages' => ['announcements', Permission::COMMUNITY], 'Newsletters' => ['newsletters', Permission::MAIL], 'Mail log' => ['mail-log', Permission::MAIL]],
            'Site' => ['Front page' => ['front-page', Permission::WEBSITE], 'Pages' => ['site-pages', Permission::WEBSITE],
                'Pictures' => ['pictures', Permission::WEBSITE], 'Appearance' => ['look', Permission::WEBSITE]],
            'Insights' => ['Statistics' => ['statistics', Permission::STATISTICS]],
            'System' => ['System health' => ['system', Permission::SYSTEM], 'Jobs' => ['jobs', Permission::SYSTEM], 'Backups' => ['backups', Permission::BACKUPS_VIEW],
                'Checks' => ['checks', Permission::SYSTEM], 'Settings' => ['settings', Permission::SETTINGS],
                'Automation' => ['automation', Permission::SETTINGS], 'Notifications' => ['alerts', Permission::SETTINGS], 'API keys' => ['api-keys', null]],
        ];

        return collect($groups)->map(fn (array $links, string $group) => [
            'label' => __($group),
            'links' => collect($links)->filter(fn (array $link) => $link[1] === null ? AdminRole::full($admin) : AdminRole::can($admin, $link[1]))
                ->map(fn (array $link, string $label) => ['label' => __($label), 'url' => route('filament.admin.studio.'.$link[0])])->values()->all(),
        ])->filter(fn (array $group) => $group['links'] !== [])->values()->all();
    }

    private function setup(bool $full): array
    {
        $steps = $full ? [
            ['done' => MediaServer::exists(), 'label' => __('Add a media server'), 'url' => route('filament.admin.studio.servers.new'), 'inertia' => true],
            ['done' => app(SiteSettings::class)->get('mail_enabled') === '1', 'label' => __('Set up email'), 'url' => route('filament.admin.studio.mail'), 'inertia' => true],
        ] : [];
        $steps[] = ['done' => Invitation::where('is_template', false)->exists(), 'label' => __('Make your first invitation'), 'url' => route('filament.admin.studio.invitations'), 'inertia' => true];

        return array_filter($steps, fn (array $step) => ! $step['done']) !== [] ? $steps : [];
    }

    private function metrics(): array
    {
        $now = now();
        $unhealthy = MediaServer::whereNotNull('last_error')->count();
        $joined = User::members()->where('created_at', '>=', $now->copy()->subDays(30))->count();

        return [
            ['label' => __('Members'), 'value' => User::members()->whereNull('disabled_at')->count(), 'detail' => __(':count joined in the last 30 days', ['count' => $joined])],
            ['label' => __('Open invitations'), 'value' => Invitation::usable()->count()],
            ['label' => __('Awaiting activation'), 'value' => ServerAccount::where('status', AccountStatus::Pending)->count(), 'detail' => __('Pending Silo and Plex access')],
            ['label' => __('Access ends within 7 days'), 'value' => User::members()->whereBetween('access_expires_at', [$now, $now->copy()->addDays(7)])->count()],
            ['label' => __('Media servers'), 'value' => MediaServer::where('is_enabled', true)->count(), 'detail' => $unhealthy > 0 ? __(':count with a problem', ['count' => $unhealthy]) : __('All OK')],
        ];
    }

    private function attention(): array
    {
        $checks = collect(app(Checks::class)->all());
        $advice = $checks->where('level', 'warn')->count();
        $failedInvites = WaitlistEntry::whereNotNull('delivery_failed_at')->count();
        if ($failedInvites > 0) {
            $checks->prepend(['level' => 'bad', 'title' => __('Waiting list email failed'),
                'detail' => trans_choice(':count invitation needs a retry.|:count invitations need a retry.', $failedInvites),
                'url' => route('filament.admin.studio.waitlist')]);
        }

        return [
            'rows' => $checks->whereIn('level', ['bad', 'todo'])->values()->all(),
            'advice' => $advice > 0 ? trans_choice(':count suggestion under Checks|:count suggestions under Checks', $advice) : null,
            'url' => route('filament.admin.studio.checks'),
        ];
    }

    private function activity(): array
    {
        $watching = app(Watching::class);

        return [
            'weeks' => $this->weeks(),
            'watching' => $watching->enabled() ? ['now' => $watching->everyoneNow(), 'top' => $watching->topTitles(8)] : null,
            'events' => AuditLog::with('actor:id,name')->latest('id')->limit(8)->get()->map(fn (AuditLog $event) => [
                'id' => $event->id, 'action' => $event->action, 'actor' => $event->actor?->name, 'when' => $event->created_at->diffForHumans(short: true),
            ]),
        ];
    }

    private function weeks(): array
    {
        $first = now()->startOfWeek()->subWeeks(11);
        $joined = User::members()->where('created_at', '>=', $first)->pluck('created_at')
            ->countBy(fn ($created) => $created->copy()->startOfWeek()->toDateString());
        $total = User::members()->where('created_at', '<', $first)->count();
        $weeks = [];
        for ($index = 0; $index < 12; $index++) {
            $week = $first->copy()->addWeeks($index);
            $count = $joined->get($week->toDateString(), 0);
            $total += $count;
            $weeks[] = ['label' => $week->translatedFormat('j M'), 'joined' => $count, 'total' => $total];
        }

        return $weeks;
    }
}
