<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendAnnouncement;
use App\Jobs\SendNewsletter;
use App\Models\Announcement;
use App\Models\Newsletter;
use App\Models\User;
use App\Notifications\MemberMessage;
use App\Notifications\NewsletterMail;
use App\Services\DiscordSync;
use App\Services\SendLease;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Messages and newsletters to many members go on where they stopped, and never run twice at once. */
class ResumableSendsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<User> */
    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        foreach (range(1, 5) as $i) {
            $member = User::create(['name' => 'Member '.$i, 'email' => "m$i@example.com", 'password' => 'Member-pass-1']);
            $member->forceFill(['newsletter' => true])->save();
            $this->members[] = $member;
        }
        Notification::fake();
    }

    public function test_a_message_cut_off_by_a_restart_goes_on_from_the_last_member_sent_to(): void
    {
        $message = Announcement::create(['title' => 'Down tonight', 'body' => 'From 22', 'by_mail' => true]);
        // Sent to the first two, then the worker died: its lease ran out.
        $message->forceFill(['sent_at' => now()->subMinutes(20), 'send_cursor' => $this->members[1]->id, 'mailed' => 2,
            'send_owner' => 'dead-worker', 'send_lease_until' => now()->subMinute()])->save();

        $this->artisan('clubarr:resume-sends')->assertSuccessful();

        foreach ($this->members as $i => $member) {
            Notification::assertSentToTimes($member, MemberMessage::class, $i < 2 ? 0 : 1);
        }
        $message->refresh();
        $this->assertNotNull($message->finished_at);
        $this->assertSame(5, $message->mailed);
        $this->assertNull($message->send_owner);
    }

    public function test_a_send_that_is_running_is_left_alone(): void
    {
        $message = Announcement::create(['title' => 'Down tonight', 'body' => 'From 22', 'by_mail' => true]);
        $message->forceFill(['sent_at' => now(), 'send_owner' => 'busy-worker', 'send_lease_until' => now()->addMinutes(4)])->save();

        $this->artisan('clubarr:resume-sends')->assertSuccessful();
        (new SendAnnouncement($message->id))->handle(app(DiscordSync::class)); // a second try of the same job

        Notification::assertNothingSent();
        $this->assertNull($message->fresh()->finished_at);
    }

    public function test_a_message_sends_to_everyone_once_and_a_finished_one_is_not_sent_again(): void
    {
        $message = Announcement::create(['title' => 'Hello', 'body' => 'All', 'by_mail' => true]);
        SendAnnouncement::dispatch($message->id);
        SendAnnouncement::dispatch($message->id);
        $this->artisan('clubarr:resume-sends')->assertSuccessful();

        foreach ($this->members as $member) {
            Notification::assertSentToTimes($member, MemberMessage::class, 1);
        }
        $this->assertSame(5, $message->fresh()->mailed);
    }

    public function test_a_newsletter_cut_off_goes_on_and_counts_everyone_once(): void
    {
        $newsletter = Newsletter::create(['subject' => 'Autumn', 'body' => 'Hello all', 'status' => 'draft']);
        Newsletter::whereKey($newsletter->id)->update(['status' => 'sending', 'recipients' => 3, 'send_cursor' => $this->members[2]->id,
            'send_owner' => 'dead-worker', 'send_lease_until' => now()->subMinute()]);

        $this->artisan('clubarr:resume-sends')->assertSuccessful();

        foreach ($this->members as $i => $member) {
            Notification::assertSentToTimes($member, NewsletterMail::class, $i < 3 ? 0 : 1);
        }
        $newsletter->refresh();
        $this->assertSame('sent', $newsletter->status);
        $this->assertSame(5, $newsletter->recipients);
        $this->assertFalse(SendNewsletter::start($newsletter));
    }

    public function test_only_one_holder_of_a_lease_can_move_the_cursor(): void
    {
        $message = Announcement::create(['title' => 'Hello', 'body' => 'All', 'by_mail' => true]);
        $first = SendLease::claim($message);
        $this->assertNotNull($first);
        $this->assertNull(SendLease::claim($message));
        $this->assertFalse(SendLease::advance($message, 'someone-else', $this->members[0]->id));
        $this->assertTrue(SendLease::advance($message, $first, $this->members[0]->id, ['mailed' => 1]));
        $this->assertSame(1, $message->fresh()->mailed);
    }
}
