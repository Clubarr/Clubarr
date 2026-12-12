<?php

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\Manifest;
use App\Plugins\Marketplace;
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
        $version = Manifest::fromFile(base_path('plugins/clubarr/commerce/plugin.json'))->version();

        $this->actingAs($this->admin)
            ->post('/admin/plugins/marketplace/install', ['source' => 'bundled', 'id' => 'clubarr/commerce', 'version' => $version])
            ->assertSessionHasErrors('plugin');

        $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/commerce']);
    }

    public function test_retired_commerce_cannot_be_installed_from_a_manual_package(): void
    {
        $zip = $this->zip(['plugin.json' => file_get_contents(base_path('plugins/clubarr/commerce/plugin.json')), 'src/CommercePlugin.php' => file_get_contents(base_path('plugins/clubarr/commerce/src/CommercePlugin.php'))]);
        try {
            app(PluginManager::class)->install($zip, 'upload', null, true);
            $this->fail('Retired Commerce must not be installed.');
        } catch (InvalidPlugin) {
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
}
