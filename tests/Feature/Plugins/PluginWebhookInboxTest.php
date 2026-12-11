<?php

namespace Tests\Feature\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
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

    private function installWebhook(bool $signed = true): Plugin
    {
        $registration = '$x->lifecycleGuard(fn () => true); $x->webhook("test", function ($request) { if (! hash_equals(hash_hmac("sha256", $request->getContent(), "fixture-secret"), (string) $request->header("X-Test-Signature"))) { return null; } return json_decode($request->getContent(), true)["id"] ?? null; });';
        $zip = $this->zip([
            'plugin.json' => $this->manifest(['sdk' => '2', 'permissions' => ['lifecycle', 'webhooks']]),
            'src/HelloPlugin.php' => "<?php namespace {$this->ns}; class HelloPlugin extends \\App\\Plugins\\Sdk\\Plugin { public function register(\\App\\Plugins\\Sdk\\Extensions \$x): void { {$registration} } }",
        ]);
        $keys = sodium_crypto_sign_keypair();
        config(['plugins.trusted_keys' => [base64_encode(sodium_crypto_sign_publickey($keys))]]);
        $signature = $signed ? base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $zip), sodium_crypto_sign_secretkey($keys))) : null;
        $plugin = app(PluginManager::class)->install($zip, 'upload', $signature, true);
        app(PluginManager::class)->enable($plugin);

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
}
