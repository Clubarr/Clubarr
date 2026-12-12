<?php

namespace App\Commerce;

use App\Commerce\Orders\Order;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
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

    public function setupPluginActive(): bool
    {
        return ! Plugins::safeMode()
            && Plugins::enabled('extension')->contains('id', 'clubarr/commerce')
            && app(Extensions::class)->lifecycleGuardFor('clubarr/commerce') !== null;
    }

    public function setupVisible(): bool
    {
        // Preserve access for stores configured before the optional extension existed.
        return $this->enabled()
            || ($this->mode() === self::DISABLED && $this->settings->get('internal_commerce_plugin_setup') !== '1')
            || $this->setupPluginActive();
    }

    public function purchasesAllowed(): bool
    {
        return $this->mode() === self::ACTIVE
            && ($this->settings->get('internal_commerce_plugin_setup') !== '1' || $this->setupPluginActive());
    }

    /**
     * What still needs Commerce (open orders, subscriptions, refunds, reviews...). Disabling is
     * refused while this is not empty.
     *
     * @return list<string>
     */
    public function obligations(?int $gatewayAccountId = null): array
    {
        $open = Order::query()->whereIn('status', Order::OPEN_STATUSES)
            ->when($gatewayAccountId !== null, fn ($query) => $query->where('gateway_account_id', $gatewayAccountId))->count();

        $obligations = $open > 0 ? [__('Open orders: :count', ['count' => $open])] : [];
        if (Schema::hasTable('commerce_subscriptions')) {
            $subscriptions = DB::table('commerce_subscriptions')->whereNotIn('status', ['canceled', 'expired'])
                ->when($gatewayAccountId !== null, fn ($query) => $query->where('gateway_account_id', $gatewayAccountId))->count();
            if ($subscriptions > 0) {
                $obligations[] = __('Open subscriptions: :count', ['count' => $subscriptions]);
            }
        }
        if (Schema::hasTable('commerce_refunds')) {
            $pending = DB::table('commerce_refunds as r')->join('commerce_payments as p', 'p.id', '=', 'r.payment_id')
                ->where('r.status', 'pending')->when($gatewayAccountId !== null, fn ($query) => $query->where('p.gateway_account_id', $gatewayAccountId))->count();
            if ($pending > 0) {
                $obligations[] = __('Unresolved refunds: :count', ['count' => $pending]);
            }
        }

        if (Schema::hasTable('commerce_reconciliation_items')) {
            $reviews = DB::table('commerce_reconciliation_items as i')->join('commerce_reconciliation_runs as r', 'r.id', '=', 'i.run_id')
                ->where('i.review_status', 'open')->when($gatewayAccountId !== null, fn ($query) => $query->where('r.gateway_account_id', $gatewayAccountId));
            $late = (clone $reviews)->where('i.kind', 'late_capture')->count();
            if ($late > 0) {
                $obligations[] = __('Unresolved late payments: :count', ['count' => $late]);
            }
            $other = (clone $reviews)->where('i.kind', '!=', 'late_capture')->count();
            if ($other > 0) {
                $obligations[] = __('Open payment reviews: :count', ['count' => $other]);
            }
        }
        if (Schema::hasTable('commerce_disputes')) {
            $disputes = DB::table('commerce_disputes')->whereNotIn('status', ['won', 'lost', 'closed'])
                ->when($gatewayAccountId !== null, fn ($query) => $query->where('gateway_account_id', $gatewayAccountId))->count();
            if ($disputes > 0) {
                $obligations[] = __('Open payment disputes: :count', ['count' => $disputes]);
            }
        }
        if (Schema::hasTable('commerce_dispute_actions')) {
            $actions = DB::table('commerce_dispute_actions as a')->join('commerce_disputes as d', 'd.id', '=', 'a.dispute_id')
                ->whereIn('a.status', ['pending', 'uncertain'])->when($gatewayAccountId !== null, fn ($query) => $query->where('d.gateway_account_id', $gatewayAccountId))->count();
            if ($actions > 0) {
                $obligations[] = __('Unresolved dispute actions: :count', ['count' => $actions]);
            }
        }

        return $obligations;
    }
}
