<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\TransactionRef;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\PaymentLedger;
use App\Commerce\Support\Money;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class VerifiedCaptureLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $gateway, ?string $merchant = 'merchant-test'): Order
    {
        $account = GatewayAccount::query()->create(['gateway' => $gateway, 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'merchant_ref' => $merchant]);

        return Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'currency' => 'DKK', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'total_minor' => 12500, 'gateway_account_id' => $account->id,
            'checkout_ref' => (string) Str::ulid(), 'idempotency_key' => hash('sha256', (string) Str::ulid()),
            'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
    }

    private function snapshot(Order $order, array $refs, ?Money $fee = null, ?string $merchant = 'merchant-test'): PaymentSnapshot
    {
        return new PaymentSnapshot((string) $order->checkout_ref, 'succeeded', Money::of(12500, 'DKK'), $order->public_id, $merchant, 'sandbox', $fee, $refs);
    }

    public function test_stripe_capture_and_typed_aliases_are_idempotent_and_same_currency_fee_is_recorded(): void
    {
        $order = $this->order('stripe');
        $ledger = app(PaymentLedger::class);
        $refs = [new TransactionRef('stripe_payment_intent', 'pi_test'), new TransactionRef('stripe_charge', 'ch_test')];
        $ledger->recordCapture($order, $this->snapshot($order, $refs));
        $ledger->recordCapture($order, $this->snapshot($order, $refs, Money::of(412, 'DKK')));
        $this->assertDatabaseCount('commerce_payments', 1);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'fee_minor' => 412]);
        $this->assertDatabaseCount('commerce_payment_transaction_refs', 2);
        $this->assertDatabaseHas('commerce_payment_transaction_refs', ['gateway_account_id' => $order->gateway_account_id, 'type' => 'stripe_charge', 'provider_ref' => 'ch_test']);
    }

    public function test_paypal_capture_does_not_infer_a_fee_in_another_currency(): void
    {
        $order = $this->order('paypal');
        app(PaymentLedger::class)->recordCapture($order, $this->snapshot($order, [new TransactionRef('paypal_capture', 'CAP_TEST')], Money::of(100, 'USD')));
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'fee_minor' => null]);
        $this->assertDatabaseHas('commerce_payment_transaction_refs', ['type' => 'paypal_capture', 'provider_ref' => 'CAP_TEST']);
    }

    public function test_unpinned_merchant_or_wrong_provider_alias_cannot_enter_ledger(): void
    {
        $order = $this->order('stripe', null);
        $ledger = app(PaymentLedger::class);
        foreach ([
            $this->snapshot($order, [new TransactionRef('stripe_charge', 'ch_test')], merchant: null),
            $this->snapshot($order, [new TransactionRef('paypal_capture', 'CAP_TEST')]),
        ] as $payment) {
            try {
                $ledger->recordCapture($order, $payment);
                $this->fail('Unverified capture accepted.');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('commerce_payments', 0);
            }
        }
        $order->gatewayAccount->update(['merchant_ref' => 'merchant-test']);
        $this->expectException(InvalidArgumentException::class);
        $ledger->recordCapture($order, $this->snapshot($order, [new TransactionRef('paypal_capture', 'CAP_TEST')]));
    }

    public function test_conflicting_transaction_alias_rolls_back_new_capture(): void
    {
        $first = $this->order('stripe');
        $second = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'currency' => 'DKK', 'subtotal_minor' => 12500, 'discount_minor' => 0, 'total_minor' => 12500, 'gateway_account_id' => $first->gateway_account_id,
            'checkout_ref' => (string) Str::ulid(), 'idempotency_key' => hash('sha256', (string) Str::ulid()),
            'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => [], 'expires_at' => now()->addHour()]);
        $ledger = app(PaymentLedger::class);
        $refs = [new TransactionRef('stripe_charge', 'ch_same')];
        $ledger->recordCapture($first, $this->snapshot($first, $refs));
        try {
            $ledger->recordCapture($second, $this->snapshot($second, $refs));
            $this->fail('Conflicting alias accepted.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('commerce_payments', 1);
            $this->assertDatabaseCount('commerce_payment_transaction_refs', 1);
            $this->assertSame($first->id, (int) DB::table('commerce_payments')->value('order_id'));
        }
    }
}
