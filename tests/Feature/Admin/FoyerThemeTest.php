<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\Setting;
use App\Models\User;
use App\Services\SiteSettings;
use App\Services\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Foyer: the theme new sites start on, and older sites keep theirs. */
class FoyerThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_site_starts_on_foyer_with_its_tokens(): void
    {
        $this->assertSame('foyer', Theme::current());
        $this->assertSame('#e8b44c', Theme::accentHex());
        $this->assertSame('Bricolage Grotesque', Theme::displayFont());

        $html = $this->followingRedirects()->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('css/themes/foyer.css', (string) $html);
        $this->assertStringContainsString('--cb-accent-hex:#e8b44c', (string) $html);
        $this->assertStringContainsString('--cb-on-accent:#1a1c22', (string) $html);
        $this->assertStringContainsString('bricolage-grotesque', (string) $html);
    }

    public function test_the_admins_own_font_is_used_for_headings_too(): void
    {
        app(SiteSettings::class)->set(['font' => 'Poppins']);

        $this->assertNull(Theme::displayFont());
        $this->assertStringNotContainsString('bricolage-grotesque', (string) $this->followingRedirects()->get('/login')->getContent());
    }

    public function test_text_on_the_accent_is_dark_or_white_whichever_reads_better(): void
    {
        app(SiteSettings::class)->set(['brand_color' => '#e8b44c']);
        $this->assertSame('#1a1c22', Theme::onAccentHex());
        app(SiteSettings::class)->set(['brand_color' => '#1d4ed8']);
        $this->assertSame('#ffffff', Theme::onAccentHex());
    }

    public function test_the_membership_card_shows_the_member_their_access_and_servers(): void
    {
        $member = User::create(['name' => 'Sofie Jensen', 'email' => 'sofie@example.com', 'password' => 'Member-pass-1234']);
        $member->access_expires_at = now()->addMonth();
        $member->save();
        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Biografen', 'url' => 'http://jf.local', 'api_key' => 'k']);
        ServerAccount::create(['user_id' => $member->id, 'media_server_id' => $server->id, 'remote_id' => 'a', 'remote_username' => 'sofie', 'status' => AccountStatus::Active]);

        $this->blade('<x-cb.pass :member="$member" :accounts="$member->serverAccounts" />', ['member' => $member->fresh()])
            ->assertSee('Sofie Jensen')->assertSee('Member since')->assertSee('Valid until')->assertSee('Biografen')
            ->assertSee('cb-dot is-ok', false);

        $member->access_expires_at = now()->subDay();
        $member->save();
        $this->blade('<x-cb.pass :member="$member" :accounts="collect()" />', ['member' => $member->fresh()])->assertSee('Access ended');
    }

    public function test_the_invitation_ticket_has_a_stub_with_the_access_and_the_last_day(): void
    {
        $this->blade('<x-cb.ticket :days="90" expires="13 December 2026">Welcome</x-cb.ticket>')
            ->assertSee('Welcome')->assertSee('90 days')->assertSee('Use by')->assertSee('13 December 2026');
        $this->blade('<x-cb.ticket>Welcome</x-cb.ticket>')->assertSee('Until it is ended')->assertDontSee('Use by');
    }

    public function test_shared_measurements_cannot_inject_arbitrary_css(): void
    {
        $this->blade('<x-bars :values="$values" height="10px;background:red" />', ['values' => ['one' => 4]])
            ->assertDontSee('background:red', false)->assertSee('100%', false);
        $this->blade('<x-cb.meter percent="125" style="position:fixed" />')
            ->assertDontSee('position:fixed', false)->assertSee('aria-valuenow="100"', false);
        $this->blade('<x-bars :values="$values" height="8rem" />', ['values' => ['zero' => 0]])
            ->assertSee('8rem', false);
    }

    public function test_numbers_are_one_strip_in_foyer_and_panels_elsewhere(): void
    {
        $items = [['Plays', 3], ['Hours', 7]];
        $this->blade('<x-cb.stats :items="$items" />', ['items' => $items])->assertSee('cb-stats-cell', false)->assertSee('--cb-n:2', false);

        app(SiteSettings::class)->set(['theme' => 'streaming']);
        $this->blade('<x-cb.stats :items="$items" />', ['items' => $items])->assertDontSee('cb-stats-cell', false)->assertSee('cb-stat-value', false);
    }

    public function test_an_existing_site_that_never_chose_a_theme_stays_on_streaming(): void
    {
        $migration = require database_path('migrations/2026_12_10_000100_keep_the_theme_of_existing_sites.php');

        // A new site (nobody there yet): Foyer.
        $migration->up();
        $this->assertSame('foyer', Theme::current());

        // A site with people that never chose: Streaming, as before the update.
        User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $migration->up();
        $this->assertSame('streaming', Theme::current());

        // A site that chose a theme keeps it.
        app(SiteSettings::class)->set(['theme' => 'classic']);
        $migration->up();
        $this->assertSame('classic', Theme::current());
        $this->assertSame('classic', Setting::where('key', 'theme')->value('value'));
    }
}
