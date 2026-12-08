<?php

namespace App\Services;

use App\Models\AccessRequest;
use App\Models\ActivityDaily;
use App\Models\ActivitySample;
use App\Models\Alert;
use App\Models\AlertDelivery;
use App\Models\AuditLog;
use App\Models\ExtensionRequest;
use App\Models\Invitation;
use App\Models\InvitationProgress;
use App\Models\KnownDevice;
use App\Models\MemberNotice;
use App\Models\PlaySession;
use App\Models\ServerCheck;
use App\Models\Ticket;
use App\Models\WaitlistEntry;
use App\Models\Wish;
use Illuminate\Database\Eloquent\Builder;

/**
 * Removes old data, as set under Settings → Automation (0 keeps it): the
 * log, invitations that ended or were used up (never templates or ones a
 * setting uses), and decided requests, answered reports, decided
 * applications and old waiting-list entries.
 */
class Retention
{
    /** @return array<string, int> what was removed, per kind */
    public function run(): array
    {
        $settings = app(SiteSettings::class);
        $removed = [];
        $days = fn (string $key) => max(0, (int) $settings->get($key));

        if (($log = $days('retention_log_days')) > 0) {
            $removed['log'] = AuditLog::where('created_at', '<', now()->subDays($log))->delete();
        }
        if (($inv = $days('retention_invitations_days')) > 0) {
            $kept = array_filter(array_map('intval', [$settings->get('waitlist_template_id'), $settings->get('member_invite_template_id'), $settings->get('apply_template_id')]));
            $before = now()->subDays($inv);
            $removed['invitations'] = Invitation::where('is_template', false)->whereNotIn('id', $kept)
                ->where(fn (Builder $q) => $q->where('expires_at', '<', $before)
                    ->orWhere(fn (Builder $q) => $q->whereNotNull('max_uses')->whereColumn('uses', '>=', 'max_uses')->where('updated_at', '<', $before)))
                ->limit(5000)->get()->each(fn (Invitation $i) => $i->delete())->count();
        }
        if (($req = $days('retention_requests_days')) > 0) {
            $before = now()->subDays($req);
            $removed['requests'] = ExtensionRequest::where('status', '!=', 'pending')->where('decided_at', '<', $before)->delete()
                + AccessRequest::where('status', '!=', 'pending')->where('decided_at', '<', $before)->delete()
                + Ticket::where('status', 'closed')->where('last_activity_at', '<', $before)->delete()
                + Wish::where('status', '!=', 'open')->where('decided_at', '<', $before)->delete()
                + WaitlistEntry::whereIn('status', ['joined', 'expired', 'removed'])->where('updated_at', '<', $before)->delete();
        }
        // Statistics (Phase 6): plays a year, samples a month, daily sums three years by default (0 keeps).
        $keep = fn (string $key, int $default) => $settings->get($key) === null ? $default : max(0, (int) $settings->get($key));
        if (($plays = $keep('retention_activity_days', 365)) > 0) {
            $removed['plays'] = PlaySession::where('started_at', '<', now()->subDays($plays))->limit(50000)->delete();
        }
        if (($samples = $keep('retention_samples_days', 30)) > 0) {
            $removed['samples'] = ActivitySample::where('sampled_at', '<', now()->subDays($samples))->delete();
        }
        if (($daily = $keep('retention_daily_days', 1095)) > 0) {
            ActivityDaily::where('date', '<', now()->subDays($daily)->toDateString())->delete();
        }
        if (($alerts = $keep('retention_alerts_days', 180)) > 0) {
            $removed['alerts'] = Alert::where('status', Alert::RESOLVED)->where('resolved_at', '<', now()->subDays($alerts))->delete();
        }
        $removed['mails'] = app(MailLog::class)->prune();
        $removed['alertDeliveries'] = AlertDelivery::query()->where('updated_at', '<', now()->subDays(30))->delete();
        $removed['memberNotices'] = MemberNotice::query()->where('created_at', '<', now()->subDays(30))->delete();
        // Opened links nobody joined with are forgotten after 90 days.
        InvitationProgress::whereNull('account_at')->where('opened_at', '<', now()->subDays(90))->delete();
        ServerCheck::where('checked_at', '<', now()->subDays(90))->delete();
        // Devices not signed in on for over a year: a sign-in there is "new" again.
        KnownDevice::where('last_used_at', '<', now()->subDays(400))->delete();

        $removed = array_filter($removed);
        if ($removed !== []) {
            Audit::log('data.cleaned', null, $removed, null);
        }

        return $removed;
    }
}
