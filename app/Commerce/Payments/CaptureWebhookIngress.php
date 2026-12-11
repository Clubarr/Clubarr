<?php

namespace App\Commerce\Payments;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\InvalidWebhook;
use App\Commerce\Orders\Order;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\VerifiedWebhookReceipt;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Account-scoped capture notification ingress for the future Commerce provider.
 * Only an existing local order reference is staged. No provider mutations,
 * settlement, grants or parallel financial writer are registered here.
 */
final class CaptureWebhookIngress
{
    public function __construct(private readonly GatewayRegistry $gateways) {}

    public function register(Extensions $extensions, int $accountId): void
    {
        $account = GatewayAccount::query()->findOrFail($accountId);
        $this->assertAccount($account, $account->gateway, $account->public_id);
        $gateway = $account->gateway;
        $publicId = $account->public_id;
        $endpoint = $gateway.'-'.strtolower($publicId);
        $extensions->webhook($endpoint, function (Request $request) use ($accountId, $gateway, $publicId): ?string {
            $current = GatewayAccount::query()->findOrFail($accountId);
            $this->assertAccount($current, $gateway, $publicId);
            try {
                $verified = $this->gateways->get($gateway)->verifyWebhook($current, $request);
            } catch (InvalidWebhook) {
                return null;
            }
            // This staged endpoint is capture-only; do not acknowledge an event
            // that belongs to a different handler (subscriptions, refunds, disputes).
            if ($this->checkoutReference($gateway, $verified->payload) === null) {
                return null;
            }

            return $verified->providerEventId;
        });
        $extensions->webhookHandler($endpoint, function (VerifiedWebhookReceipt $receipt) use ($accountId, $gateway, $publicId): void {
            $current = GatewayAccount::query()->findOrFail($accountId);
            $this->assertAccount($current, $gateway, $publicId);
            $payload = json_decode($receipt->body, true, 512, JSON_THROW_ON_ERROR);
            $reference = is_array($payload) ? $this->checkoutReference($gateway, $payload) : null;
            if ($reference === null) {
                throw new RuntimeException('Capture notification has no supported checkout reference.');
            }
            $orders = Order::query()->where('gateway_account_id', $accountId)->where('checkout_ref', $reference)
                ->where('payment_source', 'gateway')->limit(2)->get();
            if ($orders->count() !== 1) {
                throw new RuntimeException('Capture notification has no unique account-scoped order.');
            }
            $order = $orders->firstOrFail();
            if (($order->snapshot['product']['kind'] ?? null) === 'subscription') {
                throw new RuntimeException('Subscription captures require their own consumer.');
            }
            $receipt->deferEffect(CaptureRecoveryEffects::KIND, 'order-'.$order->id);
        });
    }

    private function assertAccount(GatewayAccount $account, string $gateway, string $publicId): void
    {
        if (! $account->enabled || $account->environment !== 'sandbox' || $account->gateway !== $gateway
            || $account->public_id !== $publicId || ! in_array($gateway, ['stripe', 'paypal'], true)
            || $account->merchant_ref === null || $account->merchant_ref === '') {
            throw new RuntimeException('Capture notification account is unavailable.');
        }
    }

    /** @param array<string, mixed> $payload */
    private function checkoutReference(string $gateway, array $payload): ?string
    {
        $reference = match (true) {
            $gateway === 'stripe' && in_array($payload['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
                && ($payload['livemode'] ?? null) === false
                && ($payload['data']['object']['object'] ?? null) === 'checkout.session' => $payload['data']['object']['id'] ?? null,
            $gateway === 'paypal' && ($payload['event_type'] ?? null) === 'PAYMENT.CAPTURE.COMPLETED' => $payload['resource']['supplementary_data']['related_ids']['order_id'] ?? null,
            default => null,
        };

        return is_string($reference) && $reference !== '' && strlen($reference) <= 190 ? $reference : null;
    }
}
