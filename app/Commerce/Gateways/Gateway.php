<?php

namespace App\Commerce\Gateways;

use App\Commerce\Gateways\Data\Capabilities;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\Data\CheckoutStart;
use App\Commerce\Gateways\Data\ConnectionResult;
use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\Data\RefundSnapshot;
use App\Commerce\Gateways\Data\VerifiedEvent;
use App\Commerce\Support\Money;
use Illuminate\Http\Request;

/**
 * The gateway contract (revision 4 §3.1), one-time payments. Subscription methods arrive with F5
 * and the customer portal with the Stripe adapter (F3). Raw provider payloads never leave an adapter.
 */
interface Gateway
{
    public function key(): string;

    public function capabilities(): Capabilities;

    /** Identifies the merchant account and environment; moves no money. */
    public function testConnection(GatewayAccount $account): ConnectionResult;

    /** Idempotent per request key. */
    public function createCheckout(GatewayAccount $account, CheckoutRequest $request): CheckoutStart;

    /** @throws InvalidWebhook when the signature, timestamp or body is not valid */
    public function verifyWebhook(GatewayAccount $account, Request $request): VerifiedEvent;

    /** Checkout settlement may capture a buyer-approved payment. Never use for read-only recovery. */
    public function fetchPayment(GatewayAccount $account, string $providerRef): PaymentSnapshot;

    /** Observe existing provider state; never capture, refund, cancel or create a payment. */
    public function observePayment(GatewayAccount $account, string $providerRef): PaymentSnapshot;

    /** Idempotent per key. */
    public function refund(GatewayAccount $account, string $providerPaymentRef, Money $amount, string $idempotencyKey): RefundSnapshot;

    /**
     * Currencies the gateway documents for new accounts (filled into commerce_gateway_currencies, C9).
     *
     * @return list<array{currency: string, exponent: int, min_amount_minor: int, one_time: bool, subscriptions: bool}>
     */
    public function documentedCurrencies(): array;
}
