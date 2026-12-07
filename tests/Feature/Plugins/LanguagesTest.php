<?php

namespace Tests\Feature\Plugins;

use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\PluginBoot;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Services\SiteSettings;
use App\Support\Languages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LanguagesTest extends TestCase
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

    private function pack(string $version = '1.0.0', array $lines = ['My requests' => 'Mine forespørsler', 'Help' => 'Hjelp']): string
    {
        return $this->zip([
            'plugin.json' => json_encode(['id' => 'clubarr/lang-nb', 'name' => 'Norsk bokmål', 'version' => $version, 'type' => 'language', 'clubarr' => '>=0.1', 'sdk' => '1',
                'language' => ['code' => 'nb', 'name' => 'Norsk bokmål', 'file' => 'lang/nb.json']]),
            'lang/nb.json' => json_encode($lines),
        ]);
    }

    /** A new request: fresh translator, plugins booted again. */
    private function reboot(): void
    {
        Plugins::forget();
        app()->forgetInstance('translator');
        app()->forgetInstance('translation.loader');
        app(PluginBoot::class)->bootAll();
    }

    private function installPack(string $version = '1.0.0', array $lines = ['My requests' => 'Mine forespørsler', 'Help' => 'Hjelp']): void
    {
        $plugin = app(PluginManager::class)->install($this->pack($version, $lines), 'upload', null, true);
        if ($plugin->state !== 'enabled') {
            app(PluginManager::class)->enable($plugin);
        }
        $this->reboot();
    }

    public function test_a_language_pack_adds_a_language_with_its_coverage_and_english_fallback(): void
    {
        $this->installPack();

        $this->assertArrayHasKey('nb', Languages::installed());
        $this->assertNotContains('nb', Languages::enabled(), 'installed is not on until the admin says so');
        app()->setLocale('nb');
        $this->assertSame(['Mine forespørsler', 'Show older requests'], [__('My requests'), __('Show older requests')], 'missing lines fall back to English');
        $this->assertGreaterThan(0, Languages::coverage('nb'));
        $this->assertLessThan(5, Languages::coverage('nb'));
    }

    public function test_the_admin_turns_languages_on_and_off_and_members_follow(): void
    {
        $this->installPack();
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->actingAs($this->admin)->post('/admin/settings/languages', ['enabled' => ['en', 'da', 'nb'], 'site' => 'da', 'newMembers' => 'nb'])->assertSessionHasNoErrors();

        $this->assertSame(['Dansk', 'English', 'Norsk bokmål'], collect(Languages::options())->sort()->values()->all());
        $member->forceFill(['locale' => 'nb'])->save();
        $this->assertSame('nb', $member->fresh()->preferredLocale());
        $this->assertSame('nb', User::create(['name' => 'New', 'email' => 'new@example.com', 'password' => 'Member-pass-1'])->locale, 'new members start in the chosen language');

        $this->post('/admin/settings/languages', ['enabled' => ['da'], 'site' => 'da', 'newMembers' => ''])->assertSessionHasNoErrors();
        $this->assertSame('da', $member->fresh()->preferredLocale(), 'a member on a language turned off gets the site\'s');
        $this->assertSame(['da' => 'Dansk'], Languages::options(), 'one language: the picker hides (fewer than two)');
    }

    public function test_at_least_one_language_and_the_site_language_stay_on(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/settings/languages', ['enabled' => [], 'site' => 'en'])->assertSessionHasErrors('enabled');
        $this->post('/admin/settings/languages', ['enabled' => ['en'], 'site' => 'da'])->assertSessionHasErrors('site');
        $this->post('/admin/settings/languages', ['enabled' => ['en', 'xx'], 'site' => 'en'])->assertSessionHasErrors('enabled.1');
        $this->assertSame(['en', 'da'], Languages::enabled(), 'unchanged');
    }

    public function test_members_can_only_choose_a_language_that_is_on(): void
    {
        $this->installPack();
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $member->serverAccounts()->getRelated();
        $this->actingAs($member)->post('/profile/locale', ['locale' => 'nb'])->assertSessionHasErrors('locale');
        app(SiteSettings::class)->set(['languages_enabled' => 'en,da,nb']);
        $this->post('/profile/locale', ['locale' => 'nb'])->assertSessionHasNoErrors();
        $this->assertSame('nb', $member->fresh()->locale);
    }

    public function test_a_pack_update_brings_new_lines_without_a_clubarr_update(): void
    {
        $this->installPack();
        $before = count(Languages::lines('nb'));

        $this->installPack('1.1.0', ['My requests' => 'Mine forespørsler', 'Help' => 'Hjelp', 'Club' => 'Klubb', 'Profile' => 'Profil']);

        $this->assertSame($before + 2, count(Languages::lines('nb')));
        app()->setLocale('nb');
        $this->assertSame('Klubb', __('Club'));
        $this->assertDirectoryExists($this->pluginsPath.'/clubarr/lang-nb', 'kept in the plugins folder (/config/plugins in Docker)');
    }

    public function test_the_languages_page_shows_coverage_and_packs(): void
    {
        $this->installPack();
        $this->actingAs($this->admin)->studio('/admin/settings/languages', 'AdminLanguages')
            ->assertJsonPath('props.siteLanguage', 'en')
            ->assertJsonPath('props.packs.0.code', 'nb')
            ->assertJsonPath('props.languages.0.coverage', 100);
    }

    public function test_a_pack_with_a_broken_or_extra_language_file_is_refused(): void
    {
        $manifest = json_encode(['id' => 'acme/lang-sv', 'name' => 'Svenska', 'version' => '1.0.0', 'type' => 'language', 'clubarr' => '>=0.1', 'sdk' => '1',
            'language' => ['code' => 'sv', 'name' => 'Svenska', 'file' => 'sv.json']]);
        foreach ([['sv.json' => '{"Home": '], ['sv.json' => '["Hem"]'], ['sv.json' => '{"Home": {"x": 1}}'], ['sv.json' => '{"Home": "Hem"}', 'en.json' => '{"Sign in": "Log in here to win"}']] as $files) {
            try {
                app(PluginManager::class)->install($this->zip(['plugin.json' => $manifest] + $files), 'upload', null, true);
                $this->fail('accepted '.json_encode($files));
            } catch (InvalidPlugin) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseMissing('plugins', ['id' => 'acme/lang-sv']);
    }
}
