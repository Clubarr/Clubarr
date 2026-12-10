<?php

namespace App\Notifications;

use App\Commerce\Subscriptions\Subscription;
use App\Services\SiteSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** R5: the plan renews soon; how to cancel before it does. */
class RenewalReminder extends Notification
{
    public function __construct(public readonly int $subscriptionId) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subscription = Subscription::query()->with('price.product')->findOrFail($this->subscriptionId);
        $site = (string) app(SiteSettings::class)->get('site_name');
        $plan = (string) ($subscription->price?->product->name ?? __('Your plan'));
        $date = (string) $subscription->current_period_end?->translatedFormat(__('j F Y'));
        $amount = $subscription->price === null ? '' : $subscription->price->money()->decimal().' '.$subscription->price->currency;

        return (new MailMessage)->subject(__(':plan renews on :date', ['plan' => $plan, 'date' => $date]))
            ->greeting(__('Hi :name,', ['name' => $notifiable->name]))
            ->line(__('Your :plan plan at :site renews on :date for :amount.', ['plan' => $plan, 'site' => $site, 'date' => $date, 'amount' => $amount]))
            ->line(__('Nothing to do if you want to keep it. To stop it, cancel before that date; you keep access until then.'))
            ->action(__('Manage my plan'), route('filament.app.studio.billing'));
    }
}
