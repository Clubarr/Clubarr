<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderStatusView;
use App\Models\User;
use App\Support\Countries;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** My Billing (revision 4 §9.3): the member's own orders and their status, also while the store is closed. */
final class MemberBillingController
{
    /** Shown while Commerce is on, and always to members who have bought something. */
    public static function visible(User $user): bool
    {
        return app(CommerceMode::class)->enabled() || Order::query()->where('user_id', $user->id)->exists();
    }

    public function show(Request $request): Response
    {
        $member = $request->user();
        abort_unless(self::visible($member), 404);
        $orders = Order::query()->where('user_id', $member->id)->latest('created_at')->latest('id')->limit(100)->get()
            ->map(fn (Order $o) => [
                'id' => $o->public_id, 'product' => (string) ($o->snapshot['product']['name'] ?? ''), 'createdAt' => $o->created_at?->toIso8601String(),
                'total' => $o->totalMoney()->decimal(), 'currency' => $o->currency, 'status' => OrderStatusView::for($o),
                'url' => route('filament.app.store.return', $o),
            ]);

        return Inertia::render('MemberBilling', StudioLayout::for($member, 'billing') + [
            'orders' => $orders,
            'profile' => StoreController::profileForForm(BillingProfile::query()->where('user_id', $member->id)->first()),
            'countries' => Countries::options(),
        ]);
    }
}
