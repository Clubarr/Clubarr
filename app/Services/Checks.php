<?php

namespace App\Services;

use App\Http\Middleware\SecureCookiesBehindProxies;
use App\Models\AccessRequest;
use App\Models\ExtensionRequest;
use App\Models\Invitation;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Health\SystemHealth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Checks": what may be wrong or waiting, worst first, each with where to fix
 * it. Only reads; nothing secret is shown.
 */
class Checks
{
    /** @return list<array{level: string, title: string, detail: string, url: ?string}> level: bad, warn, todo, info, ok */
    public function all(): array
    {
        $s = app(SiteSettings::class);
        $rows = [];
        $add = function (string $level, string $title, string $detail, ?string $url = null) use (&$rows) {
            $rows[] = compact('level', 'title', 'detail', 'url');
        };

        foreach (MediaServer::where('is_enabled', true)->whereNotNull('last_error')->get() as $server) {
            $add('bad', __(':server does not answer', ['server' => $server->name]), $server->last_error.' '.__('Clubarr checks enabled media servers every 5 minutes. Check the connection settings if it stays offline.'), route('filament.admin.studio.servers.edit', $server));
        }
        $arrFailures = MediaRequest::query()->whereNotNull('arr_title_id')->whereNotNull('last_error')
            ->whereIn('status', MediaRequest::ACTIVE)->where('expires_at', '>', now())->count();
        if ($arrFailures > 0) {
            $add('bad', __(':count request(s) waiting for Arr to respond', ['count' => $arrFailures]),
                __('Clubarr retries these requests until their deadline. Open the request queue for the reason and next retry.'),
                route('filament.admin.studio.requests.queue'));
        }
        $scheduler = app(SystemHealth::class)->scheduler();
        if ($scheduler['initializing']) {
            $add('info', __('Scheduler initializing'), __('Waiting for the first scheduler heartbeat.'));
        } elseif ($scheduler['status'] === 'fail') {
            $add('bad', __('The scheduler does not seem to run'), __('Checks, syncs, reminders and backups only run with the scheduler.'), route('filament.admin.studio.system'));
        } else {
            $add('ok', __('The scheduler runs'), __('Last run :time.', ['time' => now()->subSeconds((int) $scheduler['age_seconds'])->diffForHumans()]));
        }
        try {
            $stuck = DB::table('jobs')->where('created_at', '<', now()->subMinutes(15)->getTimestamp())->count();
            $stuck > 0
                ? $add('bad', __('Jobs are waiting in the queue'), __(':count jobs have waited over 15 minutes (mails, messages). The queue worker may be stopped.', ['count' => $stuck]))
                : $add('ok', __('The queue works'), __('No jobs are waiting.'));
        } catch (Throwable) {
        }
        if ($s->get('mail_enabled') !== '1') {
            $add('warn', __('Mail is off'), __('No welcome mails, password links, reminders or invitations by mail.'), route('filament.admin.studio.mail'));
        } elseif (($mail = MailLog::latestDeliveryFailure()) !== null) {
            $add('bad', __('Mail delivery failed'), __('Last failure :when.', ['when' => now()->setTimestamp($mail['time'])->diffForHumans()])
                .' '.($mail['exhausted'] ? __('The queue has stopped retrying this job.') : __('This send was not retried automatically.'))
                .' '.__('Check SMTP and send a test message.'), route('filament.admin.studio.mail'));
        }
        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $add('warn', __('Not on https'), __('APP_URL is :url. Behind a reverse proxy with https, set APP_URL and SESSION_SECURE_COOKIE=true.', ['url' => (string) config('app.url')]));
        }
        $proxy = Cache::get(SecureCookiesBehindProxies::UNTRUSTED);
        if (is_array($proxy) && ($proxy['at'] ?? 0) > now()->subDay()->getTimestamp()) {
            $add('warn', __('A reverse proxy is not trusted'), __('Requests come through a proxy at :ip, but TRUSTED_PROXIES does not name it. Clubarr then sees every visitor as the proxy (one rate limit for all) and https as http. Set TRUSTED_PROXIES to its IP or network.', ['ip' => (string) ($proxy['ip'] ?? '?')]));
        }
        if ($s->get('admin_2fa_required') === '0') {
            $add('warn', __('Admins may sign in without two-factor'), __('A stolen admin password is then enough.'), route('filament.admin.studio.settings', ['tab' => 'security']));
        }
        $without = User::where('is_admin', true)->whereNull('app_authentication_secret')->count();
        if ($without > 0) {
            $add('warn', __('Admins without two-factor sign-in: :count', ['count' => $without]), __('They set it up on My page.'), route('filament.admin.studio.members', ['role' => 'admins']));
        }
        if (Backups::supported()) {
            $backup = app(SystemHealth::class)->backups();
            $url = route('filament.admin.studio.backups');
            if ($backup['schedule'] === 'off') {
                $add('info', __('Scheduled backups are off'), __('Make manual backups regularly or enable a schedule.'), $url);
            } elseif ($backup['awaiting_first']) {
                $add('info', __('Awaiting first backup'), __('The first scheduled backup is not overdue.'), $url);
            } elseif ($backup['status'] === 'warn') {
                $add('warn', $backup['newest_at'] === null ? __('No backup yet') : __('No backup in the last two days'), __('Check the configured backup schedule and backup folder.'), $url);
            } else {
                $add('ok', __('Backups are made'), __('Newest :time.', ['time' => Carbon::parse((string) $backup['newest_at'])->diffForHumans()]));
            }
        }
        if (($update = UpdateCheck::available()) !== null) {
            $add('warn', __('Clubarr :version is out', ['version' => $update['version']]), __('In Unraid: Docker → Check for updates → apply update.'), $update['url'] ?: null);
        }
        if (! app(Watching::class)->enabled() && User::members()->whereNotNull('max_streams')->exists()) {
            $add('warn', __('Stream limits are not checked'), __('Some members have a limit on streams, but neither Tracearr nor Tautulli is set up.'));
        }
        $pending = [
            [AccessRequest::where('status', 'pending')->count(), __('applications'), route('filament.admin.studio.applications', ['status' => 'pending'])],
            [ExtensionRequest::where('status', 'pending')->count(), __('requests for more time'), route('filament.admin.studio.extensions')],
            [Ticket::where('status', 'open')->count(), __('tickets waiting for an answer'), route('filament.admin.studio.tickets')],
            [Invitation::where('awaiting_approval', true)->whereNull('revoked_at')->count(), __('invitations waiting for approval'), route('filament.admin.studio.invitations', ['status' => 'awaiting'])],
        ];
        foreach ($pending as [$count, $what, $url]) {
            if ($count > 0) {
                $add('todo', __('Waiting: :count :what', ['count' => $count, 'what' => $what]), __('Waiting for you.'), $url);
            }
        }
        $stuck = app(InvitationProgress::class)->stuck()->count();
        if ($stuck > 0) {
            $add('todo', trans_choice('Stuck on joining: :count person|Stuck on joining: :count people', $stuck, ['count' => $stuck]),
                __('Opened an invitation without finishing, or still have to accept a Plex share or finish a Silo user. See who, and remind them.'),
                route('filament.admin.studio.invitations', ['status' => 'stuck']));
        }
        $unlinked = MediaServer::where('is_enabled', true)->get()->sum(fn (MediaServer $m) => (int) $m->setting('unlinked', 0));
        if ($unlinked > 0) {
            $add('todo', __('Users on the servers not in Clubarr: :count', ['count' => $unlinked]), __('Import them, or clean them up, under Media servers.'), route('filament.admin.studio.servers.unmanaged'));
        }

        $order = ['bad' => 0, 'warn' => 1, 'todo' => 2, 'info' => 3, 'ok' => 4];
        usort($rows, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);

        return $rows;
    }
}
