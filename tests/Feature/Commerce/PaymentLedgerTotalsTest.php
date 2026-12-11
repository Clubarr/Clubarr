<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\PaymentLedger;
use App\Commerce\Payments\PaymentLedgerTotals;
use App\Commerce\Support\Money;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class PaymentLedgerTotalsTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true]);
    }

    private function capture(string $ref, string $currency, int $amount): int
    {
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id, 'status' => 'fulfilled', 'payment_source' => 'gateway',
            'billing_snapshot' => ['name' => 'Test'], 'tax_snapshot' => [], 'snapshot' => [],
            'currency' => $currency, 'subtotal_minor' => $amount, 'discount_minor' => 0, 'total_minor' => $amount,
            'gateway_account_id' => $this->account->id, 'checkout_ref' => $ref, 'idempotency_key' => hash('sha256', $ref),
            'paid_at' => now(),
        ]);
        DB::transaction(fn () => app(PaymentLedger::class)->recordCapture($order, new PaymentSnapshot($ref, 'succeeded', Money::of($amount, $currency), $order->public_id, null, 'sandbox')));

        return (int) DB::table('commerce_payments')->where('provider_payment_ref', $ref)->value('id');
    }

    private function refund(int $payment, int $amount, string $currency, string $status): void
    {
        $order = Order::query()->findOrFail(DB::table('commerce_payments')->where('id', $payment)->value('order_id'));
        $seller = SellerProfile::query()->create(['legal_name' => 'Test', 'address' => 'Test', 'country' => 'DK', 'receipt_prefix' => 'T'.$payment, 'active_from' => now()->subDay()]);
        $invoice = Invoice::query()->create([
            'kind' => 'receipt', 'series' => $seller->receipt_prefix, 'number' => 1,
            'order_id' => $order->id, 'user_id' => $order->user_id, 'source_ref' => 'order:'.$order->public_id,
            'seller_profile_id' => $seller->id, 'seller' => $seller->printable(), 'buyer_snapshot' => ['name' => 'Test'],
            'lines_snapshot' => [], 'currency' => $currency, 'gross_minor' => $order->total_minor, 'net_minor' => $order->total_minor,
            'tax_treatment' => 'none', 'status' => 'issued', 'issued_at' => now(), 'retention_until' => now()->addYear()->toDateString(),
        ]);
        DB::table('commerce_refunds')->insert([
            'payment_id' => $payment, 'invoice_id' => $invoice->id, 'idempotency_key' => hash('sha256', (string) $payment),
            'provider_refund_ref' => $status === 'succeeded' ? 'refund_'.$payment : null, 'amount_minor' => $amount,
            'currency' => $currency, 'status' => $status, 'reason' => 'Sandbox refund', 'initiated_by' => 'admin',
            'confirmed_at' => $status === 'succeeded' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_totals_separate_currencies_and_recorded_refunds_without_inventing_fees_or_net(): void
    {
        $dkk = $this->capture('dkk', 'DKK', 10000);
        $eur = $this->capture('eur', 'EUR', 2000);
        $this->refund($dkk, 3000, 'DKK', 'succeeded');
        $this->refund($eur, 500, 'EUR', 'pending');
        $result = app(PaymentLedgerTotals::class)->totals(now()->subDay(), now()->addDay());
        $this->assertSame('recorded_sandbox_captures', $result['scope']);
        $this->assertFalse($result['complete']);
        $this->assertSame(['captured' => 10000, 'payments' => 1, 'refunds' => 3000, 'pending_refunds' => 0, 'fees' => null, 'disputes' => null, 'net' => null], $result['currencies']['DKK']);
        $this->assertSame(['captured' => 2000, 'payments' => 1, 'refunds' => 0, 'pending_refunds' => 1, 'fees' => null, 'disputes' => null, 'net' => null], $result['currencies']['EUR']);
    }

    public function test_refund_is_counted_on_confirmation_date_even_if_capture_is_older(): void
    {
        $payment = $this->capture('older', 'DKK', 10000);
        DB::table('commerce_payments')->where('id', $payment)->update(['created_at' => now()->subMonth()]);
        $this->refund($payment, 1500, 'DKK', 'succeeded');
        $row = app(PaymentLedgerTotals::class)->totals(now()->subDay(), now()->addDay())['currencies']['DKK'];
        $this->assertSame([0, 0, 1500, null], [$row['captured'], $row['payments'], $row['refunds'], $row['net']]);
    }

    public function test_verified_provider_capture_is_reported_without_claiming_complete_provider_coverage(): void
    {
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Stripe test', 'enabled' => true, 'merchant_ref' => 'acct_test']);
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id, 'status' => 'paid', 'payment_source' => 'gateway',
            'billing_snapshot' => [], 'tax_snapshot' => [], 'snapshot' => [],
            'currency' => 'DKK', 'subtotal_minor' => 10000, 'discount_minor' => 0, 'total_minor' => 10000,
            'gateway_account_id' => $account->id, 'checkout_ref' => 'cs_test_report', 'idempotency_key' => hash('sha256', 'stripe-report'),
        ]);
        app(PaymentLedger::class)->recordCapture($order, new PaymentSnapshot('cs_test_report', 'succeeded', Money::of(10000, 'DKK'), $order->public_id,
            'acct_test', 'sandbox', Money::of(300, 'DKK'), [new TransactionRef('stripe_charge', 'ch_report')]));
        $totals = app(PaymentLedgerTotals::class)->totals(now()->subDay(), now()->addDay());
        $this->assertFalse($totals['complete']);
        $this->assertSame(10000, $totals['currencies']['DKK']['captured']);
        $this->assertSame(300, $totals['currencies']['DKK']['fees']);
        $this->assertSame(['captured' => 10000, 'payments' => 1, 'fees' => 300], $totals['gateways']['DKK']['stripe']);
        $this->assertNull($totals['currencies']['DKK']['net']);

        $this->capture('fake-missing-fee', 'DKK', 500);
        $split = app(PaymentLedgerTotals::class)->totals(now()->subDay(), now()->addDay());
        $row = $split['currencies']['DKK'];
        $this->assertSame(['captured' => 500, 'payments' => 1, 'fees' => null], $split['gateways']['DKK']['fake']);
        $this->assertSame(300, $split['gateways']['DKK']['stripe']['fees']);
        $this->assertSame(10500, $row['captured']);
        $this->assertNull($row['fees'], 'a partial sum is not a complete fee total');
    }

    public function test_mismatched_accounts_and_inverted_intervals_are_excluded_or_refused(): void
    {
        $payment = $this->capture('foreign', 'DKK', 10000);
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Other', 'enabled' => false]);
        DB::table('commerce_payments')->where('id', $payment)->update(['gateway_account_id' => $account->id]);
        $this->assertSame([], app(PaymentLedgerTotals::class)->totals(now()->subDay(), now()->addDay())['currencies']);
        $this->expectException(InvalidArgumentException::class);
        app(PaymentLedgerTotals::class)->totals(now()->addDay(), now());
    }
}
