<?php

namespace App\Http\Controllers;

use App\Analytics\ActivityCollector;
use App\Analytics\AutomationAnalytics;
use App\Analytics\MediaAnalytics;
use App\Analytics\MemberAnalytics;
use App\Analytics\Period;
use App\Analytics\RequestAnalytics;
use App\Analytics\ServerHealth;
use App\MediaServers\Contracts\ReadsSessions;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\Plugin;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Insights: media, live activity, members, servers, requests and automation, from stored data. */
final class AdminAnalyticsController
{
    /** @return array<string, mixed> */
    private function layout(Request $request, string $current, Period $period): array
    {
        /** @var User $admin */
        $admin = $request->user();
        $layout = StudioLayout::for($admin, $current);
        $can = fn (string $p) => AdminRole::can($admin, $p);
        $layout['urls'] += array_filter([
            'analytics' => route('filament.admin.studio.analytics'),
            'live' => $can(Permission::STATISTICS_LIVE) ? route('filament.admin.studio.analytics.live') : null,
            'liveData' => $can(Permission::STATISTICS_LIVE) ? route('filament.admin.studio.analytics.live.data') : null,
            'analyticsMembers' => route('filament.admin.studio.analytics.members'),
            'analyticsServers' => $can(Permission::SYSTEM) ? route('filament.admin.studio.analytics.servers') : null,
            'analyticsRequests' => route('filament.admin.studio.analytics.requests'),
            'analyticsAutomation' => $can(Permission::AUTOMATION) ? route('filament.admin.studio.analytics.automation') : null,
            'alertCenter' => $can(Permission::SYSTEM) ? route('filament.admin.studio.alert-center') : null,
            'reports' => route('filament.admin.studio.reports'),
        ]);

        return $layout + ['period' => $period->toArray(), 'ranges' => Period::RANGES];
    }

    public function overview(Request $request, MediaAnalytics $media): Response
    {
        $period = Period::fromRequest($request);
        $server = $request->integer('server') ?: null;

        return Inertia::render('AdminAnalytics', $this->layout($request, 'analytics', $period) + [
            'server' => $server,
            'servers' => MediaServer::query()->orderBy('name')->get(['id', 'name', 'type'])->map(fn (MediaServer $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value]),
            'summary' => Inertia::defer(fn () => $media->summary($period, $server)),
            'pluginCards' => Inertia::defer(fn () => $this->pluginCards($period), 'plugins'),
            'collecting' => Cache::has('clubarr:activity:collected_at'),
        ]);
    }

    /** @return list<array<string, mixed>> cards plugins add (SDK analyticsCard); one that fails shows an error */
    private function pluginCards(Period $period): array
    {
        $cards = [];
        foreach (app(Extensions::class)->analyticsCards() as $key => $card) {
            try {
                $data = ($card['data'])($period);
                $cards[] = ['key' => $key, 'label' => $card['label'], 'plugin' => $card['plugin'], 'data' => is_array($data) ? array_intersect_key($data, array_flip(['value', 'detail', 'items'])) : null, 'error' => null];
            } catch (\Throwable $e) {
                if (($plugin = Plugin::query()->find($card['plugin'])) !== null) {
                    PluginManager::fail($plugin, $e, 'analytics '.$key);
                }
                $cards[] = ['key' => $key, 'label' => $card['label'], 'plugin' => $card['plugin'], 'data' => null, 'error' => __('This card could not load.')];
            }
        }

        return $cards;
    }

    public function live(Request $request): Response
    {
        return Inertia::render('AdminLiveActivity', $this->layout($request, 'analytics-live', Period::of('24h')) + ['activity' => $this->liveActivity(), 'interval' => ActivityCollector::interval()]);
    }

