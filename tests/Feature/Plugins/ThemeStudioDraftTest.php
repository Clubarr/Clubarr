<?php

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\Manifest;
use App\Services\SiteSettings;
use App\Services\Theme;
use App\Services\ThemeStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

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

    public function test_saved_draft_exports_as_an_unsigned_data_only_plugin_without_installing(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $draft = '{"engine":3,"base":"classic","tokens":{"light":{"accent":"#123456"},"dark":{}},"effects":{"motion":"subtle"}}';
        $this->actingAs($admin)->post('/admin/plugins/theme-draft', ['draft' => $draft])->assertSessionHasNoErrors();
        $before = (string) Theme::pluginCss();
        $response = $this->get('/admin/plugins/theme-draft/export?slug=midnight-blue&name=Midnight+Blue&version=1.0.0')
            ->assertOk()->assertDownload('studio-midnight-blue-1.0.0.zip');
        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($file));
            $this->assertSame(1, $zip->numFiles);
            $json = (string) $zip->getFromName('plugin.json');
            $zip->close();
            $manifest = Manifest::fromArray(json_decode($json, true, 16, JSON_THROW_ON_ERROR));
            $this->assertSame('studio/midnight-blue', $manifest->id());
            $this->assertSame('theme', $manifest->type());
            $this->assertSame([], $manifest->permissions());
            $this->assertEquals(json_decode($draft), json_decode($json)->theme);
            $this->assertTrue($manifest->compatible());
            $this->assertDatabaseMissing('plugins', ['id' => $manifest->id()]);
            $this->assertSame($before, (string) Theme::pluginCss());
            $this->assertSame($draft, app(SiteSettings::class)->get('theme_studio_draft'));
        } finally {
            @unlink($file);
        }
    }

    public function test_package_export_requires_a_saved_draft_valid_identity_and_admin_access(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $url = '/admin/plugins/theme-draft/export?slug=blue&name=Blue&version=1.0.0';
        $this->actingAs($admin)->from('/admin/plugins')->get($url)->assertSessionHasErrors('export');
        $this->post('/admin/plugins/theme-draft', ['draft' => '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}}}'])->assertSessionHasNoErrors();
        $this->get('/admin/plugins/theme-draft/export?slug=../bad&name=Blue&version=1.0.0')->assertSessionHasErrors('slug');
        $this->get('/admin/plugins/theme-draft/export?slug=blue&name=Blue&version=bad')->assertSessionHasErrors('version');
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->assertDatabaseMissing('plugins', ['id' => 'studio/blue']);
    }

    public function test_package_export_rejects_unencodable_names_as_validation_errors(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->post('/admin/plugins/theme-draft', ['draft' => '{"engine":3,"base":"classic","tokens":{"light":{},"dark":{}}}'])->assertSessionHasNoErrors();

        foreach (["\xFF", "Blue\x07"] as $name) {
            $this->from('/admin/plugins')->get('/admin/plugins/theme-draft/export?'.http_build_query(['slug' => 'blue', 'name' => $name, 'version' => '1.0.0']))
                ->assertRedirect('/admin/plugins')->assertSessionHasErrors('name');
        }
        $this->get('/admin/plugins/theme-draft/export?slug=blue&name=Bl%C3%A5&version=1.0.0')->assertOk();
        $this->assertDatabaseMissing('plugins', ['id' => 'studio/blue']);
    }

    public function test_invalid_saved_draft_is_reported_instead_of_silently_dropped(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'theme_studio_draft' => '{"engine":3,"base":"classic","tokens":{"light":{"background":"url(x)"},"dark":{}}}']);
        $this->assertNull(ThemeStudio::savedDraft());
        $this->assertTrue(ThemeStudio::savedDraftInvalid());

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->studio('/admin/plugins', 'AdminPlugins')
            ->assertJsonPath('props.themeStudioDraft', null)->assertJsonPath('props.themeStudioDraftInvalid', true);
        $this->assertNotNull(app(SiteSettings::class)->get('theme_studio_draft'));

        app(SiteSettings::class)->set(['theme_studio_draft' => null]);
        $this->assertFalse(ThemeStudio::savedDraftInvalid());
    }

    public function test_bundled_v3_theme_can_be_copied_to_a_draft_without_activation(): void
    {
        $manifest = Manifest::fromFile(base_path('plugins/clubarr/theme-cinema/plugin.json'));
        $before = (string) Theme::pluginCss();
        $draft = ThemeStudio::draftFromManifest($manifest->data);
        $this->assertNotNull($draft);
        $decoded = json_decode($draft, false, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(3, $decoded->engine);
        $this->assertSame($manifest->data['theme']['tokens']['dark']['background'], $decoded->tokens->dark->background);
        $this->assertSame($manifest->data['theme']['effects']['motion'], $decoded->effects->motion);
        $this->assertObjectNotHasProperty('id', $decoded);
        $this->assertNull(ThemeStudio::draftFromManifest(['type' => 'theme', 'theme' => ['engine' => 2, 'base' => 'classic']]));
        $this->assertNull(ThemeStudio::draftFromManifest(['type' => 'theme', 'theme' => ['engine' => 3, 'base' => 'classic', 'tokens' => ['dark' => ['background' => 'url(unsafe)']]]]));
        $this->assertSame($before, (string) Theme::pluginCss());
        $this->assertNull(ThemeStudio::savedDraft());

        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $this->studio('/admin/plugins', 'AdminPlugins')->assertJsonFragment(['id' => $manifest->id(), 'draft' => $draft]);
    }
}
