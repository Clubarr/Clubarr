<?php

namespace App\Services;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Jobs\DeliverWebhook;
use App\Models\AuditLog;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Plugins\Marketplace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Outgoing webhooks. Events are the audit events workflows start from
 * (EventTrigger::EVENTS). Each delivery is a JSON POST signed with
 * HMAC-SHA256 over "<timestamp>.<body>" (header X-Clubarr-Signature:
 * sha256=<hex>), tried again with backoff, and kept in the history.
 * Addresses on the local network are allowed on purpose (Home Assistant,
 * n8n) for endpoints full admins set up; endpoints made through the API
 * (public_only) must be public https, checked and pinned on every try.
 * Redirects are not followed.
 */
final class Webhooks
{
    /** @var list<int> seconds before the 2nd … 6th try */
    public const BACKOFF = [60, 300, 1800, 7200, 43200];

    /** Called for every audit entry. */
    public static function fromAudit(AuditLog $entry): void
    {
        static $ready = null;
        $ready ??= Schema::hasTable('webhook_endpoints'); // once per process, not per audit entry
        if (! array_key_exists($entry->action, EventTrigger::EVENTS) || ! $ready) {
            return;
        }
        foreach (WebhookEndpoint::query()->where('enabled', true)->get() as $endpoint) {
            if (in_array($entry->action, $endpoint->events, true) || in_array('*', $endpoint->events, true)) {
                self::queue($endpoint, $entry->action, [
                    'subject' => $entry->subject_type === null ? null : ['type' => class_basename($entry->subject_type), 'id' => $entry->subject_id],
                    'data' => (array) $entry->meta,
                ], $entry->created_at->toIso8601String());
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    public static function queue(WebhookEndpoint $endpoint, string $event, array $data, ?string $at = null): WebhookDelivery
    {
        $uuid = (string) Str::uuid();
        $delivery = $endpoint->deliveries()->create(['uuid' => $uuid, 'event' => $event, 'status' => WebhookDelivery::PENDING, 'next_attempt_at' => now(),
            'payload' => ['id' => $uuid, 'event' => $event, 'occurred_at' => $at ?? now()->toIso8601String(), 'clubarr' => config('clubarr.version')] + $data]);
        DeliverWebhook::dispatch($delivery->id);

        return $delivery;
    }

    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /** One try. Returns true when delivered. */
    public static function attempt(WebhookDelivery $delivery): bool
    {
        if ($delivery->status !== WebhookDelivery::PENDING || $delivery->next_attempt_at === null) {
            return $delivery->status === WebhookDelivery::DELIVERED;
        }
        // Claim this try: the job and the retry command may both reach the same delivery; only one sends.
        $claimed = WebhookDelivery::query()->whereKey($delivery->id)->where('status', WebhookDelivery::PENDING)
            ->where('next_attempt_at', $delivery->getRawOriginal('next_attempt_at'))->update(['next_attempt_at' => null]);
        if ($claimed !== 1) {
            return false;
        }
        $endpoint = $delivery->endpoint;
        if (! $endpoint->enabled) {
            $delivery->update(['status' => WebhookDelivery::FAILED, 'error' => 'The webhook is turned off.', 'next_attempt_at' => null]);

            return false;
        }
        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $time = now()->getTimestamp();
        $code = null;
        $error = null;
        try {
            $pin = [];
            if ($endpoint->public_only) {
                if (! Marketplace::allowedUrl($endpoint->url)) {
                    throw new \RuntimeException('Not a public https address.');
                }
                $pin = Marketplace::pinned($endpoint->url);
            }
            $response = Http::timeout(10)->withOptions(['allow_redirects' => false] + $pin)->withHeaders([
                'User-Agent' => 'Clubarr-Webhooks/'.config('clubarr.version'),
                'X-Clubarr-Event' => $delivery->event, 'X-Clubarr-Delivery' => $delivery->uuid,
                'X-Clubarr-Timestamp' => (string) $time, 'X-Clubarr-Signature' => self::signature($endpoint->secret, $time, $body),
            ])->withBody($body, 'application/json')->post($endpoint->url);
            $code = $response->status();
            $error = $response->successful() ? null : 'HTTP '.$code;
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 300);
        }
        $attempts = $delivery->attempts + 1;
        if ($error === null) {
            $delivery->update(['status' => WebhookDelivery::DELIVERED, 'attempts' => $attempts, 'response_code' => $code, 'error' => null, 'delivered_at' => now(), 'next_attempt_at' => null]);

            return true;
        }
        $wait = self::BACKOFF[$attempts - 1] ?? null;
        $delivery->update(['status' => $wait === null ? WebhookDelivery::FAILED : WebhookDelivery::PENDING, 'attempts' => $attempts, 'response_code' => $code,
            'error' => $error, 'next_attempt_at' => $wait === null ? null : now()->addSeconds($wait)]);

        return false;
    }
}
