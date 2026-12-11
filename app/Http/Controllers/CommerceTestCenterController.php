<?php

namespace App\Http\Controllers;

use App\Commerce\Catalogue\Price;
use App\Commerce\Checkout\AdminSubscriptionDiagnostic;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayCurrencies;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Support\Money;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Isolated provider diagnostics. References never identify a Clubarr order. No fulfilment or invoice writes. */
final class CommerceTestCenterController
{
    private const SESSION = 'commerce.admin_test_center';

    private const ROUTE = 'filament.admin.studio.commerce.settings.test-center';

    private function guard(CommerceMode $mode): void
    {
        abort_unless(config('clubarr.commerce_fake_gateway') && $mode->enabled(), 404);
    }

    /** @return Builder<Price> */
    private function prices(string $currency): Builder
    {
        return Price::query()->where('active', true)->where('currency', $currency)->whereNull('interval')
            ->where('trial_days', 0)->where('amount_minor', '>', 0)
            ->whereHas('product', fn ($query) => $query->where('active', true)->whereNull('archived_at')->where('kind', '!=', 'subscription'));
    }

    /** @return Builder<Price> */
    private function subscriptionPrices(string $currency): Builder
    {
        return Price::query()->where('active', true)->where('currency', $currency)->whereIn('interval', Price::INTERVALS)
            ->where('interval_count', '>', 0)->where('trial_days', 0)->where('amount_minor', '>', 0)
            ->whereHas('product', fn ($query) => $query->where('active', true)->whereNull('archived_at')->where('kind', 'subscription'));
    }

    /** @return Builder<GatewayAccount> */
    private function accounts(GatewayRegistry $registry): Builder
    {
        return GatewayAccount::query()->where('environment', 'sandbox')->where('enabled', true)
            ->whereIn('gateway', $registry->available());
    }

    public function show(Request $request, CommerceMode $mode, SiteSettings $settings, GatewayRegistry $registry): Response
    {
        $this->guard($mode);
        $currency = (string) $settings->get('commerce_currency');
        $run = $this->run($request);

        return Inertia::render('CommerceTestCenter', StudioLayout::for($request->user(), 'commerce-test-center') + [
            'prices' => $this->prices($currency)->with('product')->orderBy('id')->limit(200)->get()->map(fn (Price $price) => [
                'id' => $price->public_id, 'name' => $price->product->name, 'amount' => $price->money()->decimal(), 'currency' => $price->currency,
            ])->values(),
            'subscriptionPrices' => $this->subscriptionPrices($currency)->with('product')->orderBy('id')->limit(200)->get()->map(fn (Price $price) => [
                'id' => $price->public_id, 'name' => $price->product->name, 'amount' => $price->money()->decimal(), 'currency' => $price->currency,
                'interval' => $price->interval, 'intervalCount' => $price->interval_count,
            ])->values(),
            'accounts' => $this->accounts($registry)->whereHas('currencies', fn ($query) => $query->where('currency', $currency)->where('one_time', true))->orderBy('id')->get()->map(fn (GatewayAccount $account) => [
                'id' => $account->public_id, 'label' => $account->label, 'gateway' => $account->gateway,
            ])->values(),
            'result' => $run === null ? null : array_intersect_key($run, array_flip(['status', 'amount', 'currency', 'product', 'gateway', 'steps'])),
            'canRefresh' => $run !== null && $run['gateway'] !== 'fake',
            'reauthenticated' => RequireRecentAuthentication::fresh($request),
            'reauthUrl' => route('filament.admin.studio.reauthenticate'),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'startUrl' => route(self::ROUTE.'.start'),
            'verifyUrl' => route(self::ROUTE.'.verify'),
        ]);
    }

