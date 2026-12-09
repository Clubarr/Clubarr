<?php

namespace App\Commerce\Gateways;

/** Handlers per webhook event type. Each handler fetches fresh provider state before acting (§6.2). */
final class WebhookHandlers
{
    /** @var array<string, callable(WebhookEvent): void> */
    private array $handlers = [];

    /** @param  callable(WebhookEvent): void  $handler */
    public function register(string $type, callable $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    /** @return (callable(WebhookEvent): void)|null */
    public function for(string $type): ?callable
    {
        return $this->handlers[$type] ?? null;
    }
}
