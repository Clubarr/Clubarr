<?php

namespace Tests\Feature\Invitations;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Invitation;
use App\Models\InvitationProgress;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvitationControlCenterTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->server = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.test', 'api_key' => 'private-server-key', 'is_enabled' => true]);
        Http::fake();
    }

    private function invitation(string $label, array $attributes = []): Invitation
    {
        $invitation = new Invitation(['label' => $label, 'max_uses' => 5]);
        $invitation->forceFill($attributes);
        $invitation->assignCode();
        $invitation->save();
        $invitation->mediaServers()->attach($this->server);

        return $invitation;
    }

    public function test_overview_reports_recorded_visits_redemptions_and_current_accounts_separately(): void
    {
        $invite = $this->invitation('Shared', ['uses' => 2]);
        $member = User::factory()->create();
        InvitationProgress::create(['invitation_id' => $invite->id, 'opened_at' => now()]);
        InvitationProgress::create(['invitation_id' => $invite->id, 'user_id' => $member->id, 'opened_at' => now(), 'account_at' => now()]);
        ServerAccount::create(['invitation_id' => $invite->id, 'user_id' => $member->id, 'media_server_id' => $this->server->id, 'status' => AccountStatus::Active]);
        $response = $this->studio('/admin/invitations', 'Invitations')
            ->assertJsonPath('props.totals.redeemed', 1)
            ->assertJsonPath('props.invitations.data.0.recordedVisits', 2)
            ->assertJsonPath('props.invitations.data.0.recordedJoins', 1)
            ->assertJsonPath('props.invitations.data.0.uses', 2)
            ->assertJsonPath('props.invitations.data.0.activeAccounts', 1);
        $response->assertDontSee($invite->code())->assertDontSee('private-server-key');
        Http::assertNothingSent();
    }

    public function test_activation_filter_counts_links_not_accounts_and_ignores_inactive_members(): void
    {
        $waiting = $this->invitation('Waiting', ['uses' => 2, 'revoked_at' => now()]);
        $inactive = $this->invitation('Inactive', ['uses' => 1]);
        $expired = $this->invitation('Expired member', ['uses' => 1]);
        foreach ([
            [$waiting, User::factory()->create()],
            [$waiting, User::factory()->create()],
            [$inactive, User::factory()->create(['disabled_at' => now()])],
            [$expired, User::factory()->create(['access_expires_at' => now()->subDay()])],
        ] as [$invite, $member]) {
            ServerAccount::create(['invitation_id' => $invite->id, 'user_id' => $member->id, 'media_server_id' => $this->server->id, 'status' => AccountStatus::Pending]);
        }
        $this->studio('/admin/invitations?status=activation', 'Invitations')
            ->assertJsonPath('props.status', 'activation')
            ->assertJsonPath('props.totals.activation', 1)
            ->assertJsonPath('props.invitations.total', 1)
            ->assertJsonPath('props.invitations.data.0.id', $waiting->id)
            ->assertJsonPath('props.invitations.data.0.waitingAccounts', 2);
    }

    public function test_redeemed_filter_excludes_templates_and_unused_links(): void
    {
        $used = $this->invitation('Used', ['uses' => 1]);
        $this->invitation('Unused');
        $this->invitation('Template', ['is_template' => true, 'uses' => 1]);
        $this->studio('/admin/invitations?status=redeemed', 'Invitations')
            ->assertJsonPath('props.invitations.total', 1)
            ->assertJsonPath('props.invitations.data.0.id', $used->id);
        $this->studio('/admin/invitations?status=templates', 'Invitations')
            ->assertJsonPath('props.invitations.total', 1)
            ->assertJsonPath('props.invitations.data.0.template', true);
    }

    public function test_member_cannot_read_the_invitation_control_center(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/invitations')->assertForbidden();
    }
}
