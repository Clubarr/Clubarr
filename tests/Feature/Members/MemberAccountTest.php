<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The account area: what the member sees about their sign-in, and only their own. */
class MemberAccountTest extends TestCase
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
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->anna->forceFill(['access_expires_at' => now()->addMonth()])->save();
        ServerAccount::create(['user_id' => $this->anna->id, 'media_server_id' => $server->id, 'remote_id' => 'a', 'remote_username' => 'anna', 'status' => AccountStatus::Active]);
    }

    public function test_sso_shows_its_name_and_whether_the_account_is_linked_without_secrets(): void
    {
        app(SiteSettings::class)->set(['oidc_enabled' => '1', 'oidc_members' => '1', 'oidc_issuer' => 'https://id.example.com', 'oidc_client_id' => 'client-123',
            'oidc_client_secret' => 'very-secret-value', 'oidc_label' => 'Sign in with Example ID']);
        $this->anna->forceFill(['oidc_sub' => 'subject-abc'])->save();
        $this->actingAs($this->anna);

        $response = $this->studio('/profile', 'MemberProfile')
            ->assertJsonPath('props.sso.label', 'Sign in with Example ID')
            ->assertJsonPath('props.sso.linked', true);
        $json = $response->getContent();
        $this->assertStringNotContainsString('very-secret-value', $json);
        $this->assertStringNotContainsString('subject-abc', $json);
        $this->assertStringNotContainsString('client-123', $json);
    }

    public function test_sso_is_absent_when_it_is_not_for_members(): void
    {
        app(SiteSettings::class)->set(['oidc_enabled' => '1', 'oidc_members' => '0', 'oidc_issuer' => 'https://id.example.com', 'oidc_client_id' => 'c', 'oidc_client_secret' => 's']);
        $this->actingAs($this->anna);

        $this->studio('/profile', 'MemberProfile')->assertJsonPath('props.sso', null);
    }

    public function test_a_member_cannot_check_or_claim_another_members_server_account(): void
    {
        $bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'Member-pass-1']);
        $bob->forceFill(['access_expires_at' => now()->addMonth()])->save();
        $bobs = ServerAccount::create(['user_id' => $bob->id, 'media_server_id' => MediaServer::firstOrFail()->id, 'remote_id' => 'b', 'remote_username' => 'bob', 'status' => AccountStatus::Pending]);
        $this->actingAs($this->anna);

        $this->post("/my-access/{$bobs->id}/check")->assertNotFound();
        $this->post("/my-access/{$bobs->id}/password", ['password' => 'Another-pass-123', 'password_confirmation' => 'Another-pass-123'])->assertNotFound();
        $this->post("/my-access/{$bobs->id}/claim")->assertNotFound();
        $this->assertSame(AccountStatus::Pending, $bobs->fresh()->status);
    }

    public function test_the_profile_page_has_every_part_of_the_account_area(): void
    {
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $this->actingAs($this->anna);

        $this->studio('/profile', 'MemberProfile')
            ->assertJsonPath('props.account.name', 'Anna')
            ->assertJsonPath('props.notifications.channels', ['mail', 'push'])
            ->assertJsonPath('props.summary.ends', $this->anna->access_expires_at->translatedFormat('j F Y'))
            ->assertJsonPath('props.urls.locale', route('filament.app.profile.locale'))
            ->assertJsonPath('props.requestAccess.state', fn ($state) => is_string($state));
    }
}
