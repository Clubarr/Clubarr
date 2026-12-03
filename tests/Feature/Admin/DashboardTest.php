<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\NavigationGroup;
use App\Models\ExtensionRequest;
use App\Models\User;
use App\Services\SiteSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The dashboard's "Needs you" and the admin menu's groups. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_needs_you_lists_what_waits_and_leaves_advice_to_checks(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Cache::put('clubarr:heartbeat', now()->getTimestamp()); // the scheduler runs

        // Nothing waits; mail being off is advice, shown as a link to Checks, not as a row.
        $this->studio('/admin/management', 'AdminManagement', 'attention')->assertJsonCount(0, 'props.attention.rows')->assertSee('under Checks')->assertDontSee('Mail is off');

        $member = User::create(['name' => 'Sofie', 'email' => 'sofie@example.com', 'password' => 'Member-pass-1234']);
        $request = new ExtensionRequest(['note' => 'A month more?']);
        $request->user_id = $member->id;
        $request->status = 'pending';
        $request->save();

        $this->studio('/admin/management', 'AdminManagement', 'attention')->assertSee('requests for more time');

        // Something broken comes first.
        Cache::forget('clubarr:heartbeat');
        $this->studio('/admin/management', 'AdminManagement', 'attention')->assertSeeInOrder(['The scheduler does not seem to run', 'requests for more time']);
    }

    public function test_moderators_do_not_see_it(): void
    {
        $moderator = new User(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Admin-pass-1234']);
        $moderator->is_admin = true;
        $moderator->admin_role = 'moderator';
        $moderator->save();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs($moderator);

        $management = $this->studio('/admin/management', 'AdminManagement')->assertJsonPath('props.attention', null)->assertJsonPath('props.urls.audit', null);
        $tools = collect($management->json('props.tools'))->pluck('links')->flatten(1)->pluck('url');
        $management->assertJsonPath('props.urls.adminTickets', url('/admin/tickets'));
        $this->assertNotContains(url('/admin/settings'), $tools);
        $this->assertNotContains(url('/admin/audit-logs'), $tools);
    }

    public function test_the_club_has_its_own_group_in_the_menu(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs($admin);
        $page = $this->studio('/admin/management', 'AdminManagement');
        $group = collect($page->json('props.tools'))->firstWhere('label', NavigationGroup::Community->getLabel());
        $urls = collect($group['links'])->pluck('url');
        $this->assertContains(url('/admin/club-posts'), $urls);
        $this->assertContains(url('/admin/movie-nights'), $urls);
    }
}
