<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionCode;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F6-1 admin: Products → Promotions (revision 4 UI §2.6). */
class AdminPromotionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    public function test_a_catalogue_admin_creates_edits_and_deactivates_promotions_and_codes(): void
    {
        $product = new Product(['name' => 'Pass', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $this->actingAs($this->admin)->post('/admin/commerce/promotions', ['name' => 'Launch', 'kind' => 'fixed', 'value' => '25.50', 'applies_to' => [$product->id],
            'audience' => 'new_customers', 'max_redemptions' => 100, 'per_customer_limit' => 1, 'generate' => 3, 'codes' => "launch-1\nLaunch_2"])->assertSessionHasNoErrors();
        $promotion = Promotion::query()->sole();
        $this->assertSame(['fixed', 2_550, 'DKK', [$product->id], 5], [$promotion->kind, $promotion->value, $promotion->currency, $promotion->applies_to, $promotion->codes()->count()]);
        $this->assertTrue(PromotionCode::query()->where('code', 'LAUNCH-1')->exists());

        $this->post('/admin/commerce/promotions', ['name' => 'Dup', 'kind' => 'percent', 'value' => 10, 'audience' => 'all', 'codes' => 'launch-1'])->assertSessionHasErrors('codes');
        $this->post('/admin/commerce/promotions', ['name' => 'Bad', 'kind' => 'percent', 'value' => 150, 'audience' => 'all', 'codes' => 'X123'])->assertSessionHasErrors('value');
        $this->post('/admin/commerce/promotions', ['name' => 'None', 'kind' => 'percent', 'value' => 10, 'audience' => 'all'])->assertSessionHasErrors('codes');

        $this->put("/admin/commerce/promotions/{$promotion->public_id}", ['name' => 'Launch 2', 'kind' => 'percent', 'value' => 15, 'audience' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame(['percent', 15, null], [$promotion->fresh()->kind, $promotion->fresh()->value, $promotion->fresh()->currency]);
        $this->post("/admin/commerce/promotions/{$promotion->public_id}/active", ['active' => false]);
        $this->assertFalse($promotion->fresh()->active);
        $code = PromotionCode::query()->where('code', 'LAUNCH-1')->sole();
        $this->post("/admin/commerce/promotion-codes/{$code->id}/deactivate");
        $this->assertFalse($code->fresh()->active);
        $this->post("/admin/commerce/promotions/{$promotion->public_id}/codes", ['generate' => 2])->assertSessionHasNoErrors();
        $this->assertSame(7, $promotion->codes()->count());
        $this->assertSame(5, AuditLog::query()->where('action', 'like', 'commerce.promotion.%')->count());

        $this->get('/admin/commerce/promotions')->assertOk()->assertInertia(fn ($p) => $p->component('CommercePromotions')
            ->where('promotions.0.name', 'Launch 2')->has('promotions.0.codes', 7)->where('canManage', true));
    }

    public function test_viewers_can_read_but_not_change(): void
    {
        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'V', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $viewer = User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
        $this->actingAs($viewer)->get('/admin/commerce/promotions')->assertOk()->assertInertia(fn ($p) => $p->where('canManage', false));
        $this->post('/admin/commerce/promotions', ['name' => 'X', 'kind' => 'percent', 'value' => 10, 'audience' => 'all', 'codes' => 'ABC'])->assertForbidden();
        $this->assertSame(0, Promotion::query()->count());
    }
}
