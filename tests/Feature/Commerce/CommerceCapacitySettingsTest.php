<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceCapacitySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        config(['clubarr.commerce_capacity' => true]);
        $this->product = Product::query()->forceCreate(['kind' => 'credits', 'name' => 'Limited pack', 'credits' => 5]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_capacity_settings_require_reauthentication_for_changes(): void
    {
        $this->get('/admin/commerce/capacity')->assertOk()->assertInertia(fn ($page) => $page->component('CommerceCapacity')->has('products', 1));
        $url = '/admin/commerce/capacity/'.$this->product->public_id;
        $this->postJson($url, ['capacity' => 10])->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post($url, ['capacity' => 10])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commerce_capacity', ['product_id' => $this->product->id, 'capacity' => 10, 'used' => 0, 'reserved' => 0]);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.capacity.changed')->exists());
    }

    public function test_read_only_staff_cannot_change_or_view_capacity_settings(): void
    {
        StaffRole::query()->forceCreate(['key' => 'commerce-reader', 'name' => 'Reader', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'commerce-reader']));
        $this->get('/admin/commerce/capacity')->assertForbidden();
        $this->postJson('/admin/commerce/capacity/'.$this->product->public_id, ['capacity' => 10])->assertForbidden();
    }

    public function test_disabled_feature_refuses_new_limits(): void
    {
        config(['clubarr.commerce_capacity' => false]);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/capacity/'.$this->product->public_id, ['capacity' => 10])->assertSessionHasErrors('capacity');
        $this->assertDatabaseCount('commerce_capacity', 0);
    }
}
