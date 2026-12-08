<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\MemberServerSupport;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->member = User::factory()->create();
        $this->server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'private-token']);
        Http::fake();
    }

    private function url(): string
    {
        return '/admin/users/'.$this->member->id.'/account';
    }

    public function test_unlinked_account_cannot_receive_library_edits(): void
    {
        $account = $this->member->serverAccounts()->create(['media_server_id' => $this->server->id, 'status' => AccountStatus::Pending]);
        $this->studio($this->url(), 'AdminMember')
            ->assertJsonPath('props.accounts.0.libraryEditMode', 'unavailable')
            ->assertJsonPath('props.accounts.0.saveUrl', null);
        $this->from($this->url())->post($this->url().'/libraries/'.$account->id, ['all' => true])
            ->assertSessionHasErrors('libraries');
        $this->assertFalse($account->fresh()->knowsLibraryAccess());
        Http::assertNothingSent();
    }

    public function test_account_operations_cannot_target_another_members_account(): void
    {
        $other = User::factory()->create();
        $account = $other->serverAccounts()->create(['media_server_id' => $this->server->id, 'status' => AccountStatus::Active, 'remote_id' => '42']);
        $this->post($this->url().'/libraries/'.$account->id, ['all' => true])->assertNotFound();
        $this->delete($this->url().'/server/'.$account->id)->assertNotFound();
        $this->assertDatabaseHas('server_accounts', ['id' => $account->id, 'user_id' => $other->id]);
        Http::assertNothingSent();
    }

    public function test_membership_change_invalidates_reviewed_library_draft(): void
    {
        $account = $this->member->serverAccounts()->create(['media_server_id' => $this->server->id, 'status' => AccountStatus::Active, 'remote_id' => '42', 'library_ids' => ['films']]);
        $account->refresh();
        $revision = app(MemberServerSupport::class)->libraryRevision($this->member->fresh(), $account);
        $this->member->forceFill(['disabled_at' => now()])->save();
        $this->from($this->url())->post($this->url().'/libraries/'.$account->id, ['all' => true, 'revision' => $revision])
            ->assertSessionHasErrors('libraries');
        $this->assertSame(['films'], $account->fresh()->library_ids);
        Http::assertNothingSent();
    }
}
