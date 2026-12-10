<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\CreditNote;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Support\Money;
use App\Http\Controllers\CommerceDocumentsController;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/** F9 credit notes (revision 4 §4.9): one per refund or correction, never above what is left, immutable, own gapless series. */
class CreditNotesTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $receipt;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]);
        SellerProfile::query()->create(['legal_name' => 'Kino', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'KC', 'active_from' => now()->subDay()]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $product = new Product(['name' => 'Pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 10_000, 'tax_mode' => 'inclusive']);
        $order = Order::query()->create(['user_id' => $member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 10_000, 'discount_minor' => 0, 'tax_minor' => 2_000, 'total_minor' => 10_000, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_1',
            'idempotency_key' => hash('sha256', 'o'), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'Anna', 'country' => 'DK'], 'tax_snapshot' => ['mode' => 'inclusive']]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 10_000, 'kind' => 'access']);
        $this->receipt = app(Invoices::class)->issueReceipt($order);
    }

    public function test_a_partial_and_a_final_credit_note_use_their_own_series_and_never_exceed_the_receipt(): void
    {
        $invoices = app(Invoices::class);
        $first = $invoices->issueCreditNote($this->receipt, 're_1', Money::of(4_000, 'DKK'), 'Partial refund');
        $again = $invoices->issueCreditNote($this->receipt, 're_1', Money::of(4_000, 'DKK'), 'Partial refund');
        $second = $invoices->issueCreditNote($this->receipt, 're_2', Money::of(6_000, 'DKK'), 'Rest');

        $this->assertSame($first->id, $again->id, 'one credit note per refund reference');
        $this->assertSame(['KC-CN', 1, 'KC-CN-000001', 2], [$first->series, $first->number, $first->display_number, $second->number]);
        $this->assertSame([4_000, 800, 3_200], [$first->gross_minor, $first->tax_minor, $first->net_minor], 'tax in the receipt\'s proportion');
        $this->assertSame('Anna', $first->buyer_snapshot['name']);
        $this->assertSame($this->receipt->id, $first->invoice_id);

        $this->expectException(InvalidArgumentException::class);
        $invoices->issueCreditNote($this->receipt, 're_3', Money::of(1, 'DKK'), 'Too much');
    }

    public function test_currency_must_match_and_credit_notes_are_immutable(): void
    {
        try {
            app(Invoices::class)->issueCreditNote($this->receipt, 're_x', Money::of(100, 'EUR'), 'x');
            $this->fail('another currency was credited');
        } catch (InvalidArgumentException) {
        }
        $note = app(Invoices::class)->issueCreditNote($this->receipt, 're_1', Money::of(1_000, 'DKK'), 'x');
        try {
            $note->update(['gross_minor' => 1]);
            $this->fail('a credit note was edited');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $note->delete();
    }

    public function test_the_member_and_staff_see_credit_notes_next_to_the_receipt(): void
    {
        $note = app(Invoices::class)->issueCreditNote($this->receipt, 're_1', Money::of(1_000, 'DKK'), 'Goodwill');
        $member = User::query()->findOrFail($this->receipt->user_id);
        $this->actingAs($member)->get('/my-billing')->assertInertia(fn ($p) => $p->where('documents.0.creditNotes.0.number', 'KC-CN-000001'));
        $this->get("/my-billing/credit-notes/{$note->public_id}")->assertOk()->assertSee('KC-CN-000001')->assertSee('KC-000001')->assertSee('Goodwill')
            ->assertHeader('Content-Security-Policy', CommerceDocumentsController::CSP);
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get("/my-billing/credit-notes/{$note->public_id}")->assertNotFound();
        $this->assertInstanceOf(CreditNote::class, $note);
    }

    public function test_staff_see_credit_notes_masked_and_audited(): void
    {
        $note = app(Invoices::class)->issueCreditNote($this->receipt, 're_1', Money::of(1_000, 'DKK'), 'Goodwill');
        $admin = User::query()->where('is_admin', true)->firstOrFail();
        $this->actingAs($admin)->get('/admin/commerce/documents')->assertInertia(fn ($p) => $p->where('documents.data.0.creditNotes.0.number', 'KC-CN-000001'));
        $this->get("/admin/commerce/credit-notes/{$note->public_id}")->assertOk()->assertSee('KC-CN-000001')->assertDontSee('Anna');
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->get("/admin/commerce/credit-notes/{$note->public_id}?full=1")->assertSee('Anna');
        $this->assertSame(2, AuditLog::query()->whereIn('action', ['commerce.document.viewed', 'commerce.sensitive_data.viewed'])->where('subject_type', $note->getMorphClass())->count());
    }
}
