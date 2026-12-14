<?php

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\PluginManager;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemesWidgetsTest extends TestCase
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

    private function theme(array $tokens = ['light' => ['accent' => '#2f6f8f', 'background' => '#f4f7f9', 'radius' => '6px', 'font' => 'serif'], 'dark' => ['background' => '#0e1720']]): string
    {
        return $this->zip(['plugin.json' => json_encode(['id' => 'clubarr/theme-nordic', 'name' => 'Nordic', 'version' => '1.0.0', 'type' => 'theme', 'clubarr' => '>=0.1', 'sdk' => '1',
            'theme' => ['base' => 'classic', 'tokens' => $tokens]])]);
    }

    public function test_a_theme_plugin_sets_tokens_and_the_base_theme_and_the_default_can_be_restored(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->theme(), 'upload', null, true);
        $this->actingAs($this->admin)->post('/admin/plugins/theme', ['id' => 'clubarr/theme-nordic'])->assertSessionHasErrors('theme'); // not enabled yet
        $manager->enable($plugin);

        $this->post('/admin/plugins/theme', ['id' => 'clubarr/theme-nordic'])->assertSessionHasNoErrors();
        $html = $this->get('/admin')->getContent();
        $this->assertStringContainsString('id="clubarr-theme-plugin"', $html);
        $this->assertStringContainsString('--mx-bg:#f4f7f9', $html);
        $this->assertStringContainsString('--accent:#2f6f8f', $html);
        $this->assertStringContainsString('--cx-radius:6px', $html);
        $this->assertSame('classic', Theme::current());

        $this->post('/admin/plugins/theme', ['id' => null]);
        $this->assertSame('outlined', Theme::buttonStyle('member', 'dark'));
        $this->assertSame('outlined', Theme::buttonStyle('public', 'light'));
        $this->assertSame('mixed', Theme::buttonStyle('admin', 'dark'));
        $this->assertStringNotContainsString('--mx-bg:#f4f7f9', $this->get('/admin')->getContent());
    }

    public function test_standard_action_style_is_consistent_but_explicit_preferences_win(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['theme_member_button_style' => 'inherit', 'theme_public_button_style' => 'inherit']);
        $this->assertSame('outlined', Theme::buttonStyle('member', 'light'));
        $this->assertSame('outlined', Theme::buttonStyle('member', 'dark'));
        $this->assertSame('outlined', Theme::buttonStyle('public', 'dark'));
        $this->assertSame('mixed', Theme::buttonStyle('admin', 'dark'));

        $settings->set(['theme_member_button_style' => 'filled']);
        $this->assertSame('filled', Theme::buttonStyle('member', 'dark'));
        $this->assertSame('filled', Theme::buttonStyle('public', 'dark'));
        $settings->set(['theme_public_button_style' => 'mixed']);
        $this->assertSame('mixed', Theme::buttonStyle('public', 'dark'));
    }

    public function test_theme_plugin_modes_are_scoped_to_the_active_layout(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->theme(), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_plugin' => $plugin->id]);

        $css = (string) Theme::pluginCss();
        foreach (['light', 'dark'] as $mode) {
            $member = 'html:root[data-mx-theme="'.$mode.'"]:has(.mx):not(:has(.mx-public, .site-public))';
            $public = 'html:root[data-mx-theme="'.$mode.'"]:has(.mx-public, .site-public)';
            $admin = 'html:root[data-cx-theme="'.$mode.'"]:has(.cx)';
            $this->assertStringContainsString($member.'{', $css);
            $this->assertStringContainsString($public.'{', $css);
            $this->assertStringContainsString($admin.'{', $css);
        }
        $this->assertStringNotContainsString('html:root[data-mx-theme="dark"],', $css);
        $this->assertStringContainsString('--mx-bg:#f4f7f9', $css);
        $this->assertStringContainsString('--mx-bg:#0e1720', $css);
    }

    public function test_public_landing_uses_the_active_member_theme_in_both_modes(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->theme(), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme_plugin' => $plugin->id, 'landing_enabled' => '1']);

        $this->get('/')->assertOk()
            ->assertSee('class="mx site-public"', false)
            ->assertSee('id="clubarr-theme-plugin"', false)
            ->assertSee('--mx-bg:#f4f7f9', false)
            ->assertSee('--mx-bg:#0e1720', false)
            ->assertSee('--accent:#2f6f8f', false)
            ->assertSee('--bg: var(--mx-bg)', false)
            ->assertSee('id="site-theme-toggle"', false)
            ->assertSee('mx-theme', false)
            ->assertSee('class="hero-content"', false);

        app(SiteSettings::class)->set(['brand_color' => '#245678']);
        $this->get('/')->assertOk()->assertSee('--accent: #245678', false)->assertDontSee('--accent:#2f6f8f', false);
    }

    public function test_landing_inherits_member_base_font_and_accent_without_changing_admin_selection(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->theme(), 'upload', null, true);
        $manager->enable($plugin);
        app(SiteSettings::class)->set(['theme' => 'foyer', 'brand_color' => '', 'font' => '', 'theme_member_plugin' => $plugin->id, 'theme_public_plugin' => 'inherit', 'theme_admin_plugin' => 'default', 'landing_enabled' => '1']);

        $this->assertSame('foyer', Theme::current('admin'));
        $this->assertSame('classic', Theme::current('member'));
        $this->assertSame('Inter', Theme::font('member'));
        $this->assertSame(Theme::font('member'), Theme::font('public'));
        $this->assertNull(Theme::displayFont('public'));
        $this->get('/')->assertOk()
            ->assertSee('css/member-tokens.css', false)
            ->assertSee('--accent: #7c3aed', false)
            ->assertSee("--member-font: 'Inter'", false);

        app(SiteSettings::class)->set(['theme_public_plugin' => 'default', 'brand_color' => '#245678']);
        $this->assertSame('Instrument Sans', Theme::font('public'));
        $this->assertSame('Inter', Theme::font('member'));
        $this->get('/')->assertOk()->assertSee('--accent: #245678', false);
    }

    public function test_a_theme_can_only_set_allowed_tokens_with_safe_values(): void
    {
        foreach ([['light' => ['background' => 'red;}body{display:none']], ['light' => ['position' => '#000000']], ['light' => ['font' => 'Comic Sans']]] as $tokens) {
            try {
                app(PluginManager::class)->install($this->theme($tokens), 'upload', null, true);
                $this->fail('accepted '.json_encode($tokens));
            } catch (InvalidPlugin) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_plugin_widgets_show_on_the_dashboard_in_order_with_permissions_and_errors(): void
    {
        $manager = app(PluginManager::class);
        $plugin = $manager->install($this->helloPackage(extra: '$x->widget("broken", "Broken", fn () => throw new \RuntimeException("no data")); $x->widget("ops", "Ops only", fn () => ["value" => 3], \App\Support\Permission::SYSTEM);'), 'upload', null, true);
        $manager->enable($plugin);

        $widgets = collect($this->actingAs($this->admin)->studio('/admin', 'AdminHome', 'pluginWidgets')->json('props.pluginWidgets'))->keyBy('key');
        $this->assertSame(['value' => 'Hello world'], $widgets['acme/hello:greeting']['data']);
        $this->assertNotNull($widgets['acme/hello:broken']['error']);
        $this->assertDatabaseHas('plugin_errors', ['plugin_id' => 'acme/hello', 'context' => 'widget acme/hello:broken']);
        $this->assertSame('enabled', $plugin->fresh()->state, 'a failing widget does not switch the plugin off');

        $this->post('/admin/plugins/widgets', ['order' => ['acme/hello:ops', 'acme/hello:greeting'], 'hidden' => ['acme/hello:broken']])->assertSessionHasNoErrors();
        $keys = array_column($this->studio('/admin', 'AdminHome', 'pluginWidgets')->json('props.pluginWidgets'), 'key');
        $this->assertSame(['acme/hello:ops', 'acme/hello:greeting'], $keys);

        $moderator = new User(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Staff-pass-1234']);
        $moderator->is_admin = true;
        $moderator->admin_role = AdminRole::MODERATOR;
        $moderator->save();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $keys = array_column($this->actingAs($moderator)->studio('/admin', 'AdminHome', 'pluginWidgets')->json('props.pluginWidgets'), 'key');
        $this->assertSame(['acme/hello:greeting'], $keys, 'the ops widget needs system.view');
    }
}
