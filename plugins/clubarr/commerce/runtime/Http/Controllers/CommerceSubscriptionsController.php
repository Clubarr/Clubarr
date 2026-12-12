<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionCancelReasons;
use App\Commerce\Subscriptions\SubscriptionChange;
use App\Commerce\Subscriptions\SubscriptionChanges;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Throwable;

/**
 * F5-6 admin subscriptions (revision 4 §7.3, UI §2): commerce.view reads a masked list and details;
 * commerce.subscriptions refreshes and cancels (cancel and settings need recent authentication). Every
 * action is audited. The provider confirms a cancellation before anything changes here.
 */
final class CommerceSubscriptionsController
{
    public function index(Request $request, CommerceMode $mode, SiteSettings $settings): Response
    {
        abort_unless($mode->enabled(), 404);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Subscription::STATUSES)],
            'q' => ['nullable', 'string', 'max:100'],
            'cancelling' => ['nullable', 'boolean'],
        ]);
        $query = $this->visible($request->user())->with(['member:id,name,email,is_admin', 'price.product', 'gatewayAccount:id,gateway,label']);
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if ($request->boolean('cancelling')) {
            $query->where('cancel_at_period_end', true);
        }
        if ($q = trim((string) ($filters['q'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($q)).'%';
            $query->where(fn (Builder $w) => $w->whereRaw('lower(public_id) like ?', [$like])
                ->orWhereRaw('lower(provider_subscription_ref) like ?', [$like])
                ->orWhereHas('price.product', fn (Builder $p) => $p->whereRaw('lower(name) like ?', [$like])));
        }

        return Inertia::render('CommerceSubscriptions', StudioLayout::for($request->user(), 'commerce-subscriptions') + [
            'filters' => ['status' => $filters['status'] ?? '', 'q' => $q, 'cancelling' => $request->boolean('cancelling')],
            'statuses' => Subscription::STATUSES,
            'canManage' => AdminRole::can($request->user(), Permission::COMMERCE_SUBSCRIPTIONS),
            'cancelReasons' => (string) $settings->get('commerce_cancel_reasons'),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'subscriptions' => $query->latest('id')->paginate(30)->withQueryString()->through(fn (Subscription $s) => self::row($s)),
        ]);
    }

    public function show(Request $request, CommerceMode $mode, string $subscription): Response
    {
        abort_unless($mode->enabled(), 404);
        $sub = $this->find($request, $subscription);
        $reasons = app(SubscriptionCancelReasons::class)->options();
        $row = self::row($sub) + [
            'providerRef' => $sub->provider_subscription_ref,
            'gatewayEnvironment' => $sub->gatewayAccount?->environment,
            'periodStart' => $sub->current_period_start?->toIso8601String(),
            'statusVersion' => $sub->status_version,
            'canceledAt' => $sub->canceled_at?->toIso8601String(),
            'cancelReason' => $sub->cancel_reason === null ? null : ($reasons[$sub->cancel_reason] ?? $sub->cancel_reason),
            'order' => $sub->order?->public_id,
            'changes' => SubscriptionChange::query()->with('toPrice.product')->where('subscription_id', $sub->id)->latest('id')->limit(10)->get()
                ->map(fn (SubscriptionChange $c) => ['id' => $c->public_id, 'status' => $c->status, 'plan' => $c->toPrice?->product->name,
                    'amount' => number_format($c->quote['amount_minor'] / 100, 2, '.', ''), 'currency' => $c->quote['currency'],
                    'effectiveAt' => $c->effective_at?->toIso8601String(), 'failure' => $c->failure_reason])->all(),
        ];
        // The member's free text is personal data: only with commerce.sensitive_data after recent authentication, and audited.
        if (AdminRole::can($request->user(), Permission::COMMERCE_SENSITIVE)) {
            $row['cancelComment'] = null;
            if ($sub->cancel_comment !== null && RequireRecentAuthentication::fresh($request) && $request->boolean('reveal')) {
                Audit::log('commerce.subscription.comment_viewed', $sub, ['subscription' => $sub->public_id]);
                $row['cancelComment'] = $sub->cancel_comment;
            }
            $row['hasComment'] = $sub->cancel_comment !== null;
        }

        return Inertia::render('CommerceSubscription', StudioLayout::for($request->user(), 'commerce-subscriptions') + [
            'subscription' => $row,
            'canManage' => AdminRole::can($request->user(), Permission::COMMERCE_SUBSCRIPTIONS),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'history' => AuditLog::query()->where('subject_type', $sub->getMorphClass())->where('subject_id', $sub->id)->latest('id')->limit(50)->get()
                ->map(fn (AuditLog $log) => ['action' => $log->action, 'at' => $log->created_at->toIso8601String(), 'byStaff' => $log->actor_id !== null && $log->actor_id !== $sub->user_id]),
            'reviewItems' => ReconciliationItem::query()->where('order_id', $sub->order_id)->latest('id')->limit(20)->get()
                ->map(fn (ReconciliationItem $i) => ['id' => $i->id, 'kind' => $i->kind, 'finding' => $i->finding, 'review' => $i->review_status]),
            'reviewUrl' => route('filament.admin.studio.commerce.reconciliation'),
        ]);
    }

    public function refresh(Request $request, string $subscription): RedirectResponse
    {
        $sub = $this->find($request, $subscription);
        try {
            app(SubscriptionLifecycle::class)->apply($sub);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The payment provider could not be reached. Nothing changed.')]);
        }
        Audit::log('commerce.subscription.admin_refresh', $sub, ['subscription' => $sub->public_id]);
        Inertia::flash('notice', __('Refreshed from the payment provider.'));

        return back();
    }

    public function cancel(Request $request, string $subscription): RedirectResponse
    {
        $sub = $this->find($request, $subscription);
        $data = $request->validate(['when' => ['required', Rule::in(['period_end', 'now'])], 'note' => ['nullable', 'string', 'max:500']]);
        $now = $data['when'] === 'now';
        $open = in_array($sub->status, ['active', 'trialing', 'past_due', 'suspended'], true) && $sub->provider_subscription_ref !== null;
        if (! $open || (! $now && $sub->cancel_at_period_end)) {
            return back()->withErrors(['subscription' => __('This subscription cannot be cancelled that way now.')]);
        }
        try {
            app(SubscriptionLifecycle::class)->cancel($sub, atPeriodEnd: ! $now);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The payment provider did not confirm the cancellation. Nothing changed.')]);
        }
        Audit::log('commerce.subscription.admin_cancel', $sub, ['subscription' => $sub->public_id, 'when' => $data['when'], 'note' => $data['note'] ?? null]);
        Inertia::flash('notice', $now ? __('Cancelled now at the payment provider.') : __('Cancels at the end of the paid period.'));

        return back();
    }

    /** F5-7: cancel a scheduled plan change (commerce.subscriptions + reauthentication); the provider confirms first. */
    public function cancelChange(Request $request, string $subscription, string $change): RedirectResponse
    {
        $sub = $this->find($request, $subscription);
        $row = SubscriptionChange::query()->where('subscription_id', $sub->id)->where('public_id', $change)->firstOrFail();
        try {
            app(SubscriptionChanges::class)->cancel($row, $request->user());
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['subscription' => __('The plan change could not be cancelled: :reason', ['reason' => $e instanceof InvalidArgumentException ? $e->getMessage() : __('the payment provider did not confirm')])]);
        }
        Inertia::flash('notice', __('The plan change is cancelled; the current plan continues.'));

        return back();
    }

    public function reasons(Request $request, SiteSettings $settings): RedirectResponse
    {
        $data = $request->validate(['reasons' => ['nullable', 'string', 'max:2000']]);
        $settings->set(['commerce_cancel_reasons' => trim((string) ($data['reasons'] ?? ''))]);
        Audit::log('commerce.subscription.reasons_changed');
        Inertia::flash('notice', __('Cancellation reasons saved.'));

        return back();
    }

    /** @return Builder<Subscription> */
    private function visible(User $staff): Builder
    {
        $query = Subscription::query();
        if (! AdminRole::full($staff)) {
            // Restricted staff never see other staff members' subscriptions (same rule as orders).
            $query->whereHas('member', fn ($member) => $member->where('is_admin', false));
        }

        return $query;
    }

    private function find(Request $request, string $publicId): Subscription
    {
        return $this->visible($request->user())->with(['member:id,name,email,is_admin', 'price.product', 'gatewayAccount', 'order:id,public_id'])
            ->where('public_id', $publicId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private static function row(Subscription $s): array
    {
        return [
            'id' => $s->public_id,
            'url' => route('filament.admin.studio.commerce.subscriptions.show', $s->public_id),
            'member' => CommerceOrdersController::maskedBuyer($s->member),
            'plan' => (string) ($s->price?->product->name ?? ''),
            'amount' => $s->price?->money()->decimal(), 'currency' => $s->price?->currency,
            'interval' => $s->price?->interval, 'intervalCount' => $s->price?->interval_count,
            'status' => $s->status,
            'cancelAtPeriodEnd' => $s->cancel_at_period_end,
            'periodEnd' => $s->current_period_end?->toIso8601String(),
            'scheduledChange' => $s->scheduled_price_id !== null,
            'gateway' => $s->gatewayAccount?->label,
        ];
    }
}
