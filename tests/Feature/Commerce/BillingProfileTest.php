<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\BillingProfile;
use App\Commerce\Orders\ConsentVersions;
use App\Commerce\Tax\TaxRate;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Countries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private array $valid = ['name' => 'Anna Buyer', 'company' => 'Kino ApS', 'line1' => 'Main street 1', 'line2' => '', 'postal_code' => '8000', 'city' => 'Aarhus', 'country' => 'dk', 'vat_id' => 'dk 12345678'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_sandbox_fulfilment' => true, 'clubarr.commerce_fake_gateway' => true]);
        $settings = ['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK', 'commerce_storefront_open' => '1'];
        foreach (ConsentVersions::DOCUMENTS as $doc) {
            $page = SitePage::query()->create(['title' => ucfirst($doc), 'slug' => $doc, 'body' => 'Text.', 'published' => true]);
            $settings["commerce_legal_{$doc}_page"] = (string) $page->id;
        }
        app(SiteSettings::class)->set($settings);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $account->currencies()->create(['currency' => 'DKK', 'exponent' => 2, 'min_amount_minor' => 50, 'one_time' => true]);
        User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
    }

    public function test_countries_are_iso_codes_with_localised_names(): void
    {
        $this->assertTrue(Countries::valid('DK'));
        $this->assertFalse(Countries::valid('ZZ'));
        $this->assertFalse(Countries::valid('EU'));
        $danish = collect(Countries::options('da'))->firstWhere('code', 'DE');
        $this->assertSame('Tyskland', $danish['name']);
        $this->assertGreaterThan(200, count(Countries::options('en')));
    }

    public function test_the_profile_saves_a_full_address_and_normalised_vat_encrypted(): void
    {
        $this->actingAs($this->member)->post('/store/billing-profile', $this->valid)->assertSessionHasNoErrors();
        $profile = BillingProfile::query()->where('user_id', $this->member->id)->firstOrFail();
        $this->assertSame(['line1' => 'Main street 1', 'line2' => null, 'postal_code' => '8000', 'city' => 'Aarhus'], $profile->address);
        $this->assertSame(['DK', 'DK12345678'], [$profile->country, $profile->vat_id]);
        $raw = DB::table('commerce_billing_profiles')->where('user_id', $this->member->id)->first();
        $this->assertStringNotContainsString('Aarhus', (string) $raw->address);
    }

    public function test_invalid_country_vat_and_missing_address_are_refused(): void
    {
        $this->actingAs($this->member);
        $this->post('/store/billing-profile', ['country' => 'ZZ'] + $this->valid)->assertSessionHasErrors('country');
        $this->post('/store/billing-profile', ['vat_id' => 'not a vat'] + $this->valid)->assertSessionHasErrors('vat_id');
        $this->post('/store/billing-profile', ['city' => ''] + $this->valid)->assertSessionHasErrors('city');
        $this->assertSame(0, BillingProfile::query()->count());
    }

    public function test_billing_shows_and_edits_the_profile_while_the_store_is_closed(): void
    {
        app(SiteSettings::class)->set(['commerce_storefront_open' => '0']);
        $this->actingAs($this->member)->post('/store/billing-profile', $this->valid)->assertSessionHasNoErrors();
        $this->get('/my-billing')->assertOk()->assertInertia(fn ($page) => $page->where('profile.city', 'Aarhus')->where('profile.country', 'DK')
            ->where('countries', fn ($c) => collect($c)->contains('code', 'DK')));
    }

    public function test_checkout_needs_a_complete_address_and_shows_the_tax_breakdown(): void
    {
        $product = new Product(['name' => 'Access pass', 'visible' => 'members', 'eligibility' => ['audience' => 'all', 'max_per_member' => null, 'groups' => []]]);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 10_000, 'tax_mode' => 'exclusive', 'access_days' => 30]);
        TaxRate::query()->create(['country' => 'DK', 'rate_bp' => 2_500, 'label' => 'Moms', 'active_from' => now()->subYear()->toDateString()]);

        BillingProfile::query()->create(['user_id' => $this->member->id, 'name' => 'Old profile', 'country' => 'DK']);
        $this->actingAs($this->member)->get("/store/checkout/{$price->public_id}")->assertInertia(fn ($page) => $page->where('needsProfile', true));

        $this->post('/store/billing-profile', $this->valid);
        $this->get("/store/checkout/{$price->public_id}")->assertInertia(fn ($page) => $page->where('needsProfile', false)
            ->where('subtotal', '100.00')->where('tax', '25.00')->where('total', '125.00')->where('taxLabel', 'Moms (25%)'));
    }
}