    /** The collector's picture only: the page never makes the servers answer. */
    public function liveData(): JsonResponse
    {
        return response()->json($this->liveActivity())->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function liveActivity(): array
    {
        $live = ActivityCollector::live();
        $names = User::query()->whereIn('id', array_filter(array_column($live['sessions'], 'memberId')))->pluck('name', 'id');

        return ['at' => $live['at'], 'servers' => array_values($live['servers']), 'sessions' => array_map(fn (array $s) => [
            'id' => $s['serverId'].':'.$s['key'], 'serverId' => $s['serverId'], 'server' => $s['server'], 'serverType' => $s['serverType'],
            'member' => isset($s['memberId']) ? ($names[$s['memberId']] ?? null) : null, 'memberId' => $s['memberId'] ?? null, 'username' => $s['username'],
            'title' => $s['title'], 'episode' => $s['episode'], 'type' => $s['type'], 'state' => $s['state'], 'stale' => $s['stale'] ?? false,
            'positionMs' => $s['positionMs'], 'durationMs' => $s['durationMs'], 'client' => $s['client'], 'device' => $s['device'], 'platform' => $s['platform'],
            'videoCodec' => $s['videoCodec'], 'audioCodec' => $s['audioCodec'], 'height' => $s['height'], 'bitrateKbps' => $s['bitrateKbps'], 'bandwidthKbps' => $s['bandwidthKbps'],
            'decision' => $s['decision'], 'transcodeReason' => $s['transcodeReason'], 'hardware' => $s['hardware'], 'library' => $s['library'],
            'poster' => $s['posterRef'] ? route('filament.admin.studio.analytics.poster', ['server' => $s['serverId'], 'ref' => $s['posterRef']]) : null,
        ], $live['sessions'])];
    }

    public function members(Request $request, MemberAnalytics $members): Response
    {
        $period = Period::fromRequest($request);
        $profiles = AdminRole::can($request->user(), Permission::MEMBERS_VIEW);

        return Inertia::render('AdminMemberAnalytics', $this->layout($request, 'analytics-members', $period) + [
            'summary' => Inertia::defer(fn () => $members->summary($period)),
            'profileUrl' => $profiles ? route('filament.admin.studio.analytics.members.show', ['member' => '__ID__']) : null,
        ]);
    }

    public function member(Request $request, User $member, MemberAnalytics $members): Response
    {
        abort_if($member->is_admin, 404);
        abort_unless(AdminRole::can($request->user(), Permission::STATISTICS), 403);
        $period = Period::fromRequest($request);

        return Inertia::render('AdminMemberActivity', $this->layout($request, 'analytics-members', $period) + [
            'member' => ['id' => $member->id, 'name' => $member->name, 'email' => $member->email, 'joinedAt' => $member->created_at?->toIso8601String(),
                'endsAt' => $member->access_expires_at?->toIso8601String(), 'disabled' => $member->disabled_at !== null, 'lastSeenAt' => $member->last_seen_at?->toIso8601String()],
            'activity' => $members->member($member, $period),
            'events' => $members->events($member),
            'forgetUrl' => AdminRole::can($request->user(), Permission::MEMBERS_MANAGE) ? route('filament.admin.studio.analytics.members.forget', $member) : null,
        ]);
    }

    /** Removes a member's stored plays (on request, or for privacy). */
    public function forget(User $member): RedirectResponse
    {
        abort_if($member->is_admin, 404);
        $removed = PlaySession::forget($member);
        Audit::log('member.history_forgotten', $member, ['plays' => $removed]);

        return back()->with('success', trans_choice(':count play removed.|:count plays removed.', $removed));
    }

    public function servers(Request $request, ServerHealth $health): Response
    {
        $admin = $request->user();

        return Inertia::render('AdminServerHealth', $this->layout($request, 'analytics-servers', Period::of('7d')) + [
            'health' => $health->overview(),
            'clearChangesUrl' => $admin instanceof User && AdminRole::full($admin) ? route('filament.admin.studio.analytics.servers.clear-changes') : null,
        ]);
    }

    public function clearServerChanges(Request $request, ServerHealth $health): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && AdminRole::full($admin), 403);
        $request->validate(['confirm' => ['accepted']]);
        $health->clearChanges();
        Audit::log('server.health_history_cleared', null, [], $admin->id);

        return redirect()->route('filament.admin.studio.analytics.servers');
    }

    public function requests(Request $request, RequestAnalytics $requests): Response
    {
        $period = Period::fromRequest($request);

        return Inertia::render('AdminRequestAnalytics', $this->layout($request, 'analytics-requests', $period) + ['summary' => Inertia::defer(fn () => $requests->summary($period))]);
    }

    public function automation(Request $request, AutomationAnalytics $automation): Response
    {
        $period = Period::fromRequest($request);

        return Inertia::render('AdminAutomationAnalytics', $this->layout($request, 'analytics-automation', $period) + [
            'summary' => Inertia::defer(fn () => $automation->summary($period)),
            'workflowsUrl' => AdminRole::can($request->user(), Permission::AUTOMATION) ? route('filament.admin.studio.workflows') : null,
        ]);
    }

    /** A poster for a stored or live play, through Clubarr (the server's address and key never reach the browser). */
    public function poster(Request $request, MediaServer $server): HttpResponse
    {
        $ref = mb_substr($request->string('ref')->value(), 0, 200);
        $driver = $server->driver();
        abort_unless($driver instanceof ReadsSessions && $ref !== '', 404);
        $key = 'clubarr:analytics:poster:'.$server->id.':'.sha1($ref);
        $image = Cache::get($key);
        if (! is_array($image)) {
            // Only a good poster is kept (a server down for a minute must not blank posters for a day), and at most 2 MB.
            try {
                $found = $driver->sessionPoster($ref);
            } catch (\Throwable) {
                $found = null;
            }
            $image = $found === null || strlen($found[1]) > 2_000_000 ? false : ['type' => $found[0], 'body' => base64_encode($found[1])];
            if ($image !== false) {
                Cache::put($key, $image, now()->addDay());
            }
        }
        // Raster images only: an SVG from a server could carry script.
        abort_if($image === false || ! in_array($image['type'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return response(base64_decode($image['body']), 200, ['Content-Type' => $image['type'], 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
