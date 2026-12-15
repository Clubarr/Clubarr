<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\DiscordSync;
use App\Services\InvitationProblem;
use App\Services\Redeemer;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class JoinTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $jellyfin;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'x']);
        $admin->is_admin = true;
        $admin->save();
        $this->jellyfin = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
    }

    private function fakeJellyfin(): void
    {
        Http::fake([
            'jf.local/Users/New' => Http::response(['Id' => 'new1', 'Name' => 'anna']),
            'jf.local/Users/new1' => Http::response(['Id' => 'new1', 'Policy' => []]),
            'jf.local/Users/new1/Policy' => Http::response(null, 204),
        ]);
    }

    private function invitation(array $attributes = []): array
    {
        $invitation = new Invitation($attributes + ['max_uses' => 1, 'access_days' => 30]);
        $code = $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach($this->jellyfin->id, ['library_ids' => json_encode(['lib1'])]);

        return [$invitation, $code];
    }

    private function join(string $code, array $form = [])
    {
        return $this->post('/join/'.$code, $form + [
            'name' => 'Anna', 'email' => 'anna@example.com', 'username' => 'anna', 'password' => 'Anna-pass-123', 'password_confirmation' => 'Anna-pass-123',
        ]);
    }

    public function test_redeeming_makes_the_account_and_the_server_user(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation();

        $this->join($code)->assertSessionHasNoErrors()->assertRedirect(route('filament.app.studio.start', ['invitation' => $invitation->id]));

        $user = User::where('email', 'anna@example.com')->sole();
        $this->assertFalse($user->is_admin);
        $this->assertTrue($user->access_expires_at->between(now()->addDays(29), now()->addDays(31)));
        $account = ServerAccount::sole();
        $this->assertSame(['new1', 'anna', AccountStatus::Active, ['lib1']], [$account->remote_id, $account->remote_username, $account->status, $account->library_ids]);
        $this->assertSame(1, $invitation->fresh()->uses);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Policy') && $r['EnabledFolders'] === ['lib1']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_invitations_limits_go_to_the_member_and_the_more_generous_one_stays(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation(['max_streams' => 2, 'request_limit' => 5, 'max_uses' => 5]);
        $this->join($code);
        $user = User::where('email', 'anna@example.com')->sole();
        $this->assertSame([2, 5], [$user->max_streams, $user->request_limit]);

        // A second invitation with lower limits does not lower them; "none" lifts them.
        $second = new Invitation(['max_uses' => 1, 'max_streams' => 1, 'request_limit' => null]);
        $secondCode = $second->assignCode();
        $second->save();
        $other = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Second', 'url' => 'http://jf2.local', 'api_key' => 'k']);
        $second->mediaServers()->attach($other->id);
        Http::fake(['jf2.local/Users/New' => Http::response(['Id' => 'n2']), 'jf2.local/Users/n2' => Http::response(['Id' => 'n2', 'Policy' => []]), 'jf2.local/Users/n2/Policy' => Http::response(null, 204)]);
        $this->actingAs($user);
        $this->post('/join/'.$secondCode, ['username' => 'anna', 'password' => 'Anna-pass-123', 'password_confirmation' => 'Anna-pass-123']);

        $this->assertSame([2, null], [$user->fresh()->max_streams, $user->fresh()->request_limit]);
    }

    public function test_existing_invitation_redemption_preserves_longer_or_unlimited_global_access(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->fakeJellyfin();
        [$first] = $this->invitation(['access_days' => 60]);
        $member = app(Redeemer::class)->redeem($first, null, ['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-123'], 'anna', 'Anna-pass-123', null);
        $this->assertTrue($member->access_expires_at->equalTo(now()->addDays(60)));

        foreach ([7, null, 30] as $index => $days) {
            $host = 'renew'.$index.'.local';
            $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => $host, 'url' => 'http://'.$host, 'api_key' => 'k']);
            $next = new Invitation(['max_uses' => 1, 'access_days' => $days]);
            $next->assignCode();
            $next->save();
            $next->mediaServers()->attach($server->id);
            Http::fake([
                $host.'/Users/New' => Http::response(['Id' => 'new1', 'Name' => 'anna']),
                $host.'/Users/new1' => Http::response(['Id' => 'new1', 'Policy' => []]),
                $host.'/Users/new1/Policy' => Http::response(null, 204),
            ]);
            $member = app(Redeemer::class)->redeem($next, $member, null, 'anna', 'Anna-pass-123', null);
            if ($index === 0) {
                $this->assertTrue($member->access_expires_at->equalTo(now()->addDays(60)));
            } else {
                $this->assertNull($member->access_expires_at);
            }
            $this->assertSame(1, $next->fresh()->uses);
        }

        $this->assertSame(4, $member->serverAccounts()->where('status', AccountStatus::Active)->count());
    }

    public function test_stale_access_settings_are_rejected_before_provisioning(): void
    {
        Http::fake();
        [$invitation] = $this->invitation();
        $invitation->load('mediaServers');
        Invitation::whereKey($invitation->id)->update(['access_days' => 1]);
        try {
            app(Redeemer::class)->redeem($invitation, null, ['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-123'], 'anna', 'Anna-pass-123', null);
            $this->fail('The stale invitation must be refused.');
        } catch (InvitationProblem) {
            $this->assertSame(0, $invitation->fresh()->uses);
            Http::assertNothingSent();
        }
    }

    public function test_changed_library_scope_is_rejected_before_provisioning(): void
    {
        Http::fake();
        [$invitation] = $this->invitation();
        $invitation->load('mediaServers');
        $invitation->mediaServers()->updateExistingPivot($this->jellyfin->id, ['library_ids' => null]);
        try {
            app(Redeemer::class)->redeem($invitation, null, ['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-123'], 'anna', 'Anna-pass-123', null);
            $this->fail('Changed library scope must be refused.');
        } catch (InvitationProblem) {
            $this->assertSame(0, $invitation->fresh()->uses);
            Http::assertNothingSent();
        }
    }

    public function test_followup_failure_does_not_repeat_a_committed_redemption(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation();
        $this->mock(DiscordSync::class, fn ($mock) => $mock->shouldReceive('sync')->andThrow(new RuntimeException('private failure details')));
        $this->join($code)->assertSessionHasNoErrors()->assertRedirect(route('filament.app.studio.start', ['invitation' => $invitation->id]));

        $this->assertSame(1, $invitation->fresh()->uses);
        $this->assertSame(1, ServerAccount::count());
        $this->assertAuthenticatedAs(User::where('email', 'anna@example.com')->sole());
        $failure = AuditLog::query()->where('action', 'invitation.followup_failed')->sole();
        $this->assertSame('discord', $failure->meta['step']);
        $this->assertStringNotContainsString('private failure details', json_encode($failure->meta));
    }

    public function test_a_used_up_invitation_cannot_be_used_again(): void
    {
        $this->fakeJellyfin();
        [, $code] = $this->invitation();
        $this->join($code);
        auth()->logout();

        $this->join($code, ['email' => 'other@example.com', 'username' => 'other']);
        $this->assertSame(1, User::members()->count());
        $this->assertSame(1, ServerAccount::count());
    }

    public function test_wrong_withdrawn_and_expired_codes_are_refused(): void
    {
        [, $withdrawn] = $this->invitation(['label' => 'w']);
        Invitation::where('label', 'w')->update(['revoked_at' => now()]);
        [, $expired] = $this->invitation(['label' => 'e', 'expires_at' => now()->subMinute()]);

        foreach (['WRONG-CODE-12345', $withdrawn, $expired] as $code) {
            $this->studio('/join/'.$code, 'Join')->assertJsonPath('props.invitation', null);
        }
    }

    public function test_celebration_is_only_offered_for_a_valid_invitation_and_does_not_consume_it(): void
    {
        app(SiteSettings::class)->set(['invite_celebration' => '1']);
        [$invitation, $code] = $this->invitation();

        $this->studio('/join/'.$code, 'Join')->assertJsonPath('props.celebration.intensity', 'extreme');
        $this->assertSame(0, $invitation->fresh()->uses);
        $this->studio('/join/WRONG-CODE-12345', 'Join')->assertJsonPath('props.celebration', null);

        app(SiteSettings::class)->set(['invite_celebration' => '0']);
        $this->studio('/join/'.$code, 'Join')->assertJsonPath('props.celebration', null);
    }

    public function test_the_invitation_id_cannot_be_changed_from_the_browser(): void
    {
        $this->invitation();
        $this->post('/join/WRONG-CODE-12345', ['invitationId' => Invitation::sole()->id])->assertNotFound();
        $this->assertSame(0, Invitation::sole()->uses);
    }

    public function test_a_failing_server_gives_the_use_back(): void
    {
        Http::fake(['jf.local/*' => Http::response('down', 500)]);
        [$invitation, $code] = $this->invitation();

        $this->join($code)->assertSessionHasErrors('invitation');

        $this->assertSame(0, $invitation->fresh()->uses);
        $this->assertSame(0, User::members()->count());
    }

    public function test_failed_cleanup_is_recorded_without_exposing_provider_response(): void
    {
        $other = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Other', 'url' => 'http://other.local', 'api_key' => 'other-key']);
        [$invitation, $code] = $this->invitation();
        $invitation->mediaServers()->attach($other->id);
        Http::fake([
            'jf.local/Users' => Http::response([]),
            'jf.local/Users/New' => Http::response(['Id' => 'new1', 'Name' => 'anna']),
            'jf.local/Users/new1/Policy' => Http::response(null, 204),
            'jf.local/Users/new1' => fn (Request $request) => $request->method() === 'DELETE'
                ? Http::response('private failure details', 500)
                : Http::response(['Id' => 'new1', 'Policy' => []]),
            'other.local/*' => Http::response('down', 500),
        ]);

        $this->join($code)->assertSessionHasErrors('invitation');
        $this->assertSame(0, $invitation->fresh()->uses);
        $this->assertSame(0, ServerAccount::count());
        $this->assertSame(0, User::members()->count());
        $failure = AuditLog::query()->where('action', 'invitation.rollback_incomplete')->sole();
        $this->assertSame($this->jellyfin->id, $failure->meta['server_id']);
        $this->assertSame('delete_failed', $failure->meta['reason']);
        $this->assertStringNotContainsString('private failure details', json_encode($failure->meta));
    }

    public function test_a_taken_user_name_is_a_form_error(): void
    {
        Http::fake(['jf.local/Users/New' => Http::response('User with name anna already exists', 400)]);
        [$invitation, $code] = $this->invitation();

        $this->join($code)->assertSessionHasErrors('username');
        $this->assertSame(0, $invitation->fresh()->uses);
    }

    public function test_an_existing_email_must_sign_in_first(): void
    {
        $this->fakeJellyfin();
        [, $code] = $this->invitation();
        $this->join($code, ['email' => 'admin@example.com'])->assertSessionHasErrors('email');
    }

    public function test_seerr_only_when_the_invitation_gives_it(): void
    {
        app(SiteSettings::class)->set(['seerr_url' => 'http://seerr.local', 'seerr_api_key' => 'sk']);
        $this->fakeJellyfin();
        [, $code] = $this->invitation();

        $this->join($code)->assertSessionHasNoErrors();

        $this->assertFalse(User::where('email', 'anna@example.com')->sole()->seerr_access);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'seerr.local'));
    }
}
