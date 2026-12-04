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
        $layout = StudioLayout::for($admin, 'management');

        return Inertia::render('AdminManagement', $layout + [
            'tools' => $this->tools($full),
            'setup' => $this->setup($full),
            'metrics' => $this->metrics(),
            'liveUrl' => $full && app(Watching::class)->enabled() ? route('filament.admin.studio.statistics.live') : null,
            'update' => UpdateCheck::available(),
            'attention' => $full ? Inertia::defer($this->attention(...)) : null,
            'activity' => Inertia::defer($this->activity(...)),
        ]);
    }

    private function tools(bool $full): array
    {
        $groups = [
            'Community' => ['Club posts' => 'club-posts', 'Movie nights' => 'movie-nights', 'Challenges' => 'challenges'],
            'Mail' => ['Messages' => 'announcements'],
            'Insights' => ['Statistics' => 'statistics'],
        ];
        if ($full) {
            $groups = [
                'Members' => ['Groups' => 'groups'],
                'Community' => $groups['Community'],
                'Servers' => ['Request queue' => 'requests.queue', 'Maintenance' => 'maintenance', 'Onboarding guide' => 'wizard'],
                'Mail' => ['Mail settings' => 'mail', 'Mail texts' => 'mail-texts', 'Messages' => 'announcements',
                    'Newsletters' => 'newsletters', 'Mail log' => 'mail-log'],
                'Site' => ['Front page' => 'front-page', 'Pages' => 'site-pages', 'Pictures' => 'pictures', 'Appearance' => 'look'],
                'Insights' => $groups['Insights'],
                'System' => ['Checks' => 'checks', 'Settings' => 'settings',
                    'Automation' => 'automation', 'Notifications' => 'alerts', 'API keys' => 'api-keys'],
            ];
        }

        return collect($groups)->map(fn (array $links, string $group) => [
            'label' => __($group),
            'links' => collect($links)->map(fn (string $name, string $label) => [
                'label' => __($label), 'url' => route('filament.admin.studio.'.$name),
            ])->values()->all(),
        ])->values()->all();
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
