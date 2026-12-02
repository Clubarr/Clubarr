<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EmailChangeLink extends Notification
{
    public function __construct(private string $email, private string $link, private bool $confirmation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->confirmation) {
            return (new MailMessage)->subject(__('Confirm your new Clubarr email address'))
                ->line(__('Confirm :email as your Clubarr sign-in address.', ['email' => $this->email]))
                ->action(__('Confirm new address'), $this->link);
        }

        return (new MailMessage)->subject(__('Clubarr email change requested'))
            ->line(__('A change to :email was requested for your Clubarr account.', ['email' => $this->email]))
            ->action(__('Cancel the email change'), $this->link);
    }
}
