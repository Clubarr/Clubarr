<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\AdminNavigation;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class NavigationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
    }

    public function test_navigation_exposes_existing_pages_only_to_authorized_staff(): void
    {
        $full = User::factory()->create(['is_admin' => true]);
        $operator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $member = User::factory()->create();
        $links = AdminNavigation::links($full);
        foreach (['mail', 'mail-texts', 'newsletters', 'mail-log', 'look', 'front-page', 'site-pages', 'pictures', 'member-groups', 'admin-waitlist', 'wizard', 'club-moderation', 'movie-nights', 'challenges', 'announcements', 'maintenance', 'alerts', 'marketplace', 'policies'] as $key) {
            $this->assertArrayHasKey($key, $links);
        }
        $this->assertArrayHasKey('maintenance', AdminNavigation::links($operator));
        $this->assertArrayNotHasKey('mail', AdminNavigation::links($operator));
        $this->assertArrayNotHasKey('look', AdminNavigation::links($operator));
        $this->assertSame([], AdminNavigation::links($member));
        $this->actingAs($operator)->get('/admin/mail')->assertForbidden();
    }

    public function test_preferences_persist_for_only_the_signed_in_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);
        $payload = ['favorites' => ['mail', 'look'], 'closed' => ['community'], 'user_id' => $other->id];
        $this->actingAs($admin)->postJson('/admin/navigation/preferences', $payload)->assertOk()
            ->assertJsonPath('favorites', ['mail', 'look'])->assertJsonPath('closed', ['community']);
        $this->assertNull($other->fresh()->admin_navigation);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin->fresh());
        $version = app(HandleInertiaRequests::class)->version(Request::create('/admin'));
        $this->get('/admin', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version ?? ''])->assertOk()
            ->assertJsonPath('props.adminNavigation.favorites', ['mail', 'look'])
            ->assertJsonPath('props.adminNavigation.closed', ['community']);
    }

    public function test_invalid_or_disallowed_preferences_are_rejected_and_stale_favorites_are_filtered(): void
    {
        $operator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $this->postJson('/admin/navigation/preferences', ['favorites' => [], 'closed' => []])->assertUnauthorized();
        $this->actingAs($operator)->postJson('/admin/navigation/preferences', ['favorites' => ['mail'], 'closed' => []])->assertUnprocessable();
        $this->postJson('/admin/navigation/preferences', ['favorites' => ['https://outside.test'], 'closed' => []])->assertUnprocessable();
        $this->postJson('/admin/navigation/preferences', ['favorites' => [], 'closed' => ['unknown']])->assertUnprocessable();
        $operator->forceFill(['admin_navigation' => ['favorites' => ['mail', 'maintenance'], 'closed' => ['community']]])->save();
        $this->assertSame(['maintenance'], AdminNavigation::preferences($operator)['favorites']);
        $member = User::factory()->create();
        $this->actingAs($member)->postJson('/admin/navigation/preferences', ['favorites' => [], 'closed' => []])->assertForbidden();
        $operator->forceFill(['disabled_at' => now()])->save();
        $this->assertSame([], AdminNavigation::links($operator));
    }
}
