<?php

namespace Tests\Feature\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\Manifest;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PluginAssetsTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf2sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
    }

    protected function tearDown(): void
    {
        Plugins::forget();
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function installAsset(bool $signed): Plugin
    {
        $bytes = base64_decode(self::PNG);
        $zip = $this->zip([
            'plugin.json' => $this->manifest(['sdk' => '2', 'permissions' => ['assets'], 'assets' => ['icon.png' => hash('sha256', $bytes)]]),
            'src/HelloPlugin.php' => "<?php namespace {$this->ns}; class HelloPlugin extends \\App\\Plugins\\Sdk\\Plugin { public function register(\\App\\Plugins\\Sdk\\Extensions \$x): void {} }",
            'assets/icon.png' => $bytes,
        ]);
        $keys = sodium_crypto_sign_keypair();
        config(['plugins.trusted_keys' => [base64_encode(sodium_crypto_sign_publickey($keys))]]);
        $signature = $signed ? base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $zip), sodium_crypto_sign_secretkey($keys))) : null;
        $plugin = app(PluginManager::class)->install($zip, 'upload', $signature, true);
        app(PluginManager::class)->enable($plugin);

        return $plugin;
    }

    public function test_signed_image_is_available_only_to_authenticated_users_while_enabled(): void
    {
        $plugin = $this->installAsset(true);
        User::factory()->create(['is_admin' => true]);
        $url = '/plugin-assets/acme/hello/icon.png';
        $this->get($url)->assertRedirect();
        $this->actingAs(User::factory()->create())->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertContent(base64_decode(self::PNG));
        $this->get('/plugin-assets/acme/hello/plugin.json')->assertNotFound();
        app(PluginManager::class)->disable($plugin->fresh());
        $this->get($url)->assertNotFound();
    }

    public function test_unsigned_or_modified_assets_are_not_served(): void
    {
        $this->installAsset(false);
        User::factory()->create(['is_admin' => true]);
        $this->actingAs(User::factory()->create())->get('/plugin-assets/acme/hello/icon.png')->assertNotFound();
    }

    public function test_modified_signed_asset_is_rejected(): void
    {
        $this->installAsset(true);
        User::factory()->create(['is_admin' => true]);
        file_put_contents(Plugins::dir('acme/hello').'/assets/icon.png', 'changed');
        $this->actingAs(User::factory()->create())->get('/plugin-assets/acme/hello/icon.png')->assertNotFound();
    }

    public function test_executable_asset_manifest_is_rejected(): void
    {
        $this->expectException(InvalidPlugin::class);
        Manifest::fromArray(json_decode($this->manifest(['sdk' => '2', 'permissions' => ['assets'], 'assets' => ['script.js' => str_repeat('a', 64)]]), true));
    }
}
