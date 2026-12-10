<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\Subscription;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * R8 retention (Clubarr-dev coordination with ChatGPT): an ended subscription outlives the member's account
 * with user_id cleared; an account whose subscription could still charge stays protected by FinancialDeletion.
 */
class SubscriptionRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(User $member, string $status): Subscription
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members']);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month']);
        $order = Order::query()->create(['user_id' => $member->id, 'status' => 'fulfilled', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'X', 'country' => 'DK'], 'tax_snapshot' => []]);

        return Subscription::query()->create(['user_id' => $member->id, 'order_id' => $order->id, 'price_id' => $price->id, 'gateway_account_id' => $account->id,
            'provider_subscription_ref' => 'fake_sub_'.uniqid(), 'status' => $status]);
    }

    public function test_ended_subscriptions_keep_their_history_after_the_account_is_deleted(): void
    {
        $member = User::factory()->create();
        $canceled = $this->subscription($member, 'canceled');
        $expired = $this->subscription($member, 'expired');
        $member->delete();

        $this->assertNull($canceled->fresh()->user_id);
        $this->assertSame([$canceled->provider_subscription_ref, 'canceled'], [$canceled->fresh()->provider_subscription_ref, $canceled->fresh()->status]);
        $this->assertNotNull($expired->fresh());
    }

    public function test_an_account_with_a_subscription_that_could_still_charge_is_never_deleted(): void
    {
        foreach (['pending', 'active', 'trialing', 'past_due', 'suspended'] as $status) {
            $member = User::factory()->create();
            $sub = $this->subscription($member, $status);
            try {
                $member->delete();
                $this->fail("deleted with a {$status} subscription");
            } catch (ValidationException) { // FinancialDeletion refuses while a subscription can still charge
            }
            $this->assertNotNull(User::query()->find($member->id), $status);
            $this->assertSame($member->id, $sub->fresh()->user_id);
        }
    }
}
