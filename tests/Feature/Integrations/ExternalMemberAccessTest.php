<?php

namespace Tests\Feature\Integrations;

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalMemberAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_access_lookup_requires_explicit_scope_and_returns_only_access_state(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['access_expires_at' => now()->addMonth()->startOfSecond()]);
        [$key, $token] = ApiKey::issue('External membership', false, $admin);
        $headers = ['Authorization' => 'Bearer '.$token];
        $url = '/api/v1/members/'.$member->id.'/access';

        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, $headers)->assertForbidden();
        $key->forceFill(['scopes' => ['access:read']])->save();

        $this->getJson($url, $headers)->assertOk()->assertExactJson([
            'id' => $member->id,
            'paused' => false,
            'access_expires_at' => $member->access_expires_at->toIso8601String(),
        ]);
        $this->getJson('/api/v1/members/'.$admin->id.'/access', $headers)->assertNotFound();
        $this->getJson('/api/v1/members', $headers)->assertForbidden();
    }
}
