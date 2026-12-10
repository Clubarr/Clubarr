<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Price;
use App\Commerce\CommerceMode;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderStatusView;
use App\Commerce\Subscriptions\RenewalReminders;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionCancelReasons;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Models\User;
use App\Support\Countries;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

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
            'subscriptions' => self::subscriptions($member),
            'cancelReasons' => collect(app(SubscriptionCancelReasons::class)->options())->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
        ]);
    }

    /** Plan cards (revision 4 UI §3.3): what the member has, when it renews and whether it will. */
    private static function subscriptions(User $member): array
    {
        return Subscription::query()->with(['price.product.line'])->where('user_id', $member->id)->where('status', '!=', 'pending')
            ->latest('id')->limit(20)->get()->map(function (Subscription $s): array {
                $cancelling = $s->cancel_at_period_end;

                return [
                    'id' => $s->public_id,
                    'plan' => (string) ($s->price?->product->name ?? ''),
                    'amount' => $s->price?->money()->decimal(), 'currency' => $s->price?->currency,
                    'interval' => $s->price?->interval, 'intervalCount' => $s->price?->interval_count,
                    'status' => $s->status,
                    'renewsAt' => $cancelling ? null : $s->current_period_end?->toIso8601String(),
                    'endsAt' => $cancelling ? $s->current_period_end?->toIso8601String() : null,
                    'trialEndsAt' => $s->trial_ends_at?->toIso8601String(),
                    'cancelAtPeriodEnd' => $cancelling,
                    'scheduledPlan' => $s->scheduled_price_id === null ? null : Price::query()->with('product')->find($s->scheduled_price_id)?->product?->name,
                    'reminderDays' => RenewalReminders::daysFor($s),
                    'canCancel' => self::cancellable($s),
                ];
            })->all();
    }

    private static function cancellable(Subscription $s): bool
    {
        return ! $s->cancel_at_period_end && in_array($s->status, ['active', 'trialing', 'past_due'], true) && $s->provider_subscription_ref !== null;
    }

    /** Cancel at period end (§5.3): paid access stays until the period ends; an optional R11 reason. */
    public function cancel(Request $request, string $subscription): RedirectResponse
    {
        $sub = Subscription::query()->where('public_id', $subscription)->where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validate([
            'reason' => ['nullable', 'string', Rule::in(array_keys(app(SubscriptionCancelReasons::class)->options()))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! self::cancellable($sub)) {
            return back()->withErrors(['subscription' => __('This plan cannot be cancelled now.')]);
        }
        try {
            app(SubscriptionLifecycle::class)->cancel($sub, atPeriodEnd: true);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The payment provider did not confirm the cancellation. Nothing changed; please try again later.')]);
        }
        $sub->forceFill(['cancel_reason' => $data['reason'] ?? null, 'cancel_comment' => isset($data['comment']) ? trim($data['comment']) : null])->save();

        Inertia::flash('notice', __('Your plan will end on :date. You keep access until then.', ['date' => (string) $sub->fresh()->current_period_end?->translatedFormat(__('j F Y'))]));

        return back();
    }
}
