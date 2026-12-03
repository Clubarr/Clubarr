<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Jobs\SendNewsletter;
use App\Models\Newsletter;
use App\Models\SentMail;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Notifications\NewsletterMail;
use App\Notifications\Welcome;
use App\Services\MailInbox;
use App\Services\SiteSettings;
use App\Services\Tickets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1', 'site_name' => 'Kino']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
        $this->anna = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Anna-pass-123']);
    }

    private function asAdmin(): void
    {
        $this->actingAs($this->admin);
    }

    public function test_smtp_and_imap_passwords_are_retained_without_returning_them(): void
    {
        $this->asAdmin();
        $settings = app(SiteSettings::class);
        $this->post('/admin/mail', ['action' => 'save', 'mail_enabled' => true, 'imap_enabled' => true])
            ->assertSessionHasErrors(['mail_host', 'mail_port', 'mail_from_address', 'imap_host', 'imap_port', 'imap_username']);
        $this->post('/admin/mail', [
            'action' => 'save', 'mail_enabled' => true, 'mail_host' => 'smtp.example.com', 'mail_port' => 587,
            'mail_from_address' => 'club@example.com', 'mail_password' => 'private-smtp', 'imap_password' => 'private-imap',
        ])->assertRedirect('/admin/mail')->assertSessionHasNoErrors();
        $this->post('/admin/mail', ['action' => 'save', 'mail_password' => '', 'imap_password' => ''])
            ->assertRedirect('/admin/mail')->assertSessionHasNoErrors();
        $this->assertSame('private-smtp', $settings->get('mail_password'));
        $this->assertSame('private-imap', $settings->get('imap_password'));
        $this->studio('/admin/mail', 'AdminMailSettings')->assertDontSee('private-smtp')->assertDontSee('private-imap');
    }

    public function test_mails_carry_the_site_and_the_signature(): void
    {
        app(SiteSettings::class)->set(['mail_signature' => "Cheers,\nThe <Kino> crew", 'mail_footer' => 'A private club']);
        $html = (string) (new Welcome)->toMail($this->anna)->render();

        $this->assertStringContainsString('Kino', $html);
        $this->assertStringContainsString('The &lt;Kino&gt; crew', $html); // plain text, escaped
        $this->assertStringContainsString('A private club', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_the_mail_log_keeps_words_only_for_mails_without_private_links(): void
    {
        $this->anna->notify(new Welcome);
        $this->anna->notify(new InvitationLink('https://kino.example/join/SECRETCODE'));

        $welcome = SentMail::where('kind', 'Welcome')->sole();
        $invite = SentMail::where('kind', 'InvitationLink')->sole();
        $this->assertSame([$this->anna->id, 'anna@example.com'], [$welcome->user_id, $welcome->to]);
        $this->assertNotNull($welcome->html);
        $this->assertNull($invite->html);
        $this->assertNull($invite->text);
        $this->assertStringNotContainsString('SECRETCODE', (string) SentMail::query()->toBase()->where('id', $welcome->id)->value('html')); // and stored encrypted
        $this->assertStringNotContainsString('Welcome', (string) SentMail::query()->toBase()->where('id', $welcome->id)->value('html'));

        $this->asAdmin();
        $this->studio('/admin/mail-log', 'AdminMailLog')
            ->assertJsonPath('props.entries.data.0.hasWords', false)
            ->assertJsonPath('props.entries.data.1.hasWords', true);
        $this->getJson('/admin/mail-log/'.$invite->id.'/preview')->assertNotFound();
        $this->post('/admin/mail-log/'.$invite->id.'/resend')->assertNotFound();
        $this->getJson('/admin/mail-log/'.$welcome->id.'/preview')->assertOk()->assertJsonPath('html', $welcome->html);
        $this->from('/admin/mail-log')->post('/admin/mail-log/'.$welcome->id.'/resend')->assertRedirect('/admin/mail-log');
        $this->assertSame(2, SentMail::where('kind', null)->orWhere('kind', 'Welcome')->count()); // the resent one is logged too

        app(SiteSettings::class)->set(['mail_log_days' => '0']);
        $this->anna->notify(new Welcome);
        $this->assertSame(3, SentMail::count());
        Artisan::call('clubarr:housekeeping');
        $this->assertSame(0, SentMail::count());
    }

    public function test_limited_admins_do_not_see_the_mail_log(): void
    {
        $helper = new User(['name' => 'Helper', 'email' => 'helper@example.com', 'password' => 'Helper-pass-1234']);
        $helper->is_admin = true;
        $helper->admin_role = 'moderator';
        $helper->save();
        $this->actingAs($helper);
        foreach (['/admin/mail-log', '/admin/mail', '/admin/mail-texts', '/admin/newsletters', '/admin/newsletters/create'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_a_newsletter_goes_once_to_those_who_asked_and_they_can_leave(): void
    {
        Notification::fake();
        $bo = User::create(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'Bo-pass-12345']);
        $this->anna->forceFill(['newsletter' => true])->save();
        $newsletter = Newsletter::create(['subject' => 'Autumn', 'body' => 'Hello all', 'status' => 'scheduled', 'send_at' => now()->subMinute()]);

        Artisan::call('clubarr:newsletters');
        Notification::assertSentTo($this->anna, NewsletterMail::class);
        Notification::assertNotSentTo([$bo, $this->admin], NewsletterMail::class);
        $this->assertSame(['sent', 1], [$newsletter->fresh()->status, $newsletter->fresh()->recipients]);
        $this->assertFalse(SendNewsletter::start($newsletter->fresh())); // never twice

        $mail = (new NewsletterMail($newsletter))->toMail($this->anna);
        $url = NewsletterUnsubscribeController::url($this->anna);
        $this->assertStringContainsString(e($url), (string) $mail->render());

        $this->get($url)->assertOk()->assertSee('Unsubscribe');
        $this->assertTrue($this->anna->fresh()->newsletter); // opening the link only asks
        $this->post('/newsletter/leave/'.$this->anna->id)->assertForbidden(); // not signed
        $this->post('/newsletter/leave/'.$bo->id.'?'.parse_url($url, PHP_URL_QUERY))->assertForbidden(); // someone else's signature
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertFalse($this->anna->fresh()->newsletter);
    }

    public function test_admins_send_now_and_members_turn_it_on_themselves(): void
    {
        Notification::fake();
        $this->actingAs($this->anna);
        $this->post('/profile/actions/preferences', ['newsletter' => true])->assertRedirect('/profile');
        $this->assertTrue($this->anna->fresh()->newsletter);

        $this->flushSession();
        $this->asAdmin();
        $draft = ['subject' => 'News', 'body' => 'Text', 'include_new' => false];
        $this->post('/admin/newsletters', $draft + ['send_at' => now()->addDay()->format('Y-m-d\TH:i')])
            ->assertRedirect('/admin/newsletters');
        $newsletter = Newsletter::sole();
        $this->assertSame('scheduled', $newsletter->status);
        $this->studio('/admin/newsletters/'.$newsletter->id.'/edit', 'AdminNewsletter')->assertJsonPath('props.newsletter.subject', 'News');
        $this->post('/admin/newsletters/'.$newsletter->id, $draft + ['send_at' => ''])->assertRedirect('/admin/newsletters');
        $this->assertSame('draft', $newsletter->fresh()->status);
        $this->from('/admin/newsletters')->post('/admin/newsletters/'.$newsletter->id.'/actions', ['action' => 'send'])
            ->assertRedirect('/admin/newsletters');
        Notification::assertSentTo($this->anna, NewsletterMail::class);
        $this->assertSame('sent', $newsletter->fresh()->status);
        $this->post('/admin/newsletters/'.$newsletter->id, $draft)->assertForbidden();
    }

    public function test_answers_by_mail_land_in_the_ticket_only_from_its_own_address(): void
    {
        Notification::fake();
        $ticket = app(Tickets::class)->open($this->anna, 'playback', 'Dune stutters', 'Help', null);
        app(Tickets::class)->reply($ticket, $this->admin, 'Try again?', true);
        $tag = $ticket->mailTag();
        $mail = fn (string $from, string $subject, string $body, string $extra = '') => "From: {$from}\r\nTo: kino@example.com\r\nSubject: {$subject}\r\n{$extra}Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n{$body}";

        $inbox = app(MailInbox::class);
        $this->assertSame('no_ticket', $inbox->process($mail('anna@example.com', 'Re: Kino: Dune', 'Hi')));
        $this->assertSame('no_ticket', $inbox->process($mail('anna@example.com', 'Re: [#'.$ticket->id.'-00000000]', 'Hi'))); // a guessed tag
        $this->assertSame('wrong_sender', $inbox->process($mail('Mallory <mallory@example.com>', 'Re: '.$tag, 'Hi')));
        $this->assertSame('automatic', $inbox->process($mail('anna@example.com', 'Re: '.$tag, 'Away', "Auto-Submitted: auto-replied\r\n")));

        $body = "It works now, tak!\r\nS=C3=B8ren says hi\r\n\r\nOn Mon, 1 Dec 2026 at 10:00, Kino <kino@example.com> wrote:\r\n> Try again?\r\n";
        $this->assertSame('added', $inbox->process($mail('"Anna" <ANNA@example.com>', '=?UTF-8?Q?Re:_Kino:_?= '.$tag, $body)));
        $last = $ticket->messages()->reorder('id', 'desc')->first();
        $this->assertSame(["It works now, tak!\nSøren says hi", 'mail', false], [$last->body, $last->via, $last->from_staff]);
        $this->assertSame('open', $ticket->fresh()->status);
    }

    public function test_quoted_mail_is_cut_from_html_and_outlook_answers(): void
    {
        $inbox = app(MailInbox::class);
        $this->assertSame('Yes please', $inbox->answer("Yes please\n\n-----Original Message-----\nFrom: Kino"));
        $this->assertSame('Ja tak', $inbox->answer("Ja tak\n\nFra: Kino <kino@example.com>\nSendt: 1. december 2026\nEmne: Dune"));
        $this->assertSame('Fine', $inbox->answer("Fine\n\nDen man. 1. dec. 2026 kl. 10.00 skrev Kino\n<kino@example.com>:\n> Hej"));
        $this->assertSame('Fine', $inbox->answer("Fine\n\nDen man. 1. dec. 2026 kl. 10.00 skrev Kino <kino@example.com>:\n> Hej"));

        $ticket = app(Tickets::class)->open($this->anna, 'other', 'Q', 'Q', null);
        $html = "From: anna@example.com\r\nSubject: Re: ".$ticket->mailTag()."\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .chunk_split(base64_encode('<div>Thanks &amp; bye<br>Anna</div><div class="gmail_quote">On Mon wrote: old</div>'))."--b1--\r\n";
        $this->assertSame('added', $inbox->process($html));
        $this->assertSame("Thanks & bye\nAnna", Ticket::find($ticket->id)->messages()->reorder('id', 'desc')->first()->body);
    }
}
