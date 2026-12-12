<?php

namespace Clubarr\Commerce;

use App\Commerce\CommerceMode;
use App\Commerce\Gateways\WebhookEvent;
use App\Commerce\Support\OutboxItem;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;

final class CommercePlugin extends Plugin
{
    public function register(Extensions $extensions): void
    {
        $extensions->lifecycleGuard(static function (): bool {
            $mode = app(CommerceMode::class);

            return ! $mode->enabled() && $mode->obligations() === []
                && ! WebhookEvent::query()->whereIn('status', ['received', 'failed'])->exists()
                && ! OutboxItem::query()->where('status', '!=', 'done')->exists();
        });
    }
}
