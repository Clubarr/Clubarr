<?php

namespace App\Commerce\Subscriptions;

use App\Commerce\Support\Outbox;
use App\Notifications\RenewalReminder;
use App\Services\SiteMail;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * R5: a notice `renewal_reminder_days` before current_period_end, on by default (7 days) for yearly plans and
 * configurable per product line. Queued through the outbox, keyed per subscription and period, so it goes once.
 */
final class RenewalReminders
{
    public const KIND = 'commerce.renewal_reminder';

    private const DEFAULT_YEARLY_DAYS = 7;

    private const MAX_DAYS = 60;

    public function __construct(private readonly Outbox $outbox, private readonly SiteSettings $settings) {}

    public static function daysFor(Subscription $subscription): int
    {
        $days = $subscription->price?->product?->line?->renewal_reminder_days;
        if ($days === null) {
            return $subscription->price?->interval === 'year' ? self::DEFAULT_YEARLY_DAYS : 0;
        }

        return min(max($days, 0), self::MAX_DAYS);
    }

    /** Queues the reminders that are due now; returns how many were added. */
    public function queueDue(): int
    {
        $added = 0;
        Subscription::query()->with('price.product.line')
            ->whereIn('status', ['active', 'trialing'])->where('cancel_at_period_end', false)
            ->whereBetween('current_period_end', [now(), now()->addDays(self::MAX_DAYS)])
            ->orderBy('id')->chunkById(200, function ($subscriptions) use (&$added): void {
                foreach ($subscriptions as $subscription) {
                    $days = self::daysFor($subscription);
                    if ($days < 1 || $subscription->current_period_end->copy()->subDays($days)->isFuture()) {
                        continue;
                    }
                    $key = $subscription->public_id.':'.$subscription->current_period_end->getTimestamp();
                    $added += (int) DB::transaction(fn () => $this->outbox->add(self::KIND, $key, [
                        'subscription' => $subscription->id, 'period_end' => $subscription->current_period_end->getTimestamp(),
                    ]));
                }
            });

        return $added;
    }

    /** Outbox handler: skipped when the subscription has since been cancelled, renewed or ended. */
    public function deliver(int $subscriptionId, int $periodEnd): void
    {
        $subscription = Subscription::query()->with('member')->find($subscriptionId);
        if ($subscription === null || $subscription->member === null || $subscription->cancel_at_period_end
            || ! in_array($subscription->status, ['active', 'trialing'], true) || $subscription->current_period_end?->getTimestamp() !== $periodEnd) {
            return;
        }
        if ($this->settings->get('mail_enabled') !== '1') {
            throw new RuntimeException('Mail is not set up yet; the renewal reminder will be retried.');
        }
        app(SiteMail::class)->apply();
        $subscription->member->notify(new RenewalReminder($subscription->id));
    }
}
