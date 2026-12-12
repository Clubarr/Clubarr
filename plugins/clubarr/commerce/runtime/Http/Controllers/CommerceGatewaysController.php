<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    /**
     * Rotation: a new Stripe signing secret or PayPal webhook id. The previous one keeps verifying for 24 hours,
     * so deliveries signed or registered before the change are not lost. Recent authentication; audited without values.
     */
    public function webhookSecret(Request $request, GatewayAccount $account): RedirectResponse
    {
        $stripe = $account->gateway === 'stripe';
        abort_unless($stripe || $account->gateway === 'paypal', 404);
        $current = $stripe ? (string) $account->webhook_secret : (string) ($account->credentials['webhook_id'] ?? '');
        $data = $request->validate(['value' => ['required', 'string', 'max:255', $stripe ? 'regex:/^whsec_[A-Za-z0-9]{10,}$/' : 'regex:/^[A-Z0-9]{8,64}$/',
            function (string $attribute, mixed $value, \Closure $fail) use ($current): void {
                if ($value === $current) {
                    $fail(__('This is already the current value.'));
                }
            }]], ['value.regex' => $stripe ? __('Use the webhook signing secret from Stripe (whsec_…).') : __('Use the webhook ID from the PayPal developer dashboard.')]);
        $account->forceFill(['previous_webhook_secret' => $current !== '' ? $current : null, 'previous_webhook_expires_at' => $current !== '' ? now()->addDay() : null]);
        if ($stripe) {
            $account->webhook_secret = $data['value'];
        } else {
            $account->credentials = ['webhook_id' => $data['value']] + ($account->credentials ?? []);
        }
        $account->save();
        Audit::log('commerce.gateway.webhook_secret_rotated', $account, ['gateway' => $account->gateway, 'overlap_until' => $account->previous_webhook_expires_at?->toIso8601String()]);

        return back()->with('status', __('Webhook secret changed. The previous one still works for 24 hours.'));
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
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $account = DB::transaction(function () use ($account, $enabled): GatewayAccount {
            $locked = GatewayAccount::query()->lockForUpdate()->findOrFail($account->id);
            if (! $enabled && $locked->enabled && app(CommerceMode::class)->obligations($locked->id) !== []) {
                throw ValidationException::withMessages(['enabled' => __('Commerce still has open obligations. Close them first.')]);
            }
            $locked->forceFill(['enabled' => $enabled])->save();

            return $locked;
        });
        Audit::log('commerce.gateway.'.($account->enabled ? 'enabled' : 'disabled'), $account);

        return back()->with('status', $account->enabled ? __('Gateway enabled.') : __('Gateway disabled.'));
    }
}
