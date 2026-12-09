<?php

namespace Tests\Feature\Admin;

use App\Enums\ServerType;
use App\Jobs\SendAdminAlert;
use App\Models\MediaServer;
use App\Models\User;
use App\Notifications\Welcome;
use App\Services\AdminAlerts;
use App\Services\AlertChannels;
use App\Services\Audit;
use App\Services\MailTexts;
use App\Services\ServerSync;
use App\Services\SiteSettings;
use App\Services\UpdateCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AlertsAndUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'https://discord.com/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz_-123';

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $this->actingAs($admin);
    }

    public function test_only_discord_webhooks_are_accepted(): void
    {
        foreach ([self::HOOK, 'https://ptb.discord.com/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz'] as $good) {
            app(SiteSettings::class)->set(['alerts_webhook_url' => $good]);
            $this->assertSame($good, AdminAlerts::webhook());
        }
        foreach (['http://discord.com/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz', 'https://evil.example/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz',
            'https://discord.com.evil.example/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz', 'https://192.168.1.1/x'] as $bad) {
            app(SiteSettings::class)->set(['alerts_webhook_url' => $bad]);
            $this->assertNull(AdminAlerts::webhook(), $bad);
        }
    }

    public function test_events_can_be_turned_off_one_by_one(): void
    {
        Queue::fake();
        $this->post('/admin/alerts', ['alerts_webhook_url' => self::HOOK, 'events' => ['server_down'], 'test' => false])
            ->assertRedirect('/admin/alerts')->assertSessionHasNoErrors();

        Audit::log('waitlist.joined');
        Queue::assertNothingPushed();

        $server = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        Http::fake(['jf.local/*' => Http::response('', 500)]);
        try {
            app(ServerSync::class)->check($server);
        } catch (\Throwable) {
        }
        Queue::assertPushed(SendAdminAlert::class, fn ($job) => str_contains($job->text, 'Home'));

        // None chosen means none, not "all".
        $this->post('/admin/alerts', ['events' => [], 'test' => false])->assertSessionHasNoErrors();
        $this->assertFalse(AdminAlerts::enabled('server_down'));
        $this->assertFalse(AdminAlerts::enabled('member_joined'));
    }

    public function test_the_alert_goes_to_the_webhook_without_mentions_and_the_url_stays_secret(): void
    {
        Http::fake(['discord.com/*' => Http::response(null, 204)]);
        app(SiteSettings::class)->set(['alerts_webhook_url' => self::HOOK]);

        (new SendAdminAlert('@everyone hi'))->handle();

        Http::assertSent(fn ($r) => $r->url() === self::HOOK && $r['allowed_mentions'] === ['parse' => []]);
        $this->assertStringNotContainsString('abcdefghijklmnop', (string) $this->studio('/admin/alerts', 'AdminAlertSettings')->getContent());
    }

    public function test_each_channel_gets_its_own_alert_and_tokens_stay_out_of_the_page_and_the_log(): void
    {
        Queue::fake();
        $this->post('/admin/alerts', [
            'events' => array_keys(AdminAlerts::EVENTS), 'test' => false,
            'alerts_ntfy_url' => 'https://ntfy.example.com/clubarr-secret-topic', 'alerts_ntfy_token' => 'tk_ntfy_secret',
            'alerts_telegram_token' => '123456:ABCdefGHIjklMNOpqrSTUvwxYZ0123456789', 'alerts_telegram_chat' => '-1001234567890',
            'alerts_gotify_url' => 'https://gotify.example.com', 'alerts_gotify_token' => 'gotify_secret',
            'alerts_hook_url' => 'https://hooks.example.com/in/clubarr', 'alerts_hook_secret' => 'hmac-secret',
        ])->assertRedirect('/admin/alerts')->assertSessionHasNoErrors();
        $this->assertSame(['ntfy', 'telegram', 'gotify', 'webhook'], AlertChannels::configured());
        $html = (string) $this->studio('/admin/alerts', 'AdminAlertSettings')->getContent();
        foreach (['clubarr-secret-topic', 'tk_ntfy_secret', 'ABCdefGHI', 'gotify_secret', 'hmac-secret', 'hooks.example.com/in'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }

        Audit::log('waitlist.joined');
        Queue::assertPushed(SendAdminAlert::class, 4);

        Http::fake(['*' => Http::response(['ok' => true])]);
        foreach (['ntfy', 'telegram', 'gotify', 'webhook'] as $channel) {
            (new SendAdminAlert('Hello', $channel))->handle();
        }
        Http::assertSent(fn ($r) => $r->url() === 'https://ntfy.example.com/' && $r['topic'] === 'clubarr-secret-topic' && $r->header('Authorization')[0] === 'Bearer tk_ntfy_secret');
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.telegram.org/bot123456:') && $r['chat_id'] === '-1001234567890');
        Http::assertSent(fn ($r) => $r->url() === 'https://gotify.example.com/message' && $r->header('X-Gotify-Key')[0] === 'gotify_secret');
        Http::assertSent(fn ($r) => $r->url() === 'https://hooks.example.com/in/clubarr' && $r['text'] === 'Hello'
            && $r->header('X-Clubarr-Signature')[0] === 'sha256='.hash_hmac('sha256', $r->body(), 'hmac-secret'));
    }

    public function test_an_admin_can_test_and_remove_a_notification_channel(): void
    {
        Http::preventStrayRequests()->fake(['discord.com/*' => Http::response(null, 204)]);
        $this->post('/admin/alerts', ['events' => [], 'alerts_webhook_url' => self::HOOK, 'test' => true])
            ->assertRedirect('/admin/alerts')->assertInertiaFlash('alertResults', [['text' => 'Sent to Discord.', 'ok' => true]]);
        Http::assertSent(fn ($request) => $request->url() === self::HOOK);
        $this->delete('/admin/alerts/discord')->assertRedirect('/admin/alerts');
        $this->assertNull(AdminAlerts::webhook());
    }

    public function test_a_failed_alert_names_the_channel_but_not_the_token(): void
    {
        app(SiteSettings::class)->set(['alerts_telegram_token' => '123456:ABCdefGHIjklMNOpqrSTUvwxYZ0123456789', 'alerts_telegram_chat' => '-100123']);
        Http::fake(['*' => Http::response('nope', 500)]);
        try {
            AlertChannels::send('telegram', 'Hello');
            $this->fail('No exception');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('ABCdefGHI', $e->getMessage());
            $this->assertStringContainsString('Telegram', $e->getMessage());
        }
    }

    public function test_update_check_uses_the_canonical_organization_repository(): void
    {
        $this->assertSame('https://api.github.com/repos/Clubarr/Clubarr/releases?per_page=20', UpdateCheck::releasesUrl());
        $this->assertSame('https://github.com/Clubarr/Clubarr/releases', UpdateCheck::releasesPage());
    }

    public function test_a_newer_release_shows_and_is_told_once(): void
    {
        Queue::fake();
        app(SiteSettings::class)->set(['alerts_webhook_url' => self::HOOK]);
        config(['clubarr.version' => '0.3.0-beta']);
        Http::fake(['api.github.com/*' => Http::response([
            ['tag_name' => 'v0.3.1-beta', 'html_url' => 'https://github.com/Clubarr/Clubarr/releases/tag/v0.3.1-beta', 'draft' => false],
            ['tag_name' => 'v9.9.9', 'draft' => true],
            ['tag_name' => 'v0.2.3-beta', 'draft' => false],
        ])]);

        $update = app(UpdateCheck::class)->run();
        $this->assertSame('0.3.1-beta', $update['version']);
        $this->assertSame('https://github.com/Clubarr/Clubarr/releases/tag/v0.3.1-beta', $update['url']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.github.com/repos/Clubarr/Clubarr/releases?per_page=20');
        app(UpdateCheck::class)->run();
        Queue::assertPushed(SendAdminAlert::class, 1);
        $this->studio('/admin/management', 'AdminManagement')->assertJsonPath('props.update.version', '0.3.1-beta')->assertJsonPath('props.site.version', '0.3.0-beta');

        app(SiteSettings::class)->set(['update_check' => '0', 'internal_latest_version' => '']);
        $this->assertNull(app(UpdateCheck::class)->run());
    }

    public function test_a_stable_installation_is_never_offered_a_prerelease(): void
    {
        config(['clubarr.version' => '1.0.0']);
        Http::fake(['api.github.com/*' => Http::response([
            ['tag_name' => 'v1.1.0-beta.1', 'draft' => false, 'prerelease' => true],
            ['tag_name' => 'v1.1.0-rc.1', 'draft' => false, 'prerelease' => false], // a prerelease version even if not flagged
            ['tag_name' => 'v1.0.1', 'html_url' => 'https://github.com/Clubarr/Clubarr/releases/tag/v1.0.1', 'draft' => false, 'prerelease' => false],
        ])]);
        $this->assertSame('1.0.1', app(UpdateCheck::class)->run()['version']);

        app(SiteSettings::class)->set(['internal_latest_version' => '']);
        Http::swap(new Factory); // a fresh fake: earlier stubs would still answer
        Http::fake(['api.github.com/*' => Http::response([['tag_name' => 'v1.1.0-beta.1', 'draft' => false, 'prerelease' => true]])]);
        $this->assertNull(app(UpdateCheck::class)->run());
    }

    public function test_a_prerelease_installation_sees_newer_prereleases_and_stable(): void
    {
        config(['clubarr.version' => '1.0.0-rc.1']);
        Http::fake(['api.github.com/*' => Http::response([
            ['tag_name' => 'v1.0.0-rc.2', 'draft' => false, 'prerelease' => true],
            ['tag_name' => 'v1.0.0', 'draft' => false, 'prerelease' => false],
        ])]);
        $this->assertSame('1.0.0', app(UpdateCheck::class)->run()['version']);
    }

    public function test_a_redirect_from_github_is_not_taken_as_no_new_version(): void
    {
        // A renamed repository answers 301; it must not look like "nothing new" (the check never follows redirects).
        config(['clubarr.version' => '0.3.0-beta']);
        Http::fake(['api.github.com/*' => Http::response('', 301, ['Location' => 'https://api.github.com/repositories/1/releases'])]);
        Log::spy();

        $this->assertNull(app(UpdateCheck::class)->run());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'HTTP 301'))->once();
        $this->assertSame('', (string) app(SiteSettings::class)->get('internal_latest_version'));
    }

    public function test_mail_texts_written_by_the_admin_are_used_and_empty_means_the_default(): void
    {
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);
        $this->assertStringContainsString('Your account is ready', implode(' ', (new Welcome)->toMail($member)->introLines));

        $this->post('/admin/mail-texts', ['mail_text_welcome_subject' => 'Hej {name}!', 'mail_text_welcome_body' => "Velkommen til {site}.\n\nGod fornøjelse."])
            ->assertRedirect('/admin/mail-texts')->assertSessionHasNoErrors();
        $mail = (new Welcome)->toMail($member);
        $this->assertSame('Hej Anna!', $mail->subject);
        $this->assertSame(['Velkommen til Clubarr Next.', 'God fornøjelse.'], $mail->introLines);
    }

    public function test_notification_routes_and_delivery_history_are_scoped_and_secret_free(): void
    {
        Queue::fake();
        app(SiteSettings::class)->set(['alerts_webhook_url' => self::HOOK, 'alerts_ntfy_url' => 'https://ntfy.example.com/secret-topic']);
        $this->post('/admin/alerts', ['events' => ['waitlist_joined'], 'test' => false,
            'eventChannels' => ['waitlist_joined' => ['discord']]])->assertSessionHasNoErrors();
        Audit::log('waitlist.joined');
        Queue::assertPushed(SendAdminAlert::class, 1);
        Queue::assertPushed(SendAdminAlert::class, fn ($job) => $job->channel === 'discord');
        Http::fake(['discord.com/*' => Http::response(null, 204)]);
        $job = new SendAdminAlert('private message content', 'discord');
        $job->handle();
        $job->handle();
        Http::assertSentCount(1);
        $page = $this->studio('/admin/alert-center', 'AdminAlertCenter')
            ->assertJsonPath('props.delivery.counts.accepted', 1)
            ->assertJsonPath('props.delivery.recent.0.channel', 'discord')
            ->assertJsonPath('props.delivery.recent.0.attempts', 1);
        $this->assertStringNotContainsString('private message content', $page->getContent());
        $this->assertStringNotContainsString('secret-topic', $page->getContent());
        $this->post('/admin/alerts', ['events' => ['waitlist_joined'], 'test' => false, 'eventChannels' => ['waitlist_joined' => ['invalid']]])
            ->assertSessionHasErrors('eventChannels.waitlist_joined.0');
    }

    public function test_failed_and_skipped_delivery_states_are_not_accepted(): void
    {
        app(SiteSettings::class)->set(['alerts_webhook_url' => self::HOOK]);
        Http::fake(['discord.com/*' => Http::response('', 500)]);
        $job = new SendAdminAlert('test');
        try {
            $job->handle();
            $this->fail('Expected failure');
        } catch (\RuntimeException $error) {
            $job->failed($error);
        }
        (new SendAdminAlert('not configured', 'ntfy'))->handle();
        $this->studio('/admin/alert-center', 'AdminAlertCenter')
            ->assertJsonPath('props.delivery.counts.failed', 1)
            ->assertJsonPath('props.delivery.counts.skipped', 1)
            ->assertJsonPath('props.delivery.counts.accepted', 0);
    }

    public function test_request_ready_template_can_be_saved_and_discord_redirect_is_not_success(): void
    {
        $this->post('/admin/mail-texts', ['mail_text_request_ready_subject' => 'Ready: {title}', 'mail_text_request_ready_body' => 'Watch on {server}'])
            ->assertSessionHasNoErrors();
        $mail = MailTexts::apply(new MailMessage, 'request_ready',
            ['title' => 'Example movie', 'server' => 'Example server'], 'Default', ['Default body']);
        $this->assertSame('Ready: Example movie', $mail->subject);
        $this->assertSame(['Watch on Example server'], $mail->introLines);
        app(SiteSettings::class)->set(['alerts_webhook_url' => self::HOOK]);
        Http::fake(['discord.com/*' => Http::response('', 302, ['Location' => 'https://other.example'])]);
        $this->expectException(\RuntimeException::class);
        AlertChannels::send('discord', 'Test');
    }

    public function test_optional_repeat_cooldown_does_not_change_default_routing(): void
    {
        Queue::fake();
        app(SiteSettings::class)->set(['alerts_webhook_url' => self::HOOK]);
        $this->post('/admin/alerts', ['events' => ['waitlist_joined'], 'test' => false, 'repeatMinutes' => 2])
            ->assertSessionHasNoErrors();
        Audit::log('waitlist.joined');
        Audit::log('waitlist.joined');
        Queue::assertPushed(SendAdminAlert::class, 1);
        $this->travel(3)->minutes();
        Audit::log('waitlist.joined');
        Queue::assertPushed(SendAdminAlert::class, 2);
    }
}
