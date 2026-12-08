<?php

namespace Tests\Feature\Integrations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistInvitation;
use App\Services\InvitationMaker;
use App\Services\InvitationProblem;
use App\Services\Redeemer;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WaitlistTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $server;

    private Invitation $template;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'x']);
        $admin->is_admin = true;
        $admin->save();
        $this->server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k', 'capacity' => 1]);
        $this->template = new Invitation(['label' => 'template', 'access_days' => 30, 'max_streams' => 2]);
        $this->template->assignCode();
        $this->template->save();
        Library::create(['media_server_id' => $this->server->id, 'external_id' => 'lib1', 'name' => 'Films', 'kind' => 'movie']);
        $this->template->mediaServers()->attach($this->server->id, ['library_ids' => json_encode(['lib1'])]);
        app(SiteSettings::class)->set(['waitlist_template_id' => (string) $this->template->id, 'mail_enabled' => '1']);
    }

    private function seatTaken(): ServerAccount
    {
        $user = User::create(['name' => 'M', 'email' => 'm'.uniqid().'@example.com', 'password' => 'x']);

        return ServerAccount::create(['user_id' => $user->id, 'media_server_id' => $this->server->id, 'remote_id' => uniqid(), 'remote_username' => 'm', 'status' => AccountStatus::Active]);
    }

    public function test_a_full_server_refuses_invitations_and_points_to_the_waiting_list(): void
    {
        $this->seatTaken();
        $invitation = new Invitation(['max_uses' => 1]);
        $code = $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach($this->server->id);
        Http::fake();

        $this->studio('/join/'.$code, 'Join')->assertJsonPath('props.waitlistUrl', route('filament.app.waitlist'));
        $this->post('/join/'.$code, [
            'name' => 'Anna', 'email' => 'anna@example.com', 'username' => 'anna', 'password' => 'Anna-pass-123', 'password_confirmation' => 'Anna-pass-123',
        ])->assertSessionHasErrors('invitation');

        Http::assertNothingSent();
        $this->assertSame(0, $invitation->fresh()->uses);
    }

    public function test_the_first_in_line_is_invited_when_a_seat_frees_and_the_seat_is_held(): void
    {
        $taken = $this->seatTaken();
        $waitlist = app(Waitlist::class);
        $first = $waitlist->join('First', 'first@example.com');
        $waitlist->join('Second', 'second@example.com');

        $this->assertSame(0, $waitlist->tick(), 'full: nobody invited');
        $taken->delete();
        $this->assertSame(1, $waitlist->tick(), 'one seat: one invitation');
        $this->assertSame(0, $waitlist->tick(), 'the seat is held for the first');

        $first->refresh();
        $this->assertSame('invited', $first->status);
        $this->assertTrue($first->invitation->from_waitlist);
        $this->assertSame([1, 30, 2], [$first->invitation->max_uses, $first->invitation->access_days, $first->invitation->max_streams]);
        $this->assertSame(['lib1'], $first->invitation->load('mediaServers')->libraryIdsFor($first->invitation->mediaServers->first()));
        Notification::assertSentOnDemand(WaitlistInvitation::class);

        // Not used in 48 hours: it goes to the next.
        $this->travel(49)->hours();
        $this->assertSame(1, $waitlist->tick());
        $this->assertSame('expired', $first->fresh()->status);
        $this->assertSame('invited', WaitlistEntry::where('email', 'second@example.com')->value('status'));
    }

    public function test_overlapping_invitation_links_cannot_take_the_same_last_place(): void
    {
        $this->server->update(['type' => ServerType::Silo, 'url' => 'http://silo.local']);
        $maker = app(InvitationMaker::class);
        $pivot = [$this->server->id => ['library_ids' => null]];
        [$first] = $maker->create(['max_uses' => 1], $pivot, null);
        [$second, $secondCode] = $maker->create(['max_uses' => 1, 'expires_at' => now()->addHour()], $pivot, null);
        $secondData = ['name' => 'Second', 'email' => 'second@example.com', 'password' => 'Second-pass-123'];
        $redeem = app(Redeemer::class);
        $attempted = false;
        $waiting = app(Waitlist::class)->join('Waiting', 'wait@example.com');
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/invitations' => function () use ($redeem, $second, $secondData, &$attempted) {
                $attempted = true;
                try {
                    $redeem->redeem($second, null, $secondData, 'second', null, null);
                    $this->fail('A competing request must not reserve the place.');
                } catch (InvitationProblem $error) {
                    $this->assertStringContainsString('try again', $error->getMessage());
                }
                $this->assertSame(0, app(Waitlist::class)->tick());

                return Http::response(['invitation' => ['id' => 1], 'claim_url' => 'https://silo.local/claim/fixture']);
            },
        ]);
        $redeem->redeem($first, null, ['name' => 'First', 'email' => 'first@example.com', 'password' => 'First-pass-123'], 'first', null, null);
        $this->assertTrue($attempted);
        $this->assertSame(1, $this->server->seatsTaken());
        $this->assertSame('waiting', $waiting->fresh()->status);
        try {
            $redeem->redeem($second, null, $secondData, 'second', null, null);
            $this->fail('The last place has already been taken.');
        } catch (InvitationProblem $error) {
            $this->assertTrue($error->full);
        }
        $this->travel(2)->hours();
        $this->studio('/join/'.$secondCode, 'Join')->assertSee('expired');
        $this->assertSame(0, $second->fresh()->uses);
        Http::assertSentCount(1);
    }

    public function test_the_public_page_says_the_same_for_a_known_email_and_ignores_bots(): void
    {
        $this->post('/waitlist', ['name' => 'A', 'email' => 'a@example.com'])->assertRedirect('/waitlist');
        $this->post('/waitlist', ['name' => 'A', 'email' => 'A@example.com'])->assertRedirect('/waitlist');
        $this->post('/waitlist', ['name' => 'Bot', 'email' => 'bot@example.com', 'website' => 'http://spam'])->assertRedirect('/waitlist');
        $this->assertSame(['a@example.com'], WaitlistEntry::pluck('email')->all());
    }

    public function test_an_admin_can_make_one_manual_invitation_even_when_the_server_is_full(): void
    {
        $this->seatTaken();
        $entry = app(Waitlist::class)->join('Waiting member', 'wait@example.com');
        $url = '/admin/waitlist-entries';
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::where('is_admin', true)->sole());
        $this->studio($url, 'AdminAdmissions')->assertJsonPath('props.records.data.0.status', 'waiting');
        $this->from($url)->post($url.'/'.$entry->id.'/invite')->assertRedirect($url);
        $this->from($url)->post($url.'/'.$entry->id.'/invite')->assertRedirect($url);
        $this->assertSame('invited', $entry->fresh()->status);
        $this->assertSame(1, Invitation::where('from_waitlist', true)->count());
        Notification::assertSentOnDemandTimes(WaitlistInvitation::class, 1);
    }

    public function test_admins_can_turn_automatic_invitations_off_without_closing_the_waiting_list(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $waitlist = app(Waitlist::class);
        $entry = $waitlist->join('First', 'first@example.com');
        $this->actingAs(User::where('is_admin', true)->sole());
        $settingsUrl = '/admin/settings/waitlist';
        $values = ['waitlist_template_id' => $this->template->id];

        $this->post($settingsUrl, $values + ['waitlist_auto_invite' => false])->assertRedirect('/admin/settings?tab=waitlist');
        $this->assertSame(0, $waitlist->tick());
        $this->assertSame('waiting', $entry->fresh()->status);
        $this->assertTrue(Waitlist::enabled());
        $this->studio('/admin/waitlist-entries', 'AdminAdmissions')->assertJsonPath('props.waitingAutoInvite', false);
        Notification::assertNothingSent();

        $secondServer = MediaServer::create(['type' => ServerType::Emby, 'name' => 'Second server', 'url' => 'http://emby.local', 'api_key' => 'k', 'is_enabled' => false]);
        $this->template->mediaServers()->attach($secondServer->id);
        $this->post($settingsUrl, $values + ['waitlist_auto_invite' => true])->assertRedirect('/admin/settings?tab=waitlist');
        $this->assertSame(0, $waitlist->tick());
        $secondServer->update(['is_enabled' => true]);
        $this->assertSame(1, $waitlist->tick());
        $this->assertSame('invited', $entry->fresh()->status);
        $this->assertEqualsCanonicalizing([$this->server->id, $secondServer->id], $entry->fresh()->invitation->mediaServers->modelKeys());
    }

    public function test_the_page_is_gone_without_a_template(): void
    {
        app(SiteSettings::class)->set(['waitlist_template_id' => '']);
        $this->get('/waitlist')->assertNotFound();
    }

    public function test_a_full_server_does_not_hold_up_a_separate_queue_and_each_offer_uses_its_hold_time(): void
    {
        $this->seatTaken();
        $other = MediaServer::create(['type' => ServerType::Emby, 'name' => 'Other', 'url' => 'http://emby.local', 'api_key' => 'k', 'capacity' => 1]);
        $this->template->mediaServers()->attach($other->id);
        app(SiteSettings::class)->set(['waitlist_per_server' => '1', 'waitlist_hold_hours' => '24']);
        $this->post('/waitlist', ['name' => 'First', 'email' => 'first@example.com', 'servers' => [$this->server->id, $other->id]])
            ->assertRedirect('/waitlist');
        $this->assertSame(1, app(Waitlist::class)->tick());
        $this->assertSame('waiting', WaitlistEntry::where('media_server_id', $this->server->id)->sole()->status);
        $invitation = WaitlistEntry::where('media_server_id', $other->id)->sole()->invitation;
        $this->assertSame([$other->id], $invitation->mediaServers->modelKeys());
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $invitation->expires_at->timestamp, 2);
    }

    public function test_a_failed_email_releases_the_seat_and_an_admin_can_retry(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set(['admin_2fa_required' => '0', 'mail_enabled' => '0']);
        $entry = app(Waitlist::class)->join('First', 'first@example.com');
        $this->assertSame(0, app(Waitlist::class)->tick());
        $this->assertSame('waiting', $entry->fresh()->status);
        $this->assertNotNull($entry->fresh()->delivery_failed_at);
        $this->assertSame(0, Waitlist::held($this->server));
        $settings->set(['mail_enabled' => '1']);
        $this->actingAs(User::where('is_admin', true)->sole());
        $this->from('/admin/waitlist-entries')->post('/admin/waitlist-entries/'.$entry->id.'/invite')->assertRedirect('/admin/waitlist-entries');
        $this->assertSame('invited', $entry->fresh()->status);
        $this->assertNull($entry->fresh()->delivery_failed_at);
    }

    public function test_return_requires_a_signed_invitation_and_restores_the_reserved_server(): void
    {
        Http::fake(['jf.local/Users/*' => Http::response(['Id' => 'old', 'Policy' => ['IsAdministrator' => false]])]);
        app(SiteSettings::class)->set(['waitlist_return_mode' => 'priority']);
        $account = $this->seatTaken();
        $account->forceFill(['status' => AccountStatus::Disabled, 'inactive_paused_at' => now()])->save();
        $member = $account->user;
        $member->forceFill(['disabled_at' => now(), 'inactive_paused_at' => now()])->save();
        $this->post('/waitlist', ['name' => $member->name, 'email' => $member->email, 'returning' => true, 'servers' => [$this->server->id]])
            ->assertRedirect('/waitlist?return=1');
        $entry = WaitlistEntry::sole();
        $this->assertTrue($entry->priority);
        $this->assertSame(1, app(Waitlist::class)->tick());
        $entry->refresh();
        $this->post('/waitlist/return/'.$entry->id.'?invitation='.$entry->invitation_id)->assertForbidden();
        $url = URL::temporarySignedRoute('filament.app.waitlist.restore', $entry->invitation->expires_at, ['entry' => $entry->id, 'invitation' => $entry->invitation_id]);
        $this->studio($url, 'WaitlistReturn')->assertJsonPath('props.server', $this->server->name);
        $this->post($url)->assertRedirect('/login');
        $this->assertNull($member->fresh()->disabled_at);
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        $this->assertSame('joined', $entry->fresh()->status);
        $this->get($url)->assertNotFound();
    }
}
