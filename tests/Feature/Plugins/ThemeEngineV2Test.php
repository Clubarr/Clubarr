<?php

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\Manifest;
use App\Plugins\Marketplace;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Services\SiteSettings;
use App\Services\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeEngineV2Test extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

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

    public function test_v3_presets_resolve_per_surface_and_mode_and_recover_on_disable(): void
    {
        $manifest = $this->manifest(['engine' => 3, 'tokens' => [
            'light' => ['component-preset' => 'editorial', 'button-style' => 'outlined', 'button-height' => '48px'],
            'dark' => ['component-preset' => 'compact'],
        ]]);
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($manifest)]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_admin_plugin' => $plugin->id, 'theme_member_plugin' => $plugin->id, 'theme_public_plugin' => 'default']);
        $this->assertSame(3, Theme::engine('admin'));
        $this->assertSame('outlined', Theme::buttonStyle('admin', 'light'));
        $this->assertSame('mixed', Theme::buttonStyle('admin', 'dark'));
        $this->assertSame(3, Theme::preview($manifest)['engine']);
        $css = (string) Theme::pluginCss();
        $this->assertMatchesRegularExpression('/data-cx-theme="light"[^}]+--v3-gap:1rem/', $css);
        $this->assertMatchesRegularExpression('/data-mx-theme="dark"]:has\\(\\.mx\\)[^}]+--v3-gap:0.375rem/', $css);
        $this->assertSame(2, substr_count($css, '--v3-gap:1rem'));
        $this->assertStringContainsString('--cx-button-height:48px', $css);
        $this->assertStringContainsString('--cx-action-bg:transparent', $css);
        config(['plugins.safe_mode' => true]);
        $this->assertSame(1, Theme::engine('member'));
        $this->assertStringNotContainsString('--v3-', (string) Theme::pluginCss());
        config(['plugins.safe_mode' => false]);
        $manager->disable($plugin->fresh());
        $this->assertStringNotContainsString('--v3-', (string) Theme::pluginCss());
    }

    public function test_v3_individual_component_values_override_presets_without_leaking_scopes(): void
    {
        $manifest = $this->manifest(['engine' => 3, 'tokens' => [
            'light' => ['component-gap' => '0.5rem', 'component-preset' => 'editorial', 'chart-line-width' => '4', 'component-poster-ratio' => '3 / 4', 'component-feedback-duration' => '240ms'],
            'dark' => ['component-preset' => 'compact', 'component-gap' => '1.25rem', 'component-empty-icon' => '32px'],
        ]]);
        Manifest::fromArray($manifest);
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($manifest)]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_admin_plugin' => 'default', 'theme_member_plugin' => $plugin->id, 'theme_public_plugin' => 'inherit']);
        $css = (string) Theme::pluginCss();
        $this->assertSame(2, substr_count($css, '--v3-gap:0.5rem'));
        $this->assertSame(2, substr_count($css, '--v3-gap:1.25rem'));
        $this->assertSame(2, substr_count($css, '--v3-chart-line-width:4'));
        $this->assertSame(2, substr_count($css, '--v3-poster-ratio:3 / 4'));
        $this->assertSame(2, substr_count($css, '--v3-feedback-duration:240ms'));
        $this->assertStringNotContainsString('--v3-gap:1rem;', $css);
        $this->assertStringNotContainsString('--v3-gap:0.375rem;', $css);
        $this->assertStringNotContainsString('--v3-chart-line-width:3;', $css);
        $this->assertSame('32px', Theme::preview($manifest)['tokens']['dark']['component-empty-icon']);
        app(SiteSettings::class)->set(['theme_public_plugin' => 'default']);
        $this->assertSame(1, substr_count((string) Theme::pluginCss(), '--v3-gap:0.5rem'));
        app(SiteSettings::class)->set(['theme_admin_plugin' => $plugin->id]);
        $this->assertSame(2, substr_count((string) Theme::pluginCss(), '--v3-gap:0.5rem'));
        config(['plugins.safe_mode' => true]);
        $this->assertSame('', Theme::pluginCss());
    }

    public function test_v3_individual_values_are_allowlisted_and_versioned(): void
    {
        foreach ([
            ['component-panel-tint', '9%'], ['component-empty-border', 'solid'],
            ['component-poster-radius', '12px'], ['component-feedback-duration', '120ms'],
            ['component-poster-ratio', '4 / 5'], ['component-gap', '0.5rem'], ['component-empty-icon', '32px'],
            ['chart-line-width', '4'], ['component-corner-radius', '0px'],
        ] as [$name, $value]) {
            $this->assertTrue(Manifest::validToken($name, $value, 3));
            $this->assertFalse(Manifest::validToken($name, $value, 2));
            $this->assertFalse(Manifest::validToken($name, $value, 1));
        }
        foreach ([
            ['component-panel-tint', '100%'], ['component-empty-border', 'none'],
            ['component-feedback-duration', '1s'], ['component-poster-ratio', '1 / 0'],
            ['component-poster-radius', 'var(--radius)'], ['component-gap', 'calc(100vw)'], ['component-gap', '9999rem'],
            ['component-empty-icon', '1px'], ['chart-line-width', '4;display:none'],
            ['component-corner-radius', ['0px']], ['component-arbitrary', 'red'],
        ] as [$name, $value]) {
            $this->assertFalse(Manifest::validToken($name, $value, 3));
        }
    }

    public function test_v3_presets_reject_code_and_legacy_opt_in(): void
    {
        foreach ([[3, 'url(https://example.org)'], [3, ['compact']], [2, 'compact'], [4, 'editorial']] as [$engine, $value]) {
            try {
                Manifest::fromArray($this->manifest(['engine' => $engine, 'tokens' => ['dark' => ['component-preset' => $value]]]));
                $this->fail('Invalid preset accepted');
            } catch (InvalidPlugin) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_recovery_ignores_saved_css_and_corrupt_themes_without_overwriting_preferences(): void
    {
        $manager = app(PluginManager::class);
        $manifest = $this->manifest(['engine' => 3, 'tokens' => ['light' => ['component-preset' => 'compact']]]);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($manifest)]), 'upload', null, true);
        $manager->enable($plugin);
        $settings = app(SiteSettings::class);
        $settings->set(['theme_member_plugin' => $plugin->id, 'custom_css' => 'body{display:none}']);
        $this->assertSame(3, Theme::engine('public'));
        config(['plugins.safe_mode' => true]);
        $this->assertSame('', Theme::customCss());
        $this->assertSame('', Theme::pluginCss());
        config(['plugins.safe_mode' => false]);
        $this->assertStringContainsString('display:none', (string) Theme::customCss());

        foreach ([
            ['engine' => 999],
            ['base' => []],
            ['tokens' => 'corrupt'],
            ['tokens' => ['light' => ['accent' => '#123456', 'component-preset' => 'url(unsafe)']]],
            ['effects' => ['glow' => ['bad']]],
        ] as $invalid) {
            $corrupt = $manifest;
            $corrupt['theme'] = $invalid + $manifest['theme'];
            $plugin->update(['manifest' => $corrupt]);
            Plugins::forget();
            $this->assertNull(Theme::plugin('public'));
            $this->assertNull(Theme::preview($corrupt));
            $this->assertStringNotContainsString('#123456', (string) Theme::pluginCss());
        }
        $this->assertSame($plugin->id, Theme::selection('member'));
        $plugin->update(['manifest' => $manifest]);
        Plugins::forget();
        $this->assertSame(3, Theme::engine('member'));
    }

    public function test_bundled_v3_themes_resolve_independently_and_recover_without_mutating_selections(): void
    {
        $manager = app(PluginManager::class);
        $cinema = $manager->installBundled('clubarr/theme-cinema');
        $nordic = $manager->installBundled('clubarr/theme-nordic');
        $manager->enable($cinema);
        $manager->enable($nordic);
        $settings = app(SiteSettings::class);
        $settings->set(['theme_admin_plugin' => $nordic->id, 'theme_member_plugin' => $cinema->id, 'theme_public_plugin' => 'inherit']);

        foreach (Theme::SCOPES as $scope) {
            $this->assertSame(3, Theme::engine($scope));
        }
        $this->assertSame('filled', Theme::buttonStyle('member', 'dark'));
        $this->assertSame('outlined', Theme::buttonStyle('admin', 'dark'));
        $this->assertSame('outlined', Theme::buttonStyle('admin', 'light'));
        $this->assertSame('filled', Theme::buttonStyle('member', 'light'));
        $css = (string) Theme::pluginCss();
        $this->assertMatchesRegularExpression('/data-cx-theme="dark"[^}]+--v3-gap:0.375rem/', $css);
        $this->assertMatchesRegularExpression('/data-mx-theme="dark"[^}]+--v3-gap:1rem/', $css);
        $this->assertStringContainsString('--v3-layout-member-hero-columns:minmax(0, 1fr) minmax(0, 1fr)', $css);

        config(['plugins.safe_mode' => true]);
        $this->assertSame('', Theme::pluginCss());
        $this->assertSame($cinema->id, Theme::selection('member'));
        config(['plugins.safe_mode' => false]);
        $this->assertSame(3, Theme::engine('member'));
        $this->assertSame('filled', Theme::buttonStyle('public', 'dark'));
        $settings->set(['theme_public_button_style' => 'mixed']);
        foreach (['light', 'dark'] as $mode) {
            $this->assertSame('mixed', Theme::buttonStyle('public', $mode));
            $this->assertSame('filled', Theme::buttonStyle('member', $mode));
            $this->assertSame('outlined', Theme::buttonStyle('admin', $mode));
        }
    }

    public function test_v3_status_glyph_variants_are_independent_and_scope_safe(): void
    {
        foreach (['success', 'warning', 'error'] as $role) {
            $name = 'component-status-'.$role.'-glyph';
            $this->assertTrue(Manifest::validToken($name, 'plain', 3));
            $this->assertFalse(Manifest::validToken($name, 'plain', 2));
            $this->assertFalse(Manifest::validToken($name, 'url(unsafe)', 3));
        }
        $manifest = $this->manifest(['engine' => 3, 'tokens' => [
            'light' => ['component-status-success-glyph' => 'plain', 'component-status-error-glyph' => 'circle'],
            'dark' => ['component-status-warning-glyph' => 'plain'],
        ]]);
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($manifest)]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_admin_plugin' => 'default', 'theme_member_plugin' => $plugin->id, 'theme_public_plugin' => 'default']);
        $css = (string) Theme::pluginCss();
        $this->assertSame(1, substr_count($css, '--v3-success-glyph-plain:inline-block'));
        $this->assertSame(1, substr_count($css, '--v3-warning-glyph-plain:inline-block'));
        $this->assertMatchesRegularExpression('/data-mx-theme="light"[^}]+--v3-error-glyph-circle:inline-block/', $css);
        $this->assertMatchesRegularExpression('/data-mx-theme="dark"[^}]+--v3-warning-glyph-circle:none/', $css);
        config(['plugins.safe_mode' => true]);
        $this->assertSame('', Theme::pluginCss());
    }

    private function manifest(array $theme = []): array
    {
        return ['id' => 'acme/cinema', 'name' => 'Cinema', 'version' => '1.0.0', 'type' => 'theme', 'clubarr' => '>=0.35', 'sdk' => '1',
            'theme' => $theme + ['base' => 'classic', 'engine' => 2, 'tokens' => ['light' => ['background' => '#f4f7f9'], 'dark' => ['background' => '#0e1720', 'accent' => '#6fb3d2']],
                'effects' => ['glow' => 'soft', 'glass' => 'soft', 'motion' => 'subtle', 'posters' => 'lift', 'hero' => 'cinematic', 'navigation' => 'pill', 'layout' => 'wide']]];
    }

    public function test_legacy_theme_and_independent_surface_selection(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($this->manifest())]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_plugin' => $plugin->id]);
        $this->assertSame($plugin->id, Theme::plugin('admin')?->id);
        $this->assertSame($plugin->id, Theme::plugin('member')?->id);
        $this->assertSame($plugin->id, Theme::plugin('public')?->id);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->post('/admin/plugins/theme', ['selections' => ['admin' => 'default', 'member' => $plugin->id, 'public' => 'inherit'],
            'effects' => ['glow' => true, 'glass' => true, 'motion' => true, 'posters' => true]])->assertSessionHasNoErrors();

        $this->assertNull(Theme::plugin('admin'));
        $this->assertSame($plugin->id, Theme::plugin('member')?->id);
        $this->assertSame($plugin->id, Theme::plugin('public')?->id);
        $this->assertSame(1, Theme::engine('admin'));
        $this->assertSame(2, Theme::engine('member'));
        $this->assertSame(2, Theme::engine('public'));
        $css = (string) Theme::pluginCss();
        $this->assertStringContainsString('--mx-theme-glow:18%', $css);
        $this->assertStringContainsString('--mx-bg:#0e1720', $css);
        $this->assertStringNotContainsString('--cx-bg:#0e1720', $css);

        $this->post('/admin/plugins/theme', ['selections' => ['admin' => 'default', 'member' => 'acme/missing', 'public' => 'inherit']])->assertSessionHasErrors('theme');
        $this->assertSame($plugin->id, Theme::plugin('member')?->id);

        $manager->disable($plugin->fresh());
        $this->assertNull(Theme::plugin('member'));
        $this->assertNull(Theme::plugin('public'));
        $this->assertSame(1, Theme::engine('member'));
    }

    public function test_effects_are_opt_in_and_respect_admin_controls(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($this->manifest())]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_member_plugin' => $plugin->id, 'theme_motion' => '0', 'theme_glow' => '0', 'theme_glass' => '0', 'theme_posters' => '0']);
        $css = (string) Theme::pluginCss();
        $this->assertStringNotContainsString('--mx-theme-glow:18%', $css);
        $this->assertStringNotContainsString('--mx-theme-motion:mx-theme-enter', $css);
        $this->assertStringNotContainsString('--mx-theme-glass:12px', $css);
        $this->assertStringNotContainsString('--mx-theme-lift:-4px', $css);
    }

    public function test_atmosphere_is_opt_in_and_respects_intensity_and_motion_controls(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($this->manifest(['effects' => ['motion' => 'atmospheric', 'glow' => 'soft', 'posters' => 'lift']]))]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_member_plugin' => $plugin->id]);
        $this->assertSame('balanced', Theme::atmosphere('member'));
        $this->assertSame('balanced', Theme::atmosphere('public'));
        $this->assertNull(Theme::atmosphere('admin'));
        $this->assertStringContainsString('--mx-atmosphere-drift:mx-atmosphere-drift', (string) Theme::pluginCss());

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->post('/admin/plugins/theme', ['selections' => ['admin' => 'default', 'member' => $plugin->id, 'public' => 'inherit'],
            'intensity' => 'immersive'])->assertSessionHasNoErrors();
        $this->assertSame('immersive', Theme::atmosphere('member'));
        $this->post('/admin/plugins/theme', ['selections' => ['admin' => 'default', 'member' => $plugin->id, 'public' => 'inherit'],
            'intensity' => 'arbitrary-css'])->assertSessionHasErrors('intensity');
        $this->assertSame('immersive', Theme::atmosphere('member'));

        app(SiteSettings::class)->set(['theme_glow' => '0']);
        $this->assertStringNotContainsString('--mx-atmosphere-drift:mx-atmosphere-drift', (string) Theme::pluginCss());
        $this->assertSame('immersive', Theme::atmosphere('member'));
        app(SiteSettings::class)->set(['animations' => '0']);
        $this->assertNull(Theme::atmosphere('member'));
        $this->assertFalse(Theme::motionAllowed());
        $this->assertStringNotContainsString('--mx-theme-motion:mx-theme-enter', (string) Theme::pluginCss());
        $this->assertStringNotContainsString('--mx-theme-lift:-4px', (string) Theme::pluginCss());
    }

    public function test_single_scope_apply_does_not_change_other_selections_or_global_effects(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->installBundled('clubarr/theme-cinema');
        $settings = app(SiteSettings::class);
        $settings->set(['theme_admin_plugin' => 'default', 'theme_public_plugin' => 'default', 'theme_motion' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $payload = ['scope' => 'member', 'id' => $plugin->id, 'version' => $plugin->version];
        $this->actingAs($admin)->post('/admin/plugins/theme', $payload)->assertSessionHasErrors('theme');
        $manager->enable($plugin);
        $this->post('/admin/plugins/theme', array_replace($payload, ['version' => '0.0.1']))->assertSessionHasErrors('theme');
        $this->post('/admin/plugins/theme', array_replace($payload, ['scope' => 'invalid']))->assertSessionHasErrors('scope');
        $this->post('/admin/plugins/theme', $payload)->assertSessionHasNoErrors();
        $this->assertSame($plugin->id, Theme::selection('member'));
        $this->assertSame('default', Theme::selection('admin'));
        $this->assertSame('default', Theme::selection('public'));
        $this->assertSame('0', $settings->get('theme_motion'));
        $this->post('/admin/plugins/theme', $payload + ['effects' => ['motion' => true], 'intensity' => 'immersive'])->assertSessionHasNoErrors();
        $this->assertSame('1', $settings->get('theme_motion'));
        $this->assertSame('immersive', Theme::motionIntensity());
        $this->post('/admin/plugins/theme', array_replace($payload, ['scope' => 'admin', 'effects' => ['motion' => false], 'intensity' => 'subtle']))->assertSessionHasNoErrors();
        $this->assertSame('1', $settings->get('theme_motion'));
        $this->assertSame('immersive', Theme::motionIntensity());
        config(['plugins.safe_mode' => true]);
        $this->post('/admin/plugins/theme', $payload)->assertSessionHasErrors('theme');
    }

    public function test_marketplace_preview_uses_bundled_and_installed_manifest_without_installing(): void
    {
        $entries = collect(app(Marketplace::class)->entries());
        $cinema = $entries->firstWhere('id', 'clubarr/theme-cinema');
        $this->assertSame('#11151b', $cinema['versions'][0]['preview']['tokens']['dark']['background']);
        $this->assertSame('atmospheric', $cinema['versions'][0]['preview']['effects']['motion']);
        $this->assertNull($cinema['installedPreview']);
        $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/theme-cinema']);
        $plugin = app(PluginManager::class)->installBundled('clubarr/theme-cinema');
        $cinema = collect(app(Marketplace::class)->entries())->firstWhere('id', $plugin->id);
        $this->assertSame('disabled', $cinema['installedState']);
        $this->assertSame($cinema['versions'][0]['preview'], $cinema['installedPreview']);
    }

    public function test_effect_values_are_presets_not_css_or_code(): void
    {
        $this->expectException(InvalidPlugin::class);
        Manifest::fromArray($this->manifest(['effects' => ['glow' => 'url(https://example.com/track)']]));
    }

    public function test_component_tokens_are_validated_and_follow_the_selected_scope_and_mode(): void
    {
        $manifest = $this->manifest(['tokens' => [
            'light' => ['button-radius' => '0px', 'button-height' => '48px', 'button-padding' => '20px', 'button-font-size' => '16px', 'button-weight' => '700', 'control-radius' => '6px', 'card-padding' => '24px', 'navigation-radius' => '8px', 'button-icon-size' => '20px'],
            'dark' => ['button-radius' => '999px', 'button-height' => '56px'],
        ]]);
        Manifest::fromArray($manifest);
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($manifest)]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_admin_plugin' => $plugin->id, 'theme_member_plugin' => $plugin->id, 'theme_public_plugin' => 'inherit']);
        $css = (string) Theme::pluginCss();
        $this->assertStringContainsString('data-mx-theme="light"]:has(.mx-public, .site-public){--mx-button-radius:0px;--mx-button-height:48px', $css);
        $this->assertStringContainsString('data-mx-theme="dark"]:has(.mx):not(:has(.mx-public, .site-public)){--mx-button-radius:999px;--mx-button-height:56px', $css);
        $this->assertStringNotContainsString('--cx-button-radius', $css);
        app(SiteSettings::class)->set(['theme_public_plugin' => 'default']);
        $css = (string) Theme::pluginCss();
        $this->assertStringNotContainsString('data-mx-theme="light"]:has(.mx-public, .site-public){--mx-button-radius', $css);
        $manager->disable($plugin->fresh());
        $this->assertStringNotContainsString('--mx-button-radius:', (string) Theme::pluginCss());
    }

    public function test_component_tokens_reject_unsafe_or_unusable_values(): void
    {
        foreach ([
            ['button-radius', '0px;display:none'], ['button-height', '24px'], ['button-height', '90px'],
            ['button-padding', '1000px'], ['button-font-size', '0px'], ['button-weight', '999'],
            ['control-radius', 'url(https://example.com)'], ['card-padding', '-1px'],
            ['navigation-radius', 'calc(1px)'], ['button-icon-size', '1px'],
        ] as [$name, $value]) {
            $this->assertFalse(Manifest::validToken($name, $value));
        }
    }

    public function test_button_styles_follow_theme_and_explicit_scope_overrides(): void
    {
        $manifest = $this->manifest(['tokens' => [
            'light' => ['button-style' => 'outlined'],
            'dark' => ['button-style' => 'filled'],
        ]]);
        Manifest::fromArray($manifest);
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->zip(['plugin.json' => json_encode($manifest)]), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_member_plugin' => $plugin->id]);
        $this->assertSame('outlined', Theme::buttonStyle('member', 'light'));
        $this->assertSame('filled', Theme::buttonStyle('public', 'dark'));
        $this->assertSame('mixed', Theme::buttonStyle('admin', 'dark'));
        $admin = User::factory()->create(['is_admin' => true]);
        $payload = ['selections' => ['admin' => 'default', 'member' => $plugin->id, 'public' => 'inherit'], 'buttonStyles' => ['member' => 'filled', 'public' => 'inherit']];
        $this->actingAs($admin)->post('/admin/plugins/theme', $payload)->assertSessionHasNoErrors();
        $this->assertSame('filled', Theme::buttonStyle('member', 'light'));
        $this->assertSame('filled', Theme::buttonStyle('public', 'light'));
        $this->assertStringContainsString('--mx-button-secondary-bg:var(--mx-accent)', (string) Theme::pluginCss());
        $payload['buttonStyles']['public'] = 'outlined';
        $this->post('/admin/plugins/theme', $payload)->assertSessionHasNoErrors();
        $this->assertSame('outlined', Theme::buttonStyle('public', 'dark'));
        $payload['buttonStyles']['member'] = 'url(https://example.com)';
        $this->post('/admin/plugins/theme', $payload)->assertSessionHasErrors('buttonStyles.member');
        config(['plugins.safe_mode' => true]);
        $this->assertSame('mixed', Theme::buttonStyle('member', 'dark'));
        $this->assertFalse(Manifest::validToken('button-style', 'arbitrary-css'));
    }

    public function test_engine_one_rejects_v2_effects(): void
    {
        $this->expectException(InvalidPlugin::class);
        Manifest::fromArray($this->manifest(['engine' => 1]));
    }
}
