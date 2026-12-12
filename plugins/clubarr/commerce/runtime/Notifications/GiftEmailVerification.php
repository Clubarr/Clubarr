<?php

namespace App\Notifications;

use App\Services\SiteSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirms that the account owns the gift's recipient address (signed, one hour). */
class GiftEmailVerification extends Notification
{
    public function __construct(private readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your email for :site', ['site' => (string) app(SiteSettings::class)->get('site_name')]))
            ->line(__('Confirm this email address to claim your gift. The link works for one hour.'))
            ->action(__('Confirm email'), $this->url)
            ->line(__('If you did not ask for this, ignore this mail.'));
    }
}
