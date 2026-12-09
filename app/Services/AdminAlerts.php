<?php

namespace App\Services;

use App\Jobs\SendAdminAlert;
use App\Models\Alert;
use App\Models\Maintenance;
use App\Models\MediaServer;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Messages to the admins' Discord channel (a webhook), for the events they
 * turned on under Notifications. Fed from the audit log, so every
 * event that is logged can become an alert in one place. Sent on the queue:
 * a slow Discord never holds up the member.
 */
class AdminAlerts
{
    /** Event => the audit actions that make it. */
    public const EVENTS = [
        'member_joined' => ['invitation.redeemed'],
        'server_down' => ['server.down', 'server.up'],
        'integration_health' => ['integration.health_failed', 'integration.health_recovered'],
        'sync' => ['account.gone_on_server', 'server.sync_held'],
        'waitlist_joined' => ['waitlist.joined'],
        'waitlist_delivery' => ['waitlist.delivery_failed'],
        'asks' => ['extension.requested', 'ticket.opened', 'ticket.replied', 'access.requested', 'invitation.awaiting_approval'],
        'stream_limit' => ['stream.limit'],
        'new_version' => ['clubarr.new_version', 'plugin.update_available'],
        'login_locked' => ['auth.locked'],
        'club_report' => ['club.reported'],
        'workflows' => ['workflow.failed', 'workflow.awaiting_approval', 'workflow.sweep_held'],
        'alerts' => ['alert.opened'],
        'security' => ['security.admin_notified', 'security.sharing_suspected', 'security.sanction_applied', 'security.sweep_held'],
    ];

    /** Only Discord's own webhook addresses are accepted (nothing else is ever called). */
    public const WEBHOOK_PATTERN = '~^https://(?:ptb\.|canary\.)?discord(?:app)?\.com/api/webhooks/\d{5,30}/[\w-]{20,200}$~';

    /** @return array<string, string> event => label, for the settings */
    public static function labels(): array
    {
        return [
            'member_joined' => __('New member (an invitation is used)'),
            'server_down' => __('A media server stops answering, and when it is back'),
            'integration_health' => __('A service connection check fails or recovers'),
            'sync' => __('A user was deleted on a media server (and the access removed here)'),
            'waitlist_joined' => __('Someone joins the waiting list'),
            'waitlist_delivery' => __('A waiting list invitation could not be emailed'),
            'asks' => __('A member asks for more time or writes a ticket, or someone applies to join'),
            'stream_limit' => __('A stream is stopped for being over the limit'),
            'new_version' => __('A new Clubarr version or plugin update is out'),
            'login_locked' => __('An account is locked after too many failed sign-ins'),
            'club_report' => __('A post in the club is reported'),
            'workflows' => __('A workflow fails or waits for your approval'),
            'alerts' => __('The alert center opens an alert (from the minimum severity set there)'),
            'security' => __('Security: a policy asks to tell you, possible account sharing, or a member is suspended'),
        ];
    }

    public static function webhook(): ?string
    {
        $url = (string) app(SiteSettings::class)->get('alerts_webhook_url');

        return preg_match(self::WEBHOOK_PATTERN, $url) ? $url : null;
    }

    /** Alerts below the chosen minimum severity stay on the alert center only. */
    private static function severityShown(string $severity): bool
    {
        $order = array_flip(Alert::SEVERITIES);

        return ($order[$severity] ?? 0) >= ($order[(string) app(SiteSettings::class)->get('alerts_min_severity')] ?? 1);
    }

    /** Missing route means all configured channels; an explicit empty list means none.
     *
     * @return list<string>
     */
    public static function channelsFor(string $event): array
    {
        $configured = AlertChannels::configured();
        $routes = json_decode((string) app(SiteSettings::class)->get('alerts_event_channels'), true);
        $chosen = is_array($routes) ? ($routes[$event] ?? null) : null;

        return is_array($chosen) ? array_values(array_intersect($configured, $chosen)) : $configured;
    }

    /** @return array<string, list<string>> */
    public static function eventChannels(): array
    {
        $routes = json_decode((string) app(SiteSettings::class)->get('alerts_event_channels'), true);
        $result = [];
        foreach (array_keys(self::EVENTS) as $event) {
            $chosen = is_array($routes) ? ($routes[$event] ?? null) : null;
            $result[$event] = is_array($chosen) ? array_values(array_intersect(AlertChannels::NAMES, $chosen)) : AlertChannels::NAMES;
        }

        return $result;
    }

    public static function enabled(string $event): bool
    {
        $on = app(SiteSettings::class)->get('alerts_events');
        $on = $on === null ? array_keys(self::EVENTS) : array_filter(explode(',', $on));

        return self::channelsFor($event) !== [] && in_array($event, $on, true);
    }

