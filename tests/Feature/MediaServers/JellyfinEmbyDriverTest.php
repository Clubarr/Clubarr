<?php

namespace Tests\Feature\MediaServers;

use App\Enums\ServerType;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JellyfinEmbyDriverTest extends TestCase
{
    use RefreshDatabase;

    private function server(ServerType $type = ServerType::Jellyfin): MediaServer
    {
        return MediaServer::create(['type' => $type, 'name' => 'Home', 'url' => 'http://jf.local:8096/', 'api_key' => 'secret-key-123']);
    }

    public function test_the_key_is_stored_encrypted_and_never_serialized(): void
    {
        $server = $this->server();
        $this->assertNotSame('secret-key-123', \DB::table('media_servers')->value('api_key'));
        $this->assertSame('secret-key-123', $server->fresh()->api_key);
        $this->assertArrayNotHasKey('api_key', $server->toArray());
    }

    public function test_a_new_user_gets_only_the_chosen_libraries_and_is_never_admin(): void
    {
        Http::fake([
            'jf.local:8096/Users/New' => Http::response(['Id' => 'u1', 'Name' => 'anna']),
            'jf.local:8096/Users/u1' => Http::response(['Id' => 'u1', 'Policy' => ['IsAdministrator' => true, 'EnableAllFolders' => true]]),
            'jf.local:8096/Users/u1/Policy' => Http::response(null, 204),
        ]);

        $user = $this->server()->driver()->createUser('anna', 'pw-123456', ['lib1', 'lib2']);

        $this->assertSame('u1', $user->id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Users/New') && $r['Name'] === 'anna' && $r['Password'] === 'pw-123456'
            && $r->header('Authorization')[0] === 'MediaBrowser Token="secret-key-123"');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Users/u1/Policy') && $r['IsAdministrator'] === false
            && $r['EnableAllFolders'] === false && $r['EnabledFolders'] === ['lib1', 'lib2']);
    }

    public function test_a_user_whose_policy_fails_is_removed_again(): void
    {
        Http::fake([
            'jf.local:8096/Users/New' => Http::response(['Id' => 'u1']),
            'jf.local:8096/Users/u1' => Http::sequence()->push(['Id' => 'u1', 'Policy' => []])->push(null, 204),
            'jf.local:8096/Users/u1/Policy' => Http::response('boom', 500),
        ]);

        try {
            $this->server()->driver()->createUser('anna', 'pw-123456', null);
            $this->fail('expected an exception');
        } catch (MediaServerException) {
        }
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Users/u1'));
    }

    public function test_a_taken_name_is_told_apart(): void
    {
        Http::fake(['jf.local:8096/Users/New' => Http::response('A user with the name \'anna\' already exists.', 400)]);

        try {
            $this->server()->driver()->createUser('anna', 'pw-123456', null);
            $this->fail('expected an exception');
        } catch (MediaServerException $e) {
            $this->assertTrue($e->userTaken);
        }
    }

    public function test_administrators_are_never_changed(): void
    {
        Http::fake(['jf.local:8096/Users/admin1' => Http::response(['Id' => 'admin1', 'Policy' => ['IsAdministrator' => true]])]);
        $driver = $this->server()->driver();

        foreach ([fn () => $driver->disable('admin1', 'x'), fn () => $driver->delete('admin1', 'x'), fn () => $driver->setPassword('admin1', 'new-password')] as $change) {
            try {
                $change();
                $this->fail('expected a refusal');
            } catch (MediaServerException $e) {
                $this->assertSame(403, $e->status);
            }
        }
        Http::assertSentCount(3); // only the three reads
    }

    public function test_disable_keeps_the_policy_and_sets_is_disabled(): void
    {
        Http::fake([
            'jf.local:8096/Users/u1' => Http::response(['Id' => 'u1', 'Policy' => ['EnableAllFolders' => false, 'EnabledFolders' => ['a']]]),
            'jf.local:8096/Users/u1/Policy' => Http::response(null, 204),
        ]);
        $this->server()->driver()->disable('u1', 'anna');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/Policy') && $r['IsDisabled'] === true && $r['EnabledFolders'] === ['a']);
    }

    public function test_emby_uses_the_library_guid_and_removes_a_user_without_password(): void
    {
        Http::fake([
            'jf.local:8096/Library/MediaFolders' => Http::response(['Items' => [['Id' => '3', 'Guid' => 'g-3', 'Name' => 'Movies']]]),
            'jf.local:8096/Users/New' => Http::response(['Id' => 'e1']),
            'jf.local:8096/Users/e1/Password' => Http::response('nope', 500),
            'jf.local:8096/Users/e1' => Http::response(null, 204),
        ]);
        $driver = $this->server(ServerType::Emby)->driver();
        $this->assertSame('g-3', $driver->libraries()[0]->id);

        $this->expectException(MediaServerException::class);
        try {
            $driver->createUser('anna', 'pw-123456', null);
        } finally {
            Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Users/e1'));
        }
    }

    public function test_errors_never_contain_the_key_and_bad_addresses_are_refused(): void
    {
        Http::fake(['jf.local:8096/*' => Http::response('invalid token secret-key-123-abcdefghijklmnopqrstuvwxyz', 500)]);
        try {
            $this->server()->driver()->test();
        } catch (MediaServerException $e) {
            $this->assertStringNotContainsString('secret-key-123-abcdefghijklmnopqrstuvwxyz', $e->getMessage());
        }

        foreach (['ftp://x', 'http://user:pw@host', 'http://host/?a=1', 'not a url'] as $bad) {
            $server = MediaServer::make(['type' => ServerType::Jellyfin, 'name' => 'x', 'url' => $bad, 'api_key' => 'k']);
            try {
                $server->driver();
                $this->fail($bad.' was accepted');
            } catch (MediaServerException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_a_user_made_by_a_call_that_got_no_answer_is_removed_again(): void
    {
        // "Make the user" timed out, but the server made it (with its default access to everything).
        $made = false;
        Http::fake(function (Request $r) use (&$made) {
            if (str_ends_with($r->url(), '/Users/New')) {
                $made = true;
                throw new ConnectionException('cURL error 28: Operation timed out');
            }
            if ($r->method() === 'GET' && str_ends_with($r->url(), '/Users')) {
                return Http::response(array_merge(
                    [['Id' => 'old-anna', 'Name' => 'Anna', 'Policy' => ['IsAdministrator' => false]]], // another user, a different name: kept
                    $made ? [['Id' => 'half-made', 'Name' => 'anna2', 'Policy' => ['IsAdministrator' => false]]] : [],
                ));
            }

            return Http::response(null, 204);
        });

        try {
            $this->server()->driver()->createUser('anna2', 'pw-123456', null);
            $this->fail('No exception');
        } catch (MediaServerException $e) {
            $this->assertNull($e->status);
        }
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Users/half-made'));
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Users/old-anna'));
    }

    public function test_a_user_who_had_the_name_before_or_an_answered_failure_is_never_removed(): void
    {
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '/Users/New')) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            // The same user before and after: it was not made by this call.
            return $r->method() === 'GET' ? Http::response([['Id' => 'existing', 'Name' => 'Anna', 'Policy' => ['IsAdministrator' => false]]]) : Http::response(null, 204);
        });
        try {
            $this->server()->driver()->createUser('anna', 'pw-123456', null);
        } catch (MediaServerException) {
        }
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');

        Http::swap(new Factory); // a new fake for the second case
        Http::fake(['jf.local:8096/Users/New' => Http::response(['message' => 'boom'], 500), 'jf.local:8096/Users' => Http::response([])]);
        try {
            $this->server()->driver()->createUser('ben', 'pw-123456', null);
        } catch (MediaServerException $e) {
            $this->assertSame(500, $e->status);
        }
        Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
    }

    public function test_strict_access_observation_requires_an_exact_ordinary_user_policy(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'jf.local:8096/Users/u1' => Http::response(['Id' => 'u1', 'Policy' => [
                'IsAdministrator' => false, 'IsDisabled' => false, 'EnableAllFolders' => false,
                'EnabledFolders' => ['music', 'films', 'music'],
            ]]),
        ]);

        $driver = $this->server()->driver();
        $this->assertSame(['enabled' => true, 'all' => false, 'libraries' => ['films', 'music']], $driver->observedAccess('u1', strict: true));
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET');
    }

    public function test_strict_observation_rejects_admin_and_incomplete_or_malformed_policy(): void
    {
        Http::preventStrayRequests();
        $base = ['IsAdministrator' => false, 'IsDisabled' => false, 'EnableAllFolders' => false, 'EnabledFolders' => ['films']];
        Http::fake(['jf.local:8096/Users/u1' => Http::sequence()
            ->push(['Id' => 'u1', 'Policy' => array_replace($base, ['IsAdministrator' => true])])
            ->push(['Id' => 'u1', 'Policy' => array_diff_key($base, ['IsAdministrator' => true])])
            ->push(['Id' => 'u1', 'Policy' => array_replace($base, ['EnabledFolders' => ['films', null]])])
            ->push(['Id' => 'u1', 'Policy' => array_replace($base, ['EnableAllFolders' => null])])
            ->push(['Id' => 'u1', 'Policy' => array_replace($base, ['EnabledFolders' => ['']])])
            ->push(['Id' => 'other', 'Policy' => $base])]);

        $driver = $this->server()->driver();
        for ($i = 0; $i < 6; $i++) {
            try {
                $driver->observedAccess('u1', strict: true);
                $this->fail('Unverified policy was accepted.');
            } catch (MediaServerException) {
                $this->assertTrue(true);
            }
        }
        Http::assertSentCount(6);
    }
}
