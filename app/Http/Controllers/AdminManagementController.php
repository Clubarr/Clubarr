<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Filament\Admin\Pages\Checks as ChecksPage;
use App\Filament\Admin\Pages\MailSettings;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Checks;
use App\Services\SiteSettings;
use App\Services\UpdateCheck;
use App\Services\Watching;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Filament\Facades\Filament;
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
            'tools' => $this->tools($layout['urls']),
            'setup' => $this->setup($full),
            'metrics' => $this->metrics(),
            'update' => UpdateCheck::available(),
            'attention' => $full ? Inertia::defer($this->attention(...)) : null,
            'activity' => Inertia::defer($this->activity(...)),
        ]);
    }

    /** @param array<string, string|null> $urls */
    private function tools(array $urls): array
    {
        // The panel remains the source of visibility rules for its existing tools.
        $tools = [];
        foreach (Filament::getNavigation() as $group) {
            $links = [];
            foreach ($group->getItems() as $item) {
                $url = $item->getUrl();
                if ($url !== null && ! in_array($url, $urls, true)) {
                    $links[] = ['label' => (string) $item->getLabel(), 'url' => $url];
                }
            }
            if ($links !== []) {
                $tools[] = ['label' => (string) ($group->getLabel() ?? __('Other tools')), 'links' => $links];
            }
        }

        return $tools;
    }

    private function setup(bool $full): array
    {
        $steps = $full ? [
            ['done' => MediaServer::exists(), 'label' => __('Add a media server'), 'url' => route('filament.admin.studio.servers.new'), 'inertia' => true],
            ['done' => app(SiteSettings::class)->get('mail_enabled') === '1', 'label' => __('Set up email'), 'url' => MailSettings::getUrl(), 'inertia' => false],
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

        return [
            'rows' => $checks->whereIn('level', ['bad', 'todo'])->values()->all(),
            'advice' => $advice > 0 ? trans_choice(':count suggestion under Checks|:count suggestions under Checks', $advice) : null,
            'url' => ChecksPage::getUrl(),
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
