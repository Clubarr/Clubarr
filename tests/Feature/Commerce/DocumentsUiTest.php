<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F9-D2: documents for admins (Billing & Payments → Documents) and members (My Billing), and the authorised receipt view. */
class DocumentsUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Invoice $receipt;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now(), 'name' => 'Anna Berg', 'email' => 'anna@example.com']);
        SellerProfile::query()->create(['legal_name' => 'Kino <Club> ApS', 'address' => 'Main street 1', 'country' => 'DK', 'receipt_prefix' => 'KC', 'active_from' => now()->subDay()]);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $product = new Product(['name' => 'Month <pass>', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive']);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'tax_minor' => 2_500, 'total_minor' => 12_500, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_1',
            'idempotency_key' => hash('sha256', 'o'), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'Anna Berg', 'country' => 'DK'], 'tax_snapshot' => ['mode' => 'inclusive']]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 12_500, 'kind' => 'access']);
        $this->receipt = app(Invoices::class)->issueReceipt($order);
    }

    public function test_the_member_sees_and_opens_only_their_own_receipts(): void
    {
        $this->actingAs($this->member)->get('/my-billing')->assertInertia(fn ($p) => $p->where('documents.0.number', 'KC-000001')
            ->where('documents.0.url', route('filament.app.studio.billing.document', $this->receipt->public_id)));
        $page = $this->get("/my-billing/documents/{$this->receipt->public_id}")->assertOk()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
        $html = $page->getContent();
        $this->assertStringContainsString('KC-000001', $html);
        $this->assertStringContainsString('Kino &lt;Club&gt; ApS', $html, 'values are escaped');
        $this->assertStringContainsString('Month &lt;pass&gt;', $html);
        $this->assertStringContainsString('125.00 DKK', $html);
        $this->assertStringNotContainsString('<script', $html);

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get("/my-billing/documents/{$this->receipt->public_id}")->assertNotFound();
    }

    public function test_admins_list_documents_and_each_view_is_audited(): void
    {
        $this->actingAs($this->admin)->get('/admin/commerce/documents')->assertOk()->assertInertia(fn ($p) => $p->component('CommerceDocuments')
            ->where('documents.data.0.number', 'KC-000001')->where('documents.data.0.member', 'A. B. · @example.com')->where('documents.data.0.gross', '125.00'));
        $this->get("/admin/commerce/documents/{$this->receipt->public_id}")->assertOk()->assertDontSee('Anna Berg')->assertSee('A. B.');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.document.viewed')->where('actor_id', $this->admin->id)->exists());
        $this->get("/admin/commerce/documents/{$this->receipt->public_id}?full=1")->assertDontSee('Anna Berg'); // not recently authenticated
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->get("/admin/commerce/documents/{$this->receipt->public_id}?full=1")->assertSee('Anna Berg');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.sensitive_data.viewed')->exists());
    }

    public function test_legal_hold_needs_its_own_permission_and_reauthentication(): void
    {
        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'V', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $viewer = User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
        $url = "/admin/commerce/documents/{$this->receipt->public_id}/legal-hold";
        $this->actingAs($viewer)->get('/admin/commerce/documents')->assertOk();
        $this->post($url, ['hold' => true])->assertForbidden();

        $this->actingAs($this->admin)->post($url, ['hold' => true])->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->post($url, ['hold' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->receipt->fresh()->legal_hold);

        $this->actingAs($viewer)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->get("/admin/commerce/documents/{$this->receipt->public_id}?full=1")
            ->assertOk()->assertDontSee('Anna Berg'); // commerce.view alone never reveals the buyer
    }
}
