<?php

namespace Tests\Feature\Members;

use App\Http\Middleware\ApplySiteLocale;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Notifications\MemberNote;
use App\Notifications\PlainNote;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use App\Support\MemberNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The member pages' texts come from lang/*.json, in the site's language or the member's own. */
class MemberLocaleTest extends TestCase
{
    use RefreshDatabase;

    private function member(?string $locale = null, string $email = 'anna@example.com'): User
    {
        // Setup is done once there is an admin (RequireSetup).
        if (! User::where('is_admin', true)->exists()) {
            $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
            $admin->is_admin = true;
            $admin->save();
        }
        $member = User::create(['name' => 'Anna', 'email' => $email, 'password' => 'Member-pass-1']);
        $member->forceFill(['access_expires_at' => now()->addMonth(), 'locale' => $locale])->save();

        return $member;
    }

    public function test_english_shares_no_lines(): void
    {
        app(SiteSettings::class)->set(['locale' => 'en']);
        $this->actingAs($this->member());

        $this->studio('/help', 'MemberHelp')
            ->assertJsonPath('props.locale', 'en')
            ->assertJsonPath('props.locales.da', 'Dansk')
            ->assertJsonPath('props.translations', []);
    }

    public function test_shared_props_carry_danish_lines_when_site_is_danish(): void
    {
        app(SiteSettings::class)->set(['locale' => 'da']);
        $this->actingAs($this->member());
        $danish = json_decode((string) file_get_contents(lang_path('da.json')), true);

        $response = $this->studio('/help', 'MemberHelp')->assertJsonPath('props.locale', 'da');
        $this->assertSame(count($danish), count($response->json('props.translations')));
        $english = array_key_first($danish);
        $this->assertSame($danish[$english], $response->json('props.translations')[$english]);
    }

    public function test_member_locale_overrides_site_locale(): void
    {
        app(SiteSettings::class)->set(['locale' => 'en']);
        $member = $this->member('da');
        $this->actingAs($member);

        $this->studio('/help', 'MemberHelp')->assertJsonPath('props.locale', 'da');
        $this->assertSame('da', $member->preferredLocale());
    }

    public function test_unknown_member_locale_falls_back_to_site_locale(): void
    {
        app(SiteSettings::class)->set(['locale' => 'da']);
        $member = $this->member('xx');
        $this->actingAs($member);

        $this->studio('/help', 'MemberHelp')->assertJsonPath('props.locale', 'da');
        $this->assertNull($member->ownLocale());
        $this->assertSame('da', $member->preferredLocale());
    }

    public function test_mail_to_a_member_without_a_choice_is_in_the_sites_language_whoever_sends_it(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['locale' => 'da']);
        $member = $this->member();
        $admin = User::where('is_admin', true)->firstOrFail();
        $admin->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en'); // as during the English-speaking admin's request

        $member->notify(new PlainNote('Subject', 'Anna', 'Text'));
        Notification::assertSentTo($member, PlainNote::class, fn ($notification, $channels, $notifiable, $locale) => $locale === 'da');
    }

    public function test_admin_pages_stay_in_the_sites_language(): void
    {
        app(SiteSettings::class)->set(['locale' => 'da']);
        $this->member();
        $admin = User::where('is_admin', true)->firstOrFail();
        $admin->forceFill(['locale' => 'en'])->save();

        $request = Request::create('/admin');
        $request->setUserResolver(fn () => $admin);
        $route = new Route('GET', '/admin', []);
        $route->name('filament.admin.studio.overview');
        $request->setRouteResolver(fn () => $route);
        (new ApplySiteLocale)->handle($request, fn () => response('ok'));

        $this->assertSame('da', app()->getLocale());
    }

    public function test_once_props_are_left_out_when_the_browser_has_them(): void
    {
        app(SiteSettings::class)->set(['locale' => 'da']);
        $this->actingAs($this->member());
        $key = array_key_first($this->studio('/help', 'MemberHelp')->json('onceProps'));

        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/help')) ?? '', 'X-Inertia-Except-Once-Props' => $key];
        $response = $this->get('/help', $headers)->assertOk();
        $this->assertArrayNotHasKey('translations', $response->json('props'));
    }

    public function test_member_chooses_a_language_and_can_go_back_to_the_sites(): void
    {
        app(SiteSettings::class)->set(['locale' => 'en']);
        $member = $this->member();
        $this->actingAs($member);
        $this->studio('/help', 'MemberHelp')->assertJsonPath('props.urls.locale', route('filament.app.profile.locale'));

        $this->from('/help')->post('/profile/locale', ['locale' => 'da'])->assertRedirect('/help');
        $this->assertSame('da', $member->fresh()->locale);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.locale_changed', 'actor_id' => $member->id]);

        $this->from('/help')->post('/profile/locale', ['locale' => ''])->assertRedirect('/help');
        $this->assertNull($member->fresh()->locale);
    }

    public function test_a_language_clubarr_does_not_have_is_refused(): void
    {
        $member = $this->member();
        $this->actingAs($member);

        $this->from('/help')->post('/profile/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->assertNull($member->fresh()->locale);
    }

    public function test_translations_are_sent_once_per_language(): void
    {
        app(SiteSettings::class)->set(['locale' => 'da']);
        $this->actingAs($this->member());

        $once = $this->studio('/help', 'MemberHelp')->json('onceProps');
        $keys = array_keys(array_filter($once, fn (array $entry) => $entry['prop'] === 'translations'));
        $this->assertCount(1, $keys);
        // The key names the language, so switching language fetches the new lines.
        $this->assertStringStartsWith('translations-da-', $keys[0]);
    }

    public function test_a_danish_member_gets_danish_request_messages(): void
    {
        app(SiteSettings::class)->set(['locale' => 'en', 'mail_enabled' => '1', 'site_name' => 'Kino']);
        $anna = $this->member('da');
        $english = $this->member(null, 'bob@example.com');
        Notification::fake();
        $danish = json_decode((string) file_get_contents(lang_path('da.json')), true);
        $subject = 'Your access is extended';
        $text = 'Good news: your access now lasts until :date.';
        $this->assertArrayHasKey($subject, $danish);
        $this->assertArrayHasKey($text, $danish);

        foreach ([$anna, $english] as $member) {
            MemberRequests::tell($member, fn () => __($subject), fn () => __($text, ['date' => '1 May 2027']), MemberNotifications::MEMBERSHIP);
        }

        $mail = fn (User $member): MailMessage => Notification::sent($member, MemberNote::class)->sole()->toMail($member);
        $this->assertSame('Kino: '.$danish[$subject], $mail($anna)->subject);
        $this->assertContains(str_replace(':date', '1 May 2027', $danish[$text]), $mail($anna)->introLines);
        $this->assertSame('Kino: '.$subject, $mail($english)->subject);
        $this->assertContains('Good news: your access now lasts until 1 May 2027.', $mail($english)->introLines);
        // The sending code puts the site's language back afterwards.
        $this->assertSame('en', app()->getLocale());
    }
}
