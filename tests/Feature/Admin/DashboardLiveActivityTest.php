<?php

namespace Tests\Feature\Admin;

use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardLiveActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_offers_live_endpoint_only_to_staff_with_live_permission(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        Http::fake();
        $this->actingAs($admin)->studio('/admin', 'AdminHome')
            ->assertJsonPath('props.liveDataUrl', url('/admin/analytics/live/data'))
            ->assertJsonMissingPath('props.watching');
        $role = StaffRole::create(['name' => 'Statistics only', 'permissions' => [Permission::STATISTICS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $this->actingAs($staff)->studio('/admin', 'AdminHome')
            ->assertJsonPath('props.liveDataUrl', null)
            ->assertJsonMissingPath('props.watching');
        $this->getJson('/admin/analytics/live/data')->assertForbidden();
        Http::assertNothingSent();
    }
}
