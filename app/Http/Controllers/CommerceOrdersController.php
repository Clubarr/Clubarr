<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Orders\Order;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Models\User;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Commerce.view is a masked read only, including for full admins. */
final class CommerceOrdersController
{
    public function index(Request $request, CommerceMode $mode): Response
    {
        abort_unless($mode->enabled(), 404);

        $query = Order::query()->with('buyer:id,name,email,is_admin')->withCount('items');
        if (! AdminRole::full($request->user())) {
            // Unknown/deleted buyers cannot be classified safely for restricted staff.
            $query->whereHas('buyer', fn ($buyer) => $buyer->where('is_admin', false));
        }

        $canReveal = AdminRole::can($request->user(), Permission::COMMERCE_SENSITIVE);

        return Inertia::render('CommerceOrders', StudioLayout::for($request->user(), 'commerce-orders') + [
            'canReveal' => $canReveal,
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'orders' => $query->latest('id')->paginate(30)->through(fn (Order $order) => [
                'id' => $order->public_id,
                'billingUrl' => $canReveal ? route('filament.admin.studio.commerce.orders.billing', $order) : null,
                'buyer' => self::maskedBuyer($order->buyer),
                'product' => (string) ($order->snapshot['product']['name'] ?? ''),
                'items' => (int) $order->getAttribute('items_count'),
                'total' => $order->totalMoney()->decimal(),
                'currency' => $order->currency,
                'source' => $order->payment_source,
                'status' => $order->status,
                'created' => $order->created_at?->toIso8601String(),
            ]),
        ]);
    }

    private static function maskedBuyer(?User $buyer): string
    {
        if ($buyer === null) {
            return __('Deleted member');
        }

        $parts = preg_split('/\s+/u', trim($buyer->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode(' ', array_map(fn (string $part) => mb_substr($part, 0, 1).'.', array_slice($parts, 0, 2)));
        $domain = strrchr($buyer->email, '@');

        return $initials.($domain === false ? '' : ' · '.$domain);
    }
}
