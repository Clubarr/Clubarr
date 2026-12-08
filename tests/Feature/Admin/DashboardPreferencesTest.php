<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
    }

    public function test_layout_is_saved_only_for_the_signed_in_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $other = User::factory()->create(['is_admin' => true]);
        $layout = [['id' => 'media', 'size' => 'half', 'hidden' => true], ['id' => 'operations', 'size' => 'wide', 'hidden' => false]];
        $this->actingAs($admin)->postJson('/admin/dashboard/preferences', ['layout' => $layout, 'user_id' => $other->id])
            ->assertOk()->assertJsonPath('layout.0', $layout[0])->assertJsonCount(6, 'layout');
        $this->assertNull($other->fresh()->admin_dashboard_layout);
        $this->assertSame($layout[0], $admin->fresh()->admin_dashboard_layout[0]);
        $this->studio('/admin', 'AdminHome')->assertJsonPath('props.dashboardLayout.0', $layout[0]);
    }

    public function test_invalid_layout_is_rejected_without_overwriting_preferences(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        foreach ([
            [['id' => 'unknown', 'size' => 'wide', 'hidden' => false]],
            [['id' => 'metrics', 'size' => 'giant', 'hidden' => false]],
            [['id' => 'operations', 'size' => 'wide', 'hidden' => true]],
            [['id' => 'media', 'size' => 'wide', 'hidden' => false], ['id' => 'media', 'size' => 'half', 'hidden' => true]],
            [['id' => 'media', 'size' => 'wide', 'hidden' => false, 'url' => 'https://outside.test']],
        ] as $layout) {
            $this->postJson('/admin/dashboard/preferences', ['layout' => $layout])->assertUnprocessable();
        }
        $this->assertNull($admin->fresh()->admin_dashboard_layout);
    }

    public function test_reset_restores_defaults_and_member_cannot_save(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/admin/dashboard/preferences', ['layout' => []])
            ->assertOk()->assertJsonPath('layout.0.id', 'metrics')->assertJsonPath('layout.0.hidden', false);
        $member = User::factory()->create();
        $this->actingAs($member)->postJson('/admin/dashboard/preferences', ['layout' => []])->assertForbidden();
        $this->assertNull($member->fresh()->admin_dashboard_layout);
    }

    public function test_legacy_saved_layout_recovers_defaults_without_exposing_other_preferences(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->forceFill(['admin_dashboard_layout' => [
            ['id' => 'media', 'size' => 'half', 'hidden' => true],
            ['id' => 'media', 'size' => 'wide'],
            ['id' => 'removed-widget', 'size' => 'wide'],
            ['id' => 'operations', 'size' => 'invalid', 'hidden' => true],
        ]])->save();
        $this->actingAs($admin)->studio('/admin', 'AdminHome')
            ->assertJsonCount(6, 'props.dashboardLayout')
            ->assertJsonPath('props.dashboardLayout.0', ['id' => 'media', 'size' => 'half', 'hidden' => true])
            ->assertJsonPath('props.dashboardLayout.1', ['id' => 'operations', 'size' => 'wide', 'hidden' => false]);
        $this->assertArrayNotHasKey('admin_dashboard_layout', $admin->toArray());

        $this->postJson('/admin/dashboard/preferences', ['layout' => [
            ['id' => 'unknown', 'size' => 'wide', 'hidden' => false],
        ]])->assertUnprocessable();
        $this->assertSame('media', $admin->fresh()->admin_dashboard_layout[0]['id']);
    }
}
