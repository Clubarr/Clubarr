<?php

namespace App\Notifications;

use App\Models\Invitation;
use App\Services\SiteSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The gift mail to the recipient: the claim link only (never the invitation code). */
class GiftClaimLink extends Notification
{
    public function __construct(public readonly string $token, private readonly Invitation $invitation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) app(SiteSettings::class)->get('site_name');

        return (new MailMessage)
            ->subject(__('You received a gift for :site', ['site' => $site]))
            ->line(__('Someone gave you access to :site.', ['site' => $site]))
            ->line(__('Open the link to claim it. You sign in or create an account with this email address and confirm it first.'))
            ->action(__('Claim your gift'), route('filament.app.gift-claim', ['token' => $this->token]))
            ->line($this->invitation->expires_at !== null ? __('The gift can be claimed until :date.', ['date' => $this->invitation->expires_at->translatedFormat(__('j F Y'))]) : '');
    }
}
