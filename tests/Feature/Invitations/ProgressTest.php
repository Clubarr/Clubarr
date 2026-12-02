<?php

namespace Tests\Feature\Invitations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Filament\Admin\Resources\Invitations\Pages\ListInvitations;
use App\Filament\App\Pages\Join;
use App\Models\Invitation;
use App\Models\InvitationProgress as Progress;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Notifications\MemberNote;
use App\Services\Checks;
use App\Services\InvitationProgress;
use App\Services\SiteSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MediaServer $jellyfin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->jellyfin = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        Filament::setCurrentPanel('app');
    }

    /** @return array{0: Invitation, 1: string} */
    private function invitation(?MediaServer $server = null): array
    {
        $invitation = new Invitation(['max_uses' => 5]);
        $code = $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach(($server ?? $this->jellyfin)->id);

        return [$invitation, $code];
    }

    private function fakeJellyfin(): void
    {
        Http::fake([
            'jf.local/Users/New' => Http::response(['Id' => 'new1', 'Name' => 'anna']),
            'jf.local/Users/new1' => Http::response(['Id' => 'new1', 'Policy' => []]),
            'jf.local/Users/new1/Policy' => Http::response(null, 204),
            'jf.local/Users' => Http::response([['Id' => 'new1', 'Name' => 'anna', 'Policy' => []]]),
        ]);
    }

    public function test_a_signed_in_admin_is_asked_first_and_can_join_as_someone_new(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation();
        $this->actingAs($this->admin);

        $page = Livewire::test(Join::class, ['code' => $code])
            ->assertSee('You are signed in as Admin')->assertSee('Sign out and join as someone new')->assertDontSee('Add to my account');
        $page->call('join');
        $this->assertSame(0, $invitation->fresh()->uses); // not on the admin's account without asking

        $here = $page->get('here');
        $this->assertStringContainsString($code, (string) $here);
        $page->callAction('signOutAndJoin')->assertRedirect($here);
        $this->assertGuest();

        $this->actingAs($this->admin);
        Livewire::test(Join::class, ['code' => $code])->callAction('useMyAccount')->assertRedirect(route('filament.app.join', ['code' => $code]));
        Livewire::test(Join::class, ['code' => $code])
            ->assertSee('Signed in as Admin (admin@example.com): the access is added to this account.')
            ->fillForm(['username' => 'adminuser', 'password' => 'Admin-pass-1234', 'password_confirmation' => 'Admin-pass-1234'])->call('join');
        $this->assertSame(1, $invitation->fresh()->uses);
        $row = Progress::where('invitation_id', $invitation->id)->whereNotNull('account_at')->sole();
        $this->assertTrue($row->own_account);
        $this->assertSame($this->admin->id, $row->user_id);
    }

    public function test_each_step_is_seen_and_who_used_it(): void
    {
        $this->fakeJellyfin();
        [$invitation, $code] = $this->invitation();

        $page = Livewire::test(Join::class, ['code' => $code]);
        $row = Progress::sole();
        $this->assertSame(['opened', null], [app(InvitationProgress::class)->state($row)['step'], $row->user_id]);
        Livewire::test(Join::class, ['code' => $code]); // the same visitor again: still one
        $this->assertSame(1, Progress::count());

        $page->fillForm(['name' => 'Anna', 'email' => 'anna@example.com', 'username' => 'anna', 'password' => 'Anna-pass-123', 'password_confirmation' => 'Anna-pass-123'])->call('join');
        $row->refresh();
        $anna = User::where('email', 'anna@example.com')->sole();
        $this->assertSame([$anna->id, false, 'done'], [$row->user_id, $row->own_account, app(InvitationProgress::class)->state($row)['step']]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
        Livewire::test(ListInvitations::class)->assertCanSeeTableRecords([$invitation])->assertSee('Anna')->assertSee('Done')
            ->mountAction(TestAction::make('progress')->table($invitation))->assertActionMounted(TestAction::make('progress')->table($invitation));
        $this->view('filament.admin.invitation-progress', ['rows' => $invitation->progress()->with('user')->get()])
            ->assertSee('anna@example.com')->assertSee('Made an account')->assertSee('Home: Active (anna)', false);
    }

    public function test_stuck_people_show_under_needs_you_and_can_be_reminded_and_checked(): void
    {
        Notification::fake();
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        [$invitation] = $this->invitation($silo);
        $bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Bo-pass-12345']);
        ServerAccount::create(['user_id' => $bo->id, 'media_server_id' => $silo->id, 'invitation_id' => $invitation->id, 'status' => AccountStatus::Pending, 'claim_id' => 'c1', 'claim_url' => 'https://silo.local/claim/c1']);
        $waiting = Progress::create(['invitation_id' => $invitation->id, 'user_id' => $bo->id, 'opened_at' => now()->subDays(3), 'account_at' => now()->subDays(3)]);
        Progress::create(['invitation_id' => $invitation->id, 'opened_at' => now()->subDays(4)]); // opened, never joined
        Progress::create(['invitation_id' => $invitation->id, 'opened_at' => now()->subHour()]); // too new to be stuck

        $state = app(InvitationProgress::class)->state($waiting);
        $this->assertSame('waiting', $state['step']);
        $this->assertStringContainsString('not finished on the server\'s page', $state['waiting'][0]);
        $this->assertSame(2, app(InvitationProgress::class)->stuck()->count());
        Filament::setCurrentPanel('admin');
        $this->assertTrue(collect(app(Checks::class)->all())->contains(fn ($c) => str_contains($c['title'], 'Stuck on joining: 2')));

        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
        Livewire::test(ListInvitations::class)->filterTable('stuck')->assertCanSeeTableRecords([$invitation])
            ->callAction(TestAction::make('progress')->table($invitation)->arguments(['remind' => true]));
        Notification::assertSentTo($bo, MemberNote::class);
        $this->assertNotNull($waiting->fresh()->reminded_at);
        $this->assertFalse(app(InvitationProgress::class)->remind($waiting->fresh())); // not twice a day

        // Bo finished on Silo: checking with the server makes the user active, and Bo is done.
        Http::fake([
            'silo.local/api/v2/admin/invitations*' => Http::response(['items' => [['id' => 'c1', 'status' => 'accepted', 'accepted_user_id' => 'u9']]]),
            'silo.local/api/v2/admin/users/u9' => Http::response(['id' => 'u9', 'username' => 'bo']),
            'silo.local/api/v2/admin/users*' => Http::response(['items' => [['id' => 'u9', 'username' => 'bo']]]),
            'silo.local/*' => Http::response([]),
        ]);
        Livewire::test(ListInvitations::class)->callAction(TestAction::make('progress')->table($invitation)->arguments(['check' => true]));
        $this->assertSame('done', app(InvitationProgress::class)->state($waiting->fresh())['step']);
    }
}
