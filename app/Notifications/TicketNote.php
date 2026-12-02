<?php

namespace App\Notifications;

use App\Services\SiteSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A message about a ticket to someone without an account, with their private link. Plain text. */
class TicketNote extends Notification
{
    public function __construct(private string $name, private string $subject, private string $text, private string $link) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject(app(SiteSettings::class)->get('site_name').': '.$this->subject)
            ->greeting(__('Hi :name,', ['name' => $this->name]));
        foreach (preg_split('/\R{2,}/', trim($this->text)) ?: [] as $paragraph) {
            $mail->line($paragraph);
        }

        $mail->action(__('Read and answer'), $this->link);

        return app(SiteSettings::class)->get('imap_enabled') === '1' ? $mail->line(__('You can also answer this mail.')) : $mail;
    }
}