    /** Called for every audit log line; most are not alerts. */
    public static function fromAudit(string $action, ?Model $subject, array $meta, ?int $actorId): void
    {
        $event = collect(self::EVENTS)->search(fn (array $actions) => in_array($action, $actions, true));
        // During planned maintenance a server going down (and back) is expected.
        if (in_array($action, ['server.down', 'server.up'], true) && $subject instanceof MediaServer && Maintenance::activeFor($subject)) {
            return;
        }
        if ($event === false || ! self::enabled($event)) {
            return;
        }
        $locale = (string) app(SiteSettings::class)->get('locale');
        $text = match ($action) {
            'invitation.redeemed' => __('New member: :name (:servers)', ['name' => User::find($actorId)->name ?? '?', 'servers' => implode(', ', (array) ($meta['servers'] ?? []))], $locale),
            'server.down' => __(':server does not answer: :error', ['server' => $subject?->getAttribute('name'), 'error' => (string) ($meta['error'] ?? '')], $locale),
            'server.up' => __(':server answers again.', ['server' => $subject?->getAttribute('name')], $locale),
            'integration.health_failed' => __(':provider connection check failed (:endpoint).', ['provider' => $meta['provider'] ?? '?', 'endpoint' => $meta['endpoint'] ?? '?'], $locale),
            'integration.health_recovered' => __(':provider connection check recovered (:endpoint).', ['provider' => $meta['provider'] ?? '?', 'endpoint' => $meta['endpoint'] ?? '?'], $locale),
            'account.gone_on_server' => __(':name was deleted on :server; the access is removed in Clubarr.', ['name' => $subject?->getAttribute('name') ?? (string) ($meta['remote_username'] ?? '?'), 'server' => (string) ($meta['server'] ?? '?')], $locale),
            'server.sync_held' => __(':server seems to miss :count users at once. Nothing was removed; check the server.', ['server' => $subject?->getAttribute('name'), 'count' => $meta['missing'] ?? '?'], $locale),
            'extension.requested' => __(':name asks for more time.', ['name' => $subject?->getAttribute('name')], $locale),
            'ticket.opened' => __('New ticket from :name: :subject', ['name' => (string) ($meta['who'] ?? '?'), 'subject' => (string) ($meta['subject'] ?? '')], $locale),
            'ticket.replied' => __(':name answered on ":subject".', ['name' => (string) ($meta['who'] ?? '?'), 'subject' => (string) ($meta['subject'] ?? '')], $locale),
            'invitation.awaiting_approval' => __(':name made an invitation that waits for your approval.', ['name' => (string) ($meta['by'] ?? '?')], $locale),
            'access.requested' => __(':name applies to join.', ['name' => (string) ($meta['name'] ?? '?')], $locale),
            'waitlist.delivery_failed' => __('A waiting list invitation could not be emailed. Review it in Admissions.', [], $locale),
            'waitlist.joined' => __('On the waiting list: :name', ['name' => $subject instanceof WaitlistEntry ? ($subject->name ?: $subject->email) : '?'], $locale),
            'stream.limit' => __(':name was over :limit streams; Clubarr stopped ":title".', ['name' => $subject?->getAttribute('name'), 'limit' => $meta['limit'] ?? '?', 'title' => (string) ($meta['title'] ?? '')], $locale),
            'security.admin_notified' => __('Security: :title', ['title' => (string) ($meta['title'] ?? '')], $locale),
            'security.sharing_suspected' => __('Possible account sharing: :name (risk :risk). Review it in the Security Center.', ['name' => $subject?->getAttribute('name') ?? '?', 'risk' => $meta['risk'] ?? '?'], $locale),
            'security.sanction_applied' => __(':name: :action by an access policy.', ['name' => $subject?->getAttribute('name') ?? '?', 'action' => ($meta['action'] ?? '') === 'revoke' ? __('access revoked', [], $locale) : __('suspended', [], $locale)], $locale),
            'security.sweep_held' => __('Security: :count members would have been sanctioned at once; all held for your review.', ['count' => $meta['members'] ?? '?'], $locale),
            'plugin.update_available' => __('Plugin update: :plugin :version (you have :current). Update it under Plugins.', ['plugin' => (string) ($meta['plugin'] ?? '?'), 'version' => (string) ($meta['version'] ?? '?'), 'current' => (string) ($meta['current'] ?? '?')], $locale),
            'clubarr.new_version' => __('Clubarr :version is out (you have :current): :url', ['version' => $meta['version'] ?? '?', 'current' => config('clubarr.version'), 'url' => $meta['url'] ?? ''], $locale),
            'auth.locked' => __(':name is locked for :minutes minutes after :count failed sign-ins.', ['name' => $subject?->getAttribute('name') ?? '?', 'minutes' => $meta['minutes'] ?? '?', 'count' => $meta['failures'] ?? '?'], $locale),
            'alert.opened' => self::severityShown((string) ($meta['severity'] ?? 'info'))
                ? '['.mb_strtoupper((string) ($meta['severity'] ?? '')).'] '.(string) ($meta['title'] ?? '').(isset($meta['detail']) ? ': '.(string) $meta['detail'] : '') : null,
            'workflow.failed' => __('The workflow ":name" failed. See Automation.', ['name' => (string) ($meta['workflow'] ?? $subject?->getAttribute('name') ?? '?')], $locale),
            'workflow.awaiting_approval' => __('The workflow ":name" waits for your approval: :step. See Automation.', ['name' => (string) $subject?->getAttribute('name'), 'step' => (string) ($meta['step'] ?? '')], $locale),
            'workflow.sweep_held' => __('The workflow ":name" would act on :count members at once (limit :limit). It waits for your approval under Automation.', ['name' => (string) ($meta['workflow'] ?? '?'), 'count' => $meta['members'] ?? '?', 'limit' => $meta['limit'] ?? '?'], $locale),
            'club.reported' => __('A post in the club was reported (:count reports). See Members → Club posts.', ['count' => $meta['reports'] ?? '?'], $locale),
            default => null,
        };
        if ($text !== null) {
            foreach (self::channelsFor($event) as $channel) {
                $minutes = max(0, min(60, (int) app(SiteSettings::class)->get('alerts_repeat_minutes')));
                $fingerprint = 'clubarr:alert-repeat:'.hash('sha256', $channel.'|'.$action.'|'.($subject?->getMorphClass() ?? '').'|'.($subject?->getKey() ?? '').'|'.$text);
                if ($minutes > 0 && ! Cache::add($fingerprint, true, now()->addMinutes($minutes))) {
                    continue;
                }
                SendAdminAlert::dispatch(app(SiteSettings::class)->get('site_name').': '.$text, $channel);
            }
        }
    }
}
