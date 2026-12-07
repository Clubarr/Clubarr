<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The scheduled statistics report, with the whole report attached as CSV. */
class AnalyticsReportMail extends Notification
{
    /** @param array<string, mixed> $report @param list<list<string>> $csv */
    public function __construct(private array $report, private array $csv) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->report['sections'];
        $line = fn (string $label, mixed $now, mixed $before = null) => $label.': '.($now ?? __('not available')).($before !== null ? ' ('.__('before: :value', ['value' => $before]).')' : '');
        $handle = fopen('php://temp', 'r+');
        foreach ($this->csv as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);

        return (new MailMessage)->subject(__(':site: statistics for :days days', ['site' => $this->report['site'], 'days' => $this->report['period']['days']]))
            ->line($line(__('Plays'), $s['streaming']['current']['plays'], $s['streaming']['previous']['plays']))
            ->line($line(__('Hours watched'), $s['streaming']['current']['hours'], $s['streaming']['previous']['hours']))
            ->line($line(__('Active members'), $s['members']['current']['active']))
            ->line($line(__('New members'), $s['members']['current']['new'], $s['members']['previous']['new']))
            ->line($line(__('Requests'), $s['requests']['current']['requests'], $s['requests']['current']['previous']))
            ->when(isset($s['automation']), fn (MailMessage $m) => $m->line($line(__('Workflow runs'), $s['automation']['current']['runs'], $s['automation']['previous']['runs'])))
            ->line(__('The whole report is attached.'))
            ->attachData($csv, 'clubarr-report-'.substr($this->report['generatedAt'], 0, 10).'.csv', ['mime' => 'text/csv']);
    }
}
