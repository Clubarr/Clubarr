<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminTestCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GatewayAccount $account;

    private Price $price;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true]);
        $this->account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $product = new Product;
        $product->forceFill(['kind' => 'access', 'name' => 'Test pass', 'active' => true, 'visible' => 'members'])->save();
        $this->price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1234, 'tax_mode' => 'none', 'access_days' => 30, 'active' => true]);
    }

    public function test_admin_can_select_a_product_and_run_an_isolated_payment_at_its_server_price(): void
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->get('/admin/commerce/settings/test-center')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('CommerceTestCenter')->where('prices.0.id', $this->price->public_id)
            ->where('prices.0.amount', '12.34')->where('accounts.0.id', $this->account->public_id));

        foreach (['succeeded', 'failed', 'canceled'] as $outcome) {
            $this->post('/admin/commerce/settings/test-center/start', [
                'price' => $this->price->public_id, 'account' => $this->account->public_id,
                'outcome' => $outcome, 'confirmed' => true, 'amount' => 1,
            ])->assertRedirect('/admin/commerce/settings/test-center')->assertSessionHasNoErrors();
            $this->get('/admin/commerce/settings/test-center')->assertInertia(fn (Assert $page) => $page
                ->where('result.status', $outcome)->where('result.amount', '12.34')->where('result.currency', 'DKK')
                ->missing('result.provider_ref'));
        }

        foreach (['commerce_orders', 'commerce_payments', 'commerce_invoices', 'commerce_refunds', 'commerce_capacity_reservations', 'member_entitlements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_start_is_guarded_and_refuses_unavailable_prices_and_non_sandbox_accounts(): void
    {
        $data = ['price' => $this->price->public_id, 'account' => $this->account->public_id, 'outcome' => 'succeeded', 'confirmed' => true];
        $this->actingAs(User::factory()->create())->get('/admin/commerce/settings/test-center')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/commerce/settings/test-center/start', $data)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->account->update(['enabled' => false]);
        $this->post('/admin/commerce/settings/test-center/start', $data)->assertSessionHasErrors('account');
        $this->account->update(['enabled' => true]);
        $this->price->update(['active' => false]);
        $this->post('/admin/commerce/settings/test-center/start', $data)->assertSessionHasErrors('price');
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->get('/admin/commerce/settings/test-center')->assertNotFound();
        $this->assertDatabaseCount('commerce_orders', 0);
    }
}
