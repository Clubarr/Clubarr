<?php

namespace Tests\Feature\Integrations;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Enums\ServerType;
use App\Jobs\ProcessIntegrationWebhook;
use App\Models\AuditLog;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InboundWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'a-long-independent-test-webhook-secret-123';

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_admin' => true]);
        config(['clubarr.inbound_webhooks' => ['seerr' => self::SECRET, 'radarr' => self::SECRET.'-radarr', 'sonarr' => self::SECRET.'-sonarr']]);
        Http::fake();
    }

    private function sendHook(string $provider, array $payload, ?string $secret = self::SECRET)
    {
        return $this->postJson('/api/integrations/'.$provider.'/webhook', $payload, $secret === null ? [] : ['Authorization' => 'Bearer '.$secret]);
    }

    public function test_unconfigured_and_unsupported_receivers_are_unavailable(): void
    {
        Queue::fake();
        config(['clubarr.inbound_webhooks.seerr' => '']);
        $this->sendHook('seerr', ['notification_type' => 'MEDIA_AVAILABLE'])->assertNotFound();
        $this->sendHook('silo', ['eventType' => 'Download'])->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_receiver_rejects_missing_wrong_and_other_provider_credentials(): void
    {
        Queue::fake();
        foreach ([null, 'wrong-secret', self::SECRET.'-radarr'] as $secret) {
            $this->sendHook('seerr', ['notification_type' => 'MEDIA_AVAILABLE'], $secret)->assertUnauthorized();
        }
        Queue::assertNothingPushed();
    }

    public function test_provider_test_notifications_do_not_start_jobs(): void
    {
        Queue::fake();
        $this->sendHook('seerr', ['notification_type' => 'TEST_NOTIFICATION'])->assertOk();
        $this->sendHook('sonarr', ['eventType' => 'Test'], self::SECRET.'-sonarr')->assertOk();
        $this->sendHook('radarr', ['eventType' => 'Test'], self::SECRET.'-radarr')->assertOk();
        Queue::assertNothingPushed();
    }

    public function test_rejects_invalid_json_and_oversized_payloads(): void
    {
        Queue::fake();
        $this->call('POST', '/api/integrations/seerr/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.self::SECRET,
        ], '{')->assertStatus(422);
        $this->sendHook('seerr', ['notification_type' => 'MEDIA_AVAILABLE', 'padding' => str_repeat('x', 65536)])->assertStatus(413);
        $this->sendHook('seerr', ['notification_type' => ['MEDIA_AVAILABLE']])->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_unknown_events_and_invalid_import_ids_cannot_trigger_work(): void
    {
        Queue::fake();
        $this->sendHook('seerr', ['notification_type' => 'member.disabled'])->assertStatus(422);
        $this->sendHook('radarr', ['eventType' => 'Download', 'movie' => ['tmdbId' => -5]], self::SECRET.'-radarr')->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_duplicate_delivery_is_accepted_without_a_second_job(): void
    {
        Queue::fake();
        $payload = ['notification_type' => 'MEDIA_AVAILABLE', 'request' => ['request_id' => 77], 'message' => 'private payload'];
        $this->sendHook('seerr', $payload)->assertAccepted();
        $this->sendHook('seerr', $payload)->assertOk()->assertJsonPath('duplicate', true);
        Queue::assertPushed(ProcessIntegrationWebhook::class, 1);
        Queue::assertPushed(ProcessIntegrationWebhook::class, fn (ProcessIntegrationWebhook $job) => $job->provider === 'seerr'
            && $job->event === 'MEDIA_AVAILABLE' && ! str_contains(serialize($job), 'private payload') && ! str_contains(serialize($job), self::SECRET));
    }

    public function test_event_is_forwarded_to_the_existing_automation_bus_without_remote_subjects(): void
    {
        $this->sendHook('seerr', ['notification_type' => 'MEDIA_PENDING', 'subject_id' => 1, 'message' => 'private message'])->assertAccepted();
        $entry = AuditLog::query()->where('action', 'integration.webhook_received')->sole();
        $this->assertSame(['provider' => 'seerr', 'event' => 'MEDIA_PENDING', 'title_id' => null], $entry->meta);
        $this->assertNull($entry->subject_id);
        $this->assertNull($entry->actor_id);
        $this->assertArrayHasKey('integration.webhook_received', EventTrigger::EVENTS);
        Http::assertNothingSent();
    }

    public function test_arr_import_advances_only_matching_pending_checks_and_does_not_mark_content_available(): void
    {
        $member = User::factory()->create();
        $server = MediaServer::create(['name' => 'Media', 'type' => ServerType::Jellyfin, 'url' => 'http://jf.test', 'api_key' => 'key', 'is_enabled' => true,
            'request_settings' => ['movie' => ['url' => 'http://radarr.test', 'key' => 'arr-key', 'profile' => 1, 'root' => '/movies']]]);
        $later = now()->addMinutes(15)->startOfSecond();
        $common = ['user_id' => $member->id, 'media_server_id' => $server->id, 'type' => 'movie', 'tmdb_id' => 42, 'arr_title_id' => 42, 'title' => 'Movie', 'next_check_at' => $later, 'cost' => 1];
        $matching = MediaRequest::create($common + ['status' => 'processing']);
        $queued = MediaRequest::create($common + ['status' => 'queued']);
        $detached = MediaRequest::create(array_replace($common, ['media_server_id' => null, 'status' => 'processing']));
        $unrelated = MediaRequest::create(array_replace($common, ['arr_title_id' => 43, 'status' => 'processing']));
        $this->sendHook('radarr', ['eventType' => 'Download', 'movie' => ['tmdbId' => 42]], self::SECRET.'-radarr')->assertAccepted();

        $this->assertTrue($matching->fresh()->next_check_at->lte(now()));
        $this->assertSame('processing', $matching->fresh()->status);
        $this->assertTrue($queued->fresh()->next_check_at->eq($later));
        $this->assertTrue($detached->fresh()->next_check_at->eq($later));
        $this->assertTrue($unrelated->fresh()->next_check_at->eq($later));
        Http::assertNothingSent();
    }

    public function test_sonarr_uses_tvdb_ids_and_seerr_notifications_do_not_change_requests(): void
    {
        Queue::fake();
        $this->sendHook('sonarr', ['eventType' => 'Download', 'series' => ['tvdbId' => 88]], self::SECRET.'-sonarr')->assertAccepted();
        $this->sendHook('seerr', ['notification_type' => 'MEDIA_AVAILABLE', 'media' => ['tmdbId' => 88]])->assertAccepted();
        Queue::assertPushed(ProcessIntegrationWebhook::class, fn (ProcessIntegrationWebhook $job) => $job->provider === 'sonarr' && $job->titleId === 88);
        Queue::assertPushed(ProcessIntegrationWebhook::class, fn (ProcessIntegrationWebhook $job) => $job->provider === 'seerr' && $job->titleId === null);
    }
}
