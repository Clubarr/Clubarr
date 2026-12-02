<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Filament\Admin\Resources\ClubPosts\Pages\ListClubPosts;
use App\Filament\App\Pages\Club;
use App\Filament\App\Pages\MyAccess;
use App\Models\Announcement;
use App\Models\ClubPost;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\Wish;
use App\Services\SiteSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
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

    private function as(User $user, string $panel = 'app'): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel($panel);
    }

    public function test_members_post_comment_and_react_and_only_counts_are_shown(): void
    {
        [$anna, $bo] = $this->members;
        $this->as($anna);
        Livewire::test(Club::class)->callAction('write', ['body' => "Watch <script>alert(1)</script> Dune!\nTonight"]);
        $post = ClubPost::sole();

        $this->as($bo);
        Livewire::test(Club::class)
            ->assertSee('Anna')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert', false)
            ->callAction(TestAction::make('comment')->arguments(['post' => $post->id]), ['body' => 'Good tip'])
            ->call('react', 'post', $post->id, '🍿')
            ->call('react', 'post', $post->id, '<b>') // not one of the emojis
            ->call('react', 'nonsense', $post->id, '👍')
            ->assertSee('Good tip')
            ->assertDontSeeHtml("deletePost', JSON.parse('{\\u0022post\\u0022:".$post->id."}')")
            ->assertActionHidden(TestAction::make('deletePost')->arguments(['post' => $post->id])); // not hers to delete
        $this->assertSame(1, DB::table('reactions')->count());

        $this->as($anna);
        Livewire::test(Club::class)->assertSeeHtml('aria-pressed="false"')->call('react', 'post', $post->id, '🍿');
        $this->assertSame(2, DB::table('reactions')->where('emoji', '🍿')->count());
        Livewire::test(Club::class)->call('react', 'post', $post->id, '🍿'); // again: taken back
        $this->assertSame(1, DB::table('reactions')->count());

        Livewire::test(Club::class)->callAction(TestAction::make('deletePost')->arguments(['post' => $post->id]));
        $this->assertSame(0, ClubPost::count()); // and its comment with it
    }

    public function test_reports_hide_a_post_until_an_admin_keeps_it(): void
    {
        [$anna, $bo, $cai, $dee] = $this->members;
        $this->as($anna);
        Livewire::test(Club::class)->callAction('write', ['body' => 'Something rude'])
            ->assertActionHidden(TestAction::make('report')->arguments(['post' => ClubPost::sole()->id])); // not your own
        $post = ClubPost::sole();

        foreach ([$bo, $bo, $cai, $dee] as $reporter) {
            $this->as($reporter);
            Livewire::test(Club::class)->callAction(TestAction::make('report')->arguments(['post' => $post->id]));
        }
        $this->assertSame(3, $post->fresh()->reports); // Bo counted once
        $this->assertNotNull($post->fresh()->hidden_at);
        Livewire::test(Club::class)->assertDontSee('Something rude');

        $this->as($this->admin, 'admin');
        Livewire::test(ListClubPosts::class)->assertCanSeeTableRecords([$post])->callAction(TestAction::make('keep')->table($post));
        $this->assertSame([0, null], [$post->fresh()->reports, $post->fresh()->hidden_at]);
        $this->as($bo);
        Livewire::test(Club::class)->assertSee('Something rude');
    }

    public function test_paused_members_and_a_closed_club_only_read(): void
    {
        [$anna] = $this->members;
        ClubPost::create(['user_id' => $anna->id, 'body' => 'Hello club']);
        $anna->forceFill(['access_expires_at' => now()->subDay()])->save();
        $this->as($anna);
        Livewire::test(Club::class)->assertSee('Hello club')->assertActionHidden('write');

        app(SiteSettings::class)->set(['club_posts' => '0']);
        $this->as($this->members[1]);
        Livewire::test(Club::class)->assertDontSee('Hello club')->assertActionHidden('write');
    }

    public function test_the_feed_links_lets_you_vote_and_react_to_messages(): void
    {
        [$anna, $bo] = $this->members;
        $wish = Wish::create(['user_id' => $bo->id, 'title' => 'Severance', 'status' => 'open', 'votes' => 0]);
        $message = Announcement::create(['title' => 'Movie night Friday', 'body' => 'Bring snacks']);
        $message->forceFill(['sent_at' => now()])->save();

        $this->as($anna);
        Livewire::test(MyAccess::class)->assertSeeHtml('href="'.e(Club::getUrl(panel: 'app')).'#message-'.$message->id.'"')->assertSee('Open the club');
        Livewire::test(Club::class)->assertSee('Bring snacks')
            ->call('vote', $wish->id)
            ->call('react', 'message', $message->id, '🎉');
        $this->assertSame(1, $wish->fresh()->votes);
        $this->assertTrue(DB::table('reactions')->where(['subject_type' => 'message', 'subject_id' => $message->id, 'user_id' => $anna->id])->exists());
    }
}
