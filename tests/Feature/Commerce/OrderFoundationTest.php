<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderItem;
use App\Models\Plugin;
use App\Models\StaffRole;
use App\Models\User;
use App\Plugins\InvalidPlugin;
use App\Plugins\PluginBoot;
use App\Plugins\PluginManager;
use App\Plugins\Plugins;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Feature\Plugins\BuildsPlugins;
use Tests\TestCase;

class OrderFoundationTest extends TestCase
{
    use BuildsPlugins, RefreshDatabase;

    private function order(array $attributes = []): Order
    {
        $product = Product::query()->forceCreate(['kind' => 'credits', 'name' => 'Request pack', 'credits' => 5]);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 10000, 'tax_mode' => 'inclusive']);
        $buyer = User::factory()->create();
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'Test account']);
        $order = Order::query()->forceCreate($attributes + [
            'user_id' => $buyer->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'billing_snapshot' => ['name' => 'Private Buyer', 'address' => ['line1' => 'Private address'], 'country' => 'DK'],
            'tax_snapshot' => ['mode' => 'inclusive', 'rate_bp' => null], 'snapshot' => $price->snapshot(),
            'currency' => 'DKK', 'subtotal_minor' => 10000, 'discount_minor' => 0, 'tax_minor' => null,
            'total_minor' => 10000, 'gateway_account_id' => $account->id,
            'idempotency_key' => (string) Str::uuid(), 'expires_at' => now()->addHour(),
        ]);
        OrderItem::query()->forceCreate([
            'order_id' => $order->id, 'product_id' => $product->id, 'price_id' => $price->id,
            'quantity' => 1, 'unit_minor' => 10000, 'kind' => 'credits',
            'recipient_email' => 'private-recipient@example.com',
        ]);

        return $order;
    }

    public function test_adoption_and_retired_reinstallation_keep_completed_orders_and_never_reopen_the_store(): void
    {
        $this->usePluginFolder();
        try {
            $order = $this->order(['status' => 'fulfilled']);
            $original = $order->getRawOriginal('billing_snapshot');
            $settings = app(SiteSettings::class);
            $settings->set(['commerce_enabled' => '0', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '0']);
            $migration = require database_path('migrations/2027_06_26_000100_adopt_bundled_commerce.php');
            $migration->up();
            $migration->up();
            $settings->forget();
            Plugins::forget();
            app(PluginBoot::class)->bootAll();
            $plugin = Plugin::query()->findOrFail('clubarr/commerce');
            $this->assertTrue(app(CommerceMode::class)->setupPluginActive());
            $this->assertSame(CommerceMode::DISABLED, app(CommerceMode::class)->mode());
            $manager = app(PluginManager::class);
            $manager->disable($plugin);
            $manager->uninstall($plugin);
            $migration->up();
            $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/commerce']);
            $this->assertFalse(app(CommerceMode::class)->setupVisible());
            try {
                $manager->installBundled('clubarr/commerce');
                $this->fail('Retired Commerce must not be reinstalled.');
            } catch (InvalidPlugin) {
                $this->assertDatabaseMissing('plugins', ['id' => 'clubarr/commerce']);
            }
            $this->assertFalse(app(CommerceMode::class)->purchasesAllowed());
            $this->assertSame('DKK', $settings->get('commerce_currency'));
            $this->assertSame($original, $order->fresh()->getRawOriginal('billing_snapshot'));
            $this->assertSame(10000, $order->fresh()->totalMoney()->minor);
            $this->assertSame('private-recipient@example.com', $order->items()->sole()->recipient_email);
        } finally {
            $this->tearDownPluginFolder();
        }
    }

    public function test_order_snapshots_and_amounts_survive_catalogue_changes(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();
        $product = Product::query()->findOrFail($item->product_id);
        $product->update(['name' => 'Renamed pack']);
        $this->assertSame('Request pack', $order->fresh()->snapshot['product']['name']);
        $this->assertSame(10000, $order->fresh()->totalMoney()->minor);
        $this->assertNull($order->fresh()->tax_minor);
        $this->expectException(LogicException::class);
        $order->update(['total_minor' => 1]);
    }

    public function test_order_items_cannot_change_the_purchased_quantity(): void
    {
        $item = $this->order()->items()->firstOrFail();
        $this->expectException(LogicException::class);
        $item->update(['quantity' => 2]);
    }

    public function test_sensitive_snapshots_are_encrypted_and_not_serialized(): void
    {
        $order = $this->order();
        $raw = DB::table('commerce_orders')->where('id', $order->id)->value('billing_snapshot');
        $this->assertStringNotContainsString('Private Buyer', $raw);
        $this->assertSame('Private Buyer', $order->fresh()->billing_snapshot['name']);
        $this->assertArrayNotHasKey('billing_snapshot', $order->toArray());
        $item = $order->items()->firstOrFail();
        $this->assertNotSame('private-recipient@example.com', DB::table('commerce_order_items')->where('id', $item->id)->value('recipient_email'));
        $this->assertArrayNotHasKey('recipient_email', $item->toArray());
    }

    public function test_orders_cannot_be_deleted_through_the_model(): void
    {
        $order = $this->order();
        $this->expectException(LogicException::class);
        $order->delete();
    }

    public function test_open_orders_are_obligations_and_block_disabling_commerce(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $order = $this->order();
        $this->assertNotEmpty(app(CommerceMode::class)->obligations());
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings', ['commerce_enabled' => false])
            ->assertSessionHasErrors('commerce_enabled');
        $order->update(['status' => 'expired']);
        $this->assertSame([], app(CommerceMode::class)->obligations());
    }

    public function test_orders_page_is_read_only_and_exposes_only_masked_buyer_information(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $buyer = User::factory()->create(['name' => 'Private Buyer', 'email' => 'private-buyer@example.com']);
        $order = $this->order(['user_id' => $buyer->id]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/commerce/orders')
            ->assertOk()->assertInertia(function ($page) use ($order) {
                $page->component('CommerceOrders')
                    ->where('orders.data.0.id', $order->public_id)
                    ->where('orders.data.0.buyer', 'P. B. · @example.com')
                    ->where('orders.data.0.total', '100.00')
                    ->missing('orders.data.0.billing_snapshot')->missing('orders.data.0.recipient_email');
            });
        $this->post('/admin/commerce/orders', [])->assertStatus(405);
    }

    public function test_staff_cannot_read_admin_orders_and_unprivileged_roles_cannot_open_page(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $this->order(['user_id' => User::factory()->create(['is_admin' => true])->id]);
        $memberOrder = $this->order();
        StaffRole::query()->forceCreate(['key' => 'order-reader', 'name' => 'Order reader', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'order-reader']))
            ->get('/admin/commerce/orders')->assertOk()->assertInertia(function ($page) use ($memberOrder) {
                $page->has('orders.data', 1)->where('orders.data.0.id', $memberOrder->public_id);
            });
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']))
            ->get('/admin/commerce/orders')->assertForbidden();
    }
}
