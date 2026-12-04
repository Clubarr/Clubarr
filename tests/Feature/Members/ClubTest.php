<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\PushSubscription;
use App\Models\ServerAccount;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wish;
use App\Notifications\MemberNote;
use App\Notifications\MonthlyReportMail;
use App\Services\MemberRequests;
use App\Services\Requests;
use App\Services\SiteSettings;
use App\Services\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ClubTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $anna;

    private User $bo;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-123']);
        $this->bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Bo-pass-12345']);
        foreach ([$this->anna, $this->bo] as $i => $member) {
            ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'r'.$i, 'remote_username' => $member->name, 'status' => AccountStatus::Active]);
        }
    }

    private function as(User $user): void
    {
        $this->actingAs($user)->flushSession();
    }

    public function test_wish_catalog_uses_verified_title_metadata_from_radarr(): void
    {
        MediaServer::create(['name' => 'Cinema', 'type' => ServerType::Jellyfin, 'url' => 'https://media.test', 'api_key' => 'private-media-key',
            'is_enabled' => true, 'request_settings' => ['movie' => ['url' => 'https://radarr.test', 'key' => 'private-arr-key', 'profile' => 1, 'root' => '/films']]]);
        Http::preventStrayRequests()->fake(['radarr.test/api/v3/movie/lookup?*' => Http::response([
            ['title' => 'Dune', 'tmdbId' => 438631, 'year' => 2021, 'images' => [
                ['coverType' => 'poster', 'remoteUrl' => 'https://image.tmdb.org/t/p/original/duNePhoto.jpg'],
            ]],
        ])]);

        $this->actingAs($this->anna);
        $key = $this->getJson('/wishes/lookup?type=movie&q=Dune')->assertOk()->assertJsonPath('results.0.year', 2021)
            ->assertDontSee('private-arr-key')->json('results.0.key');
        $other = User::factory()->create();
        $this->flushSession()->actingAs($other)->post('/wishes', ['catalog_key' => $key])->assertSessionHasErrors('catalog_key');
        $this->flushSession()->actingAs($this->anna)->post('/wishes', ['catalog_key' => $key, 'title' => 'Incorrect'])->assertRedirect('/wishes');
        $this->studio('/wishes', 'MemberWishes')->assertJsonPath('props.open.0.title', 'Dune')
            ->assertJsonPath('props.open.0.poster', route('filament.app.tmdb', 'duNePhoto.jpg'));
        $this->post('/wishes', ['catalog_key' => $key])->assertRedirect('/wishes');
        $this->assertDatabaseCount('wishes', 1);
    }

    public function test_admin_queues_a_catalogue_wish_and_the_worker_syncs_it_without_charging_quota(): void
    {
        $server = MediaServer::create(['name' => 'Cinema', 'type' => ServerType::Jellyfin, 'url' => 'https://media.test', 'api_key' => 'key',
            'is_enabled' => true, 'request_settings' => ['movie' => ['url' => 'https://radarr.test', 'key' => 'secret', 'profile' => 1, 'root' => '/films']]]);
        $wish = Wish::create(['user_id' => $this->anna->id, 'title' => 'Dune', 'status' => 'open', 'votes' => 1,
            'catalog' => ['type' => 'movie', 'provider' => 'tmdb', 'id' => 438631]]);
        $wish->voters()->attach($this->anna);
        $this->anna->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'voter', 'status' => AccountStatus::Active]);
        $imported = false;
        $playable = false;
        Http::preventStrayRequests()->fake([
            'radarr.test/api/v3/movie?*' => function () use (&$imported) {
                return Http::response([['title' => 'Dune', 'id' => 12, 'tmdbId' => 438631, 'hasFile' => $imported, 'monitored' => true]]);
            },
            'radarr.test/api/v3/command' => Http::response(['id' => 10], 201),
            'media.test/Users/voter' => Http::response(['Id' => 'voter', 'Policy' => ['IsDisabled' => false, 'IsAdministrator' => false]]),
            'media.test/Users/voter/Items?*' => function () use (&$playable) {
                return Http::response(['Items' => $playable ? [
                    ['Id' => 'dune', 'Type' => 'Movie', 'ProviderIds' => ['Tmdb' => '438631'], 'MediaSources' => [['Id' => 'film']]],
                ] : []]);
            },
        ]);
        $path = '/admin/wishes/'.$wish->id;
        $payload = ['target' => $server->id, 'season' => 0, 'cost' => 1];
        $this->actingAs($this->anna)->post($path.'/queue', $payload)->assertForbidden();
        $this->admin->forceFill(['request_limit' => 0])->save();
        $this->flushSession()->actingAs($this->admin);
        $this->getJson($path.'/quote?target='.$server->id)->assertOk()->assertJsonPath('seasons.0.cost', 1);
        $this->from('/admin/wishes')->post($path.'/queue', $payload)->assertRedirect('/admin/wishes');
        $this->post($path.'/queue', $payload)->assertConflict();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        Http::assertSent(fn (Request $request) => $request->url() === 'https://radarr.test/api/v3/command' && $request['movieIds'] === [12]);
        $this->studio('/admin/wishes', 'AdminDecisions')->assertJsonPath('props.records.data.0.request.status', 'processing');
        $this->assertSame([], app(Requests::class)->recent($this->admin));
        $imported = true;
        $this->travel(15)->minutes();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->flushSession()->actingAs($this->anna);
        $this->studio('/wishes', 'MemberWishes')->assertJsonPath('props.open.0.request.status', 'available')
            ->assertJsonPath('props.open.0.request.label', 'Imported · awaiting library confirmation')->assertDontSee('secret');
        $playable = true;
        $this->travel(61)->minutes();
        $this->artisan('clubarr:check-requests')->assertSuccessful();
        $this->studio('/wishes', 'MemberWishes')->assertJsonPath('props.open.0.request.status', 'ready')
            ->assertJsonPath('props.open.0.request.checking', false);
        $this->assertDatabaseCount('media_requests', 1);
        $this->assertSame($wish->id, MediaRequest::sole()->wish_id);
    }

    public function test_members_wish_and_vote_and_the_voters_hear_when_it_is_added(): void
    {
        Notification::fake();
        $this->as($this->anna);
        $this->post('/wishes', ['title' => 'Dune:  Part Two', 'note' => 'In 4K?']);
        $wish = Wish::sole();
        $this->assertSame(['Dune: Part Two', 1], [$wish->title, $wish->votes]);

        $this->as($this->bo);
        $this->get('/wishes')->assertOk()->assertSee('Dune: Part Two');
        $this->post('/wishes/'.$wish->id.'/vote', ['on' => true])->assertRedirect('/wishes');
        $this->assertSame(2, $wish->fresh()->votes);
        $this->post('/wishes', ['title' => 'dune: part two']); // the same wish: one more vote, not a new one
        $this->assertSame([1, 2], [Wish::count(), $wish->fresh()->votes]);
        $this->post('/wishes/'.$wish->id.'/vote', ['on' => false])->assertRedirect('/wishes');
        $this->assertSame(1, $wish->fresh()->votes);
        $this->post('/wishes/'.$wish->id.'/vote', ['on' => true])->assertRedirect('/wishes');

        $this->as($this->admin);
        $url = '/admin/wishes';
        $this->studio($url, 'AdminDecisions')->assertJsonPath('props.records.data.0.votes', 2);
        $this->from($url)->post($url.'/'.$wish->id, ['decision' => 'added', 'answer' => 'In the Films library'])->assertRedirect($url);
        $this->assertSame('added', $wish->fresh()->status);
        Notification::assertSentTo([$this->anna, $this->bo], MemberNote::class);

        $this->as($this->anna);
        $this->memberAccess(highlights: true)->assertSee('Dune: Part Two was wished for and is on the server now');
        $this->post('/wishes/'.$wish->id.'/vote', ['on' => true])->assertRedirect('/wishes'); // decided: no more votes
        $this->assertSame(2, $wish->fresh()->votes);

        app(SiteSettings::class)->set(['wishes_enabled' => '0']);
        $this->get('/wishes')->assertForbidden();
    }

    public function test_the_activity_feed_names_no_other_member(): void
    {
        $this->bo->forceFill(['name' => 'Zebulon Quist'])->save();
        $this->as($this->anna);
        $this->memberAccess(highlights: true)->assertSee('1 new member this week')->assertDontSee('Zebulon');
    }

    public function test_push_only_to_real_push_services_and_the_words_are_fetched_with_the_members_sign_in(): void
    {
        $this->as($this->anna);
        foreach (['http://fcm.googleapis.com/fcm/send/x', 'https://evil.example/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.example/x', 'https://user@fcm.googleapis.com/x', 'https://10.0.0.1/x'] as $bad) {
            $this->postJson('/push/subscribe', ['endpoint' => $bad])->assertStatus(422);
        }
        $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123';
        $this->postJson('/push/subscribe', ['endpoint' => $endpoint])->assertOk();
        $this->assertSame($this->anna->id, PushSubscription::sole()->user_id);

        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push('', 201)->push('', 410)]);
        MemberRequests::tell($this->anna, 'Your wish came true', 'Dune is on the server now.');
        Http::assertSent(function (Request $request) use ($endpoint) {
            [$jwt, $key] = [preg_match('/vapid t=([^,]+), k=(\S+)/', $request->header('Authorization')[0] ?? '', $m) ? $m[1] : '', $m[2] ?? ''];
            [$head, $claims, $signature] = explode('.', $jwt);
            $raw = base64_decode(strtr($signature, '-_', '+/'));
            $der = $this->der(substr($raw, 0, 32), substr($raw, 32));
            $public = base64_decode(strtr($key, '-_', '+/'));
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$public), 64)."-----END PUBLIC KEY-----\n";

            return $request->url() === $endpoint && $request->body() === ''
                && json_decode(base64_decode(strtr($claims, '-_', '+/')), true)['aud'] === 'https://fcm.googleapis.com'
                && openssl_verify($head.'.'.$claims, $der, $pem, OPENSSL_ALGO_SHA256) === 1;
        });

        $this->getJson('/push/inbox')->assertOk()->assertJson(['messages' => [['title' => 'Your wish came true', 'body' => 'Dune is on the server now.']]]);
        $this->getJson('/push/inbox')->assertJson(['messages' => []]); // each once
        $this->flushSession();
        $this->as($this->bo);
        $this->getJson('/push/inbox')->assertJson(['messages' => []]);
        auth()->logout();
        $this->getJson('/push/inbox')->assertStatus(401);
        $this->assertStringNotContainsString('PRIVATE', (string) Setting::where('key', 'push_private_key')->value('value')); // stored encrypted

        app(WebPush::class)->wake($this->anna);
        $this->assertSame(0, PushSubscription::count()); // gone devices are forgotten
    }

    public function test_full_admins_get_the_monthly_report(): void
    {
        Notification::fake();
        $moderator = new User(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Mod-pass-12345']);
        $moderator->is_admin = true;
        $moderator->admin_role = 'moderator';
        $moderator->save();
        Wish::create(['title' => 'Severance', 'votes' => 3]);

        Artisan::call('clubarr:monthly-report');
        Notification::assertSentTo($this->admin, MonthlyReportMail::class, function (MonthlyReportMail $mail) {
            $html = (string) $mail->toMail($this->admin)->render();

            return str_contains($html, 'Severance (3 votes)') && str_contains($html, 'Home:');
        });
        Notification::assertNotSentTo([$moderator, $this->anna], MonthlyReportMail::class);

        app(SiteSettings::class)->set(['monthly_report' => '0']);
        Notification::fake();
        Artisan::call('clubarr:monthly-report');
        Notification::assertNothingSent();
    }

    /** r and s as a DER signature, for openssl_verify. */
    private function der(string $r, string $s): string
    {
        $int = function (string $v) {
            $v = ltrim($v, "\0");
            if ($v === '' || ord($v[0]) > 0x7F) {
                $v = "\0".$v;
            }

            return "\x02".chr(strlen($v)).$v;
        };
        $body = $int($r).$int($s);

        return "\x30".chr(strlen($body)).$body;
    }
}
