<?php

namespace Tests\Feature\Admin;

use App\Enums\ServerType;
use App\Models\Announcement;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementBannersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_admin' => true]);
    }

    public function test_banners_are_ordered_by_severity_and_only_visible_during_their_window(): void
    {
        $member = User::factory()->create();
        foreach (['critical', 'news', 'warning', 'info'] as $type) {
            Announcement::create(['title' => $type, 'body' => 'Message', 'as_banner' => true, 'banner_type' => $type]);
        }
        Announcement::create(['title' => 'Future', 'body' => 'Message', 'as_banner' => true, 'banner_type' => 'critical', 'banner_starts_at' => now()->addHour()]);
        Announcement::create(['title' => 'Expired', 'body' => 'Message', 'as_banner' => true, 'banner_type' => 'critical', 'banner_until' => now()->subMinute()]);

        $this->assertSame(['critical', 'warning', 'news'], Announcement::bannersFor($member)->pluck('title')->all());
        $this->travel(2)->hours();
        $this->assertSame(['Future', 'critical', 'warning'], Announcement::bannersFor($member)->pluck('title')->all());
    }

    public function test_dismissal_is_per_member_and_cannot_hide_a_mandatory_banner(): void
    {
        $anna = User::factory()->create();
        $bo = User::factory()->create();
        $optional = Announcement::create(['title' => 'Optional', 'body' => 'Message', 'as_banner' => true, 'banner_dismissible' => true]);
        $mandatory = Announcement::create(['title' => 'Mandatory', 'body' => 'Message', 'as_banner' => true]);

        $this->actingAs($anna)->post(route('filament.app.studio.announcements.dismiss', $optional))->assertRedirect();
        $this->post(route('filament.app.studio.announcements.dismiss', $optional))->assertRedirect();
        $this->post(route('filament.app.studio.announcements.dismiss', $mandatory))->assertNotFound();

        $this->assertSame([$mandatory->id], Announcement::bannersFor($anna)->pluck('id')->all());
        $this->assertCount(2, Announcement::bannersFor($bo));
    }

    public function test_a_member_cannot_dismiss_another_servers_banner_or_an_inactive_banner(): void
    {
        $member = User::factory()->create();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Private', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $targeted = Announcement::create(['title' => 'Private', 'body' => 'Message', 'as_banner' => true, 'banner_dismissible' => true, 'media_server_id' => $server->id]);
        $future = Announcement::create(['title' => 'Future', 'body' => 'Message', 'as_banner' => true, 'banner_dismissible' => true, 'banner_starts_at' => now()->addHour()]);
        $this->actingAs($member)->post(route('filament.app.studio.announcements.dismiss', $targeted))->assertNotFound();
        $this->post(route('filament.app.studio.announcements.dismiss', $future))->assertNotFound();
        $this->assertDatabaseCount('announcement_dismissals', 0);
    }

    public function test_legacy_banner_defaults_remain_information_and_not_dismissible(): void
    {
        $entry = Announcement::create(['title' => 'Legacy', 'body' => 'Message', 'as_banner' => true])->fresh();
        $this->assertSame('info', $entry->banner_type);
        $this->assertFalse($entry->banner_dismissible);
    }
}
