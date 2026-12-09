<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderSensitiveDataTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $buyer): Order
    {
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'Test account']);

        return Order::query()->create([
            'user_id' => $buyer->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'billing_snapshot' => ['name' => 'Private Buyer', 'address' => ['line1' => 'Private address'], 'country' => 'DK', 'vat_id' => 'Private VAT'],
            'tax_snapshot' => ['mode' => 'none'], 'snapshot' => ['product' => ['name' => 'Access']],
            'currency' => 'DKK', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000,
            'gateway_account_id' => $account->id, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
    }

    public function test_billing_data_requires_permission_and_recent_authentication_and_every_view_is_audited(): void
    {
        $order = $this->order(User::factory()->create());
        $url = '/admin/commerce/orders/'.$order->public_id.'/billing';
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->getJson($url)->assertStatus(423);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'commerce.sensitive_data.viewed']);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->getJson($url)->assertOk()->assertJsonPath('billing.name', 'Private Buyer')
            ->assertJsonPath('billing.address.line1', 'Private address')->assertJsonMissingPath('idempotency_key');
        $this->getJson($url)->assertOk();
        $this->assertSame(2, AuditLog::query()->where('action', 'commerce.sensitive_data.viewed')->where('actor_id', $admin->id)->count());
        $this->assertStringNotContainsString('Private address', AuditLog::query()->where('action', 'commerce.sensitive_data.viewed')->firstOrFail()->toJson());
        $this->travel(11)->minutes();
        $this->getJson($url)->assertStatus(423);
    }

    public function test_view_only_staff_cannot_read_billing_and_sensitive_staff_cannot_access_admin_orders(): void
    {
        $memberOrder = $this->order(User::factory()->create());
        $adminOrder = $this->order(User::factory()->create(['is_admin' => true]));
        StaffRole::query()->forceCreate(['key' => 'order-reader', 'name' => 'Order reader', 'permissions' => [Permission::COMMERCE_VIEW]]);
        StaffRole::query()->forceCreate(['key' => 'billing-reader', 'name' => 'Billing reader', 'permissions' => [Permission::COMMERCE_VIEW, Permission::COMMERCE_SENSITIVE]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'order-reader']))
            ->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->getJson('/admin/commerce/orders/'.$memberOrder->public_id.'/billing')->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'billing-reader']))
            ->getJson('/admin/commerce/orders/'.$memberOrder->public_id.'/billing')->assertOk();
        $this->getJson('/admin/commerce/orders/'.$adminOrder->public_id.'/billing')->assertNotFound();
    }
}
