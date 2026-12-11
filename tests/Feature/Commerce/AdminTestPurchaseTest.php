<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTestPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true]);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
    }

    public function test_admin_simulates_three_outcomes_without_financial_or_member_records(): void
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        foreach (['succeeded', 'failed', 'canceled'] as $outcome) {
            $this->post('/admin/commerce/settings/test-purchase', ['outcome' => $outcome])
                ->assertRedirect('/admin/commerce/settings')->assertSessionHasNoErrors()->assertSessionHas('status');
        }
        foreach (['commerce_orders', 'commerce_payments', 'commerce_invoices', 'commerce_refunds', 'commerce_capacity_reservations', 'member_entitlements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_test_purchase_requires_permission_reauthentication_and_fake_opt_in(): void
    {
        $this->actingAs($this->admin)->post('/admin/commerce/settings/test-purchase', ['outcome' => 'succeeded'])->assertStatus(423);
        $this->actingAs(User::factory()->create())->post('/admin/commerce/settings/test-purchase', ['outcome' => 'succeeded'])->assertForbidden();
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings/test-purchase', ['outcome' => 'succeeded'])->assertNotFound();
        $this->assertDatabaseCount('commerce_orders', 0);
    }
}
