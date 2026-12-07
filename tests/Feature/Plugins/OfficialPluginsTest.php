<?php

namespace Tests\Feature\Plugins;

use App\Analytics\Period;
use App\Analytics\Reports;
use App\Automation\Registry;
use App\Enums\ServerType;
use App\Models\ApiKey;
use App\Models\MediaServer;
use App\Models\PlaySession;
use App\Models\Plugin;
use App\Models\User;
use App\Plugins\Manifest;
use App\Plugins\PluginManager;
use App\Services\Audit;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class OfficialPluginsTest extends TestCase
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

    private function on(string $id): Plugin
    {
        $plugin = app(PluginManager::class)->installBundled($id, $this->admin);
        app(PluginManager::class)->enable($plugin);

        return $plugin->fresh();
    }

    public function test_every_plugin_shipped_with_clubarr_is_valid_compatible_and_installs(): void
    {
        $files = glob(base_path('plugins/*/*/plugin.json'));
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $manifest = Manifest::fromFile($file);
            $this->assertTrue($manifest->compatible(), $manifest->id().' is not compatible');
            $this->assertSame($manifest->id(), basename(dirname($file, 2)).'/'.basename(dirname($file)), 'folder matches the id');
            $plugin = $this->on($manifest->id());
            $this->assertSame(['enabled', true], [$plugin->state, $plugin->verified], $manifest->id().' (shipped plugins count as verified)');
        }
    }

    public function test_prometheus_metrics_need_a_key_with_the_metrics_scope(): void
    {
        $this->on('clubarr/prometheus');
        [$scoped, $token] = ApiKey::issue('Monitor', false, $this->admin);
        $scoped->forceFill(['scopes' => ['metrics:read']])->save();
        [, $legacy] = ApiKey::issue('Old key', true, $this->admin);

        $response = $this->get('/api/v1/plugins/clubarr/prometheus/metrics', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('# TYPE clubarr_members gauge', $response->getContent());
        $this->assertStringContainsString('clubarr_members{state="active"}', $response->getContent());
        $this->get('/api/v1/plugins/clubarr/prometheus/metrics', ['Authorization' => 'Bearer '.$legacy])->assertForbidden();
        $this->get('/api/v1/plugins/clubarr/prometheus/nothing', ['Authorization' => 'Bearer '.$token])->assertNotFound();
        $this->get('/api/v1/members', ['Authorization' => 'Bearer '.$token])->assertForbidden();
    }

    public function test_keys_from_before_scopes_keep_what_they_could_do(): void
    {
        [, $reader] = ApiKey::issue('Reader', false, $this->admin);
        $this->get('/api/v1/members', ['Authorization' => 'Bearer '.$reader])->assertOk();
        $this->postJson('/api/v1/invitations', ['template_id' => 1], ['Authorization' => 'Bearer '.$reader])->assertForbidden();
    }

    public function test_the_example_plugin_reaches_every_extension_point(): void
    {
        $this->on('clubarr/example');
        app()->forgetInstance(Registry::class);
        Cache::forget('plugin:clubarr/example:ended');

        $this->assertTrue(app(Registry::class)->has('plugin.clubarr.example.note'));
        Audit::log('member.access_ended');
        $this->actingAs($this->admin);
        $widgets = collect($this->studio('/admin', 'AdminHome', 'pluginWidgets')->json('props.pluginWidgets'))->keyBy('key');
        $this->assertSame(1, $widgets['clubarr/example:ended']['data']['value']);
        $this->assertSame('Plugin guide', $this->studio('/admin', 'AdminHome')->json('props.pluginNavigation.0.label'));
        $this->assertSame('Plays by source (example)', $this->studio('/admin/analytics', 'AdminAnalytics', 'pluginCards')->json('props.pluginCards.0.label'));
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        PlaySession::create(['media_server_id' => $server->id, 'source' => 'live', 'session_key' => 'k', 'title' => 'Arrival', 'started_at' => now()->subHour(), 'last_seen_at' => now()]);
        $this->assertSame(['Plays by source (example plugin) · live' => 1], app(Reports::class)->build(Period::of('7d'), $this->admin)['sections']['plugins']['current']);
    }
}
