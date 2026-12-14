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
use App\Plugins\Plugins;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Services\VisualEffects;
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

    public function test_every_shipped_plugin_is_valid_and_only_supported_plugins_install(): void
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

    public function test_seasons_is_an_optional_visual_extension_and_recovery_disables_it(): void
    {
        $this->assertSame([], VisualEffects::forSurface('public'));
        $plugin = $this->on('clubarr/seasons');
        app(PluginManager::class)->configure($plugin, ['mode' => 'manual', 'preset' => 'christmas', 'intensity' => 'extreme']);
        $effects = VisualEffects::forSurface('public');
        $this->assertSame('christmas', $effects[0]['preset']);
        $this->assertSame('extreme', $effects[0]['intensity']);
        app(PluginManager::class)->configure($plugin, ['mode' => 'manual', 'preset' => 'halloween']);
        $this->assertSame('halloween', VisualEffects::forSurface('public')[0]['preset']);
        app(PluginManager::class)->configure($plugin, ['mode' => 'manual', 'preset' => 'new-year']);
        $this->assertSame('new-year', VisualEffects::forSurface('public')[0]['preset']);
        $this->assertSame([], VisualEffects::forSurface('admin'));
        config(['plugins.safe_mode' => true]);
        $this->assertSame([], VisualEffects::forSurface('public'));
        config(['plugins.safe_mode' => false]);
        app(PluginManager::class)->disable($plugin);
        $this->assertSame([], VisualEffects::forSurface('public'));
    }

    public function test_seasons_palette_is_optional_and_only_safe_colors_reach_the_renderer(): void
    {
        $plugin = $this->on('clubarr/seasons');
        $manager = app(PluginManager::class);
        $manager->configure($plugin, ['mode' => 'manual', 'preset' => 'christmas', 'palette' => 'custom', 'color_primary' => '#123456', 'color_secondary' => '#ABCDEF']);
        $effect = VisualEffects::forSurface('public')[0];
        $this->assertSame('custom', $effect['palette']);
        $this->assertSame(['#123456', '#abcdef'], $effect['colors']);
        $manager->configure($plugin, ['mode' => 'manual', 'preset' => 'christmas', 'palette' => 'custom', 'color_primary' => 'url(https://example.test)', 'color_secondary' => '#ABCDEF']);
        $effect = VisualEffects::forSurface('public')[0];
        $this->assertArrayNotHasKey('colors', $effect);
        $this->assertArrayNotHasKey('palette', $effect);
        $manager->configure($plugin, ['mode' => 'manual', 'preset' => 'christmas', 'palette' => 'theme']);
        $this->assertSame('theme', VisualEffects::forSurface('public')[0]['palette']);
    }

    public function test_cinema_is_an_optional_member_theme_that_preserves_the_admin_theme(): void
    {
        $nordic = $this->on('clubarr/theme-nordic');
        $cinema = $this->on('clubarr/theme-cinema');
        app(SiteSettings::class)->set(['theme_plugin' => $nordic->id]);
        $this->assertSame($nordic->id, Theme::plugin('member')?->id);
        $this->actingAs($this->admin)->post('/admin/plugins/theme', ['selections' => [
            'admin' => $nordic->id, 'member' => $cinema->id, 'public' => 'inherit',
        ]])->assertSessionHasNoErrors();

        $this->assertSame($nordic->id, Theme::plugin('admin')?->id);
        $this->assertSame($cinema->id, Theme::plugin('member')?->id);
        $this->assertSame($cinema->id, Theme::plugin('public')?->id);
        $this->assertSame(3, Theme::engine('member'));
        $this->assertSame(Manifest::fromFile(base_path('plugins/clubarr/theme-cinema/plugin.json'))->version(), $cinema->version);
        $this->assertSame('balanced', Theme::atmosphere('member'));
        $this->assertNull(Theme::atmosphere('admin'));
        $css = (string) Theme::pluginCss();
        $this->assertStringContainsString('--cx-bg:#0d161d', $css);
        $this->assertStringContainsString('--mx-bg:#11151b', $css);
        $this->assertStringContainsString('--mx-bg:#f5f2ed', $css);
        $this->assertStringNotContainsString('--cx-bg:#11151b', $css);
        $this->assertStringContainsString('--mx-theme-glow:18%', $css);
        $this->assertStringContainsString('--mx-theme-motion:mx-theme-enter', $css);
        $this->assertStringContainsString('--mx-atmosphere-shine:mx-atmosphere-shine', $css);
        $this->assertStringContainsString('--mx-theme-lift:-4px', $css);
        $this->assertStringNotContainsString('--mx-theme-glass-filter:blur', $css);

        app(SiteSettings::class)->set(['animations' => '0']);
        $this->assertStringNotContainsString('--mx-theme-motion:mx-theme-enter', (string) Theme::pluginCss());
    }

    public function test_updating_cinema_keeps_enabled_state_and_selected_theme(): void
    {
        $manager = app(PluginManager::class);
        $old = Manifest::fromFile(base_path('tests/Fixtures/plugins/cinema-v2.json'))->data;
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($old)]), 'bundled');
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_member_plugin' => $plugin->id]);
        $this->assertSame('1.1.0', $plugin->version);
        $this->assertSame(2, Theme::engine('member'));
        $this->assertSame('balanced', Theme::atmosphere('member'));
        $this->assertStringNotContainsString('--v3-', (string) Theme::pluginCss());

        $updated = $manager->installBundled($plugin->id, $this->admin);
        Plugins::forget();
        $this->assertSame(Manifest::fromFile(base_path('plugins/clubarr/theme-cinema/plugin.json'))->version(), $updated->version);
        $this->assertSame(3, Theme::engine('member'));
        $this->assertStringContainsString('--v3-gap:1rem', (string) Theme::pluginCss());
        $this->assertSame(Plugin::ENABLED, $updated->state);
        $this->assertSame($plugin->id, Theme::plugin('member')?->id);
        $this->assertSame('balanced', Theme::atmosphere('member'));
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

    public function test_season_configuration_can_be_refreshed_without_reloading_the_page(): void
    {
        $plugin = $this->on('clubarr/seasons');
        app(PluginManager::class)->configure($plugin, ['mode' => 'manual', 'preset' => 'christmas', 'public' => 'yes', 'member' => 'yes', 'admin' => 'yes']);
        $this->getJson('/visual-effects/public')->assertOk()->assertJsonPath('effects.0.preset', 'christmas');
        $this->getJson('/visual-effects/member')->assertUnauthorized();
        $member = User::factory()->create();
        $this->actingAs($member)->getJson('/visual-effects/member')->assertOk()->assertJsonPath('effects.0.preset', 'christmas');
        $this->getJson('/visual-effects/admin')->assertForbidden();
        app(PluginManager::class)->configure($plugin, ['mode' => 'manual', 'preset' => 'halloween', 'public' => 'yes', 'member' => 'yes', 'admin' => 'yes']);
        // A separate admin login must not inherit the member's auth.session password hash.
        $this->flushSession();
        $this->actingAs($this->admin)->getJson('/visual-effects/admin')->assertOk()->assertJsonPath('effects.0.preset', 'halloween');
        $this->getJson('/visual-effects/member')->assertOk()->assertJsonPath('effects.0.preset', 'halloween');
        app(PluginManager::class)->configure($plugin, ['mode' => 'manual', 'preset' => 'new-year', 'public' => 'yes', 'member' => 'yes', 'admin' => 'yes']);
        $this->getJson('/visual-effects/admin')->assertOk()->assertJsonPath('effects.0.preset', 'new-year');
        $this->getJson('/visual-effects/member')->assertOk()->assertJsonPath('effects.0.preset', 'new-year');
        $this->getJson('/visual-effects/public')->assertOk()->assertJsonPath('effects.0.preset', 'new-year');
        app(PluginManager::class)->configure($plugin, ['mode' => 'off']);
        $this->getJson('/visual-effects/admin')->assertOk()->assertJsonPath('effects', []);
        $this->getJson('/visual-effects/member')->assertOk()->assertJsonPath('effects', []);
        $this->getJson('/visual-effects/public')->assertOk()->assertJsonPath('effects', []);
    }
}
