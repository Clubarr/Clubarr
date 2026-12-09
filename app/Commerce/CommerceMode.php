<?php

namespace App\Commerce;

use App\Services\SiteSettings;

/**
 * The operating mode (architecture §3.0). "Off" means never configured; "disabled" means an
 * admin turned it off with nothing outstanding. Winding down arrives with the first obligations
 * (orders and subscriptions); until then nothing can be outstanding.
 */
final class CommerceMode
{
    public const OFF = 'off';

    public const ACTIVE = 'active';

    public const STOREFRONT_CLOSED = 'storefront_closed';

    public const DISABLED = 'disabled';

    public function __construct(private readonly SiteSettings $settings) {}

    public function mode(): string
    {
        return match ((string) $this->settings->get('commerce_enabled')) {
            '1' => $this->settings->get('commerce_storefront_open') === '1' ? self::ACTIVE : self::STOREFRONT_CLOSED,
            '0' => self::DISABLED,
            default => self::OFF,
        };
    }

    public function enabled(): bool
    {
        return in_array($this->mode(), [self::ACTIVE, self::STOREFRONT_CLOSED], true);
    }

    public function purchasesAllowed(): bool
    {
        return $this->mode() === self::ACTIVE;
    }

    /**
     * What still needs Commerce (open orders, subscriptions, refunds, reviews...). Disabling is
     * refused while this is not empty.
     *
     * @return list<string>
     */
    public function obligations(): array
    {
        // shortcut: no commerce tables exist yet, so nothing can be outstanding; F1 orders add the first checks.
        return [];
    }
}
