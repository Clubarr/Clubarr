<?php

namespace App\Http\Controllers;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Commerce → Settings → Gateways (commerce.gateways; changes need reauthentication, §7.3). */
final class CommerceGatewaysController
{
    public function __construct(private readonly GatewayRegistry $registry) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gateway' => ['required', Rule::in($this->registry->available()),
                // One account per gateway and environment; the test gateway is always sandbox.
                Rule::unique('commerce_gateway_accounts', 'gateway')->where('environment', 'sandbox')],
            'label' => ['required', 'string', 'max:100'],
            // Stripe: test-mode keys only, so no real money can move.
            'secret_key' => ['required_if:gateway,stripe', 'nullable', 'string', 'max:255', 'regex:/^(sk|rk)_test_[A-Za-z0-9]{10,}$/'],
            'webhook_secret' => ['required_if:gateway,stripe', 'nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]{10,}$/'],
            // PayPal: sandbox REST app credentials and the webhook id (verification by postback).
            'client_id' => ['required_if:gateway,paypal', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]{10,}$/'],
            'client_secret' => ['required_if:gateway,paypal', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]{10,}$/'],
            'webhook_id' => ['required_if:gateway,paypal', 'nullable', 'string', 'max:64', 'regex:/^[A-Z0-9]{10,}$/'],
        ], ['gateway.in' => __('That gateway is not available here.'), 'gateway.unique' => __('That gateway already has a sandbox account.'),
            'secret_key.regex' => __('Use a Stripe test-mode secret key (sk_test_…). Live keys are not accepted.'),
            'webhook_secret.regex' => __('Use the webhook signing secret from Stripe (whsec_…).')]);

        $gateway = $this->registry->get($data['gateway']);
        $account = DB::transaction(function () use ($data, $gateway, $request): GatewayAccount {
            $account = GatewayAccount::query()->create([
                'gateway' => $data['gateway'], 'environment' => 'sandbox', 'label' => $data['label'], 'enabled' => true,
                'credentials' => match ($data['gateway']) {
                    'stripe' => ['secret_key' => $data['secret_key']],
                    'paypal' => ['client_id' => $data['client_id'], 'client_secret' => $data['client_secret'], 'webhook_id' => $data['webhook_id']],
                    default => [],
                },
                'webhook_secret' => match ($data['gateway']) {
                    'stripe' => $data['webhook_secret'], 'paypal' => null, default => Str::random(48)
                },
                'created_by' => $request->user()->id,
            ]);
            foreach ($gateway->documentedCurrencies() as $currency) {
                $account->currencies()->create($currency + ['source' => 'documentation']);
            }

            return $account;
        });
        Audit::log('commerce.gateway.added', $account, ['gateway' => $account->gateway, 'environment' => $account->environment]);

        return back()->with('status', __('Gateway added.'));
    }

    public function test(GatewayAccount $account): RedirectResponse
    {
        $result = $this->registry->get($account->gateway)->testConnection($account);
        $account->forceFill(['last_test_at' => now(), 'last_test_ok' => $result->ok, 'merchant_ref' => $result->merchantRef ?? $account->merchant_ref])->save();
        Audit::log('commerce.gateway.tested', $account, ['ok' => $result->ok]);

        return back()->with($result->ok ? 'status' : 'problem', $result->message);
    }

    public function enabled(Request $request, GatewayAccount $account): RedirectResponse
    {
        $account->forceFill(['enabled' => (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled']])->save();
        Audit::log('commerce.gateway.'.($account->enabled ? 'enabled' : 'disabled'), $account);

        return back()->with('status', $account->enabled ? __('Gateway enabled.') : __('Gateway disabled.'));
    }
}
