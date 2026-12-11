<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Product;
use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\Fulfilment\FulfilmentDispatcher;
use App\Commerce\Fulfilment\FulfilmentRegistry;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\Invoices;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Membership\Entitlement;
use App\Commerce\Membership\FulfilAccessOrder;
use App\Commerce\Membership\RefundAccessConsequences;
use App\Commerce\Orders\Order;
use App\Commerce\Payments\SandboxRefunds;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class SandboxAccessDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true, 'clubarr.commerce_sandbox_fulfilment' => true, 'clubarr.commerce_capacity' => true]);
        app(SiteSettings::class)->set(['commerce_enabled' => '1']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'merchant_ref' => 'fake-merchant']);
    }

    private function member(?Carbon $end, bool $withAccount = true): User
    {
        $member = User::factory()->create(['access_expires_at' => $end]);
        if ($withAccount) {
            $server = MediaServer::query()->create(['name' => 'Sandbox server', 'type' => 'jellyfin', 'url' => 'http://example.test', 'api_key' => 'test-only']);
            $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'test-member', 'status' => AccountStatus::Active]);
        }

        return $member;
    }

    private function order(User $member, string $kind = 'access'): Order
    {
        $product = Product::query()->forceCreate(['name' => 'Test product', 'kind' => $kind, 'credits' => $kind === 'credits' ? 5 : null]);
        app(CapacityReservations::class)->setLimit($product, 1);
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1000, 'tax_mode' => 'none', 'access_days' => $kind === 'access' ? 30 : null]);
        $order = Order::query()->create([
            'user_id' => $member->id, 'status' => 'pending', 'payment_source' => 'gateway',
            'billing_snapshot' => ['country' => 'DK'], 'tax_snapshot' => ['mode' => 'none'], 'snapshot' => $price->snapshot(),
            'currency' => 'DKK', 'subtotal_minor' => 1000, 'discount_minor' => 0, 'tax_minor' => 0, 'total_minor' => 1000,
            'gateway_account_id' => $this->account->id, 'idempotency_key' => (string) Str::uuid(), 'checkout_ref' => 'fake_'.Str::lower((string) Str::ulid()),
        ]);
        $item = $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 1000, 'kind' => $kind]);
        app(CapacityReservations::class)->reserve($item, now()->addHour());
        cache()->put('commerce:fake:payment:'.$order->checkout_ref, ['status' => 'pending', 'amount' => 1000, 'currency' => 'DKK', 'order' => $order->public_id, 'refunded' => 0], 600);

        return $order;
    }

    private function settle(Order $order): void
    {
        FakeGateway::complete($order->checkout_ref, 'succeeded');
        $this->assertSame('paid', app(SettleCheckout::class)->settle($order));
    }

    public function test_verified_sandbox_access_extension_is_exactly_once_and_keeps_legacy_grant(): void
    {
        $end = now()->addDays(10)->startOfSecond();
        $member = $this->member($end);
        $order = $this->order($member);
        $this->settle($order);
        $service = app(FulfilAccessOrder::class);
        $service->run($order->public_id);
        $service->run($order->public_id);

        $this->assertSame('fulfilled', $order->fresh()->status);
        $this->assertSame('fulfilled', $order->items()->firstOrFail()->fulfilment_status);
        $this->assertTrue($member->fresh()->access_expires_at->eq($end->copy()->addDays(30)));
        $this->assertDatabaseCount('member_entitlements', 2);
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $member->id, 'source' => 'legacy']);
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $member->id, 'source' => 'order', 'source_ref' => (string) $order->items()->firstOrFail()->id]);
        $this->assertSame(1, (int) DB::table('commerce_capacity')->value('used'));
        $this->assertSame(AccountStatus::Active, $member->serverAccounts()->firstOrFail()->status);
    }

    public function test_only_a_terminated_linked_access_grant_can_release_converted_capacity(): void
    {
        $member = $this->member(now()->addDays(10));
        $order = $this->order($member);
        $this->settle($order);
        app(FulfilAccessOrder::class)->run($order->public_id);
        $item = $order->items()->sole();
        $capacity = app(CapacityReservations::class);
        $this->assertFalse($capacity->endConvertedAccess($item));
        $this->assertDatabaseHas('commerce_capacity', ['product_id' => $item->product_id, 'used' => 1]);
        Entitlement::query()->where('source', 'order')->where('source_ref', (string) $item->id)->sole()
            ->update(['status' => 'revoked', 'ended_reason' => 'verified_refund']);
        $this->assertTrue($capacity->endConvertedAccess($item));
        $this->assertFalse($capacity->endConvertedAccess($item));
        $this->assertFalse($capacity->convert($item));
        $this->assertFalse($capacity->reserve($item, now()->addHour()));
        $this->assertDatabaseHas('commerce_capacity', ['product_id' => $item->product_id, 'used' => 0, 'reserved' => 0]);
        $this->assertDatabaseHas('commerce_capacity_reservations', ['order_item_id' => $item->id, 'status' => 'ended']);
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $member->id, 'source' => 'legacy', 'status' => 'active']);
    }

    public function test_full_verified_refund_ends_only_the_linked_grant_and_releases_capacity(): void
    {
        config(['clubarr.commerce_sandbox_refund_access' => true]);
        $end = now()->addDays(10)->startOfSecond();
        $member = $this->member($end);
        $admin = User::factory()->create(['is_admin' => true]);
        SellerProfile::query()->create(['legal_name' => 'Test', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'RF', 'active_from' => now()->subDay()]);
        $order = $this->order($member);
        $this->settle($order);
        app(FulfilAccessOrder::class)->run($order->public_id);
        $order->refresh();
        app(Invoices::class)->issueReceipt($order);
        $refund = app(SandboxRefunds::class)->refund($order, Money::of(1000, 'DKK'), 'full-refund', $admin);
        app(Outbox::class)->runDue();
        $this->assertDatabaseHas('commerce_outbox', ['key' => RefundAccessConsequences::KIND.':'.$refund, 'status' => 'done']);
        app(RefundAccessConsequences::class)->apply($refund);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertTrue($member->fresh()->access_expires_at->eq($end));
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $member->id, 'source' => 'legacy', 'status' => 'active']);
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $member->id, 'source' => 'order', 'status' => 'revoked']);
        $this->assertDatabaseHas('commerce_capacity', ['used' => 0, 'reserved' => 0]);
        $this->assertSame(AccountStatus::Active, $member->serverAccounts()->firstOrFail()->status);
    }

    public function test_refund_does_not_shorten_a_manually_changed_access_date(): void
    {
        config(['clubarr.commerce_sandbox_refund_access' => true]);
        $member = $this->member(now()->addDays(10)->startOfSecond());
        $admin = User::factory()->create(['is_admin' => true]);
        SellerProfile::query()->create(['legal_name' => 'Test', 'address' => 'A', 'country' => 'DK', 'receipt_prefix' => 'RF', 'active_from' => now()->subDay()]);
        $order = $this->order($member);
        $this->settle($order);
        app(FulfilAccessOrder::class)->run($order->public_id);
        $order->refresh();
        app(Invoices::class)->issueReceipt($order);
        $manual = now()->addDays(100)->startOfSecond();
        $member->fresh()->forceFill(['access_expires_at' => $manual])->save();
        $refund = app(SandboxRefunds::class)->refund($order, Money::of(1000, 'DKK'), 'manual-refund', $admin);
        app(RefundAccessConsequences::class)->apply($refund);
        $this->assertTrue($member->fresh()->access_expires_at->eq($manual));
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $member->id, 'source' => 'order', 'status' => 'active']);
        $this->assertDatabaseHas('commerce_capacity', ['used' => 1]);
        $this->assertDatabaseHas('commerce_reconciliation_items', ['kind' => 'refund_access', 'review_status' => 'open']);
    }

    public function test_pending_order_is_never_delivered(): void
    {
        $end = now()->addDays(10)->startOfSecond();
        $member = $this->member($end);
        $order = $this->order($member);
        $this->expectException(InvalidArgumentException::class);
        app(FulfilAccessOrder::class)->run($order->public_id);
    }

    public function test_opt_in_flag_is_required_and_existing_payment_remains_recoverable(): void
    {
        $end = now()->addDays(10)->startOfSecond();
        $member = $this->member($end);
        $order = $this->order($member);
        $this->settle($order);
        config(['clubarr.commerce_sandbox_fulfilment' => false]);

        try {
            app(FulfilAccessOrder::class)->run($order->public_id);
            $this->fail('Sandbox fulfilment bypassed its opt-in.');
        } catch (InvalidArgumentException) {
            $this->assertSame('paid', $order->fresh()->status);
            $this->assertDatabaseCount('member_entitlements', 0);
            $this->assertTrue($member->fresh()->access_expires_at->eq($end));
        }
    }

    public function test_unprovisioned_or_indefinite_or_disabled_member_needs_review_not_a_fake_grant(): void
    {
        $end = now()->addDays(10)->startOfSecond();
        $disabled = $this->member($end);
        $disabled->forceFill(['disabled_at' => now()])->save();
        foreach ([$this->member($end, false), $this->member(null), $disabled] as $member) {
            $order = $this->order($member);
            $this->settle($order);
            try {
                app(FulfilAccessOrder::class)->run($order->public_id);
                $this->fail('Unsupported account was granted access.');
            } catch (InvalidArgumentException) {
                $this->assertSame('paid', $order->fresh()->status);
                $this->assertSame('fulfilment_failed', $order->items()->firstOrFail()->fulfilment_status);
                $this->assertDatabaseCount('member_entitlements', 0);
            }
        }
    }

    public function test_unsupported_credit_order_is_not_marked_fulfilled(): void
    {
        $member = $this->member(now()->addDays(10));
        $order = $this->order($member, 'credits');
        $this->settle($order);
        try {
            app(FulfilAccessOrder::class)->run($order->public_id);
            $this->fail('Credits were delivered without a wallet.');
        } catch (InvalidArgumentException) {
            $this->assertSame('paid', $order->fresh()->status);
            $this->assertDatabaseCount('member_entitlements', 0);
        }
    }

    public function test_dispatcher_rejects_a_legal_hold_without_delivering(): void
    {
        $member = $this->member(now()->addDays(10));
        $order = $this->order($member);
        $this->settle($order);
        $order->fresh()->update(['legal_hold' => true]);
        try {
            app(FulfilmentDispatcher::class)->run($order->public_id);
            $this->fail('The held order was delivered.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('member_entitlements', 0);
            $this->assertSame('paid', $order->fresh()->status);
        }
    }

    public function test_registry_keeps_unactivated_product_kinds_disabled(): void
    {
        config(['clubarr.commerce_invitation_fulfilment' => true]);
        $registry = app(FulfilmentRegistry::class);
        $this->assertTrue($registry->capable('access'));
        foreach (['credits', 'invitation', 'gift_invitation', 'subscription'] as $kind) {
            $this->assertFalse($registry->capable($kind));
        }
        config(['clubarr.commerce_sandbox_fulfilment' => false]);
        $this->assertFalse($registry->capable('access'));
    }

    public function test_dispatcher_rejects_a_paid_order_with_mismatched_provider_reference(): void
    {
        $member = $this->member(now()->addDays(10));
        $order = $this->order($member);
        $this->settle($order);
        cache()->put('commerce:fake:payment:'.$order->checkout_ref, ['status' => 'succeeded', 'amount' => 1000, 'currency' => 'DKK', 'order' => 'another-order', 'refunded' => 0], 600);
        try {
            app(FulfilmentDispatcher::class)->run($order->public_id);
            $this->fail('Mismatched payment was delivered.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('member_entitlements', 0);
            $this->assertSame('paid', $order->fresh()->status);
        }
    }

    public function test_outbox_runs_access_delivery_only_after_verified_settlement(): void
    {
        $member = $this->member(now()->addDays(10));
        $order = $this->order($member);
        $this->settle($order);
        app(Outbox::class)->runDue();

        $this->assertSame('fulfilled', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_outbox', ['key' => 'commerce.fulfil:'.$order->public_id, 'status' => 'done']);
    }
}
