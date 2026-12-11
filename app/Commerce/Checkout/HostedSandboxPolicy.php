<?php

namespace App\Commerce\Checkout;

use App\Commerce\Catalogue\Price;
use App\Commerce\Gateways\Data\PaymentSnapshot;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayCurrencies;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Membership\AccessDeliveryEligibility;
use App\Commerce\Orders\Order;
use App\Models\User;
use InvalidArgumentException;
use Throwable;

/**
 * Explicit test-installation opt-in, never a general provider storefront.
 * PayPal is not offered until its connection test can independently pin the merchant.
 */
final class HostedSandboxPolicy
{
    public const REFUSAL = 'Hosted sandbox checkout is not available for this account or member.';

    public static function memberAllowed(?User $member): bool
    {
        $email = trim((string) config('clubarr.commerce_sandbox_test_member_email'));

        return config('clubarr.commerce_provider_sandbox_checkout') && config('clubarr.commerce_fake_gateway')
            && config('clubarr.commerce_sandbox_fulfilment') && $email !== '' && $member !== null
            && strcasecmp((string) $member->email, $email) === 0 && AccessDeliveryEligibility::eligible($member);
    }

    public static function accountAllowed(?GatewayAccount $account): bool
    {
        return $account !== null && $account->gateway === 'stripe' && $account->environment === 'sandbox'
            && $account->enabled && $account->last_test_ok === true && is_string($account->merchant_ref)
            && str_starts_with($account->merchant_ref, 'acct_');
    }

    /** @return list<array{id: string, label: string, gateway: string}> */
    public static function accounts(User $member, Price $price): array
    {
        if (! self::memberAllowed($member) || $price->product->kind !== 'access' || $price->interval !== null
            || $price->trial_days !== 0 || $price->amount_minor < 1) {
            return [];
        }

        return GatewayAccount::query()->where('gateway', 'stripe')->where('environment', 'sandbox')->where('enabled', true)
            ->orderBy('id')->get()->filter(fn (GatewayAccount $account) => self::accountAllowed($account)
                && GatewayCurrencies::supports($account, $price->money(), true))
            ->map(fn (GatewayAccount $account) => ['id' => $account->public_id, 'label' => $account->label, 'gateway' => $account->gateway])->values()->all();
    }

    public static function hosted(Order $order): bool
    {
        return isset($order->snapshot['hosted_sandbox']);
    }

    /** Re-fetch independent merchant identity; the adapter's payment snapshot alone echoes the pinned merchant. */
    public static function assertMerchant(GatewayAccount $account, string $merchant): void
    {
        if ($account->gateway !== 'stripe' || $account->environment !== 'sandbox' || $merchant === ''
            || $account->merchant_ref !== $merchant) {
            throw new InvalidArgumentException(self::REFUSAL);
        }
        try {
            $result = app(GatewayRegistry::class)->get($account->gateway)->testConnection($account);
        } catch (Throwable) {
            throw new InvalidArgumentException(self::REFUSAL);
        }
        if (! $result->ok || $result->environment !== 'sandbox' || $result->merchantRef !== $merchant) {
            throw new InvalidArgumentException(self::REFUSAL);
        }
    }

    /** Settlement continues for obligations after the checkout flag is turned off. */
    public static function assertOrder(Order $order): void
    {
        $pin = $order->snapshot['hosted_sandbox'] ?? null;
        $account = $order->gatewayAccount;
        if (! is_array($pin) || $account === null || ($pin['account'] ?? null) !== $account->public_id
            || ! is_string($pin['merchant'] ?? null)) {
            throw new InvalidArgumentException(self::REFUSAL);
        }
        self::assertMerchant($account, $pin['merchant']);
    }

    public static function matches(Order $order, PaymentSnapshot $payment): bool
    {
        $pin = $order->snapshot['hosted_sandbox'] ?? null;

        return is_array($pin) && $payment->environment === 'sandbox'
            && $payment->orderReference === $order->public_id && $payment->providerRef === $order->checkout_ref
            && $payment->merchantRef === ($pin['merchant'] ?? null) && $payment->amount->equals($order->totalMoney())
            && ($payment->status !== 'succeeded' || $payment->transactionRefs !== []);
    }

    public static function assertRedirect(string $url, string $providerRef): void
    {
        if ($providerRef === '' || strlen($providerRef) > 190 || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_HOST) !== 'checkout.stripe.com' || parse_url($url, PHP_URL_USER) !== null
            || parse_url($url, PHP_URL_PASS) !== null || (parse_url($url, PHP_URL_PORT) ?? 443) !== 443) {
            throw new InvalidArgumentException(self::REFUSAL);
        }
    }
}
