<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\MemberServerSupport;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberAccessHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private ServerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        Library::create(['media_server_id' => $server->id, 'external_id' => 'films', 'name' => 'Films']);
        $this->account = $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Disabled, 'library_ids' => ['films']]);
        $this->account->refresh();
        Http::fake();
    }

    private function url(): string
    {
        return '/admin/users/'.$this->member->id.'/account';
    }

    public function test_stale_library_revision_cannot_replace_newer_saved_selection(): void
    {
        $revision = app(MemberServerSupport::class)->libraryRevision($this->member, $this->account);
        $this->account->update(['library_ids' => null, 'library_access_known' => true]);
        $this->from($this->url())->post($this->url().'/libraries/'.$this->account->id, ['all' => false, 'libraries' => ['films'], 'revision' => $revision])
            ->assertSessionHasErrors('libraries');
        $this->assertNull($this->account->fresh()->library_ids);
        Http::assertNothingSent();
    }

    public function test_busy_reconciliation_blocks_library_edits_and_removal(): void
    {
        $lock = Cache::lock('clubarr:account-reconcile:'.$this->account->id, 120);
        $this->assertTrue($lock->get());
        try {
            $this->from($this->url())->post($this->url().'/libraries/'.$this->account->id, ['all' => true])->assertSessionHasErrors('libraries');
            $this->delete($this->url().'/server/'.$this->account->id)->assertStatus(409);
            $this->assertSame(['films'], $this->account->fresh()->library_ids);
            $this->assertDatabaseHas('server_accounts', ['id' => $this->account->id]);
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_current_revision_allows_saved_library_change_and_is_exposed_in_profile(): void
    {
        $revision = app(MemberServerSupport::class)->libraryRevision($this->member, $this->account);
        $this->studio($this->url(), 'AdminMember')->assertJsonPath('props.accounts.0.libraryRevision', $revision);
        $this->post($this->url().'/libraries/'.$this->account->id, ['all' => true, 'revision' => $revision])->assertRedirect($this->url());
        $this->assertNull($this->account->fresh()->library_ids);
        Http::assertNothingSent();
    }
}
