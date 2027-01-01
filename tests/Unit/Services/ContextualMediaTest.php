<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\ContextualMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContextualMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_safe_defaults_when_identity_is_empty(): void
    {
        $user = User::factory()->create();
        $service = new ContextualMedia;

        $payload = $service->for($user, []);

        $this->assertNull($payload['title']);
        $this->assertNull($payload['request']);
        $this->assertNull($payload['history']);
        $this->assertIsArray($payload['availability']);
        $this->assertContains('request', $payload['actions']);
    }

    public function test_payload_shape_is_stable(): void
    {
        $user = User::factory()->create();
        $service = new ContextualMedia;

        $payload = $service->for($user, ['title' => 'Example', 'type' => 'movie']);

        $this->assertArrayHasKey('title', $payload);
        $this->assertArrayHasKey('tmdb_id', $payload);
        $this->assertArrayHasKey('type', $payload);
        $this->assertArrayHasKey('availability', $payload);
        $this->assertArrayHasKey('request', $payload);
        $this->assertArrayHasKey('history', $payload);
        $this->assertArrayHasKey('actions', $payload);
        $this->assertSame('Example', $payload['title']);
        $this->assertSame('movie', $payload['type']);
    }
}
