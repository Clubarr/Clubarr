<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MemberImportMigrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private MediaServer $source;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->member = User::factory()->create();
        $this->source = MediaServer::create(['name' => 'Source', 'type' => ServerType::Jellyfin, 'url' => 'https://source.test', 'api_key' => 'private-token']);
        $this->actingAs($this->admin);
    }

    private function profileUrl(): string
    {
        return '/admin/users/'.$this->member->id.'/account';
    }

    public function test_duplicate_destination_is_rejected_before_fetching_remote_users(): void
    {
        $this->member->serverAccounts()->create(['media_server_id' => $this->source->id, 'remote_id' => 'old', 'status' => AccountStatus::Active]);
        Http::fake();
        $url = $this->profileUrl();

        $this->getJson($url.'/remote-users/'.$this->source->id)->assertStatus(409);
        $this->from($url)->post($url.'/server', ['server' => $this->source->id, 'remote' => 'another'])->assertSessionHasErrors('server');
        $this->assertSame(1, $this->member->serverAccounts()->count());
        Http::assertNothingSent();
    }

    public function test_explicit_refresh_bypasses_cached_user_list(): void
    {
        Http::fakeSequence('source.test/Users')
            ->push([['Id' => 'old', 'Name' => 'Old', 'Policy' => []]])
            ->push([['Id' => 'new', 'Name' => 'New', 'Policy' => []], ['Id' => 'admin', 'Name' => 'Owner', 'Policy' => ['IsAdministrator' => true]]]);
        $url = $this->profileUrl().'/remote-users/'.$this->source->id;

        $this->getJson($url)->assertOk()->assertJsonPath('users.0.id', 'old');
        $this->getJson($url)->assertOk()->assertJsonPath('users.0.id', 'old');
        $this->getJson($url.'?refresh=1')->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', 'new');
        Http::assertSentCount(2);
    }

    public function test_linking_destination_preserves_existing_source_and_does_not_provision_or_delete_remote_accounts(): void
    {
        $sourceAccount = $this->member->serverAccounts()->create(['media_server_id' => $this->source->id, 'remote_id' => 'old', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $destination = MediaServer::create(['name' => 'Destination', 'type' => ServerType::Emby, 'url' => 'https://destination.test', 'api_key' => 'private-token']);
        Http::preventStrayRequests()->fake(['destination.test/Users' => Http::response([['Id' => 'new', 'Name' => 'Existing', 'Policy' => []]])]);
        $url = $this->profileUrl();

        $this->post($url.'/server', ['server' => $destination->id, 'remote' => 'new'])->assertRedirect($url);
        $this->assertSame(2, $this->member->serverAccounts()->count());
        $this->assertSame(['films'], $sourceAccount->fresh()->library_ids);
        $this->assertSame(AccountStatus::Active, $sourceAccount->fresh()->status);
        $this->assertDatabaseHas('server_accounts', ['user_id' => $this->member->id, 'media_server_id' => $destination->id, 'remote_id' => 'new']);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }
}
