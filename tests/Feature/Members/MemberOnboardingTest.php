<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\MemberOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Getting started: steps from the real state of each server account, progress the member can come back to. */
class MemberOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $jellyfin;

    private MediaServer $plex;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $this->jellyfin = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->plex = MediaServer::create(['type' => ServerType::Plex, 'name' => 'Cinema', 'url' => 'http://plex.local', 'api_key' => 'k']);
    }

    private function member(array $accounts, ?array $onboarding = ['done' => []]): User
    {
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $member->forceFill(['access_expires_at' => now()->addMonth(), 'onboarding' => $onboarding])->save();
        foreach ($accounts as $i => [$server, $status]) {
            ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'r'.$i, 'remote_username' => 'anna', 'status' => $status]);
        }

        return $member;
    }

    public function test_steps_follow_real_account_state(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active], [$this->plex, AccountStatus::Pending]]);
        $this->actingAs($member);

        $response = $this->studio('/get-started', 'MemberStart')
            ->assertJsonPath('props.onboarding.steps.0.key', 'account')
            ->assertJsonPath('props.onboarding.steps.0.state', 'current')
            ->assertJsonPath('props.onboarding.complete', false)
            ->assertJsonPath('props.onboarding.save', route('filament.app.studio.start.progress'));
        $accounts = collect($response->json('props.onboarding.accounts'))->keyBy('name');
        $this->assertTrue($accounts['Home']['ready']);
        $this->assertFalse($accounts['Cinema']['ready']);
        $this->assertSame('plex', $accounts['Cinema']['kind']);
    }

    public function test_device_guides_are_specific_and_real(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]]);
        $this->actingAs($member);

        $this->post('/get-started/progress', ['device' => 'tv'])->assertRedirect();
        $guide = $this->studio('/get-started', 'MemberStart')->json('props.onboarding.accounts.0.guide');
        $this->assertSame('tv', $guide['device']);
        $this->assertSame('https://jellyfin.org/downloads/clients', $guide['links'][0]['url']);

        $this->post('/get-started/progress', ['device' => 'phone_ios'])->assertRedirect();
        $guide = $this->studio('/get-started', 'MemberStart')->json('props.onboarding.accounts.0.guide');
        $this->assertStringStartsWith('https://apps.apple.com/', $guide['links'][0]['url']);

        // In a browser nothing is installed: the app step is done by itself.
        $this->post('/get-started/progress', ['device' => 'browser'])->assertRedirect();
        $steps = collect($this->studio('/get-started', 'MemberStart')->json('props.onboarding.steps'))->keyBy('key');
        $this->assertSame('done', $steps['app']['state']);
    }

    public function test_progress_survives_a_new_session_and_completes(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]]);
        $this->actingAs($member);
        $this->post('/get-started/progress', ['device' => 'phone_android', 'done' => ['app']])->assertRedirect();
        $this->assertTrue(app(MemberOnboarding::class)->pending($member->fresh()));

        // Later, another browser.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($member->fresh());
        $steps = collect($this->studio('/get-started', 'MemberStart')->json('props.onboarding.steps'))->keyBy('key');
        $this->assertSame('done', $steps['device']['state']);
        $this->assertSame('done', $steps['app']['state']);
        $this->assertSame('current', $steps['signin']['state']);

        $this->post('/get-started/progress', ['done' => ['signin', 'watch']])->assertRedirect();
        $this->assertNotNull($member->fresh()->onboarding['completed_at']);
        $this->assertFalse(app(MemberOnboarding::class)->pending($member->fresh()));
        $this->studio('/get-started', 'MemberStart')->assertJsonPath('props.onboarding.complete', true);
    }

    public function test_it_does_not_complete_while_a_server_is_not_ready(): void
    {
        $member = $this->member([[$this->plex, AccountStatus::Pending]]);
        $this->actingAs($member);

        $this->post('/get-started/progress', ['device' => 'computer', 'done' => ['app', 'signin', 'watch']])->assertRedirect();
        $this->assertNull($member->fresh()->onboarding['completed_at'] ?? null);
        $this->assertTrue(app(MemberOnboarding::class)->pending($member->fresh()));
    }

    public function test_historical_completion_does_not_make_disabled_servers_ready(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]],
            ['device' => 'browser', 'done' => ['signin', 'watch'], 'completed_at' => now()->toIso8601String()]);
        $this->jellyfin->update(['is_enabled' => false]);
        $this->actingAs($member);

        $this->studio('/get-started', 'MemberStart')
            ->assertJsonPath('props.onboarding.complete', false)
            ->assertJsonPath('props.onboarding.accounts.0.ready', false)
            ->assertJsonPath('props.onboarding.accounts.0.setup', 'unavailable')
            ->assertJsonPath('props.onboarding.accounts.0.watchUrl', null);
    }

    public function test_expired_member_cannot_see_setup_or_watch_links_in_onboarding(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active], [$this->plex, AccountStatus::Pending]],
            ['device' => 'browser', 'done' => ['signin', 'watch'], 'completed_at' => now()->toIso8601String()]);
        $member->forceFill(['access_expires_at' => now()->subDay()])->save();
        $this->actingAs($member);

        $this->studio('/get-started', 'MemberStart')
            ->assertJsonPath('props.onboarding.complete', false)
            ->assertJsonPath('props.onboarding.accounts.0.watchUrl', null)
            ->assertJsonPath('props.onboarding.accounts.1.claimUrl', null)
            ->assertJsonPath('props.onboarding.accounts.1.setup', 'unavailable');
        $this->assertFalse(app(MemberOnboarding::class)->pending($member));
    }

    public function test_unknown_devices_and_steps_are_refused_or_ignored(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]]);
        $this->actingAs($member);

        $this->post('/get-started/progress', ['device' => 'toaster'])->assertSessionHasErrors('device');
        $this->post('/get-started/progress', ['done' => ['app', 'hack']])->assertSessionHasErrors('done.1');
        $this->assertSame([], $member->fresh()->onboarding['done']);
    }

    public function test_existing_active_members_are_not_prompted(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]], null);
        $this->actingAs($member);

        $this->assertFalse(app(MemberOnboarding::class)->pending($member));
        $this->studio('/', 'MemberHome')->assertJsonPath('props.onboardingPending', false);
    }

    public function test_a_new_member_is_prompted_on_the_home_page(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]]);
        $this->actingAs($member);

        $this->studio('/', 'MemberHome')->assertJsonPath('props.onboardingPending', true)
            ->assertJsonPath('props.urls.start', route('filament.app.studio.start'));
    }

    public function test_the_progress_belongs_to_the_signed_in_member_only(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Active]]);
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $bob->forceFill(['access_expires_at' => now()->addMonth(), 'onboarding' => ['done' => []]])->save();
        $this->actingAs($member);

        $this->post('/get-started/progress', ['device' => 'tv', 'user_id' => $bob->id])->assertRedirect();
        $this->assertSame('tv', $member->fresh()->onboarding['device']);
        $this->assertNull($bob->fresh()->onboarding['device'] ?? null);
    }

    public function test_the_prompt_ends_when_the_real_state_finishes_it_without_another_click(): void
    {
        // Steps ticked while the Plex invitation still waited; then the member accepted it on plex.tv.
        $member = $this->member([[$this->jellyfin, AccountStatus::Active], [$this->plex, AccountStatus::Pending]],
            ['device' => 'tv', 'done' => ['app', 'signin', 'watch'], 'completed_at' => null]);
        $this->assertTrue(app(MemberOnboarding::class)->pending($member));

        ServerAccount::where('media_server_id', $this->plex->id)->update(['status' => AccountStatus::Active]);
        $this->assertFalse(app(MemberOnboarding::class)->pending($member->fresh()));
    }

    public function test_a_member_without_accounts_is_not_asked_to_set_up(): void
    {
        // Invited (steps started), then the access ended and the accounts went: the home page explains the expiry instead.
        $member = $this->member([], ['device' => null, 'done' => [], 'completed_at' => null]);
        $this->assertFalse(app(MemberOnboarding::class)->pending($member));
    }

    public function test_a_claim_link_from_the_server_is_only_shown_when_it_is_http(): void
    {
        $member = $this->member([[$this->jellyfin, AccountStatus::Pending]]);
        $account = ServerAccount::where('user_id', $member->id)->firstOrFail();
        $account->forceFill(['claim_url' => 'javascript:alert(1)'])->save(); // encrypted like every claim link
        $this->actingAs($member);
        $this->studio('/get-started', 'MemberStart')->assertJsonPath('props.onboarding.accounts.0.claimUrl', null);

        $account->forceFill(['claim_url' => 'https://silo.example.com/claim/abc'])->save();
        $this->studio('/get-started', 'MemberStart')->assertJsonPath('props.onboarding.accounts.0.claimUrl', 'https://silo.example.com/claim/abc');
    }
}
