<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Checkout\SettleCheckout;
use App\Commerce\CommerceMode;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invoices\SellerProfile;
use App\Commerce\Orders\CheckoutOrders;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\FinancialDeletion;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderStatusView;
use App\Commerce\Payments\SandboxRefunds;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Commerce\Support\OutboxItem;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\AuditLog;
use App\Models\MediaServer;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private GatewayAccount $account;

    private Price $price;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_sandbox_fulfilment' => true, 'clubarr.commerce_fake_gateway' => true, 'clubarr.commerce_capacity' => true]);
        $settings = ['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1'];
        foreach (ConsentVersions::DOCUMENTS as $doc) {
            $page = SitePage::query()->create(['title' => ucfirst($doc), 'slug' => $doc, 'body' => "The {$doc} text.", 'published' => true]);
            $settings["commerce_legal_{$doc}_page"] = (string) $page->id;
        }
        app(SiteSettings::class)->set($settings);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true,
            'credentials' => [], 'webhook_secret' => 'whsec_test_secret_value', 'merchant_ref' => 'fake-merchant']);
        $this->account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $product = new Product(['name' => 'Access pass', 'description' => 'Thirty days', 'visible' => 'members', 'eligibility' => ['audience' => 'all', 'max_per_member' => null, 'groups' => []]]);
        $product->kind = 'access';
        $product->save();
        $this->price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 12_500, 'tax_mode' => 'inclusive', 'access_days' => 30]);
        User::factory()->create(['is_admin' => true]); // setup finished: without an admin every page leads to setup
        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    private function consents(): array
    {
        return array_map(fn (array $v) => $v['hash'], app(ConsentVersions::class)->current());
    }

    private function profile(): void
    {
        $this->actingAs($this->member)->post('/store/billing-profile', ['name' => 'Anna Buyer', 'line1' => 'Main street 1', 'postal_code' => '8000', 'city' => 'Aarhus', 'country' => 'dk'])->assertSessionHasNoErrors();
    }

    private function checkout(string $key = 'req-1'): TestResponse
    {
        return $this->actingAs($this->member)->post("/store/checkout/{$this->price->public_id}", ['accepted' => $this->consents(), 'request_key' => $key]);
    }

    public function test_the_store_lists_buyable_products_only_while_open(): void
    {
        $this->actingAs($this->member)->get('/store')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Store')->where('products.0.name', 'Access pass')->where('products.0.prices.0.amount', '125.00'));

        // Closed or unconfigured: a friendly page without products, never a raw 404 (F1-UX-A).
        app(SiteSettings::class)->set(['commerce_storefront_open' => '0']);
        $this->get('/store')->assertOk()->assertInertia(fn ($page) => $page->where('state', 'closed')->where('products', []));
        app(SiteSettings::class)->set(['commerce_storefront_open' => '1']);
        $this->account->forceFill(['enabled' => false])->save();
        $this->get('/store')->assertOk()->assertInertia(fn ($page) => $page->where('state', 'unconfigured')->where('products', []));
    }

    public function test_checkout_page_shows_the_quote_consents_and_profile_need(): void
    {
        $this->actingAs($this->member)->get("/store/checkout/{$this->price->public_id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('StoreCheckout')->where('needsProfile', true)->where('total', '125.00')
                ->where('documents.0.document', 'terms')->where('documents.0.hash', $this->consents()['terms']));
    }

    public function test_unverified_member_sees_the_specific_checkout_block_before_paying(): void
    {
        $this->profile();
        $this->member->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->member->fresh())->get("/store/checkout/{$this->price->public_id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('canBuy', false)->where('purchaseBlockReason', __('Verify your email address before buying.')));
        $this->checkout()->assertSessionHasErrors(['checkout' => __('Verify your email address before buying.')]);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_disabled_member_remains_blocked_by_member_middleware(): void
    {
        $this->profile();
        $this->member->forceFill(['disabled_at' => now()])->save();

        $this->assertSame('Your member account is disabled. Contact staff before buying.', CheckoutOrders::accountBlockReason($this->member->fresh()));
        $this->actingAs($this->member->fresh())->get("/store/checkout/{$this->price->public_id}")->assertForbidden();
        $this->checkout()->assertForbidden();
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_complete_simulated_payment_marks_the_order_paid_once(): void
    {
        $this->profile();
        $response = $this->checkout();
        $order = Order::query()->firstOrFail();
        $response->assertRedirect("/store/fake-pay/{$order->checkout_ref}");
        $this->assertSame('pending', $order->status);
        $this->assertSame(12_500, $order->total_minor);
        $this->assertSame(3, DB::table('commerce_consents')->where('order_id', $order->id)->count());

        $this->checkout()->assertRedirect("/store/fake-pay/{$order->checkout_ref}");
        $this->assertSame(1, Order::query()->count(), 'same request key is idempotent');

        $this->get("/store/fake-pay/{$order->checkout_ref}")->assertOk()->assertInertia(fn ($page) => $page->component('StoreFakePay')->where('total', '125.00'));
        $this->post("/store/fake-pay/{$order->checkout_ref}", ['outcome' => 'succeeded'])->assertRedirect("/store/return/{$order->public_id}");

        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertDatabaseHas('commerce_payments', [
            'order_id' => $order->id, 'gateway_account_id' => $this->account->id,
            'provider_payment_ref' => $order->checkout_ref, 'status' => 'succeeded',
            'currency' => 'DKK', 'amount_minor' => 12500, 'fee_minor' => null,
        ]);
        $this->assertSame(1, OutboxItem::query()->where('key', "commerce.fulfil:{$order->public_id}")->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'commerce.order_paid')->count());

        $this->get("/store/return/{$order->public_id}")->assertOk()->assertInertia(fn ($page) => $page->component('StoreReturn')->where('status', 'paid'));
        $this->assertSame(1, AuditLog::query()->where('action', 'commerce.order_paid')->count(), 'settling again is a no-op');
        $this->assertDatabaseCount('commerce_payments', 1);
    }

    public function test_a_failed_payment_fails_the_order_and_releases_capacity(): void
    {
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->checkout();
        $order = Order::query()->firstOrFail();
        $this->assertSame(1, (int) DB::table('commerce_capacity')->value('reserved'));

        $this->post("/store/fake-pay/{$order->checkout_ref}", ['outcome' => 'failed']);
        $this->assertSame('failed', $order->fresh()->status);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertSame(0, (int) DB::table('commerce_capacity')->value('reserved'));
    }

    public function test_capacity_is_reserved_at_checkout_and_converted_on_payment(): void
    {
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->checkout();
        $order = Order::query()->firstOrFail();

        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->post('/store/billing-profile', ['name' => 'Other', 'line1' => 'Side street 2', 'postal_code' => '8000', 'city' => 'Aarhus', 'country' => 'DK']);
        $this->post("/store/checkout/{$this->price->public_id}", ['accepted' => $this->consents(), 'request_key' => 'x'])
            ->assertSessionHasErrors('checkout');
        $this->assertSame(1, Order::query()->count(), 'sold out: nothing kept');

        $this->actingAs($this->member)->post("/store/fake-pay/{$order->checkout_ref}", ['outcome' => 'succeeded']);
        $this->assertSame([1, 0], [(int) DB::table('commerce_capacity')->value('used'), (int) DB::table('commerce_capacity')->value('reserved')]);
    }

    public function test_checkout_needs_a_profile_and_every_consent(): void
    {
        $this->checkout()->assertSessionHasErrors('checkout');
        $this->profile();
        $this->actingAs($this->member)->post("/store/checkout/{$this->price->public_id}", ['accepted' => ['terms' => $this->consents()['terms']], 'request_key' => 'r'])
            ->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_rate_and_pending_limits_apply(): void
    {
        $this->profile();
        foreach (['a', 'b', 'c'] as $key) {
            $this->checkout($key)->assertRedirect();
        }
        $this->checkout('d')->assertSessionHasErrors('checkout');
        $this->assertSame(3, Order::query()->count(), 'at most three pending orders');

        $this->checkout('e');
        $this->checkout('f')->assertStatus(429);
    }

    public function test_a_signed_webhook_settles_the_order_from_a_fresh_fetch(): void
    {
        $this->profile();
        $this->checkout();
        $order = Order::query()->firstOrFail();

        $body = json_encode(['id' => 'evt_paid', 'type' => 'payment.succeeded', 'data' => ['ref' => $order->checkout_ref]]);
        $headers = ['HTTP_FAKE_SIGNATURE' => FakeGateway::sign('whsec_test_secret_value', $body, now()->getTimestamp()), 'CONTENT_TYPE' => 'application/json'];
        $this->call('POST', "/api/commerce/webhooks/fake/{$this->account->public_id}", [], [], [], $headers, $body)->assertOk();
        $this->assertSame('pending', $order->fresh()->status, 'the provider still says pending');

        FakeGateway::complete($order->checkout_ref, 'succeeded');
        $body = json_encode(['id' => 'evt_paid_2', 'type' => 'payment.succeeded', 'data' => ['ref' => $order->checkout_ref]]);
        $headers['HTTP_FAKE_SIGNATURE'] = FakeGateway::sign('whsec_test_secret_value', $body, now()->getTimestamp());
        $this->call('POST', "/api/commerce/webhooks/fake/{$this->account->public_id}", [], [], [], $headers, $body)->assertOk();
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_orders_and_fake_payments_belong_to_their_buyer(): void
    {
        $this->profile();
        $this->checkout();
        $order = Order::query()->firstOrFail();
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->get("/store/return/{$order->public_id}")->assertNotFound();
        $this->post("/store/fake-pay/{$order->checkout_ref}", ['outcome' => 'succeeded'])->assertNotFound();
        $this->assertSame('pending', $order->fresh()->status);

        config(['clubarr.commerce_fake_gateway' => false]);
        $this->actingAs($this->member)->get("/store/fake-pay/{$order->checkout_ref}")->assertNotFound();
    }

    public function test_an_amount_mismatch_never_marks_an_order_paid(): void
    {
        $this->profile();
        $this->checkout();
        $order = Order::query()->firstOrFail();
        cache()->put("commerce:fake:payment:{$order->checkout_ref}", ['status' => 'succeeded', 'amount' => 100, 'currency' => 'DKK', 'order' => $order->public_id, 'refunded' => 0], 600);

        $this->get("/store/return/{$order->public_id}")->assertOk();
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.order.payment_mismatch')->exists());
        $this->assertDatabaseCount('commerce_payments', 0);
    }

    public function test_expired_pending_orders_are_closed_and_release_capacity(): void
    {
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->checkout();
        $this->travel(2)->hours();
        $this->artisan('clubarr:commerce-expire-orders')->assertSuccessful();
        $this->assertSame('expired', Order::query()->value('status'));
        $this->assertSame(0, (int) DB::table('commerce_capacity')->value('reserved'));
    }

    /** @return array<string, array{ServerType}> */
    public static function supportedMediaServers(): array
    {
        $cases = [];
        foreach (ServerType::cases() as $type) {
            $cases[$type->value] = [$type];
        }

        return $cases;
    }

    #[DataProvider('supportedMediaServers')]
    public function test_complete_checkout_receipt_membership_extension_and_full_refund_without_remote_writes(ServerType $type): void
    {
        config(['clubarr.commerce_sandbox_refund_access' => true]);
        Http::preventStrayRequests();
        $end = now()->addDays(10)->startOfSecond();
        $this->member->forceFill(['access_expires_at' => $end])->save();
        $server = MediaServer::query()->create(['type' => $type, 'name' => 'Sandbox server', 'url' => 'http://example.test', 'api_key' => 'test-only']);
        $serverAccount = $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'test-member', 'status' => AccountStatus::Active]);
        SellerProfile::query()->create(['legal_name' => 'Test seller', 'address' => 'Test address', 'country' => 'DK', 'receipt_prefix' => 'TEST', 'active_from' => now()->subDay()]);
        app(CapacityReservations::class)->setLimit($this->price->product, 1);

        $this->profile();
        $this->checkout()->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame('pending', $order->status);
        $this->assertSame(3, DB::table('commerce_consents')->where('order_id', $order->id)->count());
        $this->post("/store/fake-pay/{$order->checkout_ref}", ['outcome' => 'succeeded'])->assertRedirect();
        app(Outbox::class)->runDue();

        $order->refresh();
        $this->assertSame('fulfilled', $order->status);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'status' => 'succeeded', 'amount_minor' => 12500]);
        $this->assertDatabaseHas('commerce_invoices', ['order_id' => $order->id, 'kind' => 'receipt', 'status' => 'issued', 'gross_minor' => 12500]);
        $this->assertTrue($this->member->fresh()->access_expires_at->eq($end->copy()->addDays(30)));
        $this->assertDatabaseHas('commerce_capacity', ['used' => 1, 'reserved' => 0]);

        $admin = User::query()->where('is_admin', true)->firstOrFail();
        $refundId = app(SandboxRefunds::class)->refund($order, Money::of(12500, 'DKK'), 'e2e-refund', $admin);
        app(Outbox::class)->runDue();
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_refunds', ['id' => $refundId, 'status' => 'succeeded', 'amount_minor' => 12500]);
        $this->assertDatabaseHas('commerce_credit_notes', ['gross_minor' => 12500, 'currency' => 'DKK']);
        $this->assertTrue($this->member->fresh()->access_expires_at->eq($end));
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $this->member->id, 'source' => 'legacy', 'status' => 'active']);
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $this->member->id, 'source' => 'order', 'status' => 'revoked']);
        $this->assertDatabaseHas('commerce_capacity', ['used' => 0, 'reserved' => 0]);
        $this->assertSame(AccountStatus::Active, $serverAccount->fresh()->status);
        $this->assertSame('test-member', $serverAccount->fresh()->remote_id);
        Http::assertNothingSent();
    }

    public function test_mismatched_failed_observation_does_not_release_capacity_or_close_order(): void
    {
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->checkout()->assertRedirect();
        $order = Order::query()->sole();
        cache()->put("commerce:fake:payment:{$order->checkout_ref}", [
            'status' => 'failed', 'amount' => 12500, 'currency' => 'DKK', 'order' => 'unrelated-order', 'refunded' => 0,
        ], 600);

        $this->get("/store/return/{$order->public_id}")->assertOk();
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_capacity', ['reserved' => 1, 'used' => 0]);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.order.payment_mismatch')->exists());
    }

    public function test_wrong_currency_cancellation_cannot_close_a_pending_order(): void
    {
        $this->profile();
        $this->checkout()->assertRedirect();
        $order = Order::query()->sole();
        cache()->put("commerce:fake:payment:{$order->checkout_ref}", [
            'status' => 'canceled', 'amount' => 12500, 'currency' => 'EUR', 'order' => $order->public_id, 'refunded' => 0,
        ], 600);

        $this->get("/store/return/{$order->public_id}")->assertOk();
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseCount('commerce_payments', 0);
    }

    public function test_expiration_waits_when_the_provider_identity_cannot_be_verified(): void
    {
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->checkout()->assertRedirect();
        $order = Order::query()->sole();
        cache()->put("commerce:fake:payment:{$order->checkout_ref}", [
            'status' => 'pending', 'amount' => 12500, 'currency' => 'DKK', 'order' => 'another-order', 'refunded' => 0,
        ], 10800);
        $this->travel(2)->hours();
        $this->artisan('clubarr:commerce-expire-orders')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_capacity', ['reserved' => 1, 'used' => 0]);
    }

    public function test_verified_late_capture_after_expiry_opens_one_review_without_granting_access(): void
    {
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->checkout()->assertRedirect();
        $order = Order::query()->sole();
        $this->travel(2)->hours();
        $this->artisan('clubarr:commerce-expire-orders')->assertSuccessful();
        $this->assertSame('expired', $order->fresh()->status);
        FakeGateway::complete($order->checkout_ref, 'succeeded');
        app(SettleCheckout::class)->settle($order->fresh());
        app(SettleCheckout::class)->settle($order->fresh());

        $this->assertSame('expired', $order->fresh()->status);
        $this->assertDatabaseHas('commerce_payments', ['order_id' => $order->id, 'amount_minor' => 12500]);
        $this->assertDatabaseHas('commerce_reconciliation_items', ['order_id' => $order->id, 'kind' => 'late_capture', 'review_status' => 'open']);
        $this->assertSame(1, DB::table('commerce_reconciliation_items')->where('order_id', $order->id)->where('kind', 'late_capture')->count());
        $this->assertDatabaseCount('member_entitlements', 0);
        $this->assertDatabaseHas('commerce_capacity', ['reserved' => 0, 'used' => 0]);
        $this->assertSame('attention', OrderStatusView::for($order->fresh())['state']);
        $this->assertNotEmpty(app(CommerceMode::class)->obligations());
        $this->assertNotNull(FinancialDeletion::reason($this->member));
    }
}
