<?php

namespace App\Services;

use App\Models\AccessRequest;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\SentMail;
use App\Models\ServerCheck;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Wish;
use Illuminate\Support\Carbon;

/** The numbers of one month, for the report mailed to full admins on the 1st. */
class MonthlyReport
{
    /** @return array{month: string, lines: list<string>, servers: list<string>, wishes: list<string>} */
    public function for(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $in = fn ($query, string $column = 'created_at') => $query->whereBetween($column, [$from, $to]);
        $audit = fn (string $action) => $in(AuditLog::where('action', $action))->count();

        $active = User::members()->whereNull('disabled_at')->get()->filter(fn (User $u) => $u->hasActiveAccess())->count();
        $lines = [
            __('Members with access now: :count', ['count' => $active]),
            __('New members: :count', ['count' => $in(User::members())->count()]),
            __('Invitations used: :count', ['count' => $audit('invitation.redeemed')]),
            __('Access ended: :count', ['count' => $audit('member.access_ended')]),
            __('Applications: :count', ['count' => $in(AccessRequest::query())->count()]),
            __('Tickets: :new new, :open waiting for an answer now', ['new' => $in(Ticket::query())->count(), 'open' => Ticket::where('status', 'open')->count()]),
            __('Wishes: :new new, :added added', ['new' => $in(Wish::query())->count(), 'added' => $in(Wish::where('status', 'added'), 'decided_at')->count()]),
        ];
        if ((int) app(SiteSettings::class)->get('mail_log_days') > 0) {
            $lines[] = __('Mails sent: :count', ['count' => $in(SentMail::query())->count()]);
        }
        $servers = MediaServer::where('is_enabled', true)->orderBy('name')->get()
            ->map(fn (MediaServer $s) => $s->name.': '.(($u = ServerCheck::uptime($s, 30)) === null ? '—' : $u.' %'))->all();
        $wishes = Wish::where('status', 'open')->orderByDesc('votes')->limit(3)->get()
            ->map(fn (Wish $w) => $w->title.' ('.trans_choice(':count vote|:count votes', $w->votes).')')->all();

        return ['month' => $from->translatedFormat('F Y'), 'lines' => $lines, 'servers' => array_values($servers), 'wishes' => array_values($wishes)];
    }
}
