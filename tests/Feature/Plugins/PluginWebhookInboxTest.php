<?php

namespace Tests\Feature\Plugins;

use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Models\Plugin;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Tests\Feature\Commerce\FakeStripeApi;
use Tests\TestCase;

class PluginWebhookInboxTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    private const URL = '/api/plugin-webhooks/acme/hello/test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
        User::factory()->create(['is_admin' => true]);
    }

    protected function tearDown(): void
    {
        Plugins::forget();
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function installWebhook(bool $signed = true, string $handler = '', string $version = '1.0.0', bool $enable = true): Plugin
    {
        $registration = '$x->lifecycleGuard(fn () => true); $x->webhook("test", function ($request) { if (! hash_equals(hash_hmac("sha256", $request->getContent(), "fixture-secret"), (string) $request->header("X-Test-Signature"))) { return null; } return json_decode($request->getContent(), true)["id"] ?? null; });'.$handler;
        $zip = $this->zip([
            'plugin.json' => $this->manifest(['sdk' => '2', 'version' => $version, 'permissions' => ['lifecycle', 'webhooks']]),
            'src/HelloPlugin.php' => "<?php namespace {$this->ns}; class HelloPlugin extends \\App\\Plugins\\Sdk\\Plugin { public function register(\\App\\Plugins\\Sdk\\Extensions \$x): void { {$registration} } }",
        ]);
        $keys = sodium_crypto_sign_keypair();
        config(['plugins.trusted_keys' => [base64_encode(sodium_crypto_sign_publickey($keys))]]);
        $signature = $signed ? base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $zip), sodium_crypto_sign_secretkey($keys))) : null;
        $plugin = app(PluginManager::class)->install($zip, 'upload', $signature, true);
        if ($enable) {
            app(PluginManager::class)->enable($plugin);
        }

        return $plugin;
    }

    private function deliver(string $body, bool $valid = true): TestResponse
    {
        return $this->call('POST', self::URL, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TEST_SIGNATURE' => $valid ? hash_hmac('sha256', $body, 'fixture-secret') : 'invalid',
        ], $body);
    }

    public function test_only_verified_events_are_durably_received_and_exact_retries_deduplicated(): void
    {
        $this->installWebhook();
        $body = '{"id":"evt_1","amount":42}';
        $this->deliver($body, false)->assertStatus(400);
        $this->assertDatabaseCount('plugin_webhook_inbox', 0);
        $this->deliver($body)->assertStatus(202);
        $this->deliver($body)->assertStatus(202);
        $this->assertDatabaseCount('plugin_webhook_inbox', 1);
        $receipt = DB::table('plugin_webhook_inbox')->first();
        $this->assertSame('received', $receipt->status);
        $this->assertSame($body, Crypt::decryptString($receipt->payload));
        $this->assertNotSame($body, $receipt->payload);
        $this->deliver('{"id":"evt_1","amount":43}')->assertStatus(409);
        $this->assertDatabaseCount('plugin_webhook_inbox', 1);
    }

    public function test_unsigned_and_recovery_mode_plugins_cannot_acknowledge_events(): void
    {
        $this->installWebhook(false);
        $this->deliver('{"id":"evt_1"}')->assertStatus(503);
        $this->assertDatabaseCount('plugin_webhook_inbox', 0);
    }

    public function test_recovery_mode_returns_retryable_status(): void
    {
        $this->installWebhook();
        config(['plugins.safe_mode' => true]);
        $this->deliver('{"id":"evt_1"}')->assertStatus(503);
        $this->assertDatabaseCount('plugin_webhook_inbox', 0);
    }

    public function test_unprocessed_receipt_blocks_explicit_shutdown(): void
    {
        $plugin = $this->installWebhook();
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->expectException(InvalidPlugin::class);
        app(PluginManager::class)->disable($plugin->fresh());
    }

    public function test_worker_commits_local_changes_once_and_releases_shutdown_guard(): void
    {
        $plugin = $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { \App\Models\User::factory()->create(["name" => "Webhook fixture"]); });');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'processed', 'attempts' => 1]);
        app(PluginManager::class)->disable($plugin->fresh());
        $this->assertSame(Plugin::DISABLED, $plugin->fresh()->state);
    }

    public function test_worker_rolls_back_failed_local_writes_and_backs_off(): void
    {
        $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { \App\Models\User::factory()->create(["name" => "Webhook fixture"]); throw new \RuntimeException("private payload"); });');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'received', 'attempts' => 1]);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseHas('plugin_webhook_inbox', ['attempts' => 1]);
        foreach ([2, 4, 8, 16] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        }
        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'failed', 'attempts' => 5]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_worker_keeps_pending_receipts_in_recovery_and_without_handler(): void
    {
        $this->installWebhook();
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        config(['plugins.safe_mode' => true]);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        config(['plugins.safe_mode' => false]);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'received', 'attempts' => 0]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_protected_update_cannot_replace_enabled_plugin_with_pending_receipts(): void
    {
        $plugin = $this->installWebhook();
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);

        try {
            $this->installWebhook(version: '1.1.0', enable: false);
            $this->fail('Expected protected update to be refused.');
        } catch (InvalidPlugin) {
            $this->assertSame('1.0.0', $plugin->fresh()->version);
            $this->assertSame(Plugin::ENABLED, $plugin->fresh()->state);
            $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'received']);
        }
    }

    public function test_drained_disabled_protected_plugin_can_be_updated(): void
    {
        $plugin = $this->installWebhook();
        app(PluginManager::class)->disable($plugin->fresh());
        $updated = $this->installWebhook(version: '1.1.0', enable: false);
        $this->assertSame('1.1.0', $updated->fresh()->version);
        $this->assertSame(Plugin::DISABLED, $updated->fresh()->state);
    }

    public function test_verified_protected_plugin_cannot_be_replaced_by_unsigned_update(): void
    {
        $plugin = $this->installWebhook();
        app(PluginManager::class)->disable($plugin->fresh());

        try {
            $this->installWebhook(signed: false, version: '1.1.0', enable: false);
            $this->fail('Expected unsigned update to be refused.');
        } catch (InvalidPlugin) {
            $this->assertTrue($plugin->fresh()->verified);
            $this->assertSame('1.0.0', $plugin->fresh()->version);
        }
    }

    public function test_worker_records_one_durable_effect_intent_and_blocks_shutdown(): void
    {
        $plugin = $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { $receipt->deferEffect("provision", "order-42"); $receipt->deferEffect("provision", "order-42"); });');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'processed']);
        $this->assertDatabaseCount('plugin_effect_outbox', 1);
        $this->assertDatabaseHas('plugin_effect_outbox', ['plugin_id' => $plugin->id, 'kind' => 'provision', 'reference' => 'order-42', 'status' => 'pending']);
        $this->expectException(InvalidPlugin::class);
        app(PluginManager::class)->disable($plugin->fresh());
    }

    public function test_failed_consumer_rolls_back_effect_intent(): void
    {
        $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { $receipt->deferEffect("provision", "order-42"); throw new \\RuntimeException("rollback"); });');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'received', 'attempts' => 1]);
        $this->assertDatabaseCount('plugin_effect_outbox', 0);
    }

    public function test_failed_local_receipt_can_be_requeued_by_operator_without_losing_identity(): void
    {
        $this->installWebhook(handler: '$x->webhookHandler("test", fn ($receipt) => null);');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        DB::table('plugin_webhook_inbox')->update(['status' => 'failed', 'attempts' => 5, 'last_error' => 'handler_failed']);
        $id = DB::table('plugin_webhook_inbox')->value('id');
        $this->artisan('clubarr:plugin-webhook-retry', ['plugin' => 'acme/hello', 'receipt' => $id])->assertSuccessful();
        $this->assertDatabaseHas('plugin_webhook_inbox', ['id' => $id, 'status' => 'received', 'attempts' => 0]);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->assertDatabaseHas('plugin_webhook_inbox', ['id' => $id, 'status' => 'processed']);
        $this->artisan('clubarr:plugin-webhook-retry', ['plugin' => 'acme/hello', 'receipt' => $id])->assertFailed();
    }

    public function test_effect_dispatcher_runs_once_and_preserves_ambiguous_results_for_review(): void
    {
        $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { $receipt->deferEffect("provision", "order-42"); $receipt->deferEffect("uncertain", "order-43"); }); $x->effectHandler("provision", function ($effect) { \\App\\Models\\User::factory()->create(["name" => $effect->key]); }); $x->effectHandler("uncertain", function ($effect) { throw new \\RuntimeException("private details"); });');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->artisan('clubarr:plugin-effects')->assertSuccessful();
        $this->artisan('clubarr:plugin-effects')->assertSuccessful();
        $this->assertDatabaseHas('plugin_effect_outbox', ['kind' => 'provision', 'status' => 'done']);
        $this->assertDatabaseHas('plugin_effect_outbox', ['kind' => 'uncertain', 'status' => 'review']);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_expired_effect_claim_is_never_automatically_replayed(): void
    {
        $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { $receipt->deferEffect("provision", "order-42"); }); $x->effectHandler("provision", function ($effect) { \\App\\Models\\User::factory()->create(); });');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        DB::table('plugin_effect_outbox')->update(['status' => 'running', 'updated_at' => now()->subMinutes(20)]);
        $this->artisan('clubarr:plugin-effects')->assertSuccessful();
        $this->assertDatabaseHas('plugin_effect_outbox', ['status' => 'review']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_stale_verifier_cannot_accept_events_for_a_different_package_checksum(): void
    {
        $plugin = $this->installWebhook();
        $plugin->forceFill(['checksum' => str_repeat('b', 64)])->save();
        $this->deliver('{"id":"evt_1"}')->assertStatus(503);
        $this->assertDatabaseCount('plugin_webhook_inbox', 0);
    }

    public function test_protected_configuration_cannot_change_while_enabled(): void
    {
        $plugin = $this->installWebhook();

        try {
            app(PluginManager::class)->configure($plugin->fresh(), []);
            $this->fail('Expected protected configuration to require a drained disabled plugin.');
        } catch (InvalidPlugin) {
            $this->assertSame(Plugin::ENABLED, $plugin->fresh()->state);
        }
        app(PluginManager::class)->disable($plugin->fresh());
        app(PluginManager::class)->configure($plugin->fresh(), []);
        $this->assertSame(Plugin::DISABLED, $plugin->fresh()->state);
    }

    public function test_concurrent_lifecycle_operation_fails_without_modifying_plugin(): void
    {
        $plugin = $this->installWebhook();
        $file = fopen(Plugins::path().'/.lifecycle.lock', 'c+');
        $this->assertNotFalse($file);
        $this->assertTrue(flock($file, LOCK_EX | LOCK_NB));
        try {
            app(PluginManager::class)->disable($plugin->fresh());
            $this->fail('Expected conflicting lifecycle operation to be refused.');
        } catch (InvalidPlugin) {
            $this->assertSame(Plugin::ENABLED, $plugin->fresh()->state);
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    public function test_review_effect_requires_positive_read_only_reconciliation_before_completion(): void
    {
        $plugin = $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { $receipt->deferEffect("confirmed", "order-42"); $receipt->deferEffect("unknown", "order-43"); }); $x->effectHandler("confirmed", fn ($effect) => throw new \\RuntimeException("uncertain")); $x->effectHandler("unknown", fn ($effect) => throw new \\RuntimeException("uncertain")); $x->effectReconciler("confirmed", fn ($effect) => $effect->reference === "order-42"); $x->effectReconciler("unknown", fn ($effect) => false);');
        $this->deliver('{"id":"evt_1"}')->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
        $this->artisan('clubarr:plugin-effects')->assertSuccessful();

        $confirmed = DB::table('plugin_effect_outbox')->where('kind', 'confirmed')->value('id');
        $unknown = DB::table('plugin_effect_outbox')->where('kind', 'unknown')->value('id');
        $this->artisan('clubarr:plugin-effect-reconcile', ['plugin' => $plugin->id, 'effect' => $confirmed])->assertSuccessful();
        $this->assertDatabaseHas('plugin_effect_outbox', ['id' => $confirmed, 'status' => 'done']);
        $this->artisan('clubarr:plugin-effect-reconcile', ['plugin' => $plugin->id, 'effect' => $unknown])->assertFailed();
        $this->assertDatabaseHas('plugin_effect_outbox', ['id' => $unknown, 'status' => 'review']);
        $this->artisan('clubarr:plugin-effect-reconcile', ['plugin' => 'other/plugin', 'effect' => $unknown])->assertFailed();
        $this->artisan('clubarr:plugin-effects')->assertSuccessful();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_stripe_capture_effect_only_resolves_after_the_existing_writer_records_the_capture(): void
    {
        $api = new FakeStripeApi;
        ApiRequestor::setHttpClient($api);
        try {
            $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
                'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'merchant_ref' => 'acct_test_123']);
            $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_source' => 'gateway',
                'gateway_account_id' => $account->id, 'checkout_ref' => 'cs_test_1', 'currency' => 'DKK', 'subtotal_minor' => 12500,
                'discount_minor' => 0, 'total_minor' => 12500, 'idempotency_key' => hash('sha256', 'stripe-sdk-recovery'),
                'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => []]);
            $api->session = ['payment_status' => 'paid', 'status' => 'complete', 'client_reference_id' => $order->public_id];
            $plugin = $this->installWebhook(handler: '$x->webhookHandler("test", function ($receipt) { $receipt->deferEffect("capture-recorded", "order-'.$order->id.'"); }); app(\App\Commerce\Payments\CaptureRecoveryEffects::class)->register($x);');
            $this->deliver('{"id":"evt_capture"}')->assertStatus(202);
            $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();
            $this->artisan('clubarr:plugin-effects')->assertSuccessful();
            $this->assertDatabaseHas('plugin_effect_outbox', ['kind' => 'capture-recorded', 'status' => 'review']);
            $this->assertDatabaseCount('commerce_payments', 0);
            $id = DB::table('plugin_effect_outbox')->value('id');
            $this->artisan('clubarr:plugin-effect-reconcile', ['plugin' => $plugin->id, 'effect' => $id])->assertFailed();

            $this->assertSame('paid', app(SettleCheckout::class)->settle($order));
            $this->artisan('clubarr:plugin-effect-reconcile', ['plugin' => $plugin->id, 'effect' => $id])->assertSuccessful();
            $this->assertDatabaseHas('plugin_effect_outbox', ['id' => $id, 'status' => 'done']);
            $this->assertDatabaseCount('commerce_payments', 1);
            $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'amount_minor' => 12500, 'currency' => 'DKK']);
            $this->assertSame([], array_values(array_filter($api->calls(), fn ($call) => ! str_starts_with($call, 'GET '))));
        } finally {
            ApiRequestor::setHttpClient(null);
        }
    }

    public function test_stripe_sdk_ingress_authenticates_the_account_and_stages_only_the_matching_order(): void
    {
        $secret = 'whsec_fixturesecret123456789';
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => $secret, 'merchant_ref' => 'acct_test_123']);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'gateway_account_id' => $account->id, 'checkout_ref' => 'cs_test_1', 'currency' => 'DKK', 'subtotal_minor' => 12500,
            'discount_minor' => 0, 'total_minor' => 12500, 'idempotency_key' => hash('sha256', 'stripe-sdk-ingress'),
            'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => []]);
        $this->installWebhook(handler: 'app(\App\Commerce\Payments\CaptureWebhookIngress::class)->register($x, '.$account->id.');');
        $url = '/api/plugin-webhooks/acme/hello/stripe-'.strtolower($account->public_id);
        $body = json_encode(['id' => 'evt_sdk_capture', 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false,
            'data' => ['object' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'amount_total' => 1]]]);
        $time = now()->getTimestamp();
        $signature = 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret);

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 'invalid'], $body)->assertStatus(400);
        $this->assertDatabaseCount('plugin_webhook_inbox', 0);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature];
        $this->call('POST', $url, [], [], [], $headers, $body)->assertStatus(202);
        $this->call('POST', $url, [], [], [], $headers, $body)->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();

        $this->assertDatabaseCount('plugin_webhook_inbox', 1);
        $this->assertDatabaseCount('plugin_effect_outbox', 1);
        $this->assertDatabaseHas('plugin_effect_outbox', ['kind' => 'capture-recorded', 'reference' => 'order-'.$order->id, 'status' => 'pending']);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseHas('commerce_orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function test_paypal_sdk_ingress_rejects_bad_signatures_and_does_not_stage_another_accounts_order(): void
    {
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'client_fixture', 'client_secret' => 'secret_fixture', 'webhook_id' => 'WEBHOOK1'], 'merchant_ref' => 'MERCHANT1']);
        $other = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'Other', 'enabled' => true,
            'credentials' => ['client_id' => 'client_other', 'client_secret' => 'secret_other', 'webhook_id' => 'WEBHOOK2'], 'merchant_ref' => 'MERCHANT2']);
        $order = Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'gateway_account_id' => $other->id, 'checkout_ref' => 'PPORDER1', 'currency' => 'DKK', 'subtotal_minor' => 12500,
            'discount_minor' => 0, 'total_minor' => 12500, 'idempotency_key' => hash('sha256', 'paypal-sdk-ingress'),
            'snapshot' => [], 'billing_snapshot' => [], 'tax_snapshot' => []]);
        $valid = false;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$valid) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/v1/oauth2/token' => Http::response(['access_token' => 'fixture-token', 'expires_in' => 32400]),
                '/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => $valid ? 'SUCCESS' : 'FAILURE']),
                default => Http::response([], 500),
            };
        });
        $this->installWebhook(handler: 'app(\App\Commerce\Payments\CaptureWebhookIngress::class)->register($x, '.$account->id.');');
        $url = '/api/plugin-webhooks/acme/hello/paypal-'.strtolower($account->public_id);
        $body = json_encode(['id' => 'WH-SDK-1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => ['id' => 'CAP1', 'supplementary_data' => ['related_ids' => ['order_id' => 'PPORDER1']]]]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYPAL_TRANSMISSION_ID' => 'T1', 'HTTP_PAYPAL_TRANSMISSION_TIME' => now()->toIso8601String(),
            'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig', 'HTTP_PAYPAL_CERT_URL' => 'https://api.sandbox.paypal.com/cert.pem', 'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA'];
        $this->call('POST', $url, [], [], [], $headers, $body)->assertStatus(400);
        $this->assertDatabaseCount('plugin_webhook_inbox', 0);
        $valid = true;
        $this->call('POST', $url, [], [], [], $headers, $body)->assertStatus(202);
        $this->artisan('clubarr:plugin-webhooks')->assertSuccessful();

        $this->assertDatabaseHas('plugin_webhook_inbox', ['status' => 'received', 'attempts' => 1]);
        $this->assertDatabaseCount('plugin_effect_outbox', 0);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseHas('commerce_orders', ['id' => $order->id, 'status' => 'pending']);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/capture'));
    }
}
