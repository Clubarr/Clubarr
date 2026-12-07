<?php

namespace Tests\Feature\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\Manifest;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PluginManagerTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePluginFolder();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = $this->staff(null, 'admin@example.com');
    }

    protected function tearDown(): void
    {
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function staff(?string $role, string $email): User
    {
        $user = new User(['name' => 'Staff', 'email' => $email, 'password' => 'Staff-pass-1234']);
        $user->is_admin = true;
        $user->admin_role = $role;
        $user->save();

        return $user;
    }

    private function as(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function upload(bool $trust, array $override = []): TestResponse
    {
        $zip = $this->helloPackage(override: $override + ['config' => [['name' => 'who', 'label' => 'Who', 'type' => 'text'], ['name' => 'token', 'label' => 'Token', 'type' => 'secret']]]);

        return $this->post('/admin/plugins/upload', ['file' => new UploadedFile($zip, 'hello.zip', 'application/zip', null, true), 'trust' => $trust]);
    }

    public function test_only_staff_who_may_manage_plugins_open_the_manager(): void
    {
        $this->as($this->admin)->studio('/admin/plugins', 'AdminPlugins')->assertJsonPath('props.safeMode', false);
        foreach ([AdminRole::OPERATOR, AdminRole::MODERATOR, AdminRole::AUDITOR] as $i => $role) {
            $this->as($this->staff($role, "s{$i}@example.com"))->get('/admin/plugins')->assertForbidden();
        }
    }

    public function test_an_unverified_upload_needs_explicit_trust(): void
    {
        $this->as($this->admin);
        $this->upload(false)->assertSessionHasErrors('plugin');
        $this->assertSame(0, Plugin::count());

        $this->upload(true)->assertRedirect('/admin/plugins/acme/hello');
        $this->studio('/admin/plugins', 'AdminPlugins')->assertJsonPath('props.installed.0.id', 'acme/hello')->assertJsonPath('props.installed.0.verified', false);
    }

    public function test_settings_keep_secrets_out_of_the_page_and_an_empty_secret_keeps_the_saved_one(): void
    {
        $this->as($this->admin)->upload(true);
        $this->post('/admin/plugins/acme/hello/configure', ['values' => ['who' => 'club', 'token' => 'super-secret-token']])->assertSessionHasNoErrors();
        $this->post('/admin/plugins/acme/hello/configure', ['values' => ['who' => 'friends', 'token' => '']]);

        $plugin = Plugin::findOrFail('acme/hello');
        $this->assertSame(['who' => 'friends', 'token' => 'super-secret-token'], $plugin->config);
        $page = $this->studio('/admin/plugins/acme/hello', 'AdminPlugin');
        $this->assertStringNotContainsString('super-secret-token', $page->getContent());
        $this->assertSame([null, true], [$page->json('props.fields.1.value'), $page->json('props.fields.1.set')]);
        $this->assertStringNotContainsString('super-secret-token', (string) \DB::table('plugins')->value('config'), 'encrypted at rest');
    }

    public function test_theme_choice_is_validated(): void
    {
        $this->as($this->admin)->post('/admin/plugins/theme', ['id' => ['a', 'b']])->assertSessionHasErrors('id');
    }

    public function test_select_settings_take_only_their_options(): void
    {
        $manifest = fn ($options) => ['id' => 'acme/lang-xx', 'name' => 'X', 'version' => '1.0.0', 'type' => 'language', 'clubarr' => '>=0.1', 'sdk' => '1',
            'language' => ['code' => 'xx', 'name' => 'X', 'file' => 'xx.json'], 'config' => [['name' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => $options]]];
        try {
            Manifest::fromArray($manifest(['a', 'b']));
            $this->fail('a list of options was accepted');
        } catch (InvalidPlugin $e) {
            $this->assertStringContainsString('options', implode(' ', $e->errors));
        }
        $plugin = app(PluginManager::class)->install($this->zip(['plugin.json' => json_encode($manifest(['1' => 'One', 'b' => 'Bee'])), 'xx.json' => '{}']), 'upload', null, true);
        app(PluginManager::class)->configure($plugin, ['mode' => '1']);
        $this->assertSame(['mode' => '1'], $plugin->fresh()->config);
        app(PluginManager::class)->configure($plugin, ['mode' => 'evil']);
        $this->assertSame(['mode' => null], $plugin->fresh()->config);
    }

    public function test_enable_disable_errors_and_uninstall_from_the_manager(): void
    {
        $this->as($this->admin)->upload(true);
        $this->post('/admin/plugins/acme/hello/enable')->assertSessionHasNoErrors();
        $this->assertSame('enabled', Plugin::findOrFail('acme/hello')->state);
        $this->post('/admin/plugins/acme/hello/disable')->assertSessionHasNoErrors();
        $this->assertSame('disabled', Plugin::findOrFail('acme/hello')->state);

        $this->upload(true, ['version' => '1.1.0', 'clubarr' => '>=99'])->assertSessionHasErrors('plugin');
        $this->assertSame('1.0.0', Plugin::findOrFail('acme/hello')->version);

        $this->delete('/admin/plugins/acme/hello', ['remove_data' => true])->assertRedirect('/admin/plugins');
        $this->assertSame(0, Plugin::count());
        $this->assertDirectoryDoesNotExist($this->pluginsPath.'/acme/hello');
    }

    public function test_recovery_mode_can_be_turned_on_and_off_from_the_manager(): void
    {
        $this->as($this->admin)->post('/admin/plugins/safe-mode', ['on' => true]);
        $this->assertTrue(Plugins::safeMode());
        $this->post('/admin/plugins/safe-mode', ['on' => false]);
        $this->assertFalse(Plugins::safeMode());
        $this->assertDatabaseHas('audit_logs', ['action' => 'plugin.safe_mode_on']);
    }
}
