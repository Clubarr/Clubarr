<?php

namespace Tests\Feature\Flows;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmailChangeLink;
use App\Notifications\NewSignIn;
use App\Notifications\PasswordResetLink;
use App\Services\LoginGuard;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-12345']);
        $admin->is_admin = true;
        $admin->save();
    }

    public function test_a_failed_sign_in_is_logged_without_what_was_typed(): void
    {
        $this->post('/login', ['email' => 'anna@example.com', 'password' => 'Wrong-pass-1'])->assertSessionHasErrors(['email']);

        $line = AuditLog::where('action', 'auth.failed')->sole();
        $this->assertSame($this->anna->id, $line->subject_id);
        $this->assertStringNotContainsString('Wrong-pass-1', json_encode($line->toArray()));
    }

    public function test_an_account_is_locked_after_too_many_failures_even_with_the_right_password(): void
    {
        for ($i = 0; $i < LoginGuard::MAX_FAILURES; $i++) {
            LoginGuard::failed('Anna@example.com ', $this->anna);
        }
        $this->assertSame(1, AuditLog::where('action', 'auth.locked')->count());

        $this->post('/login', ['email' => 'anna@example.com', 'password' => 'Member-pass-1'])->assertSessionHasErrors(['email']);
        $this->assertGuest();

        // Any email typed counts the same, so the lock says nothing about which accounts exist.
        $this->assertNull(LoginGuard::lockedFor('nobody@example.com'));
    }

    public function test_two_factor_sign_in_checks_a_code_before_authenticating(): void
    {
        $totp = new Google2FA;
        $secret = $totp->generateSecretKey();
        $this->anna->saveAppAuthenticationSecret($secret);

        $this->studio('/login', 'SignIn')->assertJsonPath('props.challenge', false);
        $this->post('/login', ['email' => $this->anna->email, 'password' => 'Member-pass-1'])->assertRedirect('/login');
        $this->assertGuest();
        $this->studio('/login', 'SignIn')->assertJsonPath('props.challenge', true);
        $this->post('/login/verify', ['code' => 'wrong'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/login/verify', ['code' => $totp->getCurrentOtp($secret)])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->anna);
    }

    public function test_two_factor_recovery_code_is_consumed(): void
    {
        $this->anna->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->anna->saveAppAuthenticationRecoveryCodes([Hash::make('1234567890-0987654321')]);
        $this->post('/login', ['email' => $this->anna->email, 'password' => 'Member-pass-1'])->assertRedirect('/login');
        $this->post('/login/verify', ['code' => '1234567890-0987654321', 'recovery' => true])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->anna);
        $this->assertSame([], $this->anna->fresh()->app_authentication_recovery_codes);
    }

    public function test_a_signed_password_reset_link_changes_the_password_once(): void
    {
        Notification::fake();
        $this->post('/password-reset/request', ['email' => $this->anna->email])->assertRedirect('/password-reset/request');
        Notification::assertSentTo($this->anna, PasswordResetLink::class);
        $this->post('/password-reset/request', ['email' => 'unknown@example.com'])->assertRedirect('/password-reset/request');

        $url = URL::signedRoute('filament.app.auth.password-reset.reset', ['email' => $this->anna->email, 'token' => Password::createToken($this->anna)]);
        $this->studio($url, 'PasswordReset')->assertJsonPath('props.resetting', true);
        $password = ['password' => 'New-pass-12345', 'password_confirmation' => 'New-pass-12345'];
        $this->post('/password-reset/reset', $password)->assertForbidden();
        $this->post($url, $password)->assertRedirect('/login');
        $this->assertTrue(Hash::check($password['password'], $this->anna->fresh()->password));
        $this->assertGuest();
        $this->post($url, $password)->assertSessionHasErrors('password');
    }

    public function test_a_new_device_is_mailed_but_not_the_first_one_or_a_known_one(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);

        LoginGuard::signedIn($this->anna); // first device: just joined
        Notification::assertNothingSent();
        $this->assertSame(1, $this->anna->knownDevices()->count());

        $this->anna->knownDevices()->update(['token_hash' => hash('sha256', $token = str_repeat('a', 40))]);
        request()->cookies->set(LoginGuard::COOKIE, $token);
        LoginGuard::signedIn($this->anna); // known
        Notification::assertNothingSent();

        request()->cookies->remove(LoginGuard::COOKIE);
        LoginGuard::signedIn($this->anna); // new
        Notification::assertSentTo($this->anna, NewSignIn::class);
        $this->assertSame(2, $this->anna->knownDevices()->count());

        app(SiteSettings::class)->set(['login_alerts' => '0']);
        LoginGuard::signedIn($this->anna);
        Notification::assertSentToTimes($this->anna, NewSignIn::class, 1);
    }

    public function test_signing_out_everywhere_else_keeps_this_browser(): void
    {
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert([
            ['id' => 'other', 'user_id' => $this->anna->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Mozilla/5.0 (iPhone) Safari/604.1', 'payload' => '', 'last_activity' => time()],
        ]);
        $this->actingAs($this->anna);

        $this->studio('/profile', 'MemberProfile')->assertSee('Safari on iPhone');
        $this->post('/profile/actions/sessions', ['password' => 'wrong'])->assertSessionHasErrors(['password']);
        $this->assertSame(1, DB::table('sessions')->where('id', 'other')->count());

        $this->post('/profile/actions/sessions', ['password' => 'Member-pass-1'])->assertRedirect('/profile');
        $this->assertSame(0, DB::table('sessions')->where('id', 'other')->count());
        $this->assertTrue(AuditLog::where('action', 'member.signed_out_others')->exists());
    }

    public function test_a_new_email_waits_for_the_link_when_mail_is_on(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $this->actingAs($this->anna);

        $this->post('/profile/actions/update', ['name' => 'Anna', 'email' => 'new@example.com', 'current_password' => 'Member-pass-1'])->assertRedirect('/profile');
        $this->assertSame('anna@example.com', $this->anna->fresh()->email);
        $verifyUrl = null;
        Notification::assertSentOnDemand(EmailChangeLink::class, function (EmailChangeLink $notification, array $channels, object $recipient) use (&$verifyUrl): bool {
            if ($recipient->routes['mail'] !== 'new@example.com') {
                return false;
            }
            $verifyUrl = $notification->toMail($recipient)->actionUrl;

            return true;
        });
        $this->get($verifyUrl)->assertRedirect('/profile');
        $this->assertSame('new@example.com', $this->anna->fresh()->email);
        $this->get($verifyUrl)->assertForbidden();

        app(SiteSettings::class)->set(['mail_enabled' => '0']);
        $this->post('/profile/actions/update', ['name' => 'Anna', 'email' => 'direct@example.com', 'current_password' => 'Member-pass-1'])->assertRedirect('/profile');
        $this->assertSame('direct@example.com', $this->anna->fresh()->email);
    }

    public function test_notes_to_members_also_go_to_discord(): void
    {
        app(SiteSettings::class)->set(['discord_client_id' => '111', 'discord_client_secret' => 'secret', 'discord_bot_token' => 'bot-token', 'discord_guild_id' => '222']);
        $this->anna->forceFill(['discord_id' => '444'])->save();
        Http::fake([
            'discord.com/api/v10/users/@me/channels' => Http::response(['id' => '555']),
            'discord.com/api/v10/channels/555/messages' => Http::response(['id' => '1']),
        ]);

        MemberRequests::tell($this->anna->fresh(), 'Your access is extended', 'Good news.');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/channels/555/messages') && str_contains((string) $r['content'], 'Your access is extended'));
    }
}
