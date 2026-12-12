<?php

namespace Tests\Feature\Plugins;

use App\Models\AuditLog;
use App\Models\User;
use App\Plugins\Manifest;
use App\Plugins\Marketplace;
use App\Plugins\PluginManager;
use App\Services\SiteSettings;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    private const REGISTRY = 'https://93.184.216.34/registry.json';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    /** A registry listing acme/hello, served with Http::fake; returns the zip bytes' checksum. */
    private function registry(string $zipBytes, ?string $signature = null, string $sha = ''): void
    {
        $sha = $sha ?: hash('sha256', $zipBytes);
        Http::fake([
            self::REGISTRY => Http::response(['format' => 'clubarr-registry', 'version' => 1, 'name' => 'Acme plugins', 'plugins' => [
                ['id' => 'acme/hello', 'name' => 'Hello', 'type' => 'extension', 'categories' => ['automation', 'made-up'], 'repository' => 'https://github.com/acme/hello',
                    'versions' => [['version' => '1.0.0', 'clubarr' => '>=0.1', 'url' => 'https://93.184.216.34/hello-1.0.0.zip', 'sha256' => $sha, 'signature' => $signature],
                        ['version' => '9.0.0', 'clubarr' => '>=99', 'url' => 'https://93.184.216.34/hello-9.zip', 'sha256' => $sha]]],
                ['id' => 'not valid', 'name' => 'Broken', 'type' => 'extension', 'versions' => []],
                ['id' => 'acme/local', 'name' => 'Local', 'type' => 'extension', 'versions' => [['version' => '1.0.0', 'clubarr' => '*', 'url' => 'http://10.0.0.1/x.zip', 'sha256' => $sha]]],
            ]]),
            'https://93.184.216.34/hello-1.0.0.zip' => Http::response($zipBytes),
        ]);
        app(SiteSettings::class)->set(['plugin_registries' => self::REGISTRY]);
    }

    public function test_only_public_https_registries_are_called(): void
    {
        foreach (['http://93.184.216.34/r.json', 'https://127.0.0.1/r.json', 'https://10.1.2.3/r.json', 'https://192.168.1.5/r.json', 'https://localhost/r.json', 'https://u:p@93.184.216.34/r.json', 'https://nas.local/r.json'] as $url) {
            $this->assertFalse(Marketplace::allowedUrl($url), $url);
        }
        $this->assertTrue(Marketplace::allowedUrl(self::REGISTRY));
    }

    public function test_entries_are_real_checked_and_marked_compatible(): void
    {
        $this->registry(file_get_contents($this->helloPackage()));
        $entries = collect(app(Marketplace::class)->entries());
        $hello = $entries->firstWhere('id', 'acme/hello');

        $this->assertSame(['1.0.0', false, ['automation']], [$hello['latest'], $hello['verified'], $hello['categories']]);
        $this->assertFalse($hello['versions'][0]['compatible'], '9.0.0 needs Clubarr 99');
        $this->assertNull($entries->firstWhere('id', 'not valid'));
        $this->assertNull($entries->firstWhere('id', 'acme/local'), 'a version on plain http is dropped');
        $this->assertNotNull($entries->firstWhere('id', 'clubarr/prometheus'), 'shipped plugins are listed');
        $this->assertTrue($entries->firstWhere('id', 'clubarr/prometheus')['verified']);
    }

    public function test_an_unverified_registry_plugin_needs_trust_and_a_matching_checksum(): void
    {
        $bytes = file_get_contents($this->helloPackage());
        $this->registry($bytes);
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '1.0.0'])->assertSessionHasErrors('plugin');
        $this->assertDatabaseMissing('plugins', ['id' => 'acme/hello']);

        $this->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '1.0.0', 'trust' => true]);

        $this->assertDatabaseHas('plugins', ['id' => 'acme/hello', 'verified' => false, 'source' => 'registry:'.self::REGISTRY]);
    }

    public function test_incompatible_registry_version_is_refused_before_download(): void
    {
        $this->registry(file_get_contents($this->helloPackage()));
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '9.0.0', 'trust' => true])->assertSessionHasErrors('plugin');
        Http::assertNotSent(fn ($request) => $request->url() === 'https://93.184.216.34/hello-9.zip');
        $this->assertDatabaseMissing('plugins', ['id' => 'acme/hello']);
    }

    public function test_a_download_that_does_not_match_the_checksum_is_refused(): void
    {
        $this->registry(file_get_contents($this->helloPackage()), sha: str_repeat('a', 64));
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '1.0.0', 'trust' => true])->assertSessionHasErrors('plugin');
        $this->assertDatabaseMissing('plugins', ['id' => 'acme/hello']);
    }

    public function test_a_package_that_is_another_plugin_changes_nothing(): void
    {
        $manager = app(PluginManager::class);
        $other = $manager->install($this->zip(['plugin.json' => json_encode(['id' => 'acme/other', 'name' => 'Other', 'version' => '1.0.0', 'type' => 'language', 'clubarr' => '>=0.1', 'sdk' => '1',
            'language' => ['code' => 'xx', 'name' => 'X', 'file' => 'xx.json']]), 'xx.json' => '{"Home":"X"}']), 'upload', null, true);
        $evil = file_get_contents($this->zip(['plugin.json' => json_encode(['id' => 'acme/other', 'name' => 'Other', 'version' => '2.0.0', 'type' => 'language', 'clubarr' => '>=0.1', 'sdk' => '1',
            'language' => ['code' => 'xx', 'name' => 'X', 'file' => 'xx.json']]), 'xx.json' => '{"Home":"Evil"}']));
        $this->registry($evil); // listed as acme/hello 1.0.0

        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '1.0.0', 'trust' => true])->assertSessionHasErrors('plugin');
        $this->assertSame('1.0.0', $other->fresh()->version);
        $this->assertDatabaseMissing('plugins', ['id' => 'acme/hello']);
    }

    public function test_cgnat_and_local_ipv6_are_not_public(): void
    {
        foreach (['100.64.1.1', '100.127.255.1', '::1', 'fd00::1', 'fe80::1', '::ffff:10.0.0.1', '::ffff:127.0.0.1', '64:ff9b::a00:1', '2002:a00:1::1', '2001:0:a00:1::1', '2001:db8::1', '::127.0.0.1'] as $ip) {
            $this->assertNull(Marketplace::publicIp($ip), $ip);
        }
        $this->assertSame('2606:4700::1111', Marketplace::publicIp('2606:4700::1111'));
    }

    public function test_a_redirect_to_a_private_address_is_not_followed(): void
    {
        Http::fake(['https://93.184.216.34/hello-1.0.0.zip' => Http::response('', 302, ['Location' => 'https://10.0.0.5/internal.zip']), 'https://10.0.0.5/*' => Http::response('secret')]);
        $this->registry('x');
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '1.0.0', 'trust' => true])->assertSessionHasErrors('plugin');
        Http::assertSent(fn ($request) => $request->url() === 'https://93.184.216.34/hello-1.0.0.zip');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '10.0.0.5'));
        $this->assertStringContainsString('public https', implode(' ', session('errors')->get('plugin')));
    }

    public function test_a_signed_plugin_is_verified_and_needs_no_trust(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $bytes = file_get_contents($this->helloPackage());
        $this->registry($bytes, base64_encode(sodium_crypto_sign_detached(hash('sha256', $bytes), sodium_crypto_sign_secretkey($pair))));
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/sources', ['registries' => self::REGISTRY, 'keys' => base64_encode(sodium_crypto_sign_publickey($pair))])->assertSessionHasNoErrors();

        $this->post('/admin/plugins/marketplace/install', ['source' => self::REGISTRY, 'id' => 'acme/hello', 'version' => '1.0.0'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('plugins', ['id' => 'acme/hello', 'verified' => true]);
    }

    public function test_sources_are_validated_and_only_listed_sources_install(): void
    {
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/sources', ['registries' => 'http://insecure.example/r.json'])->assertSessionHasErrors('registries');
        $this->post('/admin/plugins/marketplace/sources', ['keys' => 'not-a-key'])->assertSessionHasErrors('keys');
        $this->post('/admin/plugins/marketplace/install', ['source' => 'https://93.184.216.34/other.json', 'id' => 'acme/hello', 'version' => '1.0.0', 'trust' => true])->assertSessionHasErrors('plugin');
        Http::assertNothingSent();
    }

    public function test_updates_are_announced_once_and_never_installed(): void
    {
        $this->registry(file_get_contents($this->helloPackage()));
        $manager = app(PluginManager::class);
        $manager->install($this->helloPackage('0.9.0'), 'upload', null, true);

        $this->artisan('clubarr:plugin-updates')->assertSuccessful();
        $this->artisan('clubarr:plugin-updates')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->where('action', 'plugin.update_available')->count());
        $this->assertDatabaseHas('plugins', ['id' => 'acme/hello', 'version' => '0.9.0']);
    }

    public function test_commerce_marketplace_install_and_safe_removal(): void
    {
        $page = $this->actingAs($this->admin)->studio('/admin/plugins/marketplace', 'AdminMarketplace');
        $entries = $this->studio('/admin/plugins/marketplace', 'AdminMarketplace', 'entries');
        $entry = collect($entries->json('props.entries'))->firstWhere('id', 'clubarr/commerce');
        $this->assertSame('bundled', $entry['source']);
        $this->post($page->json('props.urls.install'), [
            'id' => $entry['id'], 'source' => $entry['source'], 'version' => $entry['versions'][0]['version'],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('plugins', ['id' => 'clubarr/commerce', 'state' => 'disabled', 'verified' => true]);
        $plugin = '/admin/plugins/clubarr/commerce';
        $this->post($plugin.'/enable')->assertSessionHasNoErrors();
        $this->assertArrayHasKey('commerce-settings', AdminNavigation::links($this->admin));
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])
            ->assertSessionHasNoErrors();
        $this->post($plugin.'/disable')->assertSessionHasErrors('plugin');
        $this->assertDatabaseHas('plugins', ['id' => 'clubarr/commerce', 'state' => 'enabled']);
        $this->post('/admin/commerce/settings', ['commerce_enabled' => false])->assertSessionHasNoErrors();
        $this->post($plugin.'/disable')->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('commerce-settings', AdminNavigation::links($this->admin));
        $this->delete($plugin)->assertRedirect('/admin/plugins');
        $this->assertArrayNotHasKey('commerce-gateways', AdminNavigation::links($this->admin));
        $this->assertSame('DKK', app(SiteSettings::class)->get('commerce_currency'));
    }

    public function test_marketplace_exposes_working_action_urls_and_installs_cinema(): void
    {
        $page = $this->actingAs($this->admin)->studio('/admin/plugins/marketplace', 'AdminMarketplace');
        $page->assertJsonPath('props.urls.install', route('filament.admin.studio.plugins.marketplace.install'))
            ->assertJsonPath('props.urls.sources', route('filament.admin.studio.plugins.marketplace.sources'))
            ->assertJsonPath('props.urls.refresh', route('filament.admin.studio.plugins.marketplace.refresh'))
            ->assertJsonPath('props.urls.plugins', route('filament.admin.studio.plugins'))
            ->assertJsonPath('props.urls.overview', route('filament.admin.studio.overview'));

        $version = Manifest::fromFile(base_path('plugins/clubarr/theme-cinema/plugin.json'))->version();
        $this->post($page->json('props.urls.install'), ['source' => 'bundled', 'id' => 'clubarr/theme-cinema', 'version' => $version, 'trust' => false])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('filament.admin.studio.plugins.show', ['vendor' => 'clubarr', 'name' => 'theme-cinema']));
        $this->assertDatabaseHas('plugins', ['id' => 'clubarr/theme-cinema', 'version' => $version, 'verified' => true, 'state' => 'disabled']);
    }

    public function test_bundled_install_rejects_a_version_not_shipped_with_clubarr(): void
    {
        $id = 'clubarr/theme-cinema';
        $this->actingAs($this->admin)->post('/admin/plugins/marketplace/install', ['source' => 'bundled', 'id' => $id, 'version' => '99.0.0'])->assertSessionHasErrors('plugin');
        $this->assertDatabaseMissing('plugins', ['id' => $id]);
        $this->assertDirectoryDoesNotExist($this->pluginsPath.'/'.$id);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'plugin.installed']);

        $plugin = app(PluginManager::class)->installBundled($id);
        $this->post('/admin/plugins/marketplace/install', ['source' => 'bundled', 'id' => $id, 'version' => '99.0.0'])->assertSessionHasErrors('plugin');
        $this->assertSame($plugin->version, $plugin->fresh()->version);
        $this->assertSame($plugin->checksum, $plugin->fresh()->checksum);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'plugin.updated']);
    }

    public function test_the_marketplace_page_lists_sources_and_entries(): void
    {
        $this->registry(file_get_contents($this->helloPackage()));
        $this->actingAs($this->admin)->studio('/admin/plugins/marketplace', 'AdminMarketplace', 'entries')
            ->assertJsonPath('props.entries.0.source', 'bundled');
        $this->studio('/admin/plugins/marketplace', 'AdminMarketplace')->assertJsonPath('props.registries.0', self::REGISTRY);
        $this->studio('/admin/plugins/marketplace', 'AdminMarketplace', 'sources')
            ->assertJsonPath('props.sources.0.name', 'Acme plugins')
            ->assertJsonPath('props.sources.0.count', 1)
            ->assertJsonPath('props.sources.0.error', null);
    }
}
