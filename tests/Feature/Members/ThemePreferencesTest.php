<?php

namespace Tests\Feature\Members;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ThemePreferencesTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create();
    }

    public function test_existing_accounts_have_no_override_and_can_save_their_own_theme(): void
    {
        $this->assertNull($this->member->themePreference('member'));
        $this->actingAs($this->member)->from('/profile')->post('/profile/theme', ['scope' => 'member', 'mode' => 'dark', 'user_id' => $this->admin->id])->assertRedirect('/profile');

        $this->assertSame('dark', $this->member->fresh()->themePreference('member'));
        $this->assertNull($this->admin->fresh()->themePreference('member'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->member->fresh());
        $version = app(HandleInertiaRequests::class)->version(Request::create('/profile'));
        $this->get('/profile', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version ?? ''])->assertOk()
            ->assertJsonPath('props.themePreferences.member', 'dark')
            ->assertJsonPath('props.themePreferences.admin', null)
            ->assertJsonPath('props.themePreferences.saveUrl', '/profile/theme');

        $this->get('/profile')->assertOk()->assertSee('var account = {"admin":null,"member":"dark"}', false);
    }

    public function test_members_can_turn_off_effects_for_their_own_account_only(): void
    {
        $this->postJson('/profile/theme', ['visual_effects' => false])->assertUnauthorized();
        $this->actingAs($this->member)->from('/profile')->post('/profile/theme', ['visual_effects' => false, 'user_id' => $this->admin->id])->assertRedirect('/profile');
        $this->assertFalse($this->member->fresh()->visual_effects);
        $this->assertTrue($this->admin->fresh()->visual_effects);
        $this->postJson('/profile/theme', ['visual_effects' => 'invalid'])->assertUnprocessable();
        $this->post('/profile/theme', ['visual_effects' => true])->assertRedirect();
        $this->assertTrue($this->member->fresh()->visual_effects);
    }

    public function test_admin_preferences_are_independent_from_member_preferences(): void
    {
        $this->actingAs($this->admin)->from('/admin')->post('/profile/theme', ['scope' => 'admin', 'mode' => 'dark'])->assertRedirect('/admin');
        $this->post('/profile/theme', ['scope' => 'member', 'mode' => 'light'])->assertRedirect();

        $admin = $this->admin->fresh();
        $this->assertSame('dark', $admin->themePreference('admin'));
        $this->assertSame('light', $admin->themePreference('member'));
        $this->post('/profile/theme', ['scope' => 'admin', 'mode' => 'light'])->assertRedirect();
        $this->assertSame('light', $admin->fresh()->themePreference('admin'));
    }

    public function test_guests_disabled_accounts_and_invalid_values_cannot_write_preferences(): void
    {
        $this->postJson('/profile/theme', ['scope' => 'member', 'mode' => 'dark'])->assertUnauthorized();
        $this->actingAs($this->member)->postJson('/profile/theme', ['scope' => 'admin', 'mode' => 'dark'])->assertForbidden();
        $this->postJson('/profile/theme', ['scope' => 'member', 'mode' => 'purple'])->assertUnprocessable();
        $this->postJson('/profile/theme', ['scope' => 'public', 'mode' => 'dark'])->assertUnprocessable();
        $this->postJson('/profile/theme', ['scope' => 'member', 'mode' => ['dark']])->assertUnprocessable();
        $this->assertNull($this->member->fresh()->themePreference('member'));
        $this->member->forceFill(['disabled_at' => now()])->save();
        $this->actingAs($this->member)->postJson('/profile/theme', ['scope' => 'member', 'mode' => 'dark'])->assertForbidden();
    }
}
