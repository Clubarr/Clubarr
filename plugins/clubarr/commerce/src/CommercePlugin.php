<?php

namespace Clubarr\Commerce;

use App\Commerce\CommerceMode;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;

final class CommercePlugin extends Plugin
{
    public function register(Extensions $extensions): void
    {
        $extensions->lifecycleGuard(static function (): bool {
            $mode = app(CommerceMode::class);

            return ! $mode->enabled() && $mode->obligations() === [];
        });
    }
}
