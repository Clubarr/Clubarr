<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Checkout\ZeroTotalFulfilment;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Promotions\Promotion;
use App\Enums\AccountStatus;
use App\Models\MediaServer;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class ZeroTotalFulfilmentTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Price $price;

    private Promotion $promotion;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_zero_total' => true, 'clubarr.commerce_capacity' => true]);
        $settings = ['commerce_enabled' => '1', 'commerce_storefront_open' => '1', 'commerce_currency' => 'DKK'];
        foreach (ConsentVersions::DOCUMENTS as $document) {
            $page = SitePage::query()->create(['title' => $document, 'slug' => $document, 'body' => 'Terms', 'published' => true]);
            $settings['commerce_legal_'.$document.'_page'] = (string) $page->id;
        }
        app(SiteSettings::class)->set($settings);
        $this->member = User::factory()->create(['email_verified_at' => now(), 'access_expires_at' => now()->addDays(10)->startOfSecond()]);
        BillingProfile::query()->create(['user_id' => $this->member->id, 'name' => 'Test', 'country' => 'DK']);
        $server = MediaServer::query()->create(['name' => 'Test', 'type' => 'jellyfin', 'url' => 'http://example.test', 'api_key' => 'test-only']);
        $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'test-member', 'status' => AccountStatus::Active]);
        $product = Product::query()->forceCreate(['name' => 'Access', 'kind' => 'access', 'visible' => 'members', 'active' => true]);
        $this->price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 1000, 'tax_mode' => 'none', 'access_days' => 30, 'active' => true]);
        app(CapacityReservations::class)->setLimit($product, 1);
        $this->promotion = Promotion::query()->create(['name' => 'Free', 'kind' => 'percent', 'value' => 100, 'max_redemptions' => 1]);
        $this->promotion->codes()->create(['code' => 'FREE100']);
    }

    private function versions(): array
    {
        return array_map(fn (array $v) => $v['hash'], app(ConsentVersions::class)->current());
    }

    public function test_claim_creates_one_zero_total_grant_without_payment(): void
    {
        $end = $this->member->access_expires_at->copy()->addDays(30);
        $service = app(ZeroTotalFulfilment::class);
        $order = $service->claim($this->member, $this->price->public_id, $this->versions(), 'claim', 'FREE100');
        $this->assertSame($order->id, $service->claim($this->member, $this->price->public_id, $this->versions(), 'claim', 'FREE100')->id);
        $this->assertSame(['fulfilled_without_payment', 'none', 0, null, null, null], [$order->status, $order->payment_source, $order->total_minor, $order->paid_at, $order->gateway_account_id, $order->checkout_ref]);
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseCount('commerce_invoices', 0);
        $this->assertDatabaseHas('member_entitlements', ['user_id' => $this->member->id, 'source' => 'zero_total', 'source_ref' => (string) $order->items()->sole()->id]);
        $this->assertTrue($this->member->fresh()->access_expires_at->eq($end));
        $this->assertDatabaseHas('commerce_capacity', ['used' => 1, 'reserved' => 0]);
        $this->assertDatabaseHas('commerce_promotion_redemptions', ['status' => 'redeemed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'commerce.zero_total_fulfilled']);
    }

    public function test_checkout_claims_explicitly_without_payment_and_never_falls_back_to_paid_checkout(): void
    {
        config(['clubarr.commerce_fake_gateway' => true, 'clubarr.commerce_sandbox_fulfilment' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        User::factory()->create(['is_admin' => true]);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'whsec_x1234567890', 'merchant_ref' => 'fake-merchant']);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        $url = '/store/checkout/'.$this->price->public_id;
        $this->actingAs($this->member)->postJson($url.'/promotion', ['code' => 'FREE100'])
            ->assertOk()->assertJson(['total' => '0.00', 'claimWithoutPayment' => true]);
        $body = ['accepted' => $this->versions(), 'request_key' => 'free-checkout', 'promotion_code' => 'FREE100', 'claim_without_payment' => true];
        $this->promotion->update(['value' => 50]);
        $this->post($url, $body)->assertSessionHasErrors('promotion_code');
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->promotion->update(['value' => 100]);
        $this->post($url, $body)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commerce_orders', ['status' => 'fulfilled_without_payment', 'payment_source' => 'none', 'total_minor' => 0]);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseCount('commerce_invoices', 0);
    }

    public function test_invalid_claims_leave_no_order_or_grant(): void
    {
        $service = app(ZeroTotalFulfilment::class);
        foreach (['disabled', 'consent', 'partial', 'sold_out'] as $case) {
            config(['clubarr.commerce_zero_total' => $case !== 'disabled']);
            $this->promotion->update(['value' => $case === 'partial' ? 50 : 100]);
            if ($case === 'sold_out') {
                app(CapacityReservations::class)->setLimit($this->price->product, 0);
            }
            try {
                $service->claim($this->member, $this->price->public_id, $case === 'consent' ? [] : $this->versions(), $case, 'FREE100');
                $this->fail('Invalid free claim accepted.');
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('commerce_orders', 0);
                $this->assertDatabaseCount('member_entitlements', 0);
                $this->assertDatabaseCount('commerce_promotion_redemptions', 0);
                $this->assertSame(0, $this->promotion->fresh()->redeemed_count);
                $this->assertSame(0, (int) DB::table('commerce_capacity')->value('reserved'));
            }
        }
    }
}
