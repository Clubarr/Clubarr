<?php

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\Manifest;
use App\Services\SiteSettings;
use App\Services\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeStudioDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_and_reload_a_draft_without_applying_it(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $before = (string) Theme::pluginCss();
        $draft = '{"engine":3,"base":"foyer","tokens":{"light":{"button-style":"outlined","component-gap":"0.5rem"},"dark":{}}}';

        $this->actingAs($admin)->post('/admin/plugins/theme-draft', ['draft' => $draft])->assertSessionHasNoErrors();

        $stored = app(SiteSettings::class)->get('theme_studio_draft');
        $this->assertNotNull($stored);
        $this->assertEquals(json_decode($draft), json_decode($stored));
        $this->assertStringContainsString('"dark":{}', $stored);
        $this->assertSame($before, (string) Theme::pluginCss());
        $this->studio('/admin/plugins', 'AdminPlugins')->assertJsonPath('props.themeStudioDraft', $stored);
    }

    public function test_invalid_drafts_do_not_replace_saved_data_or_activate_a_theme(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $saved = '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}}}';
        $this->actingAs($admin)->post('/admin/plugins/theme-draft', ['draft' => $saved])->assertSessionHasNoErrors();
        foreach ([
            '{"engine":2,"base":"classic","tokens":{"light":{},"dark":{}}}',
            '{"engine":3,"base":"classic","tokens":{"light":{"component-gap":"url(unsafe)"},"dark":{}}}',
            '{"engine":3,"base":"classic","tokens":{"light":[],"dark":{}}}',
            '{"engine":3,"base":"classic","tokens":{"light":{"__proto__":"bad"},"dark":{}}}',
            '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}},"activate":true}',
            str_repeat('x', 32769),
        ] as $invalid) {
            $this->post('/admin/plugins/theme-draft', ['draft' => $invalid])->assertSessionHasErrors('draft');
            $this->assertSame($saved, app(SiteSettings::class)->get('theme_studio_draft'));
        }
        $this->assertNull(Theme::plugin('admin'));
    }

    public function test_member_cannot_save_the_shared_admin_draft(): void
    {
        // Complete setup so the request reaches the admin authorization middleware.
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member)->post('/admin/plugins/theme-draft', [
            'draft' => '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}}}',
        ])->assertForbidden();
        $this->assertNull(app(SiteSettings::class)->get('theme_studio_draft'));
    }

    public function test_palette_and_button_geometry_use_the_existing_manifest_validation(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $draft = '{"engine":3,"base":"classic","tokens":{"light":{"accent":"#123456","button-height":"64px","button-radius":"999px"},"dark":{"font":"mono","background":"#101820"}}}';
        $this->actingAs($admin)->post('/admin/plugins/theme-draft', ['draft' => $draft])->assertSessionHasNoErrors();
        $this->assertSame($draft, app(SiteSettings::class)->get('theme_studio_draft'));
        foreach ([
            str_replace('#123456', 'url(unsafe)', $draft),
            str_replace('64px', '43px', $draft),
            str_replace('mono', 'url(unsafe)', $draft),
        ] as $invalid) {
            $this->post('/admin/plugins/theme-draft', ['draft' => $invalid])->assertSessionHasErrors('draft');
            $this->assertSame($draft, app(SiteSettings::class)->get('theme_studio_draft'));
        }
    }

    public function test_effect_presets_persist_without_activation_and_reject_unknown_values(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $before = (string) Theme::pluginCss();
        $draft = '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}},"effects":{"motion":"atmospheric","glow":"strong","navigation":"pill","layout":"wide"}}';
        $this->actingAs($admin)->post('/admin/plugins/theme-draft', ['draft' => $draft])->assertSessionHasNoErrors();
        $this->assertSame($draft, app(SiteSettings::class)->get('theme_studio_draft'));
        $this->assertSame($before, (string) Theme::pluginCss());
        foreach ([
            str_replace('atmospheric', 'url(unsafe)', $draft),
            str_replace('"navigation":"pill"', '"unknown":"pill"', $draft),
            str_replace('{"motion":"atmospheric","glow":"strong","navigation":"pill","layout":"wide"}', '[]', $draft),
        ] as $invalid) {
            $this->post('/admin/plugins/theme-draft', ['draft' => $invalid])->assertSessionHasErrors('draft');
            $this->assertSame($draft, app(SiteSettings::class)->get('theme_studio_draft'));
        }
    }

    public function test_editor_effect_registry_matches_manifest_contract(): void
    {
        $registry = json_decode((string) file_get_contents(resource_path('theme/effects.json')), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(Manifest::THEME_EFFECTS, $registry);
    }
}
