<?php

namespace Tests\Feature\Admin;

use App\Models\ExtensionRequest;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\MailLog;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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
        $this->assertNotContains(url('/admin/settings?tab=automation'), $tools);
        $this->assertNotContains(url('/admin/audit-logs'), $tools);
    }

    public function test_integration_failures_show_what_retries_and_what_needs_attention(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1']);
        $server = MediaServer::create(['type' => 'plex', 'name' => 'Plex', 'url' => 'http://plex.test', 'api_key' => 'private-token']);
        $admin->mediaRequests()->create([
            'type' => 'tv', 'title' => 'Example series', 'tmdb_id' => 0, 'arr_title_id' => 1,
            'media_server_id' => $server->id, 'status' => 'queued', 'cost' => 1, 'last_error' => 'send',
            'expires_at' => now()->addDay(), 'next_check_at' => now()->addMinutes(15),
        ]);
        Cache::put('clubarr:heartbeat', now()->timestamp);
        Http::preventStrayRequests()->fake(['plex.test/*' => Http::response('Temporary outage', 503)]);
        $this->artisan('clubarr:check-servers')->assertSuccessful();
        MailLog::deliveryFailed(exhausted: true);

        $this->actingAs($admin);
        $this->studio('/admin/management', 'AdminManagement', 'attention')
            ->assertSee('Plex does not answer')->assertSee('every 5 minutes')
            ->assertSee('waiting for Arr to respond')->assertSee('Mail delivery failed')
            ->assertSee('stopped retrying')->assertDontSee('private-token');
        $this->studio('/admin/request-queue', 'AdminRequestQueue')
            ->assertJsonPath('props.recent.data.0.nextRetry', now()->addMinutes(15)->translatedFormat('j M Y, H:i'));
    }

    public function test_the_club_has_its_own_group_in_the_menu(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs($admin);
        $page = $this->studio('/admin/management', 'AdminManagement');
        $group = collect($page->json('props.tools'))->firstWhere('label', 'Community');
        $urls = collect($group['links'])->pluck('url');
        $this->assertContains(url('/admin/club-posts'), $urls);
        $this->assertContains(url('/admin/movie-nights'), $urls);
    }
}
