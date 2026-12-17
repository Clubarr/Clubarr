<?php

namespace Tests\Feature\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\Marketplace;
use App\Plugins\PluginBoot;
use App\Plugins\PluginManager;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetiredCommerceTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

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

    public function test_fresh_installation_does_not_advertise_commerce_in_marketplace(): void
    {
        $entries = collect(app(Marketplace::class)->entries());

        $this->assertNull($entries->firstWhere('id', 'clubarr/commerce'));
        $this->assertNotNull($entries->firstWhere('id', 'clubarr/theme-cinema'));
    }

    public function test_fresh_installation_cannot_install_retired_commerce_via_marketplace(): void
    {
        $version = '0.2.0';

        $this->actingAs($this->admin)
            ->post('/admin/plugins/marketplace/install', ['source' => 'bundled', 'id' => 'clubarr/commerce', 'version' => $version])
            ->assertSessionHasErrors('plugin');

        $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/commerce']);
    }

    public function test_retired_commerce_cannot_be_installed_from_a_manual_package(): void
    {
        $zip = $this->helloPackage('0.2.0', override: ['id' => 'clubarr/commerce']);
        try {
            app(PluginManager::class)->install($zip, 'upload', null, true);
            $this->fail('Retired Commerce must not be installed.');
        } catch (InvalidPlugin $error) {
            $this->assertStringContainsString('no longer available', $error->getMessage());
            $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/commerce']);
        } finally {
            unlink($zip);
        }
    }

    public function test_fresh_installation_cannot_install_retired_commerce_via_bundled_endpoint(): void
    {
        $this->actingAs($this->admin)
            ->post(route('filament.admin.studio.plugins.bundled'), ['id' => 'clubarr/commerce'])
            ->assertSessionHasErrors('plugin');

        $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/commerce']);
    }

    public function test_retired_plugin_records_are_not_mutated_during_startup(): void
    {
        $plugin = Plugin::query()->create([
            'id' => 'clubarr/commerce', 'name' => 'Legacy Commerce', 'version' => '0.2.0',
            'type' => 'extension', 'source' => 'bundled', 'verified' => true,
            'state' => Plugin::ENABLED, 'manifest' => [],
        ]);

        app(PluginBoot::class)->bootOne($plugin);

        $this->assertSame(Plugin::ENABLED, $plugin->fresh()->state);
        $this->assertDatabaseMissing('plugin_errors', ['plugin_id' => $plugin->id]);
    }
}
