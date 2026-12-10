<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionChange;
use App\Commerce\Subscriptions\SubscriptionChanges;
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/** F5-7 (contract revision 2, Clubarr-dev #27): plan changes at renewal, behind a disabled gate, verified fail-closed. */
class PlanChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private ProductLine $line;

    private GatewayAccount $account;

    private Price $basic;

    private Price $premium;

    private Price $mini;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true, 'clubarr.commerce_plan_changes' => true]);
        FakeGateway::$failPlanChanges = false;
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]); // an installed site
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->line = ProductLine::query()->create(['name' => 'Plans']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $this->basic = $this->price('Basic', 4_900, 1);
        $this->premium = $this->price('Premium', 9_900, 2);
        $this->mini = $this->price('Mini', 1_900, 0);
    }

    private function price(string $name, int $amount, int $rank, ?ProductLine $line = null): Price
    {
        $product = new Product(['name' => $name, 'visible' => 'members', 'product_line_id' => ($line ?? $this->line)->id, 'rank' => $rank]);
        $product->kind = 'subscription';
        $product->save();

        return $product->prices()->create(['currency' => 'DKK', 'amount_minor' => $amount, 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 1]);
    }

    private function subscription(bool $paid = true): Subscription
    {
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => $this->basic->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        [$sub] = app(SubscriptionLifecycle::class)->start($order, 'https://x/r', 'https://x/c');
        if ($paid) {
            FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
            app(SubscriptionLifecycle::class)->apply($sub->fresh());
            Subscription::query()->whereKey($sub->id)->update(['active_slot' => 1]);
        }

        return $sub->fresh();
    }

    private function renew(Subscription $sub, bool $applyChange = true): void
    {
        $this->travelTo($sub->fresh()->current_period_end->copy()->addMinute());
        FakeGateway::renewSubscription((string) $sub->fresh()->provider_subscription_ref, true, $applyChange);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
    }

    /** @return list<array<string, mixed>> */
    private function events(string $kind): array
    {
        return OutboxItem::query()->where('kind', $kind)->orderBy('id')->get()->map(fn ($i) => $i->payload)->all();
    }

    public function test_the_gate_is_off_by_default(): void
    {
        config(['clubarr.commerce_plan_changes' => false]);
        $sub = $this->subscription();
        $this->expectException(InvalidArgumentException::class);
        try {
            app(SubscriptionChanges::class)->request($sub, $this->premium, $this->member);
        } finally {
            $this->assertSame(0, SubscriptionChange::query()->count());
        }
    }

    public function test_an_upgrade_is_scheduled_with_an_immutable_quote_and_applies_only_at_a_verified_renewal(): void
    {
        $sub = $this->subscription();
        $change = app(SubscriptionChanges::class)->request($sub, $this->premium, $this->member);

        $this->assertSame(['scheduled', 1, 9_900, 'DKK', $this->premium->public_id], [$change->status, $change->active_slot, $change->quote['amount_minor'], $change->quote['currency'], $change->quote['price']]);
        $this->assertSame($sub->current_period_end->toIso8601String(), $change->effective_at->toIso8601String());
        $this->assertSame([$this->premium->id, $this->basic->id], [$sub->fresh()->scheduled_price_id, $sub->fresh()->price_id], 'the old plan stays until renewal');
        $this->assertSame($this->premium->public_id, $this->events(SubscriptionEvents::CHANGE_SCHEDULED)[0]['to_price']);
        $this->assertSame([$this->basic->public_id], array_column($this->events(SubscriptionEvents::PERIOD_PAID), 'price'));

        $this->renew($sub);
        $paid = $this->events(SubscriptionEvents::PERIOD_PAID);
        $this->assertSame([$this->basic->public_id, $this->premium->public_id], array_column($paid, 'price'));
        $this->assertSame(9_900, $paid[1]['amount_minor']);
        $fresh = $sub->fresh();
        $this->assertSame([$this->premium->id, null, 'applied', null], [$fresh->price_id, $fresh->scheduled_price_id, $change->fresh()->status, $change->fresh()->active_slot]);
        $this->assertCount(1, $this->events(SubscriptionEvents::CHANGE_APPLIED));

        $this->renew($sub); // later renewals are verified against the applied quote
        $this->assertSame($this->premium->public_id, $this->events(SubscriptionEvents::PERIOD_PAID)[2]['price']);
    }

    public function test_a_renewal_at_the_old_terms_never_grants_the_upgrade(): void
    {
        $sub = $this->subscription();
        $change = app(SubscriptionChanges::class)->request($sub, $this->premium, $this->member);
        $this->renew($sub, applyChange: false); // the provider charged the old amount

        $this->assertSame($this->basic->public_id, $this->events(SubscriptionEvents::PERIOD_PAID)[1]['price']);
        $this->assertSame(['failed', 'renewal_at_old_terms'], [$change->fresh()->status, $change->fresh()->failure_reason]);
        $this->assertSame($this->basic->id, $sub->fresh()->price_id);
        $this->assertTrue(ReconciliationItem::query()->where('kind', 'plan_change_failed')->where('review_status', 'open')->exists());
        $this->assertSame([], $this->events(SubscriptionEvents::CHANGE_APPLIED));
    }

    public function test_a_downgrade_below_the_original_total_applies(): void
    {
        $sub = $this->subscription();
        app(SubscriptionChanges::class)->request($sub, $this->mini, $this->member);
        $this->renew($sub);
        $this->assertSame([$this->mini->public_id, 1_900], [$this->events(SubscriptionEvents::PERIOD_PAID)[1]['price'], $this->events(SubscriptionEvents::PERIOD_PAID)[1]['amount_minor']]);
        $this->assertSame($this->mini->id, $sub->fresh()->price_id);
    }

    public function test_requests_outside_the_rules_are_refused_before_any_provider_call(): void
    {
        $sub = $this->subscription();
        $other = $this->price('Elsewhere', 2_900, 1, ProductLine::query()->create(['name' => 'Other']));
        DB::table('commerce_capacity')->insert(['product_id' => $this->premium->product_id, 'capacity' => 10, 'used' => 0, 'reserved' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$sub, $other], [$sub, $this->basic], [$sub, $this->premium], [$this->subscription(paid: false), $this->mini]] as [$s, $target]) {
            try {
                app(SubscriptionChanges::class)->request($s, $target, $this->member);
                $this->fail('refused: '.$target->product->name);
            } catch (InvalidArgumentException) {
            }
        }
        Subscription::query()->whereKey($sub->id)->update(['cancel_at_period_end' => true]);
        try {
            app(SubscriptionChanges::class)->request($sub->fresh(), $this->mini, $this->member);
            $this->fail('refused while cancelling');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(0, SubscriptionChange::query()->count());
    }

    public function test_a_provider_error_leaves_the_request_for_review_and_never_schedules_twice(): void
    {
        $sub = $this->subscription();
        FakeGateway::$failPlanChanges = true;
        try {
            app(SubscriptionChanges::class)->request($sub, $this->premium, $this->member);
            $this->fail('the provider error is reported');
        } catch (\RuntimeException) {
        }
        $change = SubscriptionChange::query()->sole();
        $this->assertSame(['requested', 1], [$change->status, $change->active_slot]);
        $this->assertSame('provider_error', ReconciliationItem::query()->where('kind', 'plan_change_failed')->sole()->details['reason']);

        FakeGateway::$failPlanChanges = false;
        $this->expectException(InvalidArgumentException::class);
        app(SubscriptionChanges::class)->request($sub->fresh(), $this->mini, $this->member);
    }

    public function test_a_scheduled_change_can_be_cancelled_after_provider_confirmation(): void
    {
        $sub = $this->subscription();
        $change = app(SubscriptionChanges::class)->request($sub, $this->premium, $this->member);
        app(SubscriptionChanges::class)->cancel($change, $this->member);

        $this->assertSame(['canceled', null], [$change->fresh()->status, $change->fresh()->active_slot]);
        $this->assertNull($sub->fresh()->scheduled_price_id);
        $this->assertCount(1, $this->events(SubscriptionEvents::CHANGE_CANCELED));
        $this->renew($sub);
        $this->assertSame($this->basic->public_id, $this->events(SubscriptionEvents::PERIOD_PAID)[1]['price']);
        $this->assertSame(0, ReconciliationItem::query()->count());
    }

    public function test_members_change_and_keep_their_plan_from_my_billing_only_while_the_gate_is_on(): void
    {
        $sub = $this->subscription();
        $this->actingAs($this->member)->get('/my-billing')->assertInertia(fn ($p) => $p->has('subscriptions.0.changeOptions', 2));
        $this->post("/my-billing/subscriptions/{$sub->public_id}/change", ['price' => $this->premium->public_id])->assertSessionHasNoErrors();
        $this->assertSame($this->premium->id, $sub->fresh()->scheduled_price_id);
        $this->get('/my-billing')->assertInertia(fn ($p) => $p->where('subscriptions.0.canCancelChange', true)->has('subscriptions.0.changeOptions', 0));
        $this->post("/my-billing/subscriptions/{$sub->public_id}/change/cancel")->assertSessionHasNoErrors();
        $this->assertNull($sub->fresh()->scheduled_price_id);

        $stranger = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($stranger)->post("/my-billing/subscriptions/{$sub->public_id}/change", ['price' => $this->premium->public_id])->assertNotFound();

        config(['clubarr.commerce_plan_changes' => false]);
        $this->actingAs($this->member)->get('/my-billing')->assertInertia(fn ($p) => $p->has('subscriptions.0.changeOptions', 0));
        $this->post("/my-billing/subscriptions/{$sub->public_id}/change", ['price' => $this->premium->public_id])->assertNotFound();
    }

    public function test_admins_see_and_cancel_a_scheduled_change_with_reauthentication(): void
    {
        $admin = User::query()->where('is_admin', true)->firstOrFail();
        $sub = $this->subscription();
        $change = app(SubscriptionChanges::class)->request($sub, $this->premium, $this->member);
        $this->actingAs($admin)->get("/admin/commerce/subscriptions/{$sub->public_id}")
            ->assertInertia(fn ($p) => $p->where('subscription.changes.0.id', $change->public_id)->where('subscription.changes.0.status', 'scheduled'));
        $url = "/admin/commerce/subscriptions/{$sub->public_id}/changes/{$change->public_id}/cancel";
        $this->post($url)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->post($url)->assertSessionHasNoErrors();
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.subscription.change_canceled')->where('actor_id', $admin->id)->exists());
    }
}
