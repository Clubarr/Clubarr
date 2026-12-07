<?php

namespace Tests\Feature\Members;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** A member turns two-factor sign-in on and off from their own page, with the password as proof. */
class MemberTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Member-pass-1';

    private User $anna;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $this->anna = $this->member('Anna', 'anna@example.com');
        $this->bob = $this->member('Bob', 'bob@example.com');
    }

    private function member(string $name, string $email): User
    {
        $member = User::create(['name' => $name, 'email' => $email, 'password' => self::PASSWORD]);
        $member->forceFill(['access_expires_at' => now()->addMonth()])->save();

        return $member;
    }

    /** Runs the start step and returns the pending secret the member would see once. */
    private function start(User $member): string
    {
        $this->actingAs($member)->post('/profile/two-factor/start', ['password' => self::PASSWORD])->assertRedirect('/profile');
        $secret = session('clubarr.two_factor_setup.secret');
        $this->assertIsString($secret);

        return $secret;
    }

    /** @return list<string> the recovery codes shown after enabling */
    private function enable(User $member): array
    {
        $secret = $this->start($member);
        $this->post('/profile/two-factor/enable', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/profile')->assertSessionHasNoErrors();
        // A real request loads the member afresh; the test guard keeps the old object.
        $this->actingAs($member->fresh());
        $codes = $this->profile()->json('flash.recoveryCodes');
        $this->assertIsArray($codes);

        return $codes;
    }

    private function profile(): TestResponse
    {
        return $this->studio('/profile', 'MemberProfile');
    }

    public function test_start_needs_the_current_password(): void
    {
        $this->actingAs($this->anna)->post('/profile/two-factor/start', ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        $this->post('/profile/two-factor/start', [])->assertSessionHasErrors('password');

        $this->assertNull(session('clubarr.two_factor_setup'));
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
        $this->assertFalse($this->profile()->json('props.account.twoFactor'));
    }

    public function test_start_hands_the_secret_over_once_and_saves_none_yet(): void
    {
        $secret = $this->start($this->anna);

        $this->assertNull($this->anna->fresh()->app_authentication_secret);
        $page = $this->profile();
        $this->assertSame($secret, $page->json('flash.twoFactorSetup.secret'));
        $this->assertStringContainsString(rawurlencode($secret), $page->json('flash.twoFactorSetup.uri'));
        // The secret is a one-time flash, never a prop and never on the next page.
        $this->assertStringNotContainsString($secret, json_encode($page->json('props')));
        $this->assertNull($this->profile()->json('flash.twoFactorSetup'));
    }

    public function test_a_member_with_two_factor_cannot_start_again(): void
    {
        $this->anna->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        $this->actingAs($this->anna)->post('/profile/two-factor/start', ['password' => self::PASSWORD])->assertStatus(409);
        $this->assertSame('JBSWY3DPEHPK3PXP', $this->anna->fresh()->app_authentication_secret);
    }

    public function test_enable_needs_the_code_for_the_pending_secret(): void
    {
        $secret = $this->start($this->anna);
        $totp = new Google2FA;
        $wrong = (string) (((int) $totp->getCurrentOtp($secret) + 1) % 1000000);

        $this->post('/profile/two-factor/enable', ['code' => str_pad($wrong, 6, '0', STR_PAD_LEFT)])->assertSessionHasErrors('code');
        $this->post('/profile/two-factor/enable', ['code' => 'abc'])->assertSessionHasErrors('code');
        // A code for some other secret is no proof either.
        $this->post('/profile/two-factor/enable', ['code' => $totp->getCurrentOtp($totp->generateSecretKey(16))])->assertSessionHasErrors('code');
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'member.two_factor_enabled']);

        $this->post('/profile/two-factor/enable', ['code' => $totp->getCurrentOtp($secret)])->assertRedirect('/profile')->assertSessionHasNoErrors();
        $this->assertSame($secret, $this->anna->fresh()->app_authentication_secret);
        $this->assertCount(8, $this->anna->fresh()->app_authentication_recovery_codes);
    }

    public function test_enable_without_starting_is_refused(): void
    {
        $this->actingAs($this->anna)->post('/profile/two-factor/enable', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
    }

    public function test_a_stale_setup_is_refused(): void
    {
        $secret = $this->start($this->anna);
        $this->travel(6)->minutes();

        $this->post('/profile/two-factor/enable', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasErrors('code');
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
    }

    public function test_a_pending_setup_does_not_carry_over_to_another_member(): void
    {
        $secret = $this->start($this->anna);
        $this->flushSession();

        $this->actingAs($this->bob)->withSession(['clubarr.two_factor_setup' => session('clubarr.two_factor_setup') ?? ['id' => $this->anna->id, 'secret' => $secret, 'passwordStamp' => hash('sha256', $this->anna->getAuthPassword()), 'until' => now()->addMinutes(5)->timestamp]])
            ->post('/profile/two-factor/enable', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasErrors('code');
        $this->assertNull($this->bob->fresh()->app_authentication_secret);
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
    }

    public function test_secrets_and_recovery_codes_stay_out_of_props_and_the_audit_log(): void
    {
        $secret = $this->start($this->anna);
        $codes = $this->enable($this->anna);

        $page = $this->profile();
        $this->assertTrue($page->json('props.account.twoFactor'));
        $this->assertNull($page->json('flash.recoveryCodes'));
        $everywhere = $page->getContent();
        $this->assertStringNotContainsString($secret, $everywhere);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $everywhere);
        }

        $logged = AuditLog::query()->get()->map(fn (AuditLog $row) => json_encode($row->toArray()))->implode("\n");
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.two_factor_enabled', 'actor_id' => $this->anna->id]);
        $this->assertStringNotContainsString($secret, $logged);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $logged);
        }
        // Recovery codes are stored hashed.
        foreach ($this->anna->fresh()->app_authentication_recovery_codes as $stored) {
            $this->assertStringNotContainsString($stored, implode(' ', $codes));
        }
    }

    public function test_disable_needs_the_password_and_a_valid_code(): void
    {
        $this->enable($this->anna);
        $secret = $this->anna->fresh()->app_authentication_secret;
        $totp = new Google2FA;
        // The enabling code is spent; the next 30-second step is still inside the accepted window.
        $next = $totp->oathTotp($secret, $totp->getTimestamp() + 1);

        $this->post('/profile/two-factor/disable', ['password' => 'wrong-password', 'code' => $next])->assertSessionHasErrors('password');
        $this->post('/profile/two-factor/disable', ['password' => self::PASSWORD, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/profile/two-factor/disable', ['password' => self::PASSWORD])->assertSessionHasErrors('code');
        $this->assertSame($secret, $this->anna->fresh()->app_authentication_secret);

        $this->post('/profile/two-factor/disable', ['password' => self::PASSWORD, 'code' => $next])->assertRedirect('/profile')->assertSessionHasNoErrors();
        $fresh = $this->anna->fresh();
        $this->assertNull($fresh->app_authentication_secret);
        $this->assertNull($fresh->app_authentication_recovery_codes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.two_factor_disabled', 'actor_id' => $this->anna->id]);
        $this->actingAs($fresh);
        $this->assertFalse($this->profile()->json('props.account.twoFactor'));
    }

    public function test_a_used_code_cannot_disable_it_again(): void
    {
        $secret = $this->start($this->anna);
        $code = (new Google2FA)->getCurrentOtp($secret);
        $this->post('/profile/two-factor/enable', ['code' => $code])->assertRedirect('/profile')->assertSessionHasNoErrors();
        $this->actingAs($this->anna->fresh());

        // Replay the exact code used to enable two-factor, even if the TOTP clock has advanced.
        $this->post('/profile/two-factor/disable', ['password' => self::PASSWORD, 'code' => $code])->assertSessionHasErrors('code');
        $this->assertSame($secret, $this->anna->fresh()->app_authentication_secret);
    }

    public function test_disable_without_two_factor_is_refused(): void
    {
        $this->actingAs($this->anna)->post('/profile/two-factor/disable', ['password' => self::PASSWORD, 'code' => '123456'])->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'member.two_factor_disabled']);
    }

    public function test_an_admin_cannot_disable_two_factor_while_it_is_required(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '1']);
        $admin = User::where('is_admin', true)->sole();
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->actingAs($admin)->withSession(['clubarr.two_factor_passed' => true]);
        $code = (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');

        $this->post('/profile/two-factor/disable', ['password' => 'Admin-pass-1234', 'code' => $code])->assertForbidden();
        $this->assertSame('JBSWY3DPEHPK3PXP', $admin->fresh()->app_authentication_secret);

        // When the site stops requiring it, the admin may.
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->post('/profile/two-factor/disable', ['password' => 'Admin-pass-1234', 'code' => $code])->assertRedirect('/profile');
        $this->assertNull($admin->fresh()->app_authentication_secret);
    }

    public function test_new_recovery_codes_need_the_password_and_replace_the_old_ones(): void
    {
        $old = $this->enable($this->anna);

        $this->post('/profile/two-factor/recover', ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'member.two_factor_recovery_changed']);

        $this->post('/profile/two-factor/recover', ['password' => self::PASSWORD])->assertRedirect('/profile');
        $new = $this->profile()->json('flash.recoveryCodes');
        $this->assertCount(8, $new);
        $this->assertNotSame($old, $new);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.two_factor_recovery_changed', 'actor_id' => $this->anna->id]);
        $logged = AuditLog::query()->get()->map(fn (AuditLog $row) => json_encode($row->toArray()))->implode("\n");
        foreach ([...$old, ...$new] as $code) {
            $this->assertStringNotContainsString($code, $logged);
        }
        $service = app(TwoFactor::class);
        $this->assertFalse($service->consumeRecoveryCode($this->anna->fresh(), $old[0]));
        $this->assertTrue($service->consumeRecoveryCode($this->anna->fresh(), $new[0]));
    }

    public function test_new_recovery_codes_need_two_factor_to_be_on(): void
    {
        $this->actingAs($this->anna)->post('/profile/two-factor/recover', ['password' => self::PASSWORD])->assertForbidden();
        $this->assertNull($this->anna->fresh()->app_authentication_recovery_codes);
    }

    public function test_a_recovery_code_works_once(): void
    {
        $codes = $this->enable($this->anna);
        $service = app(TwoFactor::class);

        $this->assertTrue($service->consumeRecoveryCode($this->anna->fresh(), $codes[0]));
        $this->assertFalse($service->consumeRecoveryCode($this->anna->fresh(), $codes[0]));
        $this->assertCount(7, $this->anna->fresh()->app_authentication_recovery_codes);
        $this->assertTrue($service->consumeRecoveryCode($this->anna->fresh(), $codes[1]));
        $this->assertFalse($service->consumeRecoveryCode($this->anna->fresh(), 'not-a-real-code'));
    }

    public function test_the_endpoints_only_act_on_the_signed_in_member(): void
    {
        $this->bob->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->bob->saveAppAuthenticationRecoveryCodes([Hash::make('1234567890-0987654321')]);
        $bobCode = (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');

        // Whatever a request names, Anna's calls change nothing about Bob.
        $this->actingAs($this->anna);
        $this->post('/profile/two-factor/disable', ['password' => self::PASSWORD, 'code' => $bobCode, 'user_id' => $this->bob->id, 'id' => $this->bob->id])->assertSessionHasErrors('code');
        $this->post('/profile/two-factor/recover', ['password' => self::PASSWORD, 'user_id' => $this->bob->id])->assertForbidden();
        $this->post('/profile/two-factor/start', ['password' => self::PASSWORD, 'user_id' => $this->bob->id])->assertRedirect('/profile');

        $bob = $this->bob->fresh();
        $this->assertSame('JBSWY3DPEHPK3PXP', $bob->app_authentication_secret);
        $this->assertTrue(Hash::check('1234567890-0987654321', $bob->app_authentication_recovery_codes[0]));
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
    }

    public function test_guests_cannot_reach_the_endpoints(): void
    {
        foreach (['start', 'enable', 'disable', 'recover'] as $step) {
            $this->post('/profile/two-factor/'.$step, ['password' => self::PASSWORD, 'code' => '123456'])->assertRedirect();
        }
        $this->assertNull($this->anna->fresh()->app_authentication_secret);
    }

    public function test_the_endpoints_are_throttled(): void
    {
        foreach (['start', 'enable', 'disable', 'recover'] as $step) {
            $route = Route::getRoutes()->getByName('filament.app.profile.two-factor.'.$step);
            $this->assertNotNull($route, $step);
            $this->assertContains('throttle:10,1,member-two-factor', $route->gatherMiddleware());
        }

        $this->actingAs($this->anna);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post('/profile/two-factor/start', ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        }
        $this->post('/profile/two-factor/start', ['password' => 'wrong-password'])->assertStatus(429);
    }
}
