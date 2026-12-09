<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Announcement;
use App\Models\Challenge;
use App\Models\ClubPost;
use App\Models\MediaServer;
use App\Models\MovieNight;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\Wish;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClubPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var list<User> */
    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        foreach (['Anna', 'Bo', 'Cai', 'Dee'] as $name) {
            $user = User::create(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'Member-pass-1']);
            ServerAccount::create(['user_id' => $user->id, 'media_server_id' => $server->id, 'remote_id' => 'r'.$user->id, 'remote_username' => $name, 'status' => AccountStatus::Active]);
            $this->members[] = $user;
        }
    }

    private function as(User $user): void
    {
        $this->actingAs($user)->flushSession();
    }

    public function test_community_tabs_preserve_old_routes_and_scope_events(): void
    {
        $other = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Private', 'url' => 'http://other.local', 'api_key' => 'k']);
        $night = MovieNight::create(['title' => 'Club movie', 'starts_at' => now()->addDay(), 'media_server_id' => MediaServer::where('name', 'Home')->sole()->id]);
        MovieNight::create(['title' => 'Other server movie', 'starts_at' => now()->addDay(), 'media_server_id' => $other->id]);
        $this->as($this->members[0]);
        $this->studio('/club?tab=events', 'MemberClub')
            ->assertJsonPath('props.communityTab', 'events')
            ->assertJsonCount(1, 'props.communityEvents.events')
            ->assertJsonPath('props.communityEvents.events.0.id', $night->id)
            ->assertDontSee('Other server movie');
        $this->post('/my-access/events/'.$night->id, ['coming' => true, 'community' => true])->assertRedirect('/club?tab=events');
        $this->studio('/club?tab=events', 'MemberClub')->assertJsonPath('props.communityEvents.events.0.coming', true);
        $this->studio('/wishes', 'MemberWishes')->assertJsonPath('props.site.portal.communityWishes', true);
        app(SiteSettings::class)->set(['portal_community_events' => '0', 'portal_community_wishes' => '0', 'portal_community_news' => '0']);
        $this->studio('/club?tab=events', 'MemberClub')->assertJsonPath('props.communityTab', 'activity')->assertJsonPath('props.communityEvents', null);
        $this->studio('/club?tab=news', 'MemberClub')->assertJsonPath('props.communityTab', 'activity');
        $this->studio('/wishes', 'MemberWishes')->assertJsonPath('props.site.portal.communityWishes', false);
    }

    public function test_club_explains_when_posts_are_disabled_and_exposes_admin_actions(): void
    {
        app(SiteSettings::class)->set(['club_posts' => '0']);
        $this->as($this->admin);
        $this->studio('/club', 'MemberClub')->assertJsonPath('props.postsEnabled', false)
            ->assertJsonPath('props.canWrite', false)
            ->assertJsonPath('props.adminLinks.3.url', route('filament.admin.studio.settings', ['tab' => 'members']));

        $this->as($this->members[0]);
        $this->studio('/club', 'MemberClub')->assertJsonPath('props.adminLinks', []);
    }

    public function test_members_post_comment_and_react_and_only_counts_are_shown(): void
    {
        [$anna, $bo] = $this->members;
        $this->as($anna);
        $this->post('/club/posts', ['body' => "Watch <script>alert(1)</script> Dune!\nTonight"])->assertRedirect('/club');
        $post = ClubPost::sole();

        $this->as($bo);
        $this->get('/club')->assertOk()->assertSee('Anna')->assertDontSee('<script>alert', false);
        $this->post('/club/posts/'.$post->id.'/comments', ['body' => 'Good tip'])->assertRedirect('/club');
        $this->post('/club/reactions/post/'.$post->id, ['emoji' => '🍿'])->assertRedirect('/club');
        $this->postJson('/club/reactions/post/'.$post->id, ['emoji' => '<b>'])->assertUnprocessable();
        $this->post('/club/reactions/nonsense/'.$post->id, ['emoji' => '👍'])->assertNotFound();
        $this->get('/club')->assertOk()->assertSee('Good tip');
        $this->delete('/club/posts/'.$post->id)->assertForbidden();
        $this->assertSame(1, DB::table('reactions')->count());

        $this->as($anna);
        $this->post('/club/reactions/post/'.$post->id, ['emoji' => '🍿'])->assertRedirect('/club');
        $this->assertSame(2, DB::table('reactions')->where('emoji', '🍿')->count());
        $this->post('/club/reactions/post/'.$post->id, ['emoji' => '🍿'])->assertRedirect('/club');
        $this->assertSame(1, DB::table('reactions')->count());

        $this->delete('/club/posts/'.$post->id)->assertRedirect('/club');
        $this->assertSame(0, ClubPost::count());
    }

    public function test_reports_hide_a_post_until_an_admin_keeps_it(): void
    {
        [$anna, $bo, $cai, $dee] = $this->members;
        $this->as($anna);
        $this->post('/club/posts', ['body' => 'Something rude'])->assertRedirect('/club');
        $post = ClubPost::sole();
        $this->post('/club/posts/'.$post->id.'/report')->assertForbidden();

        foreach ([$bo, $bo, $cai, $dee] as $reporter) {
            $this->as($reporter);
            $this->post('/club/posts/'.$post->id.'/report')->assertRedirect('/club');
        }
        $this->assertSame(3, $post->fresh()->reports); // Bo counted once
        $this->assertNotNull($post->fresh()->hidden_at);
        $this->get('/club')->assertOk()->assertDontSee('Something rude');

        $this->as($this->admin);
        $this->studio('/admin/club-posts?filter=reported', 'AdminCommunity')->assertJsonPath('props.records.data.0.reports', 3)
            ->assertJsonPath('props.navigationBadges.reports', 1);
        $this->from('/admin/club-posts')->post('/admin/club-posts/'.$post->id, ['keep' => true])->assertRedirect('/admin/club-posts');
        $this->assertSame([0, null], [$post->fresh()->reports, $post->fresh()->hidden_at]);
        $this->as($bo);
        $this->get('/club')->assertOk()->assertSee('Something rude');
        $this->post('/club/posts/'.$post->id.'/report')->assertRedirect('/club');
        $this->as($this->admin);
        $this->getJson('/admin/navigation/updates')->assertJsonPath('reports', 1);
        $this->from('/admin/club-posts')->post('/admin/club-posts/'.$post->id, ['keep' => false])->assertRedirect('/admin/club-posts');
        $this->getJson('/admin/navigation/updates')->assertJsonPath('reports', 0);
    }

    public function test_staff_can_plan_a_movie_night_and_manage_a_challenge(): void
    {
        $this->as($this->admin);
        $start = now()->addDays(2)->format('Y-m-d\TH:i');
        $this->from('/admin/movie-nights')->post('/admin/movie-nights', [
            'title' => 'Dune night', 'starts_at' => $start, 'media_server_id' => MediaServer::sole()->id,
        ])->assertRedirect('/admin/movie-nights');
        $night = MovieNight::sole();
        $this->from('/admin/movie-nights')->post('/admin/movie-nights/'.$night->id, [
            'title' => 'Dune with friends', 'starts_at' => $start,
        ])->assertRedirect('/admin/movie-nights');
        $this->studio('/admin/movie-nights', 'AdminCommunity')->assertJsonPath('props.records.data.0.title', 'Dune with friends');

        $this->from('/admin/challenges')->post('/admin/challenges', [
            'title' => 'Five films', 'starts_at' => $start, 'ends_at' => now()->addDays(8)->format('Y-m-d\TH:i'), 'target' => 5, 'metric' => 'movies',
        ])->assertRedirect('/admin/challenges');
        $challenge = Challenge::sole();
        $this->getJson('/admin/challenges/'.$challenge->id.'/results')->assertOk()->assertJsonPath('done', 0);
        $this->from('/admin/challenges')->delete('/admin/challenges/'.$challenge->id)->assertRedirect('/admin/challenges');
        $this->assertModelMissing($challenge);
    }

    public function test_paused_members_and_a_closed_club_only_read(): void
    {
        [$anna] = $this->members;
        ClubPost::create(['user_id' => $anna->id, 'body' => 'Hello club']);
        $anna->forceFill(['access_expires_at' => now()->subDay()])->save();
        $this->as($anna);
        $this->get('/club')->assertOk()->assertSee('Hello club');
        $this->post('/club/posts', ['body' => 'Blocked'])->assertForbidden();

        app(SiteSettings::class)->set(['club_posts' => '0']);
        $this->as($this->members[1]);
        $this->get('/club')->assertOk()->assertDontSee('Hello club');
        $this->post('/club/posts', ['body' => 'Blocked'])->assertForbidden();
    }

    public function test_the_feed_links_lets_you_vote_and_react_to_messages(): void
    {
        [$anna, $bo] = $this->members;
        $wish = Wish::create(['user_id' => $bo->id, 'title' => 'Severance', 'status' => 'open', 'votes' => 0]);
        $message = Announcement::create(['title' => 'Movie night Friday', 'body' => 'Bring snacks']);
        $message->forceFill(['sent_at' => now()])->save();

        $this->as($anna);
        $activity = $this->memberAccess(highlights: true)->json('props.highlights.activity');
        $this->assertContains(route('filament.app.studio.club').'#message-'.$message->id, array_column($activity, 'url'));
        $this->get('/club')->assertOk()->assertSee('Bring snacks');
        $this->post('/club/wishes/'.$wish->id.'/vote', ['on' => true])->assertRedirect('/club');
        $this->post('/club/reactions/message/'.$message->id, ['emoji' => '🎉'])->assertRedirect('/club');
        $this->assertSame(1, $wish->fresh()->votes);
        $this->assertTrue(DB::table('reactions')->where(['subject_type' => 'message', 'subject_id' => $message->id, 'user_id' => $anna->id])->exists());
    }
}
