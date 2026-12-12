<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Support\Outbox;
use App\Models\AuditLog;
use App\Models\SitePage;
use App\Models\StaffRole;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Services\SiteSettings;
use App\Support\AdminNavigation;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\Plugins\BuildsPlugins;
use Tests\TestCase;

class CommerceSettingsTest extends TestCase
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

    private function enableSetup(): void
    {
        $manager = app(PluginManager::class);
        $manager->enable($manager->installBundled('clubarr/commerce', $this->admin));
    }

    public function test_fresh_setup_navigation_follows_plugin_activation(): void
    {
        $this->actingAs($this->admin);
        $this->get('/admin/commerce/settings')->assertNotFound();
        $this->get('/admin/commerce/settings/gateways')->assertNotFound();
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])->assertNotFound();
        $this->assertSame(CommerceMode::OFF, app(CommerceMode::class)->mode());
        $manager = app(PluginManager::class);
        $links = fn () => array_filter(array_keys(AdminNavigation::links($this->admin)), fn ($key) => str_starts_with($key, 'commerce-'));
        $this->assertSame([], $links());
        $plugin = $manager->installBundled('clubarr/commerce', $this->admin);
        $this->assertSame([], $links());
        $manager->enable($plugin);
        $this->assertEqualsCanonicalizing(['commerce-settings', 'commerce-gateways'], array_values($links()));
        $this->assertFalse(app(CommerceMode::class)->purchasesAllowed());
        $manager->disable($plugin);
        $this->get('/admin/commerce/settings')->assertNotFound();
        $this->assertSame([], $links());
    }

    public function test_pending_work_blocks_shutdown_and_fresh_installs_skip_scheduled_work(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($item) => str_contains((string) $item->command, 'clubarr:commerce-outbox'));
        $this->assertNotNull($event);
        $this->assertFalse($event->filtersPass($this->app));
        $this->enableSetup();
        $this->assertTrue($event->filtersPass($this->app));
        app(Outbox::class)->add('commerce.test', 'test-key', []);
        $this->actingAs($this->admin)->post('/admin/plugins/clubarr/commerce/disable')->assertSessionHasErrors('plugin');
        $this->assertDatabaseHas('plugins', ['id' => 'clubarr/commerce', 'state' => 'enabled']);
        $this->assertDatabaseHas('commerce_outbox', ['key' => 'test-key', 'status' => 'pending']);
    }

    public function test_commerce_is_off_by_default_and_no_storefront_exists(): void
    {
        $this->assertSame(CommerceMode::OFF, app(CommerceMode::class)->mode());
        $this->assertFalse(app(CommerceMode::class)->purchasesAllowed());
    }

    public function test_full_admin_sees_the_settings_link_and_page(): void
    {
        $this->enableSetup();
        $this->assertArrayHasKey('commerce-settings', AdminNavigation::links($this->admin));
        $this->actingAs($this->admin)->get('/admin/commerce/settings')->assertOk()
            ->assertInertia(fn ($page) => $page->component('CommerceSettings')->where('mode', CommerceMode::OFF));
    }

    public function test_commerce_permissions_are_full_admin_only_by_default(): void
    {
        foreach (array_keys(AdminRole::builtIn()) as $role) {
            $this->assertEmpty(array_filter(AdminRole::permissionsOf($role), fn ($p) => str_starts_with($p, 'commerce.')), $role);
        }
        $this->assertContains(Permission::COMMERCE_GATEWAYS, Permission::all());
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $this->assertArrayNotHasKey('commerce-settings', AdminNavigation::links($staff));
        $this->actingAs($staff)->get('/admin/commerce/settings')->assertForbidden();
    }

    public function test_hidden_commerce_grants_are_preserved_but_cannot_be_added(): void
    {
        $role = StaffRole::query()->create(['name' => 'Shop', 'permissions' => [Permission::COMMERCE_GATEWAYS]]);
        $this->actingAs($this->admin)->studio('/admin/roles', 'AdminRoles')->assertJsonMissing(['key' => Permission::COMMERCE_GATEWAYS]);
        $this->post('/admin/roles', ['name' => 'New shop', 'permissions' => [Permission::COMMERCE_GATEWAYS]])
            ->assertSessionHasErrors('permissions.0');
        $this->post('/admin/roles/'.$role->id, ['name' => 'Edited', 'permissions' => [Permission::SUPPORT]])
            ->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([Permission::COMMERCE_GATEWAYS, Permission::SUPPORT], $role->fresh()->permissions);
        $this->enableSetup();
        $this->studio('/admin/roles', 'AdminRoles')->assertJsonFragment(['key' => Permission::COMMERCE_GATEWAYS]);
    }

    public function test_a_custom_role_can_be_given_the_gateway_permission(): void
    {
        $this->enableSetup();
        StaffRole::query()->forceCreate(['key' => 'shop', 'name' => 'Shop', 'permissions' => [Permission::COMMERCE_GATEWAYS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'shop']);
        $this->actingAs($staff)->get('/admin/commerce/settings')->assertOk();
    }

    public function test_enabling_needs_recent_reauthentication_enforced_by_the_server(): void
    {
        $this->enableSetup();
        $this->actingAs($this->admin)->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])
            ->assertStatus(423)->assertJson(['reauthenticate' => true]);
        $this->assertSame(CommerceMode::OFF, app(CommerceMode::class)->mode());

        $this->post('/admin/reauthenticate', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/admin/reauthenticate', ['password' => 'Admin-pass-1234'])->assertSessionHasNoErrors();

        $this->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])
            ->assertRedirect('/admin/commerce/settings')->assertSessionHasNoErrors();
        // Turning Commerce on keeps the storefront closed; it is opened from Products (commerce.catalogue).
        $this->assertSame(CommerceMode::STOREFRONT_CLOSED, app(CommerceMode::class)->mode());
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.settings.changed')->exists());
    }

    public function test_an_account_with_two_factor_must_use_the_code_not_the_password(): void
    {
        $this->enableSetup();
        $this->admin->forceFill(['app_authentication_secret' => app(Google2FA::class)->generateSecretKey()])->save();
        $this->actingAs($this->admin)->post('/admin/reauthenticate', ['password' => 'Admin-pass-1234'])->assertSessionHasErrors('code');
        $this->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])->assertStatus(423);
    }

    public function test_reauthentication_expires_after_ten_minutes(): void
    {
        $this->enableSetup();
        $this->actingAs($this->admin)->post('/admin/reauthenticate', ['password' => 'Admin-pass-1234']);
        $this->travel(11)->minutes();
        $this->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'DKK'])->assertStatus(423);
    }

    public function test_a_closed_storefront_keeps_commerce_active_but_blocks_purchases(): void
    {
        $this->enableSetup();
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'EUR'])
            ->assertSessionHasNoErrors();
        $this->assertSame(CommerceMode::STOREFRONT_CLOSED, app(CommerceMode::class)->mode());
        $this->assertFalse(app(CommerceMode::class)->purchasesAllowed());
    }

    public function test_enabling_requires_a_supported_shop_currency(): void
    {
        $this->enableSetup();
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => 'XYZ'])
            ->assertSessionHasErrors('commerce_currency');
        $this->post('/admin/commerce/settings', ['commerce_enabled' => true, 'commerce_currency' => ''])
            ->assertSessionHasErrors('commerce_currency');
        $this->assertSame(CommerceMode::OFF, app(CommerceMode::class)->mode());
    }

    public function test_disabling_returns_to_disabled_mode_when_nothing_is_outstanding(): void
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1']);
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => false, 'commerce_currency' => 'DKK'])
            ->assertSessionHasNoErrors();
        $this->assertSame(CommerceMode::DISABLED, app(CommerceMode::class)->mode());
        $this->assertSame([], app(CommerceMode::class)->obligations());
    }

    public function test_payment_gateways_have_their_own_permission_checked_page_even_before_commerce_is_enabled(): void
    {
        $this->enableSetup();
        $links = AdminNavigation::links($this->admin);
        $this->assertSame('/admin/commerce/settings/gateways', $links['commerce-gateways']);
        $this->actingAs($this->admin)->get('/admin/commerce/settings')->assertInertia(fn ($p) => $p
            ->where('section', 'general')->where('setupLinks.commerce-gateways', '/admin/commerce/settings/gateways'));
        $this->get('/admin/commerce/settings/gateways')->assertOk()->assertInertia(fn ($p) => $p
            ->component('CommerceSettings')->where('section', 'gateways')->where('current', 'commerce-gateways'));
    }

    public function test_unrelated_staff_cannot_access_the_gateway_settings_page(): void
    {
        $operator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $this->assertArrayNotHasKey('commerce-gateways', AdminNavigation::links($operator));
        $this->actingAs($operator)->get('/admin/commerce/settings/gateways')->assertForbidden();
    }

    public function test_commerce_navigation_preferences_allow_catalogue_billing_and_setup_groups(): void
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->actingAs($this->admin)->postJson('/admin/navigation/preferences', [
            'favorites' => ['commerce-products', 'commerce-gateways', 'commerce-promotions'],
            'closed' => ['commerce', 'commerce-billing', 'commerce-setup'],
        ])->assertOk()->assertJsonPath('closed', ['commerce', 'commerce-billing', 'commerce-setup']);
    }

    public function test_setup_progress_distinguishes_configuration_from_release_acceptance(): void
    {
        $this->enableSetup();
        $this->actingAs($this->admin)->get('/admin/commerce/settings')->assertInertia(fn ($p) => $p
            ->where('setupStatus.commerce-settings', 'missing')->missing('setupStatus.commerce-products')
            ->where('nextSetupKey', 'commerce-settings'));

        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->get('/admin/commerce/settings')->assertInertia(fn ($p) => $p
            ->where('setupStatus.commerce-settings', 'configured')->where('setupStatus.commerce-gateways', 'missing')
            ->where('nextSetupKey', 'commerce-gateways'));

        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Stripe test',
            'enabled' => true, 'last_test_ok' => true, 'last_test_at' => now(), 'merchant_ref' => 'acct_test', 'credentials' => ['secret_key' => 'never-expose-me']]);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $this->get('/admin/commerce/settings')->assertDontSee('never-expose-me')->assertInertia(fn ($p) => $p
            ->where('setupStatus.commerce-gateways', 'configured')->where('nextSetupKey', 'commerce-legal'));

        foreach (ConsentVersions::DOCUMENTS as $document) {
            $page = SitePage::query()->create(['title' => $document, 'slug' => $document, 'body' => 'Test text.', 'published' => true]);
            app(SiteSettings::class)->set(['commerce_legal_'.$document.'_page' => (string) $page->id]);
        }
        SellerProfile::query()->create(['legal_name' => 'Test seller', 'address' => 'Test address', 'country' => 'DK',
            'receipt_prefix' => 'TEST', 'active_from' => now()->subDay()]);
        $product = Product::query()->forceCreate(['name' => 'Access', 'kind' => 'access', 'active' => true, 'visible' => 'members']);
        $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1000, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        $this->get('/admin/commerce/settings')->assertInertia(fn ($p) => $p
            ->where('setupStatus.commerce-legal', 'configured')->where('setupStatus.commerce-documents', 'configured')
            ->where('setupStatus.commerce-products', 'configured')->where('setupStatus.commerce-tax', 'review')
            ->where('setupStatus.commerce-storefront', 'review')->where('nextSetupKey', 'commerce-tax'));
        $this->assertFalse(app(CommerceMode::class)->purchasesAllowed());
    }

    public function test_setup_does_not_expose_status_of_pages_outside_the_staff_permissions(): void
    {
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        StaffRole::query()->forceCreate(['key' => 'setup-only', 'name' => 'Setup only', 'permissions' => [Permission::COMMERCE_GATEWAYS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'setup-only']);
        $this->actingAs($staff)->get('/admin/commerce/settings')->assertInertia(fn ($p) => $p
            ->missing('setupStatus.commerce-products')->missing('setupStatus.commerce-capacity')->missing('setupStatus.commerce-storefront'));
    }
}
