<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\RenewalReminder;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** F5-5: the member's plan card, cancel at period end with an R11 reason, and R5 renewal reminders. */
class MemberSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private ProductLine $line;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK',
            'mail_enabled' => '1', 'mail_host' => 'smtp.test', 'mail_from_address' => 'club@example.com']);
        User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->line = ProductLine::query()->create(['name' => 'Plans']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function subscription(string $interval = 'month', array $attributes = [], ?User $owner = null): Subscription
    {
        $owner ??= $this->member;
        $product = new Product(['name' => $interval === 'year' ? 'Yearly' : 'Monthly', 'visible' => 'members', 'product_line_id' => $this->line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => $interval, 'interval_count' => 1]);
        $order = Order::query()->create(['user_id' => $owner->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        [$sub] = app(SubscriptionLifecycle::class)->start($order, 'https://x/r', 'https://x/c');
        FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        if ($attributes !== []) {
            Subscription::query()->whereKey($sub->id)->update($attributes);
        }

        return $sub->fresh();
    }

    public function test_the_billing_page_shows_the_plan_card(): void
    {
        $sub = $this->subscription('year');
        $this->subscription('month', [], User::factory()->create()); // someone else's

        $this->actingAs($this->member)->get('/my-billing')->assertOk()->assertInertia(fn ($p) => $p->component('MemberBilling')
            ->has('subscriptions', 1)
            ->where('subscriptions.0.id', $sub->public_id)
            ->where('subscriptions.0.plan', 'Yearly')
            ->where('subscriptions.0.amount', '49.00')
            ->where('subscriptions.0.interval', 'year')
            ->where('subscriptions.0.status', 'active')
            ->where('subscriptions.0.renewsAt', $sub->current_period_end->toIso8601String())
            ->where('subscriptions.0.reminderDays', 7)
            ->where('subscriptions.0.canCancel', true)
            ->has('cancelReasons'));
    }

    public function test_cancel_at_period_end_keeps_access_and_stores_the_reason(): void
    {
        $sub = $this->subscription();
        $end = $sub->current_period_end->toIso8601String();
        $this->actingAs($this->member)->post("/my-billing/subscriptions/{$sub->public_id}/cancel", ['reason' => 'too_expensive', 'comment' => 'Maybe later'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $fresh = $sub->fresh();
        $this->assertSame(['active', true, 'too_expensive', 'Maybe later'], [$fresh->status, $fresh->cancel_at_period_end, $fresh->cancel_reason, $fresh->cancel_comment]);
        $this->assertSame($end, $fresh->current_period_end->toIso8601String(), 'the paid period is untouched');
        $this->assertNotSame('Maybe later', DB::table('commerce_subscriptions')->where('id', $sub->id)->value('cancel_comment'), 'free text is encrypted at rest');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.subscription.cancel_requested')->exists());

        $this->get('/my-billing')->assertInertia(fn ($p) => $p->where('subscriptions.0.cancelAtPeriodEnd', true)->where('subscriptions.0.canCancel', false)
            ->where('subscriptions.0.endsAt', $end));
        $this->post("/my-billing/subscriptions/{$sub->public_id}/cancel")->assertSessionHasErrors('subscription');
    }

    public function test_cancel_validates_and_belongs_to_the_member(): void
    {
        $sub = $this->subscription();
        $this->actingAs($this->member)->post("/my-billing/subscriptions/{$sub->public_id}/cancel", ['reason' => 'made_up'])->assertSessionHasErrors('reason');
        $this->post("/my-billing/subscriptions/{$sub->public_id}/cancel", ['comment' => str_repeat('x', 1001)])->assertSessionHasErrors('comment');
        $this->assertFalse($sub->fresh()->cancel_at_period_end);

        $other = $this->subscription('month', [], User::factory()->create());
        $this->post("/my-billing/subscriptions/{$other->public_id}/cancel")->assertNotFound();
        $this->assertFalse($other->fresh()->cancel_at_period_end);

        $this->post("/my-billing/subscriptions/{$sub->public_id}/cancel")->assertSessionHasNoErrors(); // the reason is optional
        $this->assertTrue($sub->fresh()->cancel_at_period_end);
    }

    public function test_renewal_reminders_go_once_per_period_for_yearly_plans_by_default(): void
    {
        Notification::fake();
        $yearly = $this->subscription('year', ['current_period_end' => now()->addDays(5)]);
        $this->subscription('month', ['current_period_end' => now()->addDays(2)]);             // monthly: off by default
        $this->subscription('year', ['current_period_end' => now()->addDays(30)]);              // not yet
        $this->subscription('year', ['current_period_end' => now()->addDays(3), 'cancel_at_period_end' => true]); // will not renew

        $this->artisan('clubarr:commerce-renewal-reminders')->assertSuccessful();
        $this->artisan('clubarr:commerce-renewal-reminders')->assertSuccessful();
        $this->artisan('clubarr:commerce-outbox');

        $this->assertSame(1, OutboxItem::query()->where('kind', 'commerce.renewal_reminder')->count());
        Notification::assertSentToTimes($this->member, RenewalReminder::class, 1);
        Notification::assertSentTo($this->member, RenewalReminder::class, fn (RenewalReminder $n) => $n->subscriptionId === $yearly->id);
    }

    public function test_a_line_can_turn_reminders_on_for_monthly_plans(): void
    {
        Notification::fake();
        $this->line->forceFill(['renewal_reminder_days' => 3])->save();
        $this->subscription('month', ['current_period_end' => now()->addDays(2)]);
        $this->artisan('clubarr:commerce-renewal-reminders');
        $this->artisan('clubarr:commerce-outbox');
        Notification::assertSentToTimes($this->member, RenewalReminder::class, 1);

        $this->line->forceFill(['renewal_reminder_days' => 0])->save(); // explicitly off
        $this->subscription('year', ['current_period_end' => now()->addDays(2)]);
        $this->artisan('clubarr:commerce-renewal-reminders');
        $this->artisan('clubarr:commerce-outbox');
        Notification::assertSentToTimes($this->member, RenewalReminder::class, 1);
    }
}
