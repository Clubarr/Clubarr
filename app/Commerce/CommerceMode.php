<?php

namespace App\Commerce;

use App\Commerce\Orders\Order;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The operating mode (architecture §3.0). "Off" means never configured; "disabled" means an
 * admin turned it off with nothing outstanding. Open orders block disabling; later slices
 * add subscriptions, refunds and review obligations.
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
        $open = Order::query()->whereIn('status', Order::OPEN_STATUSES)->count();

        $obligations = $open > 0 ? [__('Open orders: :count', ['count' => $open])] : [];
        if (Schema::hasTable('commerce_refunds')) {
            $pending = DB::table('commerce_refunds')->where('status', 'pending')->count();
            if ($pending > 0) {
                $obligations[] = __('Unresolved refunds: :count', ['count' => $pending]);
            }
        }

        if (Schema::hasTable('commerce_reconciliation_items')) {
            $late = DB::table('commerce_reconciliation_items')->where('kind', 'late_capture')->where('review_status', 'open')->count();
            if ($late > 0) {
                $obligations[] = __('Unresolved late payments: :count', ['count' => $late]);
            }
        }

        return $obligations;
    }
}
