<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\ExtensionRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\MemberNote;
use App\Notifications\WeeklyNew;
use App\Services\SiteSettings;
use App\Services\Tickets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MemberRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $anna;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-123']);
        $this->anna->forceFill(['access_expires_at' => now()->addDays(5)])->save();
        ServerAccount::create(['user_id' => $this->anna->id, 'media_server_id' => $this->server->id, 'remote_id' => 'a1', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
    }

    private function asMember(): void
    {
        $this->actingAs($this->anna)->flushSession();
    }

    private function asAdmin(): void
    {
        $this->actingAs($this->admin)->flushSession();
    }

    public function test_a_member_asks_for_more_time_once_and_an_admin_approves(): void
    {
        Notification::fake();
        $this->asMember();
        $this->post('/my-access/extension', ['note' => 'Please!'])->assertRedirect('/my-access');
        $this->memberAccess()->assertJsonPath('props.extensionUrl', null)->assertJsonPath('props.extensionPending', true); // one at a time

        $this->asAdmin();
        $request = ExtensionRequest::sole();
        $url = '/admin/extension-requests';
        $this->studio($url, 'AdminDecisions')->assertJsonPath('props.records.data.0.note', 'Please!');
        $this->from($url)->post($url.'/'.$request->id, ['decision' => 'approved', 'days' => 30])->assertRedirect($url);
        // Returning to a stale review must not grant the extension twice.
        $this->from($url)->post($url.'/'.$request->id, ['decision' => 'approved', 'days' => 30])->assertRedirect($url);

        $this->assertTrue($this->anna->fresh()->access_expires_at->between(now()->addDays(34), now()->addDays(36)));
        Notification::assertSentTo($this->anna, MemberNote::class);
    }

    public function test_a_ticket_goes_back_and_forth_and_is_shown_to_the_member_only(): void
    {
        Notification::fake();
        Queue::fake();
        $other = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Not hers', 'url' => 'http://x.local', 'api_key' => 'k']);
        $this->asMember();
        $this->post('/help', ['category' => 'playback', 'server' => $other->id, 'subject' => 'x', 'body' => 'y'])->assertSessionHasErrors(['server']);
        $this->assertNull(app(Tickets::class)->open($this->anna, 'playback', 'x', 'y', $other->id)->media_server_id); // not one of her servers
        Ticket::query()->delete();
        $this->post('/help', ['category' => 'playback', 'server' => $this->server->id, 'subject' => 'Dune won\'t play', 'body' => 'Spinner forever']);
        $ticket = Ticket::sole();
        $this->assertSame([$this->server->id, 'open'], [$ticket->media_server_id, $ticket->status]);

        $this->asAdmin();
        $url = '/admin/tickets/'.$ticket->id;
        $this->getJson('/admin/navigation/updates')->assertOk()->assertJsonPath('tickets', 1)
            ->assertJsonPath('ticketsLink', url($url));
        $this->studio('/admin/tickets?status=unread', 'AdminTickets')->assertJsonPath('props.tickets.data.0.id', $ticket->id)
            ->assertJsonPath('props.tickets.data.0.unread', 1);
        $this->studio($url, 'AdminTicket')->assertJsonPath('props.messages.data.0.body', 'Spinner forever')
            ->assertJsonPath('props.navigationBadges.tickets', 0);
        $otherAdmin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($otherAdmin)->flushSession()->getJson('/admin/navigation/updates')->assertOk()->assertJsonPath('tickets', 1);
        $this->asAdmin();
        $this->from($url)->patch($url, ['category' => 'playback', 'priority' => 'high', 'assigned_to' => $this->anna->id])
            ->assertSessionHasErrors('assigned_to');
        $this->patch($url, ['category' => 'playback', 'priority' => 'high'])->assertRedirect($url);
        $this->assertSame('high', $ticket->fresh()->priority);
        $this->post($url.'/reply', ['body' => 'Fixed it, try again'])->assertRedirect($url);
        Notification::assertSentTo($this->anna, MemberNote::class);
        $this->assertSame(['answered', $this->admin->id], [$ticket->fresh()->status, $ticket->fresh()->assigned_to]);
        $this->post($url.'/state', ['close' => true])->assertRedirect($url);
        $this->assertSame('closed', $ticket->fresh()->status);
        $this->post($url.'/state', ['close' => false])->assertRedirect($url);
        $this->assertSame('open', $ticket->fresh()->status);

        $this->asMember();
        $help = $this->studio('/help?ticket='.$ticket->id, 'MemberHelp')->assertJsonPath('props.focusedTicket', $ticket->id)
            ->assertJsonPath('props.navigationBadges.helpLink', url('/help?ticket='.$ticket->id))
            ->assertJsonPath('props.tickets.0.messages.1.body', 'Fixed it, try again')
            ->assertJsonPath('props.tickets.0.unread', 1)->assertJsonPath('props.navigationBadges.help', 1);
        $read = '/help/'.$ticket->id.'/read';
        $first = $help->json('props.tickets.0.messages.0.id');
        $latest = $help->json('props.tickets.0.latestMessage');
        $this->from('/help')->post($read, ['through' => $first])->assertRedirect('/help');
        $this->getJson('/navigation/updates')->assertJsonPath('help', 1)->assertJsonMissingPath('tickets');
        $this->post($read, ['through' => $latest])->assertRedirect('/help');
        $this->post($read, ['through' => $first])->assertRedirect('/help');
        $this->getJson('/navigation/updates')->assertJsonPath('help', 0);
        $this->post("/help/{$ticket->id}/reply", ['body' => 'Works now, thanks'])->assertRedirect('/help');
        $this->assertSame(['open', 3], [$ticket->fresh()->status, $ticket->messages()->count()]);

        $bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'x']);
        $this->actingAs($bo)->flushSession();
        $this->studio('/help?ticket='.$ticket->id, 'MemberHelp')->assertJsonCount(0, 'props.tickets');
        $this->post($read, ['through' => $latest])->assertNotFound();
        $this->post("/help/{$ticket->id}/reply", ['body' => 'Not mine'])->assertNotFound();
        $this->assertSame(3, $ticket->messages()->count());
    }

    public function test_a_member_can_delete_their_account_with_their_password(): void
    {
        Http::fake([
            'jf.local/Users/a1' => Http::sequence()->push(['Id' => 'a1', 'Policy' => ['IsAdministrator' => false]])->push(null, 204),
        ]);
        $this->asMember();
        $this->post('/profile/actions/delete', ['password' => 'wrong'])->assertSessionHasErrors(['password']);
        $this->assertNotNull($this->anna->fresh());

        $this->post('/profile/actions/delete', ['password' => 'Anna-pass-123'])->assertRedirect('/login');
        $this->assertNull(User::find($this->anna->id));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE');
    }

    public function test_the_weekly_mail_goes_only_to_those_who_want_it_and_only_with_news(): void
    {
        Notification::fake();
        $this->anna->forceFill(['digest' => true, 'digest_sent_at' => now()->subWeek()])->save();
        Cache::put('clubarr:recent:'.$this->server->id.':'.md5((string) json_encode(null)), [
            ['ref' => 'm1', 'title' => 'Dune', 'year' => 2021, 'added' => now()->subDay()->getTimestamp()],
            ['ref' => 'm2', 'title' => 'Old one', 'year' => 1999, 'added' => now()->subWeeks(3)->getTimestamp()],
        ], 3600);

        Artisan::call('clubarr:weekly-new');
        Artisan::call('clubarr:weekly-new'); // nothing new since: no second mail

        Notification::assertSentToTimes($this->anna, WeeklyNew::class, 1);
    }
}
