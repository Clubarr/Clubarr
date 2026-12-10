<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\ReceiptPdf;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** C3: hardened Dompdf receipts: access control, no file access or SSRF, no HTML injection, bounded resources, Unicode. */
class ReceiptPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private function receipt(string $name, array $lines = [], array $buyerExtra = []): Invoice
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->member ??= User::factory()->create(['email_verified_at' => now()]);
        SellerProfile::query()->firstOrCreate(['receipt_prefix' => 'KC'], ['legal_name' => 'Kino Club ApS', 'address' => "Main street 1\n8000 Aarhus", 'country' => 'DK', 'active_from' => now()->subDay()]);
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $product = new Product(['name' => 'Pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive']);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 12_500, 'discount_minor' => 0, 'total_minor' => 12_500, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_'.uniqid(),
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $price->load('product')->snapshot(),
            'billing_snapshot' => $buyerExtra + ['name' => $name, 'country' => 'DK'], 'tax_snapshot' => []]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 12_500, 'kind' => 'access']);
        $receipt = app(Invoices::class)->issueReceipt($order);
        if ($lines !== []) {
            DB::table('commerce_invoices')->where('id', $receipt->id)->update(['lines_snapshot' => json_encode($lines)]); // test data only

            return $receipt->fresh();
        }

        return $receipt;
    }

    public function test_the_renderer_is_hardened(): void
    {
        $o = ReceiptPdf::options();
        $this->assertFalse($o->getIsRemoteEnabled());
        $this->assertFalse($o->getIsPhpEnabled());
        $this->assertFalse($o->getIsJavascriptEnabled());
        $this->assertSame(['file://'], array_keys($o->getAllowedProtocols()));
        $this->assertCount(2, $o->getChroot());
        $this->assertStringStartsWith(storage_path(), $o->getFontCache());
    }

    public function test_hostile_buyer_data_is_text_not_markup_files_or_requests(): void
    {
        Http::preventStrayRequests();
        $evil = '<img src="http://127.0.0.1:9/ssrf"><img src="file:///etc/passwd"><style>@import url(http://127.0.0.1:9/x.css)</style><script>alert(1)</script><?php echo 1; ?>';
        $receipt = $this->receipt($evil, [], ['address' => ['<link rel=stylesheet href="file:///etc/shadow">']]);
        $html = view('commerce.receipt-pdf', ['doc' => $receipt, 'buyer' => $receipt->buyer_snapshot, 'money' => fn (int $m) => (string) $m])->render();
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<link', $html);
        $this->assertStringContainsString('&lt;img src=&quot;http://127.0.0.1:9/ssrf&quot;&gt;', $html);

        $pdf = app(ReceiptPdf::class)->render($receipt);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringNotContainsString('root:x:0:0', $pdf, 'no local file content');
    }

    public function test_unicode_names_render_with_the_bundled_font_and_resources_stay_bounded(): void
    {
        $lines = array_map(fn ($i) => ['description' => "Line {$i} æøå ÆØÅ ł ü ß Ω Ж ğ", 'quantity' => 1, 'unit_minor' => 100, 'total_minor' => 100], range(1, 60));
        $receipt = $this->receipt('Åse Łukasz Müller Ωmega Жанна', $lines);
        $start = microtime(true);
        $pdf = app(ReceiptPdf::class)->render($receipt);
        $this->assertLessThan(10, microtime(true) - $start, 'renders quickly');
        $this->assertLessThan(500_000, strlen($pdf), 'bounded size');
        $this->assertStringContainsString('DejaVuSans', $pdf, 'the bundled Unicode font is embedded');
    }

    public function test_pdf_access_follows_the_document_rules(): void
    {
        $admin = User::factory()->create(['is_admin' => true]); // an installed site
        $receipt = $this->receipt('Anna Berg');
        $this->actingAs($this->member)->get("/my-billing/documents/{$receipt->public_id}/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'attachment; filename="receipt-KC-000001.pdf"');
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get("/my-billing/documents/{$receipt->public_id}/pdf")->assertNotFound();

        $this->actingAs($admin)->get("/admin/commerce/documents/{$receipt->public_id}/pdf")->assertOk();
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.document.viewed')->get()->contains(fn ($l) => ($l->meta['format'] ?? null) === 'pdf'));
        auth()->guard()->logout();
        $this->get("/my-billing/documents/{$receipt->public_id}/pdf")->assertRedirect();
    }
}
