<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\AccessEndingSoon;
use App\Notifications\MemberNote;
use App\Notifications\NewSignIn;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use App\Support\MemberNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Each member chooses, per kind of message, whether it comes by mail, Discord and/or push. */
class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        app(SiteSettings::class)->set(['mail_enabled' => '1', 'push_enabled' => '1',
            'discord_client_id' => '111', 'discord_client_secret' => 'secret', 'discord_bot_token' => 'bot-token']);
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->anna->forceFill(['access_expires_at' => now()->addMonth(), 'discord_id' => '444', 'discord_username' => 'anna_d'])->save();
        ServerAccount::create(['user_id' => $this->anna->id, 'media_server_id' => $server->id, 'remote_id' => 'a', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
        DB::table('push_subscriptions')->insert(['user_id' => $this->anna->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/x', 'endpoint_hash' => hash('sha256', 'x'), 'created_at' => now()]);
        Http::fake(['discord.com/*' => Http::response(['id' => '1'])]);
        Notification::fake();
    }

    private function discordMessages(): int
    {
        return count(Http::recorded(fn (Request $r) => str_contains($r->url(), '/messages')));
    }

    public function test_existing_member_defaults_after_upgrade(): void
    {
        $this->assertNull($this->anna->notification_preferences);
        foreach (MemberNotifications::EVENTS as $event) {
            foreach (MemberNotifications::CHANNELS as $channel) {
                $this->assertTrue(MemberNotifications::wants($this->anna, $event, $channel), "$event/$channel");
            }
        }

        MemberRequests::tell($this->anna, 'Hello', 'Text', 'requests');
        Notification::assertSentTo($this->anna, MemberNote::class);
        $this->assertSame(1, $this->discordMessages());
        $this->assertSame(1, DB::table('push_messages')->where('user_id', $this->anna->id)->count());
    }

    public function test_turning_off_discord_for_requests_skips_discord_only(): void
    {
        MemberNotifications::save($this->anna, ['requests' => ['discord' => false]]);

        MemberRequests::tell($this->anna->fresh(), 'Your wish came true', 'Text', 'requests');
        Notification::assertSentTo($this->anna, MemberNote::class);
        $this->assertSame(0, $this->discordMessages());
        $this->assertSame(1, DB::table('push_messages')->count());

        // Another kind still comes by Discord.
        MemberRequests::tell($this->anna->fresh(), 'Answer from support', 'Text', 'system');
        $this->assertSame(1, $this->discordMessages());
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.notifications_changed', 'actor_id' => $this->anna->id]);
    }

    public function test_everything_off_for_a_kind_sends_nothing(): void
    {
        MemberNotifications::save($this->anna, ['operations' => ['mail' => false, 'discord' => false, 'push' => false]]);

        MemberRequests::tell($this->anna->fresh(), 'Movie night soon', 'Text', 'operations');
        Notification::assertNothingSent();
        $this->assertSame(0, $this->discordMessages());
        $this->assertSame(0, DB::table('push_messages')->count());
    }

    public function test_unknown_events_and_channels_are_ignored_and_only_booleans_are_kept(): void
    {
        MemberNotifications::save($this->anna, ['nonsense' => ['mail' => false], 'requests' => ['fax' => false, 'mail' => 'no', 'push' => false]]);

        $this->assertSame(['requests' => ['push' => false]], $this->anna->fresh()->notification_preferences);
    }

    public function test_old_callers_without_a_kind_count_as_system_messages(): void
    {
        MemberNotifications::save($this->anna, ['system' => ['mail' => false]]);

        MemberRequests::tell($this->anna->fresh(), 'From the club', 'Text');
        Notification::assertNotSentTo($this->anna, MemberNote::class);
    }

    public function test_expiry_warnings_follow_the_membership_choice(): void
    {
        MemberNotifications::save($this->anna, ['membership' => ['mail' => false]]);
        $this->anna->forceFill(['access_expires_at' => now()->addDays(2)])->save();

        $this->artisan('clubarr:check-access')->assertSuccessful();
        Notification::assertNotSentTo($this->anna, AccessEndingSoon::class);
        $this->assertSame(1, $this->discordMessages());
        $this->assertNotNull($this->anna->fresh()->expiry_warned_at);
    }

    public function test_expiry_warning_reaches_a_member_who_only_wants_push(): void
    {
        MemberNotifications::save($this->anna, ['membership' => ['mail' => false, 'discord' => false]]);
        $this->anna->forceFill(['access_expires_at' => now()->addDays(2)])->save();

        $this->artisan('clubarr:check-access')->assertSuccessful();
        Notification::assertNotSentTo($this->anna, AccessEndingSoon::class);
        $this->assertSame(0, $this->discordMessages());
        $this->assertSame(1, DB::table('push_messages')->where('user_id', $this->anna->id)->count());
    }

    public function test_messages_are_written_in_the_members_own_language(): void
    {
        app(SiteSettings::class)->set(['locale' => 'en']);
        $this->anna->forceFill(['locale' => 'da'])->save();

        MemberRequests::tell($this->anna->fresh(), fn () => __('Your access is extended'), fn () => __('Your access is paused'), MemberNotifications::MEMBERSHIP);
        $danish = json_decode((string) file_get_contents(lang_path('da.json')), true);
        $push = DB::table('push_messages')->where('user_id', $this->anna->id)->first();
        $this->assertSame($danish['Your access is extended'], $push->title);
        $this->assertSame($danish['Your access is paused'], $push->body);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_security_mails_ignore_preferences(): void
    {
        MemberNotifications::save($this->anna, array_fill_keys(MemberNotifications::EVENTS, ['mail' => false, 'discord' => false, 'push' => false]));
        $this->assertNotContains('security', MemberNotifications::EVENTS);

        $this->anna->notify(new NewSignIn('Firefox on Linux', '203.0.113.9', now()));
        Notification::assertSentTo($this->anna, NewSignIn::class);
    }

    public function test_only_channels_set_up_for_the_site_and_the_member_are_offered(): void
    {
        $this->assertSame(['mail', 'discord', 'push'], MemberNotifications::availableChannels($this->anna));

        app(SiteSettings::class)->set(['mail_enabled' => '0', 'push_enabled' => '0']);
        $this->anna->forceFill(['discord_id' => null])->save();
        $this->assertSame([], MemberNotifications::availableChannels($this->anna->fresh()));
        // Discord is set up for the site but not linked: offered as something to link, not as a channel.
        $this->assertTrue(MemberNotifications::discordLinkable($this->anna->fresh()));

        app(SiteSettings::class)->set(['discord_bot_token' => '']);
        $this->assertFalse(MemberNotifications::discordLinkable($this->anna->fresh()));
    }

    public function test_member_saves_only_own_preferences(): void
    {
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $bob->forceFill(['access_expires_at' => now()->addMonth()])->save();
        $this->actingAs($this->anna);

        $this->studio('/profile', 'MemberProfile')
            ->assertJsonPath('props.notifications.channels', ['mail', 'discord', 'push'])
            ->assertJsonPath('props.notifications.matrix.requests.discord', true)
            ->assertJsonPath('props.notifications.save', route('filament.app.profile.notifications'));

        $this->post('/profile/notifications', ['preferences' => ['requests' => ['discord' => false]], 'user_id' => $bob->id])
            ->assertRedirect();
        $this->assertSame(['requests' => ['discord' => false]], $this->anna->fresh()->notification_preferences);
        $this->assertNull($bob->fresh()->notification_preferences);
    }

    public function test_invalid_payload_is_rejected(): void
    {
        $this->actingAs($this->anna);

        $this->post('/profile/notifications', ['preferences' => 'all off'])->assertSessionHasErrors('preferences');
        $this->post('/profile/notifications', ['preferences' => ['requests' => 'off']])->assertSessionHasErrors('preferences.requests');
        $this->assertNull($this->anna->fresh()->notification_preferences);
    }

    public function test_member_inbox_is_private_and_read_state_is_actor_scoped(): void
    {
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        MemberRequests::tell($this->anna, 'My note', 'Private text', 'requests');
        MemberRequests::tell($bob, 'Other note', 'Other private text', 'requests');
        $page = $this->actingAs($this->anna)->studio('/profile', 'MemberProfile')
            ->assertJsonPath('props.notifications.inbox.0.title', 'My note')
            ->assertJsonPath('props.notifications.unread', 1)
            ->assertJsonCount(1, 'props.notifications.inbox');
        $this->assertStringNotContainsString('Other private text', $page->getContent());
        $id = $page->json('props.notifications.inbox.0.id');
        $other = DB::table('member_notices')->where('user_id', $bob->id)->value('id');
        $this->post('/profile/notifications/read', ['id' => $other])->assertNotFound();
        $this->post('/profile/notifications/read', ['id' => $id])->assertRedirect();
        $this->assertDatabaseHas('member_notices', ['id' => $other, 'read_at' => null]);
        $this->studio('/profile', 'MemberProfile')->assertJsonPath('props.notifications.unread', 0);
        MemberNotifications::save($this->anna->fresh(), ['requests' => ['in_app' => false]]);
        MemberRequests::tell($this->anna->fresh(), 'Not in inbox', 'Text', 'requests');
        $this->assertSame(1, DB::table('member_notices')->where('user_id', $this->anna->id)->count());
    }
}
