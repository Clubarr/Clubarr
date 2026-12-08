<?php

namespace Tests\Feature\Admin;

use App\Enums\ServerType;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\StaffRole;
use App\Models\User;
use App\Models\Wish;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestControlCenterTest extends TestCase
{
    use RefreshDatabase;

    private function entry(User $member, array $attributes): MediaRequest
    {
        return $member->mediaRequests()->create($attributes + ['title' => 'Film', 'type' => 'movie', 'tmdb_id' => 101, 'cost' => 1]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::fake();
    }

    public function test_center_reports_saved_states_without_remote_calls_or_secret_data(): void
    {
        $server = MediaServer::create(['name' => 'Cinema', 'type' => ServerType::Silo, 'url' => 'https://private.example.test', 'api_key' => 'private-server-key']);
        $member = User::factory()->create(['name' => 'Private member', 'email' => 'private-member@example.test']);
        $wish = Wish::create(['title' => 'Wish film', 'user_id' => $member->id, 'status' => 'open']);
        $this->entry($member, ['title' => 'Queued film', 'arr_title_id' => 101, 'media_server_id' => $server->id, 'server_name' => 'Cinema', 'status' => 'queued', 'last_error' => 'send', 'expires_at' => now()->addDay(), 'submission_key' => str_repeat('a', 32)]);
        $this->entry($member, ['title' => 'Partial show', 'type' => 'tv', 'arr_title_id' => 202, 'media_server_id' => $server->id, 'status' => 'partial', 'season_number' => 2, 'episode_numbers' => [1, 2, 3], 'cost' => 3, 'fulfilled_units' => 1]);
        $this->entry($member, ['title' => 'Imported film', 'arr_title_id' => 303, 'status' => 'available']);
        $ready = $this->entry($member, ['title' => 'Ready film', 'arr_title_id' => 404, 'status' => 'available', 'ready_at' => now()]);
        $this->entry($member, ['title' => 'Expired film', 'arr_title_id' => 505, 'status' => 'expired', 'refunded_units' => 1]);
        $this->entry($member, ['title' => 'Seerr film', 'seerr_request_id' => 606]);
        $this->entry($member, ['title' => 'Wish film', 'arr_title_id' => 707, 'status' => 'processing', 'wish_id' => $wish->id, 'cost' => 0]);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $url = '/admin/request-queue';
        $this->studio($url, 'AdminRequestQueue')
            ->assertJsonPath('props.center.totals.requests', 7)
            ->assertJsonPath('props.center.totals.active', 3)
            ->assertJsonPath('props.center.totals.available', 2)
            ->assertJsonPath('props.center.totals.ready', 1)
            ->assertJsonPath('props.center.totals.attention', 2)
            ->assertJsonPath('props.center.totals.seerr', 1)
            ->assertJsonPath('props.center.totals.wishes', 1)
            ->assertJsonPath('props.center.totals.units', 8)
            ->assertJsonPath('props.center.totals.refunded', 1)
            ->assertJsonPath('props.center.totals.netUnits', 7)
            ->assertJsonPath('props.center.records.data.0.origin', 'wish')
            ->assertJsonPath('props.center.records.data.1.status', 'seerr')
            ->assertJsonPath('props.center.records.data.1.ready', false)
            ->assertJsonPath('props.center.records.data.3.id', $ready->id)
            ->assertDontSee('private-server-key')->assertDontSee('private.example.test')->assertDontSee('private-member@example.test')->assertDontSee(str_repeat('a', 32));
        $this->studio($url.'?source=sonarr&status=partial&search=Partial', 'AdminRequestQueue')
            ->assertJsonPath('props.center.records.total', 1)
            ->assertJsonPath('props.center.records.data.0.source', 'sonarr')
            ->assertJsonPath('props.center.records.data.0.season', 2)
            ->assertJsonPath('props.center.records.data.0.episodes', 3)
            ->assertJsonPath('props.center.totals.requests', 7);
        $this->studio($url.'?status=attention', 'AdminRequestQueue')->assertJsonPath('props.center.records.total', 2);
        $this->studio($url.'?status=seerr', 'AdminRequestQueue')->assertJsonPath('props.center.records.total', 1);
        $this->studio($url.'?source=radarr&origin=wish', 'AdminRequestQueue')->assertJsonPath('props.center.records.total', 1);
        Http::assertNothingSent();
        $this->assertDatabaseCount('media_requests', 7);
    }

    public function test_request_role_can_browse_without_member_names_or_settings_permission(): void
    {
        $member = User::factory()->create(['name' => 'Restricted member']);
        $this->entry($member, ['title' => 'Visible title']);
        $role = StaffRole::create(['name' => 'Request operator', 'permissions' => [Permission::REQUESTS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $url = '/admin/request-queue';
        $this->actingAs($staff)->studio($url, 'AdminRequestQueue')
            ->assertJsonPath('props.center.records.total', 1)
            ->assertJsonPath('props.center.records.data.0.member', null)
            ->assertJsonPath('props.center.links.settings', null)
            ->assertDontSee('Restricted member');
        $this->actingAs($member)->flushSession();
        $this->get($url)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_pagination_is_bounded_and_independent_from_issue_pages(): void
    {
        $member = User::factory()->create();
        for ($i = 1; $i <= 27; $i++) {
            $this->entry($member, ['title' => 'Film '.$i, 'tmdb_id' => $i]);
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->studio('/admin/request-queue?request_page=2&source=seerr', 'AdminRequestQueue')
            ->assertJsonPath('props.center.records.current_page', 2)
            ->assertJsonPath('props.center.records.total', 27)
            ->assertJsonCount(2, 'props.center.records.data')
            ->assertJsonPath('props.recent.current_page', 1);
        Http::assertNothingSent();
    }
}
