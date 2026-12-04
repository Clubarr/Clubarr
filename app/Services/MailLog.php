<?php

namespace App\Services;

use App\Models\SentMail;
use App\Models\User;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The mail log: every sent mail (to, subject, kind, when). The words are
 * kept, encrypted, only for the kinds below: mails with private links
 * (invitations, password links, a guest's ticket link) are never kept, so
 * nobody can open such a link from the log.
 */
class MailLog
{
    /** Notifications whose words may be kept and sent again. */
    public const KEEP_WORDS = ['Welcome', 'AccessEndingSoon', 'AccessEnded', 'MemberNote', 'MemberMessage', 'PlainNote', 'WeeklyNew', 'NewSignIn', 'TicketNote', 'NewsletterMail'];

    private const MAX_BYTES = 300_000;

    public static function deliveryFailed(bool $exhausted = false): void
    {
        Cache::put('clubarr:mail-delivery-failure', ['time' => now()->timestamp, 'exhausted' => $exhausted], now()->addDays(7));
    }

    /** @return array{time: int, exhausted: bool}|null */
    public static function latestDeliveryFailure(): ?array
    {
        return Cache::get('clubarr:mail-delivery-failure');
    }

    public static function clearDeliveryFailure(): void
    {
        Cache::forget('clubarr:mail-delivery-failure');
    }

    public function record(MessageSent $event): void
    {
        $days = (int) app(SiteSettings::class)->get('mail_log_days');
        $message = $event->message;
        if ($days <= 0) {
            return;
        }
        $class = (string) ($event->data['__laravel_notification'] ?? '');
        $kind = $class !== '' ? class_basename($class) : null;
        $link = (string) ($event->data['actionUrl'] ?? '');
        // A guest's ticket link is a key to the ticket.
        $keep = in_array($kind, self::KEEP_WORDS, true) && ! str_contains($link, '/ticket/');

        try {
            foreach ($message->getTo() as $address) {
                $email = mb_strtolower($address->getAddress());
                SentMail::create([
                    'user_id' => User::where('email', $email)->value('id'),
                    'to' => mb_substr($email, 0, 255),
                    'subject' => mb_substr((string) $message->getSubject(), 0, 500),
                    'kind' => $kind !== null ? mb_substr($kind, 0, 60) : null,
                    'html' => $keep ? $this->cap($message->getHtmlBody()) : null,
                    'text' => $keep ? $this->cap($message->getTextBody()) : null,
                    'created_at' => now(),
                ]);
            }
        } catch (Throwable) {
            // The log never stops a mail.
        }
    }

    /** Sends the kept words again to the same address. */
    public function resend(SentMail $mail): void
    {
        if ($mail->html === null && $mail->text === null) {
            throw new \RuntimeException(__('The words of this mail were not kept.'));
        }
        app(SiteMail::class)->apply();
        Mail::send([], [], function ($m) use ($mail) {
            $m->to($mail->to)->subject($mail->subject);
            $email = $m->getSymfonyMessage();
            if ($mail->html !== null) {
                $email->html($mail->html);
            }
            if ($mail->text !== null) {
                $email->text($mail->text);
            }
        });
    }

    public function prune(): int
    {
        $days = (int) app(SiteSettings::class)->get('mail_log_days');

        return $days > 0 ? SentMail::where('created_at', '<', now()->subDays($days))->delete() : SentMail::query()->delete();
    }

    private function cap(mixed $body): ?string
    {
        if (is_resource($body)) {
            $body = stream_get_contents($body);
        }

        return is_string($body) && strlen($body) <= self::MAX_BYTES ? $body : null;
    }
}
