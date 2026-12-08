<?php

namespace Tests\Feature\Admin;

use App\Models\StaffRole;
use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::fake();
    }

    public function test_detail_reports_stored_evidence_and_safe_audit_without_remote_calls(): void
    {
        $member = User::factory()->create(['name' => 'Request member', 'email' => 'private-request@example.test']);
        $entry = $member->mediaRequests()->create([
            'title' => 'Example series', 'type' => 'tv', 'tmdb_id' => 101, 'arr_title_id' => 22,
            'status' => 'partial', 'season_number' => 2, 'episode_numbers' => [1, 2, 3],
            'imported_episodes' => [1, 2], 'playable_episodes' => [1], 'cost' => 3,
            'fulfilled_units' => 2, 'last_error' => 'check', 'expires_at' => now()->addDay(),
            'next_check_at' => now()->addHour(), 'submission_key' => str_repeat('b', 32),
        ]);
        Audit::log('request.queued', $entry, ['secret' => 'private-audit-meta']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $url = '/admin/request-queue/'.$entry->id;
        $this->studio($url, 'AdminRequestDetail')
            ->assertJsonPath('props.detail.summary.status', 'partial')
            ->assertJsonPath('props.detail.summary.member', 'Request member')
            ->assertJsonPath('props.detail.importedEpisodes', [1, 2])
            ->assertJsonPath('props.detail.playableEpisodes', [1])
            ->assertJsonPath('props.detail.fulfilled', 2)
            ->assertJsonPath('props.detail.retryUrl', url($url.'/retry'))
            ->assertDontSee('private-request@example.test')
            ->assertDontSee('private-audit-meta')
            ->assertDontSee(str_repeat('b', 32));
        $this->from($url)->post($url.'/retry')->assertRedirect($url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'request.retry_scheduled', 'subject_id' => $entry->id]);
        $this->assertDatabaseCount('media_requests', 1);
        Http::assertNothingSent();
    }

    public function test_seerr_is_external_and_request_staff_cannot_see_member_identity_or_audit(): void
    {
        $member = User::factory()->create(['name' => 'Restricted request member']);
        $entry = $member->mediaRequests()->create([
            'title' => 'External film', 'type' => 'movie', 'tmdb_id' => 102, 'cost' => 1,
            'seerr_request_id' => 55,
        ]);
        $role = StaffRole::create(['name' => 'Request operator', 'permissions' => [Permission::REQUESTS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => $role->key]);
        $url = '/admin/request-queue/'.$entry->id;
        $this->actingAs($staff)->studio($url, 'AdminRequestDetail')
            ->assertJsonPath('props.detail.summary.status', 'seerr')
            ->assertJsonPath('props.detail.summary.member', null)
            ->assertJsonPath('props.detail.retryUrl', null)
            ->assertJsonPath('props.detail.audit', null)
            ->assertDontSee('Restricted request member');
        $this->actingAs($member)->flushSession();
        $this->get($url)->assertForbidden();
        $this->post($url.'/retry')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_closed_request_does_not_offer_or_schedule_retry(): void
    {
        $member = User::factory()->create();
        $entry = $member->mediaRequests()->create([
            'title' => 'Expired film', 'type' => 'movie', 'tmdb_id' => 103, 'arr_title_id' => 23,
            'cost' => 1, 'status' => 'expired', 'last_error' => 'check', 'expires_at' => now()->subDay(),
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $url = '/admin/request-queue/'.$entry->id;
        $this->studio($url, 'AdminRequestDetail')->assertJsonPath('props.detail.retryUrl', null);
        $this->from($url)->post($url.'/retry')->assertRedirect($url);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'request.retry_scheduled', 'subject_id' => $entry->id]);
        Http::assertNothingSent();
    }
}
