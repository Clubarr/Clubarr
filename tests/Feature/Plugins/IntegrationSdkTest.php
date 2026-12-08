<?php

namespace Tests\Feature\Plugins;

use App\Enums\ServerType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Integrations\IntegrationOverview;
use App\Integrations\PluginIntegrations;
use App\Models\Plugin;
use App\Models\StaffRole;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\IntegrationAdapter;
use App\Plugins\Sdk\PluginContext;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RemoteRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class IntegrationSdkTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    private const ID = 'plugin:acme/hello:status';

    private const SECRET = 'private-plugin-test-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
    }

    protected function tearDown(): void
    {
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function install(bool $configured = true): Plugin
    {
        $extra = '$x->integration(new \App\Plugins\Sdk\IntegrationAdapter("status", "Example service", "address", "token", "/health", "bearer", ["status_read"]));';
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->helloPackage(extra: $extra, override: [
            'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'integrations', 'http'],
            'config' => [['name' => 'address', 'label' => 'Address', 'type' => 'text'], ['name' => 'token', 'label' => 'Token', 'type' => 'secret']],
        ]), 'upload', null, true);
        if ($configured) {
            $manager->configure($plugin, ['address' => 'https://service.test:8443/base', 'token' => self::SECRET]);
        }
        $manager->enable($plugin->fresh());

        return $plugin->fresh();
    }

    private function admin(?string $role = null): User
    {
        return User::factory()->create(['is_admin' => true, 'admin_role' => $role]);
    }

    public function test_enabled_plugin_registers_a_namespaced_adapter_and_shared_http_probe(): void
    {
        Http::preventStrayRequests();
        Http::fake(['service.test:8443/base/health' => Http::response(['ok' => true])]);
        $this->install();
        $connection = PluginIntegrations::connection(self::ID);
        $this->assertNotNull($connection);
        $this->assertSame(self::ID, $connection->id);
        $this->assertSame(['status_read', 'connection_test'], $connection->capabilities());
        $connection->probe();
        Http::assertSentCount(1);
        Http::assertSent(fn (RemoteRequest $request) => $request->method() === 'GET'
            && $request->url() === 'https://service.test:8443/base/health'
            && $request->hasHeader('Authorization', 'Bearer '.self::SECRET));
        $row = collect(IntegrationOverview::for($this->admin()))->firstWhere('id', self::ID);
        $this->assertSame('ok', $row['status']);
        $this->assertSame('https://service.test:8443', $row['endpoint']);
        $this->assertIsInt($row['latency_ms']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($row, JSON_THROW_ON_ERROR));
        $this->assertSame(['jellyfin', 'emby', 'plex', 'silo'], array_column(ServerType::cases(), 'value'));
    }

    public function test_overview_never_probes_and_missing_credentials_are_unconfigured(): void
    {
        Http::fake();
        $this->install(false);
        $row = collect(IntegrationOverview::for($this->admin()))->firstWhere('id', self::ID);
        $this->assertSame('unconfigured', $row['status']);
        $this->assertNull($row['test_url']);
        Http::assertNothingSent();
    }

    public function test_disable_and_recovery_mode_hide_registered_connections(): void
    {
        $plugin = $this->install();
        config(['plugins.safe_mode' => true]);
        $this->assertNull(PluginIntegrations::connection(self::ID));
        config(['plugins.safe_mode' => false]);
        $this->assertNotNull(PluginIntegrations::connection(self::ID));

        app(PluginManager::class)->disable($plugin);
        $this->assertNull(PluginIntegrations::connection(self::ID));
        $this->assertArrayNotHasKey(self::ID, app(Extensions::class)->integrations());
    }

    public function test_registration_requires_declared_permission_and_secret_field(): void
    {
        $manifest = json_decode($this->manifest(['permissions' => ['http']]), true, flags: JSON_THROW_ON_ERROR);
        $plugin = new Plugin(['id' => 'acme/hello', 'manifest' => $manifest]);
        $extensions = new Extensions;
        try {
            $extensions->for(new PluginContext($plugin, $plugin->manifest()), fn (Extensions $x) => $x->integration(new IntegrationAdapter('status', 'Example', 'address', 'token', '/health')));
            $this->fail('Missing integration permission accepted.');
        } catch (RuntimeException) {
            $this->assertSame([], $extensions->integrations());
        }

        $manifest['permissions'] = ['integrations', 'http'];
        $manifest['config'] = [['name' => 'address', 'label' => 'Address', 'type' => 'text'], ['name' => 'token', 'label' => 'Token', 'type' => 'text']];
        $plugin->manifest = $manifest;
        $this->expectException(RuntimeException::class);
        $extensions->for(new PluginContext($plugin, $plugin->manifest()), fn (Extensions $x) => $x->integration(new IntegrationAdapter('status', 'Example', 'address', 'token', '/health')));
    }

    public function test_duplicate_registration_and_unsafe_probe_paths_are_rejected(): void
    {
        $plugin = $this->install();
        $extensions = app(Extensions::class);
        try {
            $extensions->for(new PluginContext($plugin, $plugin->manifest()), fn (Extensions $x) => $x->integration(new IntegrationAdapter('status', 'Other', 'address', 'token', '/health')));
            $this->fail('Duplicate accepted.');
        } catch (RuntimeException) {
            $this->assertSame('Example service', $extensions->integrations()[self::ID]['adapter']->label);
        }
        foreach (['https://elsewhere.test', '//elsewhere.test', '/../private', '/health?token=x', '/%2e%2e/private'] as $path) {
            try {
                new IntegrationAdapter('status', 'Example', 'address', 'token', $path);
                $this->fail('Unsafe path accepted.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_admin_probe_is_post_only_and_redacts_remote_errors(): void
    {
        $this->install();
        Http::fake(['service.test:*' => Http::response(['message' => self::SECRET], 400)]);
        $admin = $this->admin();
        $url = '/admin/connections/plugins/acme/hello/status/test';
        $this->actingAs($admin)->get($url)->assertStatus(405);
        $this->post($url)->assertRedirect()->assertSessionHasErrors(['plugin_probe']);
        $this->assertStringNotContainsString(self::SECRET, json_encode(session('errors')->getBag('default')->messages(), JSON_THROW_ON_ERROR));
        Http::assertSentCount(1);
    }

    public function test_integration_only_staff_cannot_see_or_probe_plugin_connections(): void
    {
        $this->install();
        Http::fake();
        $role = StaffRole::create(['name' => 'Connections only', 'permissions' => [Permission::INTEGRATIONS]]);
        $admin = $this->admin($role->key);
        $this->assertNull(collect(IntegrationOverview::for($admin))->firstWhere('id', self::ID));
        $this->actingAs($admin)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
        ])->get('/admin/connections')->assertOk()->assertDontSee('Example service');
        $this->post('/admin/connections/plugins/acme/hello/status/test')->assertForbidden();
        Http::assertNothingSent();
    }
}
