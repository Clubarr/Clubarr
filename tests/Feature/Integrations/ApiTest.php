<?php

namespace Tests\Feature\Integrations;

use App\Enums\ServerType;
use App\Models\ApiKey;
use App\Models\Invitation;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\InvitationMaker;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-123']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $member->forceFill(['admin_note' => 'private note'])->save();
    }

    public function test_without_a_valid_key_nothing_is_answered(): void
    {
        $this->getJson('/api/v1/status')->assertUnauthorized();
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer clb_'.str_repeat('x', 40)])->assertUnauthorized();
        [, $token] = ApiKey::issue('Test', false, $this->admin);
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('members.total', 1);
        $this->assertNotNull(ApiKey::first()->last_used_at);
        $this->assertNotSame($token, ApiKey::first()->token_hash);
    }

    public function test_members_are_listed_without_secrets_or_notes(): void
    {
        [, $token] = ApiKey::issue('Test', false, $this->admin);
        $body = $this->getJson('/api/v1/members', ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertJsonPath('data.0.email', 'anna@example.com')->getContent();
        $this->assertStringNotContainsString('private note', (string) $body);
        $this->assertStringNotContainsString('password', (string) $body);
    }

    public function test_invitations_are_made_from_a_template_only_with_a_key_allowed_to(): void
    {
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        [$template] = app(InvitationMaker::class)->create(['label' => 'Friends', 'access_days' => 30], [$server->id => ['library_ids' => null]], $this->admin, template: true);

        [, $reader] = ApiKey::issue('Reader', false, $this->admin);
        $this->postJson('/api/v1/invitations', ['template_id' => $template->id], ['Authorization' => 'Bearer '.$reader])->assertForbidden();

        [, $writer] = ApiKey::issue('Writer', true, $this->admin);
        $this->postJson('/api/v1/invitations', ['template_id' => 999], ['Authorization' => 'Bearer '.$writer])->assertUnprocessable();
        $link = $this->postJson('/api/v1/invitations', ['template_id' => $template->id, 'max_uses' => 2], ['Authorization' => 'Bearer '.$writer])
            ->assertCreated()->json('link');

        $made = Invitation::where('is_template', false)->sole();
        $this->assertSame([2, 30, [$server->id]], [$made->max_uses, $made->access_days, $made->mediaServers->pluck('id')->all()]);
        $this->assertStringNotContainsString(basename((string) $link), json_encode($made->getAttributes()));
        $this->getJson('/api/v1/invitations', ['Authorization' => 'Bearer '.$reader])->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_an_admin_makes_a_key_and_sees_it_once(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/api-keys', ['name' => 'Home Assistant', 'can_invite' => false])
            ->assertRedirect('/admin/api-keys')->assertInertiaFlash('newApiKey');

        $key = ApiKey::sole();
        $first = $this->studio('/admin/api-keys', 'AdminApiKeys');
        $token = $first->json('flash.newApiKey');
        $this->assertIsString($token);
        $this->assertSame(hash('sha256', $token), $key->token_hash);
        $this->assertFalse($key->can_invite);
        $this->assertStringNotContainsString($key->token_hash, (string) $first->getContent());
        $this->studio('/admin/api-keys', 'AdminApiKeys')->assertDontSee($token);

        $moderator = User::create(['name' => 'Moderator', 'email' => 'moderator@example.com', 'password' => 'Moderator-pass-1']);
        $moderator->forceFill(['is_admin' => true, 'admin_role' => 'moderator'])->save();
        $this->flushSession();
        $this->actingAs($moderator)->post('/admin/api-keys', ['name' => 'Blocked', 'can_invite' => true])->assertForbidden();
        $this->delete('/admin/api-keys/'.$key->id)->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->admin)->delete('/admin/api-keys/'.$key->id)->assertRedirect('/admin/api-keys');
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }

    public function test_a_key_stops_working_when_the_admin_who_made_it_is_disabled_demoted_or_removed(): void
    {
        // An admin who leaves must not keep reading members (with their emails) through a key they copied.
        $headers = function (): array {
            [, $token] = ApiKey::issue('Leaving', true, $this->admin);

            return ['Authorization' => 'Bearer '.$token];
        };

        $key = $headers();
        $this->getJson('/api/v1/members', $key)->assertOk();
        $this->admin->forceFill(['disabled_at' => now()])->save();
        $this->getJson('/api/v1/members', $key)->assertUnauthorized();

        $this->admin->forceFill(['disabled_at' => null, 'admin_role' => 'moderator'])->save();
        $this->getJson('/api/v1/members', $key)->assertUnauthorized();

        $this->admin->forceFill(['admin_role' => null, 'is_admin' => false])->save();
        $this->getJson('/api/v1/members', $key)->assertUnauthorized();

        $this->admin->forceFill(['is_admin' => true])->save();
        $this->getJson('/api/v1/members', $key)->assertOk();
        $this->admin->delete();
        $this->getJson('/api/v1/members', $key)->assertUnauthorized();
    }
}
