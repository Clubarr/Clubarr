<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\CreditNote;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\FinancialDeletion;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\PaymentLedger;
use App\Commerce\Payments\SandboxRefunds;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/** F9: sandbox refund reservations, idempotency and credit-note delivery. */
class SandboxRefundsTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $receipt;

    private Order $order;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        config(['clubarr.commerce_fake_gateway' => true]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        SellerProfile::query()->create(['legal_name' => 'Kino', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'KC', 'active_from' => now()->subDay()]);
        $member = User::factory()->create(['email_verified_at' => now()]);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $product = new Product(['name' => 'Pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 10_000, 'tax_mode' => 'inclusive']);
        $order = Order::query()->create(['user_id' => $member->id, 'status' => 'fulfilled', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 10_000, 'discount_minor' => 0, 'tax_minor' => 2_000, 'total_minor' => 10_000, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_1',
            'idempotency_key' => hash('sha256', 'o'), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'Anna', 'country' => 'DK'], 'tax_snapshot' => ['mode' => 'inclusive']]);
        $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 10_000, 'kind' => 'access']);
        cache()->put('commerce:fake:payment:fake_1', ['status' => 'succeeded', 'amount' => 10000, 'currency' => 'DKK', 'order' => $order->public_id, 'refunded' => 0], 3600);
        DB::transaction(fn () => app(PaymentLedger::class)->recordCapture($order, app(FakeGateway::class)->fetchPayment($account, 'fake_1')));
        $this->order = $order;
        $this->receipt = app(Invoices::class)->issueReceipt($order);
    }

    public function test_partial_refund_is_recorded_once_and_queues_one_credit_note(): void
    {
        $service = app(SandboxRefunds::class);
        $id = $service->refund($this->order, Money::of(4000, 'DKK'), 'first', $this->admin);
        $this->assertSame($id, $service->refund($this->order, Money::of(4000, 'DKK'), 'first', $this->admin));
        $this->assertDatabaseCount('commerce_refunds', 1);
        $this->assertDatabaseHas('commerce_refunds', ['id' => $id, 'status' => 'succeeded', 'amount_minor' => 4000, 'currency' => 'DKK']);
        $this->assertSame(4000, cache()->get('commerce:fake:payment:fake_1')['refunded']);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $this->order->id, 'status' => 'partially_refunded']);

        app(Outbox::class)->runDue();
        $this->assertDatabaseHas('commerce_outbox', ['key' => SandboxRefunds::NOTE_KIND.':'.$id, 'status' => 'done']);
        $this->assertDatabaseCount('commerce_credit_notes', 1);
        $service->issueCreditNote($id);
        $this->assertDatabaseCount('commerce_credit_notes', 1);
        $this->assertSame(4000, CreditNote::query()->sole()->gross_minor);
        $this->assertSame($this->receipt->id, CreditNote::query()->sole()->invoice_id);
    }

    public function test_refunds_cannot_exceed_capture_or_reuse_key_with_different_amount(): void
    {
        $service = app(SandboxRefunds::class);
        $service->refund($this->order, Money::of(4000, 'DKK'), 'first', $this->admin);
        foreach (['first', 'second'] as $key) {
            try {
                $service->refund($this->order, Money::of(6001, 'DKK'), $key, $this->admin);
                $this->fail('Invalid refund accepted.');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('commerce_refunds', 1);
                $this->assertSame(4000, cache()->get('commerce:fake:payment:fake_1')['refunded']);
            }
        }
        $service->refund($this->order, Money::of(6000, 'DKK'), 'final', $this->admin);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $this->order->id, 'status' => 'refunded']);
        $this->assertSame(10000, cache()->get('commerce:fake:payment:fake_1')['refunded']);
    }

    public function test_admin_refund_endpoint_requires_confirmation_and_fresh_authentication(): void
    {
        config(['clubarr.commerce_sandbox_admin_refunds' => true]);
        $url = '/admin/commerce/orders/'.$this->order->public_id.'/refund';
        $body = ['amount' => '40.00', 'request_key' => 'admin-refund', 'confirmed' => true];
        $this->actingAs($this->admin)->postJson($url, $body)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->postJson($url, array_replace($body, ['confirmed' => false]))->assertUnprocessable();
        $this->assertDatabaseCount('commerce_refunds', 0);
        $this->postJson($url, $body)->assertOk()->assertJson(['status' => 'succeeded']);
        $this->postJson($url, $body)->assertOk();
        $this->assertDatabaseCount('commerce_refunds', 1);
        $this->assertSame('partially_refunded', $this->order->fresh()->status);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))
            ->postJson($url, $body)->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson($url, $body)->assertForbidden();
    }

    public function test_member_cannot_start_a_refund(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            app(SandboxRefunds::class)->refund($this->order, Money::of(1000, 'DKK'), 'member', User::query()->findOrFail($this->order->user_id));
        } finally {
            $this->assertDatabaseCount('commerce_refunds', 0);
            $this->assertSame(0, cache()->get('commerce:fake:payment:fake_1')['refunded']);
        }
    }

    public function test_unknown_provider_result_blocks_further_refund_attempts(): void
    {
        cache()->forget('commerce:fake:payment:fake_1');
        $service = app(SandboxRefunds::class);
        try {
            $service->refund($this->order, Money::of(1000, 'DKK'), 'first', $this->admin);
            $this->fail('Missing provider payment was accepted.');
        } catch (RuntimeException) {
            $this->assertDatabaseHas('commerce_refunds', ['status' => 'pending']);
            $this->assertNotEmpty(app(CommerceMode::class)->obligations());
            $this->assertNotNull(FinancialDeletion::reason(User::query()->findOrFail($this->order->user_id)));
        }
        $this->expectException(InvalidArgumentException::class);
        $service->refund($this->order, Money::of(1000, 'DKK'), 'second', $this->admin);
    }
}
