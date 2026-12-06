<?php

namespace Tests\Feature\Members;

use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The member pages' texts come from lang/*.json, in the site's language or the member's own. */
class MemberLocaleTest extends TestCase
{
    use RefreshDatabase;

    private function member(?string $locale = null): User
    {
        // Setup is done once there is an admin (RequireSetup).
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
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
        $this->assertNull($member->preferredLocale());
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
}
