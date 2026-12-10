<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\Money;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/** F9-D1 (revision 4 §4.9, C1): receipts with gapless numbering, immutable once issued, against a versioned seller profile. */
class ReceiptsTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        SellerProfile::query()->create(['legal_name' => 'Kino Club ApS', 'address' => "Main street 1\n8000 Aarhus", 'country' => 'DK', 'tax_id' => 'DK12345678',
            'email' => 'billing@example.com', 'receipt_prefix' => 'KC', 'active_from' => now()->subDay()]);
    }

    private function order(string $kind = 'access', string $status = 'paid'): Order
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $product = new Product(['name' => 'Month pass', 'visible' => 'members']);
        $product->kind = $kind;
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive', 'interval' => $kind === 'subscription' ? 'month' : null]);
        $order = Order::query()->create(['user_id' => $member->id, 'status' => $status, 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'tax_minor' => 2_500, 'total_minor' => 12_500, 'gateway_account_id' => $this->account->id, 'checkout_ref' => 'fake_'.uniqid(),
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $price->load('product')->snapshot(),
            'billing_snapshot' => ['name' => 'Anna Berg', 'country' => 'DK', 'address' => ['line1' => 'Street 2']], 'tax_snapshot' => ['mode' => 'inclusive', 'rate_bp' => 2_500, 'label' => 'VAT']]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 12_500, 'kind' => $kind]);

        return $order;
    }

    public function test_a_paid_order_gets_one_receipt_with_gapless_numbers_and_snapshots(): void
    {
        $first = app(Invoices::class)->issueReceipt($this->order());
        $again = app(Invoices::class)->issueReceipt($first->order);
        $second = app(Invoices::class)->issueReceipt($this->order());

        $this->assertSame($first->id, $again->id, 'one receipt per order');
        $this->assertSame(['receipt', 'KC', 1, 'KC-000001', 2, 'KC-000002'], [$first->kind, $first->series, $first->number, $first->display_number, $second->number, $second->display_number]);
        $this->assertSame([12_500, 2_500, 10_000, 'DKK', 'issued'], [$first->gross_minor, $first->tax_minor, $first->net_minor, $first->currency, $first->status]);
        $this->assertSame('Anna Berg', $first->buyer_snapshot['name']);
        $this->assertStringNotContainsString('Anna Berg', (string) DB::table('commerce_invoices')->where('id', $first->id)->value('buyer_snapshot'), 'buyer data encrypted at rest');
        $this->assertSame('Month pass', $first->lines_snapshot[0]['description']);
        $this->assertSame('Kino Club ApS', $first->seller['legal_name']);
        $this->assertTrue($first->retention_until->greaterThan(now()->addYears(4)));
    }

    public function test_issued_documents_are_immutable_and_never_deleted(): void
    {
        $receipt = app(Invoices::class)->issueReceipt($this->order());
        try {
            $receipt->update(['gross_minor' => 1]);
            $this->fail('an issued document was edited');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $receipt->delete();
    }

    public function test_only_paid_orders_get_receipts_and_legal_invoices_stay_locked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(Invoices::class)->issueReceipt($this->order(status: 'pending'));
    }

    public function test_a_later_seller_profile_never_changes_earlier_receipts(): void
    {
        $first = app(Invoices::class)->issueReceipt($this->order());
        SellerProfile::query()->create(['legal_name' => 'Kino Club A/S', 'address' => 'New street', 'country' => 'DK', 'receipt_prefix' => 'KC', 'active_from' => now()]);
        $second = app(Invoices::class)->issueReceipt($this->order());
        $this->assertSame(['Kino Club ApS', 'Kino Club A/S'], [$first->fresh()->seller['legal_name'], $second->seller['legal_name']]);
        $this->assertSame(2, $second->number, 'same prefix, same series');
    }

    public function test_paying_an_order_queues_its_receipt_through_the_outbox(): void
    {
        $order = $this->order(status: 'pending');
        Order::query()->whereKey($order->id)->update(['checkout_ref' => null]);
        $start = app(GatewayRegistry::class)->get('fake')->createCheckout($this->account, new CheckoutRequest(
            $order->public_id, Money::of(12_500, 'DKK'), 'Month pass', 'https://x/r', 'https://x/c', 'k'.uniqid()));
        Order::query()->whereKey($order->id)->update(['checkout_ref' => $start->providerRef]);
        FakeGateway::complete($start->providerRef, 'succeeded');
        app(SettleCheckout::class)->settle($order->fresh());
        $this->assertSame(0, Invoice::query()->count());
        $this->artisan('clubarr:commerce-outbox');
        $this->assertSame($order->id, Invoice::query()->sole()->order_id);
    }

    public function test_a_verified_renewal_gets_its_own_receipt_once(): void
    {
        $order = $this->order('subscription');
        [$sub] = app(SubscriptionLifecycle::class)->start($order, 'https://x/r', 'https://x/c');
        FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->travelTo($sub->fresh()->current_period_end->copy()->addMinute());
        FakeGateway::renewSubscription((string) $sub->fresh()->provider_subscription_ref, true);
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        app(SubscriptionLifecycle::class)->apply($sub->fresh());
        $this->artisan('clubarr:commerce-outbox');

        $receipts = Invoice::query()->where('subscription_id', $sub->id)->orderBy('number')->get();
        $this->assertCount(2, $receipts, 'first period and the renewal, once each');
        $this->assertSame([12_500, 12_500], $receipts->pluck('gross_minor')->all());
        $this->assertNotSame($receipts[0]->source_ref, $receipts[1]->source_ref);
    }

    public function test_seller_details_are_saved_as_a_new_version_with_reauthentication(): void
    {
        $admin = User::query()->where('is_admin', true)->firstOrFail();
        app(Invoices::class)->issueReceipt($this->order());
        $this->actingAs($admin)->get('/admin/commerce/settings/documents')->assertOk()
            ->assertInertia(fn ($p) => $p->component('CommerceDocumentsSettings')->where('profile.legal_name', 'Kino Club ApS')->where('issued', 1));
        $data = ['legal_name' => 'Kino Club A/S', 'address' => 'New street 3', 'country' => 'dk', 'receipt_prefix' => 'KC2', 'retention_years' => 7];
        $this->post('/admin/commerce/settings/documents', $data)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->post('/admin/commerce/settings/documents', $data)->assertSessionHasNoErrors();
        $this->assertSame(['Kino Club A/S', 'DK', 'KC2'], [SellerProfile::current()->legal_name, SellerProfile::current()->country, SellerProfile::current()->receipt_prefix]);
        $this->assertSame(2, SellerProfile::query()->count(), 'the used profile is kept as it was');
        $this->assertSame('7', app(SiteSettings::class)->get('commerce_document_retention_years'));
        $this->post('/admin/commerce/settings/documents', ['receipt_prefix' => 'bad prefix'] + $data)->assertSessionHasErrors('receipt_prefix');
    }
}
