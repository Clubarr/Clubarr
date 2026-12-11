<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Capacity\CapacityReservations;
use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Orders\Order;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessPreflightTest extends TestCase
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

    public function test_preflight_refuses_unprovisioned_member_before_payment_or_capacity_reservation(): void
    {
        config(['clubarr.commerce_access_preflight' => true]);
        app(CapacityReservations::class)->setLimit($this->price->product, 1);
        $this->profile();
        $this->actingAs($this->member)->get("/store/checkout/{$this->price->public_id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('canBuy', false)->where('purchaseBlockReason', __('Access cannot be extended until an active media account and an existing access period are verified.')));
        $this->checkout()->assertSessionHasErrors('checkout');
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseHas('commerce_capacity', ['reserved' => 0, 'used' => 0]);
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
    public function test_preflight_allows_existing_active_member_and_denies_disabled_media_server(ServerType $type): void
    {
        config(['clubarr.commerce_access_preflight' => true]);
        $this->member->forceFill(['access_expires_at' => now()->addDays(10)])->save();
        $server = MediaServer::query()->create(['type' => $type, 'name' => 'Sandbox server', 'url' => 'http://example.test', 'api_key' => 'test-only']);
        $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'test-member', 'status' => AccountStatus::Active]);
        $this->profile();
        $this->actingAs($this->member)->get("/store/checkout/{$this->price->public_id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('canBuy', true));
        $server->update(['is_enabled' => false]);
        $this->checkout()->assertSessionHasErrors('checkout');
        $this->assertDatabaseCount('commerce_orders', 0);
        $server->update(['is_enabled' => true]);
        $this->checkout('eligible')->assertRedirect();
        $this->assertDatabaseCount('commerce_orders', 1);
    }
}
