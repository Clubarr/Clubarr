<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The member home: membership at a glance, what needs doing, and only real data. */
class MemberDashboardTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    private function member(?string $expires = '+2 months', AccountStatus|array|null $status = AccountStatus::Active): User
    {
        $member = User::create(['name' => 'Anna', 'email' => 'anna'.User::count().'@example.com', 'password' => 'Member-pass-1']);
        $member->forceFill(['access_expires_at' => $expires === null ? null : now()->modify($expires)])->save();
        foreach (is_array($status) ? $status : ($status === null ? [] : [$status]) as $i => $state) {
            $server = $i === 0 ? $this->server : MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Server '.$i, 'url' => 'http://jf'.$i.'.local', 'api_key' => 'k']);
            ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'r'.$member->id.'-'.$i, 'remote_username' => 'anna', 'status' => $state]);
        }

        return $member;
    }

    public function test_dashboard_for_an_active_member(): void
    {
        $member = $this->member('+2 months');
        $this->actingAs($member);

        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.membership.state', 'active')
            ->assertJsonPath('props.membership.daysLeft', (int) now()->startOfDay()->diffInDays($member->access_expires_at->copy()->startOfDay()))
            ->assertJsonPath('props.membership.servers', 1)
            ->assertJsonPath('props.membership.expires', $member->access_expires_at->translatedFormat('j F Y'))
            ->assertJsonPath('props.warnings', [])
            // What the page had before stays.
            ->assertJsonPath('props.accounts.0.status', 'active');
    }

    public function test_portal_display_settings_hide_optional_home_data_without_removing_routes(): void
    {
        app(SiteSettings::class)->set(['portal_home_discovery' => '0', 'portal_statistics' => '0', 'portal_library_link' => '0']);
        $this->actingAs($this->member());
        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.site.portal.discovery', false)
            ->assertJsonPath('props.site.portal.statistics', false)
            ->assertJsonPath('props.site.portal.library', false)
            ->assertJsonPath('props.stats', null)
            ->assertJsonPath('props.fresh', [])
            ->assertJsonPath('props.upcoming', [])
            ->assertJsonPath('props.urls.stats', route('filament.app.studio.stats'))
            ->assertJsonPath('props.urls.find', route('filament.app.studio.find'));
    }

    public function test_a_membership_without_an_end_has_no_days(): void
    {
        $this->actingAs($this->member(null));

        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.membership.state', 'unlimited')
            ->assertJsonPath('props.membership.daysLeft', null)
            ->assertJsonPath('props.membership.expires', null);
    }

    public function test_dashboard_for_member_without_accounts(): void
    {
        $this->actingAs($this->member('+2 months', null));

        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.membership.state', 'none')
            ->assertJsonPath('props.membership.servers', 0)
            ->assertJsonPath('props.warnings.0.key', 'no_servers')
            ->assertJsonPath('props.warnings.0.action.url', route('filament.app.studio.help'))
            ->assertJsonPath('props.resume', null);
    }

    public function test_dashboard_for_expired_member(): void
    {
        $this->actingAs($this->member('-2 days'));

        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.membership.state', 'expired')
            ->assertJsonPath('props.membership.canAskForTime', true)
            ->assertJsonPath('props.warnings.0.key', 'expired')
            ->assertJsonPath('props.warnings.0.tone', 'fail')
            ->assertJsonPath('props.warnings.0.action.kind', 'ask_time')
            ->assertJsonPath('props.warnings.0.action.url', route('filament.app.studio.access').'#extension');
    }

    public function test_dashboard_warns_in_the_last_two_weeks(): void
    {
        $this->actingAs($this->member('+5 days'));

        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.membership.state', 'ending')
            ->assertJsonPath('props.warnings.0.key', 'ending')
            ->assertJsonPath('props.warnings.0.tone', 'warn')
            ->assertJsonPath('props.warnings.0.params.days', 5);
    }

    public function test_a_waiting_request_for_more_time_is_shown_instead_of_asking_again(): void
    {
        $member = $this->member('+5 days');
        app(MemberRequests::class)->askForTime($member, null);
        $this->actingAs($member);

        $this->studio('/', 'MemberHome')
            ->assertJsonPath('props.membership.state', 'ending')
            ->assertJsonPath('props.membership.extensionPending', true)
            ->assertJsonPath('props.membership.canAskForTime', false)
            ->assertJsonPath('props.warnings.0.key', 'extension_pending')
            ->assertJsonPath('props.warnings.0.tone', 'info')
            ->assertJsonPath('props.warnings.0.action', null);
    }

    public function test_setup_to_finish_and_unavailable_servers_are_named(): void
    {
        $member = $this->member('+2 months', [AccountStatus::Active, AccountStatus::Pending, AccountStatus::Active]);
        MediaServer::where('name', 'Server 2')->update(['is_enabled' => false]);
        $this->actingAs($member);

        $warnings = collect($this->studio('/', 'MemberHome')->json('props.warnings'))->keyBy('key');
        $this->assertSame('Server 1', $warnings['setup']['params']['server']);
        $this->assertStringContainsString('#server-', $warnings['setup']['action']['url']);
        $this->assertSame('Server 2', $warnings['unavailable']['params']['server']);
        $this->assertSame('info', $warnings['unavailable']['tone']);
    }

    public function test_dashboard_hides_sections_without_integrations(): void
    {
        // Plex keeps no history Clubarr reads, and there is no Tautulli/Tracearr, Sonarr/Radarr or
        // recently added list: the deferred sections are empty, not invented.
        $this->server->forceFill(['type' => ServerType::Plex])->save();
        $this->actingAs($this->member());

        $this->studio('/', 'MemberHome', 'stats')->assertJsonPath('props.stats', null);
        $this->studio('/', 'MemberHome', 'upcoming')->assertJsonPath('props.upcoming', []);
        $this->studio('/', 'MemberHome', 'fresh')->assertJsonPath('props.fresh', []);
    }

    public function test_jellyfin_history_gives_real_numbers_even_when_they_are_zero(): void
    {
        Http::fake(['jf.local/*' => Http::response(['Items' => [], 'TotalRecordCount' => 0])]);
        $this->actingAs($this->member());

        $this->studio('/', 'MemberHome', 'stats')->assertJsonPath('props.stats.hours30', 0)->assertJsonPath('props.stats.plays30', 0);
    }

    public function test_upcoming_comes_from_the_calendars_with_posters_through_clubarr(): void
    {
        app(SiteSettings::class)->set(['radarr_url' => 'http://radarr.local', 'radarr_api_key' => 'rk']);
        Http::fake(['radarr.local/*' => Http::response([
            ['title' => 'Dune: Part Three', 'year' => 2026, 'digitalRelease' => now()->addDays(3)->toIso8601String(), 'hasFile' => false,
                'images' => [['coverType' => 'poster', 'remoteUrl' => 'https://image.tmdb.org/t/p/original/abcde12345.jpg']]],
        ])]);
        $this->actingAs($this->member());

        $this->studio('/', 'MemberHome', 'upcoming')
            ->assertJsonPath('props.upcoming.0.title', 'Dune: Part Three')
            ->assertJsonPath('props.upcoming.0.poster', route('filament.app.tmdb', ['file' => 'abcde12345.jpg']))
            ->assertJsonPath('props.upcoming.0.date', now()->addDays(3)->translatedFormat('j M'));
    }

    public function test_an_expired_member_gets_no_upcoming_or_new_titles(): void
    {
        app(SiteSettings::class)->set(['radarr_url' => 'http://radarr.local', 'radarr_api_key' => 'rk']);
        $this->actingAs($this->member('-1 day'));

        $this->studio('/', 'MemberHome', 'upcoming')->assertJsonPath('props.upcoming', []);
        Http::assertNothingSent();
    }

    public function test_dashboard_runs_a_fixed_number_of_queries(): void
    {
        $few = $this->homeQueries($this->member('+2 months', [AccountStatus::Active]));
        $many = $this->homeQueries($this->member('+2 months', array_fill(0, 5, AccountStatus::Active)));

        $this->assertSame(count($few), count($many), "queries grow with the number of servers:\n"
            .implode("\n", array_diff($many, $few))."\n-- only with one server:\n".implode("\n", array_diff($few, $many)));
    }

    /** @return list<string> the queries of the second home page visit (the first one fills caches), without bindings */
    private function homeQueries(User $member): array
    {
        // A new session per member: auth.session signs out a session whose user changes.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($member);
        $this->studio('/', 'MemberHome');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->studio('/', 'MemberHome');
        $queries = array_map(fn (array $query) => $query['query'], DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    }
}
