<?php

namespace Tests\Feature\Flows;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Access\AccessCoordinator;
use App\Services\Access\LegacyAccessShadow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class AccessCoordinatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_writer_distinguishes_all_empty_and_selected_scopes(): void
    {
        Http::preventStrayRequests();
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $membership = app(LegacyAccessShadow::class)->import($member->id);
        $coordinator = app(AccessCoordinator::class);

        DB::transaction(function () use ($coordinator, $member, $membership, $server): void {
            $locked = $coordinator->requireMember($member->id);
            $coordinator->appendGrants($locked, $membership, $server->id, [], now());
            $this->assertDatabaseCount('access_grants', 1);
            $coordinator->appendGrants($locked, $membership, $server->id, ['music', 'music'], now());
            $this->assertDatabaseCount('access_grants', 2);
            $coordinator->appendGrants($locked, $membership, $server->id, null, now());
            $this->assertDatabaseHas('access_grants', ['access_membership_id' => $membership, 'media_server_id' => $server->id, 'library_id' => null, 'scope_key' => hash('sha256', 'all')]);
        });

        $this->assertDatabaseCount('access_grants', 3);
        $this->assertDatabaseHas('access_grants', ['library_id' => 'music', 'scope_key' => hash('sha256', 'library:music')]);
        Http::assertNothingSent();
    }

    public function test_invalid_mixed_scope_cannot_write_partial_or_all_library_grants(): void
    {
        $member = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        $member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $membership = app(LegacyAccessShadow::class)->import($member->id);
        $coordinator = app(AccessCoordinator::class);

        DB::transaction(function () use ($coordinator, $member, $membership, $server): void {
            $locked = $coordinator->requireMember($member->id);
            try {
                $coordinator->appendGrants($locked, $membership, $server->id, ['music', null], now());
                $this->fail('Invalid scope was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertDatabaseCount('access_grants', 1);
                $this->assertDatabaseMissing('access_grants', ['library_id' => null]);
            }
        });
    }

    public function test_grant_writer_rejects_another_members_membership(): void
    {
        $member = User::factory()->create(['access_expires_at' => null]);
        $other = User::factory()->create(['access_expires_at' => null]);
        $server = MediaServer::create(['name' => 'Home', 'type' => ServerType::Jellyfin, 'url' => 'https://jf.test', 'api_key' => 'secret']);
        $other->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => '42', 'status' => AccountStatus::Active, 'library_ids' => ['films']]);
        $membership = app(LegacyAccessShadow::class)->import($other->id);
        $coordinator = app(AccessCoordinator::class);

        DB::transaction(function () use ($coordinator, $member, $membership, $server): void {
            $this->expectException(InvalidArgumentException::class);
            $coordinator->appendGrants($coordinator->requireMember($member->id), $membership, $server->id, null, now());
        });
    }
}
