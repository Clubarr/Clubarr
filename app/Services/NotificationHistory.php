<?php

namespace App\Services;

use App\Models\AlertDelivery;
use App\Models\SentMail;
use Illuminate\Support\Carbon;

/** Observed delivery attempts, not end-recipient delivery or read receipts. */
final class NotificationHistory
{
    public const STATES = ['attempting', 'accepted', 'retrying', 'failed', 'skipped'];

    /** @return array<string, mixed> */
    public static function overview(bool $mailAllowed): array
    {
        $since = now()->subDays(7);
        $counts = AlertDelivery::query()->where('updated_at', '>=', $since)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $channels = AlertChannels::configured();
        $last = AlertDelivery::query()->where('updated_at', '>=', now()->subDays(30))
            ->selectRaw('channel, max(updated_at) as last_at')->groupBy('channel')->pluck('last_at', 'channel');

        return [
            'counts' => collect(self::STATES)->mapWithKeys(fn (string $state) => [$state => (int) ($counts[$state] ?? 0)])->all(),
            'channels' => collect(AlertChannels::labels())->map(fn (string $label, string $key) => [
                'key' => $key, 'label' => $label, 'configured' => in_array($key, $channels, true),
                'lastAt' => isset($last[$key]) ? Carbon::parse($last[$key])->toIso8601String() : null,
            ])->values(),
            'recent' => AlertDelivery::query()->where('updated_at', '>=', now()->subDays(30))->latest('updated_at')->orderBy('id')->limit(30)->get()
                ->map(fn (AlertDelivery $row) => ['id' => $row->id, 'channel' => $row->channel, 'status' => $row->status, 'attempts' => $row->attempts, 'at' => $row->updated_at?->toIso8601String()]),
            'mail' => $mailAllowed ? [
                'configured' => app(SiteSettings::class)->get('mail_enabled') === '1',
                'logged' => (int) app(SiteSettings::class)->get('mail_log_days') > 0
                    ? SentMail::query()->where('created_at', '>=', $since)->count() : null,
                'failure' => MailLog::latestDeliveryFailure(),
            ] : null,
        ];
    }
}
