<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\SandboxRefunds;
use App\Commerce\Support\Money;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Models\User;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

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
        $canRefund = (bool) config('clubarr.commerce_sandbox_admin_refunds') && (bool) config('clubarr.commerce_fake_gateway')
            && AdminRole::full($request->user()) && AdminRole::can($request->user(), Permission::COMMERCE_REFUNDS);
        $query->with('gatewayAccount:id,gateway,environment,enabled');

        return Inertia::render('CommerceOrders', StudioLayout::for($request->user(), 'commerce-orders') + [
            'canReveal' => $canReveal, 'canRefund' => $canRefund,
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'orders' => $query->latest('id')->paginate(30)->through(fn (Order $order) => [
                'id' => $order->public_id,
                'refundUrl' => $canRefund && self::refundable($order) && $order->status !== 'refunded' ? route('filament.admin.studio.commerce.orders.refund', $order) : null,
                'refundRequestKey' => $canRefund ? (string) Str::uuid() : null,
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

    private static function refundable(Order $order): bool
    {
        return $order->buyer !== null && ! $order->buyer->is_admin && ! $order->legal_hold
            && $order->payment_source === 'gateway'
            && in_array($order->status, ['fulfilled', 'partially_refunded', 'refunded'], true)
            && ($order->snapshot['product']['kind'] ?? null) === 'access'
            && $order->gatewayAccount?->gateway === 'fake' && $order->gatewayAccount->environment === 'sandbox'
            && $order->gatewayAccount->enabled;
    }

    public function refund(Request $request, Order $order, CommerceMode $mode, SandboxRefunds $refunds): JsonResponse
    {
        abort_unless($mode->enabled() && config('clubarr.commerce_sandbox_admin_refunds') && config('clubarr.commerce_fake_gateway'), 404);
        abort_unless(AdminRole::full($request->user()) && AdminRole::can($request->user(), Permission::COMMERCE_REFUNDS), 403);
        abort_unless(self::refundable($order), 404);
        $data = $request->validate(['amount' => ['required', 'string', 'max:20'], 'request_key' => ['required', 'string', 'max:64'], 'confirmed' => ['accepted']]);
        try {
            $amount = Money::fromDecimal($data['amount'], $order->currency);
            $refunds->refund($order, $amount, $data['request_key'], $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => __('The sandbox refund could not be completed. Check the amount and review queue.')]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => __('The refund result is uncertain. Do not retry; contact staff for review.')], 409);
        }

        return response()->json(['status' => 'succeeded'])->header('Cache-Control', 'no-store, private');
    }

    public static function maskedBuyer(?User $buyer): string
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
