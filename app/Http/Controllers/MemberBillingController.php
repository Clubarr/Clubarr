<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Price;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\CustomerPortalGateway;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderStatusView;
use App\Commerce\Payments\MemberPaymentHistory;
use App\Commerce\Subscriptions\RenewalReminders;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionCancelReasons;
use App\Commerce\Subscriptions\SubscriptionChange;
use App\Commerce\Subscriptions\SubscriptionChanges;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Models\User;
use App\Support\Countries;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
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
            'paymentHistory' => app(MemberPaymentHistory::class)->forMember($member),
            'profile' => StoreController::profileForForm(BillingProfile::query()->where('user_id', $member->id)->first()),
            'countries' => Countries::options(),
            'subscriptions' => self::subscriptions($member),
            'documents' => Invoice::query()->with('creditNotes')->where('user_id', $member->id)->latest('id')->limit(50)->get()->map(fn (Invoice $d) => [
                'id' => $d->public_id, 'number' => $d->display_number, 'issuedAt' => $d->issued_at->toIso8601String(),
                'total' => CommerceDocumentsController::decimal($d->gross_minor, $d->currency), 'currency' => $d->currency,
                'url' => route('filament.app.studio.billing.document', $d->public_id),
                'pdf' => route('filament.app.studio.billing.document.pdf', $d->public_id),
                'creditNotes' => $d->creditNotes->map(fn ($n) => ['id' => $n->public_id, 'number' => $n->display_number,
                    'total' => CommerceDocumentsController::decimal($n->gross_minor, $n->currency), 'url' => route('filament.app.studio.billing.credit-note', $n->public_id)])->values(),
            ]),
            'cancelReasons' => collect(app(SubscriptionCancelReasons::class)->options())->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
        ]);
    }

    /**
     * §4.11 / UI §3.3: the member's own billing data, including their documents (receipts with their credit
     * notes), as one JSON download. Only their own records; no provider secrets or internal references.
     */
    public function export(Request $request): HttpResponse
    {
        $member = $request->user();
        abort_unless(self::visible($member), 404);
        $profile = BillingProfile::query()->where('user_id', $member->id)->first();
        $money = fn (int $minor, string $currency) => CommerceDocumentsController::decimal($minor, $currency);
        $data = [
            'exported_at' => now()->toIso8601String(),
            'billing_profile' => $profile?->snapshot(),
            'payment_history' => app(MemberPaymentHistory::class)->forMember($member, null),
            'orders' => Order::query()->where('user_id', $member->id)->orderBy('id')->get()->map(fn (Order $o) => [
                'id' => $o->public_id, 'product' => $o->snapshot['product']['name'] ?? null, 'status' => $o->status, 'currency' => $o->currency,
                'subtotal' => $money($o->subtotal_minor, $o->currency), 'discount' => $money($o->discount_minor, $o->currency),
                'tax' => $o->tax_minor === null ? null : $money($o->tax_minor, $o->currency), 'total' => $money($o->total_minor, $o->currency),
                'promotion_code' => $o->snapshot['promotion']['code'] ?? null, 'created_at' => $o->created_at?->toIso8601String(), 'paid_at' => $o->paid_at?->toIso8601String(),
            ])->all(),
            'subscriptions' => Subscription::query()->with('price.product')->where('user_id', $member->id)->orderBy('id')->get()->map(fn (Subscription $s) => [
                'id' => $s->public_id, 'plan' => $s->price?->product->name, 'status' => $s->status, 'current_period_end' => $s->current_period_end?->toIso8601String(),
                'cancel_at_period_end' => $s->cancel_at_period_end, 'canceled_at' => $s->canceled_at?->toIso8601String(), 'cancel_reason' => $s->cancel_reason,
                'cancel_comment' => $s->cancel_comment,
            ])->all(),
            'receipts' => Invoice::query()->with('creditNotes')->where('user_id', $member->id)->orderBy('id')->get()->map(fn (Invoice $d) => [
                'number' => $d->display_number, 'issued_at' => $d->issued_at->toIso8601String(), 'currency' => $d->currency, 'seller' => $d->seller,
                'billed_to' => $d->buyer_snapshot, 'lines' => $d->lines_snapshot, 'net' => $money($d->net_minor, $d->currency),
                'tax' => $d->tax_minor === null ? null : $money($d->tax_minor, $d->currency), 'total' => $money($d->gross_minor, $d->currency),
                'credit_notes' => $d->creditNotes->map(fn ($n) => ['number' => $n->display_number, 'issued_at' => $n->issued_at->toIso8601String(),
                    'reason' => $n->reason, 'total' => $money($n->gross_minor, $n->currency)])->values()->all(),
            ])->all(),
        ];

        return response(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/json; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="billing-data-'.now()->format('Ymd').'.json"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Plan cards (revision 4 UI §3.3): what the member has, when it renews and whether it will. */
    private static function subscriptions(User $member): array
    {
        return Subscription::query()->with(['price.product.line', 'gatewayAccount'])->where('user_id', $member->id)->where('status', '!=', 'pending')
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
                    'canManagePayment' => self::portalGateway($s) !== null,
                    'changeOptions' => self::changeOptions($s),
                    'canCancelChange' => SubscriptionChanges::enabled() && SubscriptionChange::query()->where('subscription_id', $s->id)->where('status', 'scheduled')->exists(),
                ];
            })->all();
    }

    /** F5-7, only while the plan-change gate is on: other plans in the same line and currency (changes at renewal). */
    private static function changeOptions(Subscription $s): array
    {
        if (! SubscriptionChanges::enabled() || $s->product_line_id === null || $s->scheduled_price_id !== null || $s->cancel_at_period_end
            || ! in_array($s->status, ['active', 'trialing'], true) || $s->price === null) {
            return [];
        }

        return Price::query()->with('product')->where('active', true)->where('currency', $s->price->currency)->whereKeyNot($s->price_id)->whereNotNull('interval')
            ->whereHas('product', fn ($p) => $p->where('product_line_id', $s->product_line_id)->where('kind', 'subscription')->where('active', true)->whereNull('archived_at'))
            ->get()->map(fn (Price $p) => ['id' => $p->public_id, 'plan' => $p->product->name, 'amount' => $p->money()->decimal(), 'currency' => $p->currency,
                'interval' => $p->interval, 'intervalCount' => $p->interval_count])->values()->all();
    }

    /** F5-7: schedule a change at the next renewal; the current plan and its paid access continue until then. */
    public function change(Request $request, string $subscription): RedirectResponse
    {
        abort_unless(SubscriptionChanges::enabled(), 404);
        $sub = Subscription::query()->where('public_id', $subscription)->where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validate(['price' => ['required', 'string', 'ulid']]);
        $price = Price::query()->where('public_id', $data['price'])->first();
        try {
            if ($price === null) {
                throw new InvalidArgumentException('That plan is not available.');
            }
            app(SubscriptionChanges::class)->request($sub, $price, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['subscription' => __($e->getMessage())]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The payment provider did not confirm the change. We are looking into it; nothing changes for now.')]);
        }
        Inertia::flash('notice', __('Your plan changes at the next renewal. Until then nothing changes.'));

        return back();
    }

    public function cancelChange(Request $request, string $subscription): RedirectResponse
    {
        abort_unless(SubscriptionChanges::enabled(), 404);
        $sub = Subscription::query()->where('public_id', $subscription)->where('user_id', $request->user()->id)->firstOrFail();
        $change = SubscriptionChange::query()->where('subscription_id', $sub->id)->where('status', 'scheduled')->firstOrFail();
        try {
            app(SubscriptionChanges::class)->cancel($change, $request->user());
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The payment provider did not confirm. Nothing changed; please try again later.')]);
        }
        Inertia::flash('notice', __('The plan change is cancelled. Your current plan continues.'));

        return back();
    }

    private static function portalGateway(Subscription $s): ?CustomerPortalGateway
    {
        $gateway = $s->gatewayAccount === null ? null : app(GatewayRegistry::class)->get($s->gatewayAccount->gateway);

        return $gateway instanceof CustomerPortalGateway && $gateway->capabilities()->customerPortal
            && in_array($s->status, ['active', 'trialing', 'past_due'], true) && str_starts_with((string) $s->provider_subscription_ref, 'sub_') ? $gateway : null;
    }

    /** UI §3.3 "Manage payment method": the provider's portal for this member's own subscription. */
    public function portal(Request $request, string $subscription): HttpResponse|RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        $sub = Subscription::query()->with('gatewayAccount')->where('public_id', $subscription)->where('user_id', $request->user()->id)->firstOrFail();
        $gateway = self::portalGateway($sub);
        abort_if($gateway === null, 404);
        try {
            $url = $gateway->portalUrl($sub->gatewayAccount, (string) $sub->provider_subscription_ref, route('filament.app.studio.billing'));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The payment provider could not open the payment settings. Please try again later.')]);
        }

        return Inertia::location($url);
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
