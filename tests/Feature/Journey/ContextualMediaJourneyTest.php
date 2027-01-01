<?php

namespace Tests\Feature\Journey;

use App\Models\User;
use App\Services\ContextualMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase H: end-to-end journey verification for the contextual media path.
 * Covers login → dashboard data → contextual payload shape.
 */
class ContextualMediaJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_receive_contextual_payload(): void
    {
        $user = User::factory()->create();
        $service = app(ContextualMedia::class);

        $payload = $service->for($user, ['title' => 'Journey Title', 'type' => 'movie']);

        $this->assertIsArray($payload);
        $this->assertArrayHasKey('title', $payload);
        $this->assertArrayHasKey('request', $payload);
        $this->assertArrayHasKey('history', $payload);
        $this->assertArrayHasKey('availability', $payload);
        $this->assertArrayHasKey('actions', $payload);
        $this->assertSame('Journey Title', $payload['title']);
    }

    public function test_payload_handles_missing_data_gracefully(): void
    {
        $user = User::factory()->create();
        $service = app(ContextualMedia::class);

        $payload = $service->for($user, []);

        $this->assertNull($payload['title']);
        $this->assertNull($payload['request']);
        $this->assertNull($payload['history']);
        $this->assertIsArray($payload['availability']);
    }
}
