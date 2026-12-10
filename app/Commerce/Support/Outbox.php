<?php

namespace App\Commerce\Support;

use Throwable;

/**
 * Side effects after commit, each with a unique key: added once, run until done, retried with
 * exponential backoff (1, 2, 4 … 60 minutes), failed after MAX_ATTEMPTS. Payloads hold ids, never personal data.
 */
final class Outbox
{
    public const MAX_ATTEMPTS = 10;

    /** @var array<string, callable(array<string, mixed>): void> */
    private array $handlers = [];

    /** @param  callable(array<string, mixed>): void  $handler */
    public function handle(string $kind, callable $handler): void
    {
        $this->handlers[$kind] = $handler;
    }

    /**
     * Call inside the transaction that caused it. False when the key already exists.
     *
     * @param  array<string, mixed>  $payload
     */
    public function add(string $kind, string $key, array $payload): bool
    {
        return OutboxItem::query()->insertOrIgnore([
            'kind' => $kind, 'key' => $key, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'attempts' => 0,
            'next_attempt_at' => now(), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** Puts a failed item back in the queue (reconciliation after the cause is fixed). True when it was failed. */
    public function retry(string $kind, string $key): bool
    {
        return OutboxItem::query()->where('kind', $kind)->where('key', $key)->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** Runs due items; returns how many ran. */
    public function runDue(int $limit = 100): int
    {
        // An item left "running" by a crashed worker is retried.
        OutboxItem::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(15))->update(['status' => 'pending']);
        $items = OutboxItem::query()->where('status', 'pending')->where('next_attempt_at', '<=', now())->orderBy('id')->limit($limit)->get();
        foreach ($items as $item) {
            // Claim it, so a parallel worker never runs the same item.
            if (OutboxItem::query()->whereKey($item->id)->where('status', 'pending')->update(['status' => 'running', 'updated_at' => now()]) !== 1) {
                continue;
            }
            $item->forceFill(['status' => 'running'])->syncOriginal(); // so "pending" below is saved as a change
            try {
                $handler = $this->handlers[$item->kind] ?? throw new \RuntimeException("No outbox handler for {$item->kind}");
                $handler($item->payload);
                $item->forceFill(['status' => 'done', 'attempts' => $item->attempts + 1, 'last_error' => null])->save();
            } catch (Throwable $e) {
                $attempts = $item->attempts + 1;
                $item->forceFill([
                    'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', 'attempts' => $attempts,
                    'next_attempt_at' => now()->addMinutes(min(2 ** ($attempts - 1), 60)), 'last_error' => mb_substr($e->getMessage(), 0, 500),
                ])->save();
            }
        }

        return $items->count();
    }
}
