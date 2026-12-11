<?php

namespace Tests\Feature\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PluginPagesTest extends TestCase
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
        Plugins::forget();
        $this->tearDownPluginFolder();
        parent::tearDown();
    }

    private function installPages(): Plugin
    {
        $plugin = app(PluginManager::class)->install($this->helloPackage(extra: '$x->page("admin", "overview", "Plugin overview", fn ($user) => ["text" => "Private admin content", "items" => [["label" => "Viewer", "value" => $user->name]]], "commerce.view"); $x->page("member", "overview", "Member overview", fn ($user) => ["text" => $user->name]);',
            override: ['sdk' => '2', 'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'pages']]), 'upload', null, true);
        app(PluginManager::class)->enable($plugin);

        return $plugin;
    }

    public function test_admin_page_checks_specific_permission(): void
    {
        $this->installPages();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin/plugin-pages/acme/hello/overview')->assertOk()->assertInertia(fn ($p) => $p
            ->component('PluginPage')->where('area', 'admin')->where('title', 'Plugin overview')->where('content.text', 'Private admin content')
            ->where('content.items.0.value', $admin->name));
    }

    public function test_staff_without_the_declared_permission_cannot_open_admin_page(): void
    {
        $this->installPages();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]))
            ->get('/admin/plugin-pages/acme/hello/overview')->assertForbidden();
    }

    public function test_member_page_is_scoped_and_unavailable_after_disable(): void
    {
        $plugin = $this->installPages();
        User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member)->get('/plugin-pages/acme/hello/overview')->assertOk()->assertInertia(fn ($p) => $p
            ->component('PluginPage')->where('area', 'member')->where('content.text', $member->name));
        $this->get('/plugin-pages/acme/hello/unknown')->assertNotFound();
        app(PluginManager::class)->disable($plugin->fresh());
        $this->get('/plugin-pages/acme/hello/overview')->assertNotFound();
    }

    public function test_recovery_mode_blocks_registered_plugin_page(): void
    {
        $this->installPages();
        User::factory()->create(['is_admin' => true]);
        config(['plugins.safe_mode' => true]);
        $this->actingAs(User::factory()->create())->get('/plugin-pages/acme/hello/overview')->assertNotFound();
    }

    private function installActions(): Plugin
    {
        $plugin = app(PluginManager::class)->install($this->helloPackage(extra: '$x->page("admin", "settings", "Settings", fn ($user) => ["text" => "Settings"], "commerce.view"); $x->pageAction("admin", "settings", "save", "Save", [["name" => "label", "label" => "Label", "required" => true]], function ($user, $data) { \Illuminate\Support\Facades\DB::table("hello_greetings")->insert(["id" => 1]); }, "commerce.catalogue");', override: ['sdk' => '2', 'permissions' => ['workflow', 'hooks', 'widgets', 'database', 'pages', 'page.actions']]), 'upload', null, true);
        app(PluginManager::class)->enable($plugin);

        return $plugin;
    }

    public function test_admin_action_validates_input_and_does_not_mutate_on_get(): void
    {
        $this->installActions();
        $admin = User::factory()->create(['is_admin' => true]);
        $url = '/admin/plugin-pages/acme/hello/settings/actions/save';
        $this->actingAs($admin)->get($url)->assertStatus(405);
        $this->assertDatabaseCount('hello_greetings', 0);
        $this->get('/admin/plugin-pages/acme/hello/settings')->assertOk()->assertInertia(fn ($p) => $p
            ->where('actions.0.url', $url)->where('actions.0.fields.0.name', 'label'));
        $this->postJson($url, ['label' => ''])->assertUnprocessable()->assertJsonValidationErrors('label');
        $this->assertDatabaseCount('hello_greetings', 0);
        $this->post($url, ['label' => 'Example'])->assertRedirect('/admin/plugin-pages/acme/hello/settings');
        $this->assertDatabaseCount('hello_greetings', 1);
    }

    public function test_action_is_unavailable_to_staff_without_mutation_permission_or_after_disable(): void
    {
        $plugin = $this->installActions();
        $operator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $url = '/admin/plugin-pages/acme/hello/settings/actions/save';
        $this->actingAs($operator)->post($url, ['label' => 'Example'])->assertForbidden();
        $this->assertDatabaseCount('hello_greetings', 0);
        app(PluginManager::class)->disable($plugin->fresh());
        $this->actingAs(User::factory()->create(['is_admin' => true]))->post($url, ['label' => 'Example'])->assertNotFound();
        $this->assertDatabaseCount('hello_greetings', 0);
    }
}