    public function start(Request $request, CommerceMode $mode, SiteSettings $settings, GatewayRegistry $registry): HttpResponse
    {
        $this->guard($mode);
        $data = $request->validate([
            'price' => ['required', 'string', 'max:26'], 'account' => ['required', 'string', 'max:26'],
            'outcome' => ['nullable', 'in:succeeded,failed,canceled,refunded,subscription'], 'confirmed' => ['accepted'],
        ]);
        $currency = (string) $settings->get('commerce_currency');
        $subscription = ($data['outcome'] ?? null) === 'subscription';
        $price = ($subscription ? $this->subscriptionPrices($currency) : $this->prices($currency))
            ->with('product')->where('public_id', $data['price'])->first();
        if ($price === null) {
            throw ValidationException::withMessages(['price' => __('Price is not available.')]);
        }
        $account = $this->accounts($registry)->where('public_id', $data['account'])->first();
        if ($account === null || ! GatewayCurrencies::supports($account, $price->money(), true)) {
            throw ValidationException::withMessages(['account' => __('No supported sandbox gateway is available.')]);
        }
        if ($account->gateway !== 'fake' && in_array($data['outcome'] ?? null, ['refunded', 'subscription'], true)) {
            throw ValidationException::withMessages(['outcome' => __('This diagnostic is available only with FakeGateway.')]);
        }
        if ($account->gateway === 'fake' && ! isset($data['outcome'])) {
            throw ValidationException::withMessages(['outcome' => __('Choose an expected outcome.')]);
        }

        if ($subscription) {
            try {
                $result = app(AdminSubscriptionDiagnostic::class)->run($account, $price, route(self::ROUTE));
            } catch (Throwable) {
                throw ValidationException::withMessages(['account' => __('The sandbox payment could not be verified. No Clubarr order was created.')]);
            }
            $request->session()->put(self::SESSION, $result + [
                'actor' => $request->user()->id, 'gateway' => 'fake', 'product' => $price->product->name,
                'amount' => $price->money()->decimal(), 'currency' => $price->currency, 'expires' => now()->addHour()->getTimestamp(),
            ]);
            Audit::log('commerce.admin_test_center', null, ['gateway' => 'fake', 'status' => $result['status'], 'currency' => $price->currency]);

            return to_route(self::ROUTE);
        }

        $reference = 'admin-test:'.Str::ulid();
        $key = 'admin-test:'.Str::ulid();
        $providerRef = null;
        $amount = $price->money();
        $run = [
            'actor' => $request->user()->id, 'account' => $account->public_id, 'gateway' => $account->gateway,
            'reference' => $reference, 'amount' => $amount->decimal(), 'currency' => $amount->currency,
            'minor' => $amount->minor, 'product' => $price->product->name, 'expires' => now()->addHour()->getTimestamp(),
            'status' => 'pending',
        ];
        try {
            $gateway = $registry->get($account->gateway);
            $start = $gateway->createCheckout($account, new CheckoutRequest(
                $reference, $amount, 'Clubarr sandbox: '.$price->product->name, route(self::ROUTE), route(self::ROUTE), $key,
            ));
            $providerRef = $start->providerRef;
            $run['provider_ref'] = $providerRef;
            if ($account->gateway === 'fake') {
                $refund = $data['outcome'] === 'refunded';
                FakeGateway::complete($providerRef, $refund ? 'succeeded' : $data['outcome']);
                $run['status'] = $this->verifiedStatus($registry, $account, $run);
                if ($refund) {
                    if ($run['status'] !== 'succeeded') {
                        throw new \RuntimeException('Diagnostic capture was not verified.');
                    }
                    $result = $gateway->refund($account, $providerRef, $amount, $key);
                    if ($result->status !== 'succeeded' || $result->providerRefundRef === '' || ! $result->amount->equals($amount)) {
                        throw new \RuntimeException('Diagnostic refund was not verified.');
                    }
                    $run['status'] = $this->verifiedStatus($registry, $account, $run);
                    if ($run['status'] !== 'refunded') {
                        throw new \RuntimeException('Diagnostic payment is not fully refunded.');
                    }
                    $run['steps'] = ['succeeded', 'refunded'];
                }
            } else {
                $host = parse_url($start->redirectUrl, PHP_URL_HOST);
                $expectedHost = $account->gateway === 'stripe' ? 'checkout.stripe.com' : 'www.sandbox.paypal.com';
                if ($host !== $expectedHost || parse_url($start->redirectUrl, PHP_URL_SCHEME) !== 'https'
                    || parse_url($start->redirectUrl, PHP_URL_USER) !== null || parse_url($start->redirectUrl, PHP_URL_PASS) !== null) {
                    throw new \RuntimeException('Unexpected sandbox checkout URL.');
                }
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['account' => __('The sandbox payment could not be verified. No Clubarr order was created.')]);
        } finally {
            if ($account->gateway === 'fake') {
                if ($providerRef !== null) {
                    Cache::forget('commerce:fake:payment:'.$providerRef);
                }
                Cache::forget('commerce:fake:idem:'.$account->id.':'.$key);
                Cache::forget('commerce:fake:refund:'.$key);
            }
        }
        $request->session()->put(self::SESSION, $run);
        Audit::log('commerce.admin_test_center', null, ['gateway' => $account->gateway, 'status' => $run['status'], 'currency' => $amount->currency]);

        return $account->gateway === 'fake' ? to_route(self::ROUTE) : Inertia::location($start->redirectUrl);
    }

    public function verify(Request $request, CommerceMode $mode, GatewayRegistry $registry): RedirectResponse
    {
        $this->guard($mode);
        $run = $this->run($request);
        abort_if($run === null || $run['gateway'] === 'fake', 404);
        $account = $this->accounts($registry)->where('public_id', $run['account'])->where('gateway', $run['gateway'])->firstOrFail();
        try {
            $run['status'] = $this->verifiedStatus($registry, $account, $run);
        } catch (Throwable) {
            throw ValidationException::withMessages(['account' => __('The sandbox payment could not be verified. No Clubarr order was created.')]);
        }
        $request->session()->put(self::SESSION, $run);
        Audit::log('commerce.admin_test_center', null, ['gateway' => $account->gateway, 'status' => $run['status'], 'currency' => $run['currency']]);

        return to_route(self::ROUTE);
    }

    /** @return array<string, mixed>|null */
    private function run(Request $request): ?array
    {
        $run = $request->session()->get(self::SESSION);

        return is_array($run) && $run['actor'] === $request->user()->id && $run['expires'] >= now()->getTimestamp() ? $run : null;
    }

    /** @param array<string, mixed> $run */
    private function verifiedStatus(GatewayRegistry $registry, GatewayAccount $account, array $run): string
    {
        $payment = $registry->get($account->gateway)->fetchPayment($account, $run['provider_ref']);
        if ($payment->environment !== 'sandbox' || $payment->orderReference !== $run['reference']
            || $payment->providerRef !== $run['provider_ref']
            || ($account->merchant_ref !== null && $payment->merchantRef !== $account->merchant_ref)
            || ! $payment->amount->equals(Money::of($run['minor'], $run['currency']))) {
            throw new \RuntimeException('Sandbox payment identity or amount mismatch.');
        }

        return $payment->status;
    }
}
