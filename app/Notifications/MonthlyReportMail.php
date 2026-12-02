<?php

namespace App\Notifications;

use App\Services\SiteSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The monthly report, to full admins. */
class MonthlyReportMail extends Notification
{
    /** @param array{month: string, lines: list<string>, servers: list<string>, wishes: list<string>} $report */
    public function __construct(private array $report) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) app(SiteSettings::class)->get('site_name');
        $mail = (new MailMessage)->subject(__(':site in :month', ['site' => $site, 'month' => $this->report['month']]))
            ->greeting(__('Hi :name,', ['name' => $notifiable->name]))
            ->line(__('This is how :month went.', ['month' => $this->report['month']]));
        foreach ($this->report['lines'] as $line) {
            $mail->line('• '.$line);
        }
        if ($this->report['servers'] !== []) {
            $mail->line('**'.__('Servers online the last 30 days').'**');
            foreach ($this->report['servers'] as $line) {
                $mail->line('• '.$line);
            }
        }
        if ($this->report['wishes'] !== []) {
            $mail->line('**'.__('Most wished for').'**');
            foreach ($this->report['wishes'] as $line) {
                $mail->line('• '.$line);
            }
        }

        return $mail->action(__('Open the admin'), url('/admin'))
            ->line(__('Turn this mail off under Mail settings.'));
    }
}
