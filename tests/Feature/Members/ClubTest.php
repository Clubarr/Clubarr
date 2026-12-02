<?php

namespace Tests\Feature\Members;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Filament\Admin\Resources\Wishes\Pages\ListWishes;
use App\Filament\App\Pages\MyAccess;
use App\Filament\App\Pages\Wishes;
use App\Models\MediaServer;
use App\Models\PushSubscription;
use App\Models\ServerAccount;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wish;
use App\Notifications\MemberNote;
use App\Notifications\MonthlyReportMail;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use App\Services\WebPush;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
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

    private function as(User $user, string $panel = 'app'): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel($panel);
    }

    public function test_members_wish_and_vote_and_the_voters_hear_when_it_is_added(): void
    {
        Notification::fake();
        $this->as($this->anna);
        Livewire::test(Wishes::class)->callAction('wish', ['title' => 'Dune:  Part Two', 'note' => 'In 4K?']);
        $wish = Wish::sole();
        $this->assertSame(['Dune: Part Two', 1], [$wish->title, $wish->votes]);

        $this->as($this->bo);
        Livewire::test(Wishes::class)->assertSee('Dune: Part Two')->callAction(TestAction::make('vote')->arguments(['wish' => $wish->id]));
        $this->assertSame(2, $wish->fresh()->votes);
        Livewire::test(Wishes::class)->callAction('wish', ['title' => 'dune: part two']); // the same wish: one more vote, not a new one
        $this->assertSame([1, 2], [Wish::count(), $wish->fresh()->votes]);
        Livewire::test(Wishes::class)->callAction(TestAction::make('vote')->arguments(['wish' => $wish->id])); // takes it back
        $this->assertSame(1, $wish->fresh()->votes);
        Livewire::test(Wishes::class)->callAction(TestAction::make('vote')->arguments(['wish' => $wish->id]));

        $this->as($this->admin, 'admin');
        Livewire::test(ListWishes::class)->assertCanSeeTableRecords([$wish])
            ->callAction(TestAction::make('added')->table($wish), ['answer' => 'In the Films library']);
        $this->assertSame('added', $wish->fresh()->status);
        Notification::assertSentTo([$this->anna, $this->bo], MemberNote::class);

        $this->as($this->anna);
        Livewire::test(MyAccess::class)->assertSee('Dune: Part Two was wished for and is on the server now');
        Livewire::test(Wishes::class)->callAction(TestAction::make('vote')->arguments(['wish' => $wish->id])); // decided: no more votes
        $this->assertSame(2, $wish->fresh()->votes);

        app(SiteSettings::class)->set(['wishes_enabled' => '0']);
        $this->get('/wishes')->assertForbidden();
    }

    public function test_the_activity_feed_names_no_other_member(): void
    {
        $this->bo->forceFill(['name' => 'Zebulon Quist'])->save();
        $this->as($this->anna);
        Livewire::test(MyAccess::class)->assertSee('1 new member this week')->assertDontSee('Zebulon');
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
