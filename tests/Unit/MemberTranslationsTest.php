<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Phase 4, decision D7: every text a member can get from PHP (messages from
 * member controllers, request and onboarding services, mails to members) has
 * a Danish line with the same placeholders. The Vue side is checked by
 * tests/js/translations.test.mjs. Admin-only files keep the older rule
 * (English is enough), so they are not listed.
 */
class MemberTranslationsTest extends TestCase
{
    /** Files whose __() texts reach members. */
    private const FILES = [
        'app/Http/Controllers/MediaRequestsController.php',
        'app/Http/Controllers/MemberAccessController.php',
        'app/Http/Controllers/MemberClubController.php',
        'app/Http/Controllers/MemberDevicesController.php',
        'app/Http/Controllers/MemberHelpController.php',
        'app/Http/Controllers/MemberInvitationsController.php',
        'app/Http/Controllers/MemberProfileController.php',
        'app/Http/Controllers/MemberStartController.php',
        'app/Http/Controllers/MemberTwoFactorController.php',
        'app/Http/Controllers/MemberWishesController.php',
        'app/Http/Controllers/StudioController.php',
        'app/Models/MediaRequest.php',
        'app/Models/Ticket.php',
        'app/Models/Wish.php',
        'app/Notifications/EmailChangeLink.php',
        'app/Notifications/NewSignIn.php',
        'app/Notifications/NewsletterMail.php',
        'app/Notifications/RequestedMediaReady.php',
        'app/Notifications/TicketNote.php',
        'app/Notifications/WeeklyNew.php',
        'app/Services/ActivityFeed.php',
        'app/Services/Club.php',
        'app/Services/DirectRequests.php',
        'app/Services/Discovery.php',
        'app/Services/MemberDashboard.php',
        'app/Services/MemberHistory.php',
        'app/Services/MemberInvites.php',
        'app/Services/MemberOnboarding.php',
        'app/Services/Requests.php',
        'app/Services/Tickets.php',
        'app/Services/Watching.php',
        'app/Services/Wishes.php',
        'app/Support/AccountSummary.php',
    ];

    /** @return array<string, string> text => file */
    private function texts(): array
    {
        $found = [];
        foreach (self::FILES as $file) {
            $source = file_get_contents(dirname(__DIR__, 2).'/'.$file);
            $this->assertNotFalse($source, $file.' is missing: update the list');
            preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $matches);
            foreach ($matches[1] as $text) {
                $found[str_replace("\\'", "'", $text)] = $file;
            }
        }

        return $found;
    }

    public function test_member_texts_from_php_are_found_at_all(): void
    {
        $this->assertGreaterThan(100, count($this->texts()));
    }

    public function test_every_member_text_from_php_has_a_danish_line_with_the_same_placeholders(): void
    {
        $danish = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/da.json'), true);
        $placeholders = function (string $text): array {
            preg_match_all('/:[a-z_]+/i', $text, $m);
            $list = array_map('strtolower', $m[0]);
            sort($list);

            return $list;
        };
        $missing = [];
        foreach ($this->texts() as $text => $file) {
            if (! isset($danish[$text])) {
                $missing[] = $file.': '.$text;
            } elseif ($placeholders($text) !== $placeholders($danish[$text])) {
                $missing[] = $file.': placeholders differ in "'.$text.'"';
            }
        }

        $this->assertSame([], $missing);
    }
}
