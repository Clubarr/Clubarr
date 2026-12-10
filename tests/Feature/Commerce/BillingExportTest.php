<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Money;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** §4.11 / UI §3.3: the member's own billing data export includes their documents; nothing of anyone else. */
class BillingExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_member_downloads_their_billing_data_with_documents(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['email_verified_at' => now(), 'name' => 'Anna Berg']);
        BillingProfile::query()->create(['user_id' => $member->id, 'name' => 'Anna Berg', 'country' => 'DK', 'address' => ['line1' => 'Street 2']]);
        SellerProfile::query()->create(['legal_name' => 'Kino', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'KC', 'active_from' => now()->subDay()]);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $product = new Product(['name' => 'Pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 10_000, 'tax_mode' => 'inclusive']);
        $make = fn (User $u) => tap(Order::query()->create(['user_id' => $u->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 10_000, 'discount_minor' => 0, 'total_minor' => 10_000, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_'.uniqid(),
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => $u->name, 'country' => 'DK'], 'tax_snapshot' => []]),
            fn ($o) => $o->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 10_000, 'kind' => 'access']));
        $receipt = app(Invoices::class)->issueReceipt($make($member));
        app(Invoices::class)->issueCreditNote($receipt, 're_1', Money::of(1_000, 'DKK'), 'Goodwill');
        app(Invoices::class)->issueReceipt($make(User::factory()->create(['name' => 'Someone Else'])));

        $response = $this->actingAs($member)->get('/my-billing/export')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment; filename="billing-data-', (string) $response->headers->get('Content-Disposition'));
        $data = json_decode((string) $response->getContent(), true);
        $this->assertSame('Anna Berg', $data['billing_profile']['name']);
        $this->assertCount(1, $data['orders']);
        $this->assertSame(['KC-000001'], array_column($data['receipts'], 'number'));
        $this->assertSame('KC-CN-000001', $data['receipts'][0]['credit_notes'][0]['number']);
        $this->assertSame('Anna Berg', $data['receipts'][0]['billed_to']['name']);
        $this->assertStringNotContainsString('Someone Else', json_encode($data));
        $this->assertArrayNotHasKey('checkout_ref', $data['orders'][0]);
    }
}
