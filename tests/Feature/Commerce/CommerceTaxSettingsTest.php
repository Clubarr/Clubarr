<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Tax\TaxRate;
use App\Commerce\Tax\TaxRates;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceTaxSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function rateData(array $overrides = []): array
    {
        return $overrides + ['country' => 'dk', 'rate_percent' => '25.00', 'label' => 'Example VAT',
            'active_from' => '2026-01-01', 'active_to' => null];
    }

    public function test_tax_page_requires_gateway_permission_and_enabled_commerce(): void
    {
        $this->get('/admin/commerce/settings/tax')->assertOk()
            ->assertInertia(fn ($page) => $page->component('CommerceTax')->has('rates'));
        StaffRole::query()->forceCreate(['key' => 'commerce-reader', 'name' => 'Reader', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'commerce-reader']));
        $this->get('/admin/commerce/settings/tax')->assertForbidden();
        $this->postJson('/admin/commerce/settings/tax', $this->rateData())->assertForbidden();

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        app(SiteSettings::class)->set(['commerce_enabled' => '0']);
        $this->get('/admin/commerce/settings/tax')->assertNotFound();
    }

    public function test_tax_rate_changes_require_recent_authentication_and_are_audited(): void
    {
        $this->postJson('/admin/commerce/settings/tax', $this->rateData())->assertStatus(423);
        $this->assertDatabaseCount('commerce_tax_rates', 0);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/settings/tax', $this->rateData())->assertSessionHasNoErrors();

        $rate = TaxRate::query()->firstOrFail();
        $this->assertSame('DK', $rate->country);
        $this->assertSame(2500, $rate->rate_bp);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.tax_rate.created')->exists());
    }

    public function test_rate_periods_cannot_overlap_or_have_invalid_percentages(): void
    {
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->post('/admin/commerce/settings/tax', $this->rateData(['active_to' => '2027-01-01']))->assertSessionHasNoErrors();
        $this->post('/admin/commerce/settings/tax', $this->rateData(['active_from' => '2026-12-01']))->assertSessionHasErrors('active_from');
        $this->post('/admin/commerce/settings/tax', $this->rateData(['rate_percent' => '25.001', 'active_from' => '2027-01-01']))->assertSessionHasErrors('rate_percent');
        $this->post('/admin/commerce/settings/tax', $this->rateData(['active_from' => '2027-01-01', 'rate_percent' => '24.5']))->assertSessionHasNoErrors();
        $this->assertSame(2450, app(TaxRates::class)->resolve('DK', '2027-01-01')->rate_bp);
    }

    public function test_an_open_rate_can_be_ended_but_not_backdated_or_edited(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->startOfDay());
        $rate = TaxRate::query()->create(['country' => 'DK', 'rate_bp' => 2500, 'label' => 'VAT', 'active_from' => '2026-01-01']);
        $url = '/admin/commerce/settings/tax/'.$rate->id.'/end';
        $this->postJson($url, ['active_to' => '2027-01-01'])->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()]);
        $this->post($url, ['active_to' => '2026-12-08'])->assertSessionHasErrors('active_to');
        $this->post($url, ['active_to' => '2027-01-01', 'rate_percent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2500, $rate->fresh()->rate_bp);
        $this->assertSame('2027-01-01', $rate->fresh()->active_to->format('Y-m-d'));
        $this->post($url, ['active_to' => '2027-01-02'])->assertSessionHasErrors('active_to');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.tax_rate.ended')->exists());
    }
}
