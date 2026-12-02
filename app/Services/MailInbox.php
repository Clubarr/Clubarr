<?php

namespace App\Services;

use App\Models\Ticket;

/**
 * Answers to ticket mails. A mail is taken only when its subject has the
 * ticket's tag ([#12-abcdef12], which only the mails Clubarr sent carry)
 * and it comes from the ticket's own address. Automatic replies are
 * skipped, and the quoted mail under the answer is cut off.
 */
class MailInbox
{
    private const MAX_ANSWER = 5000;

    /** Reads new mail when it is on (Mail settings). @return int answers added */
    public function check(): int
    {
        if (app(SiteSettings::class)->get('imap_enabled') !== '1') {
            return 0;
        }
        $added = 0;
        app(Imap::class)->eachUnread(function (string $raw) use (&$added) {
            if ($this->process($raw) === 'added') {
                $added++;
            }
        });

        return $added;
    }

    /** @return string what happened: added | no_ticket | wrong_sender | automatic | empty */
    public function process(string $raw): string
    {
        [$headers, $body] = $this->split($raw);
        $auto = strtolower($headers['auto-submitted'] ?? 'no');
        $precedence = strtolower($headers['precedence'] ?? '');
        if (($auto !== '' && $auto !== 'no') || in_array($precedence, ['bulk', 'list', 'junk', 'auto_reply'], true) || isset($headers['x-autoreply']) || isset($headers['x-autorespond'])) {
            return 'automatic';
        }
        $ticket = Ticket::findByMailTag($this->decodeHeader($headers['subject'] ?? ''));
        if ($ticket === null) {
            return 'no_ticket';
        }
        $from = $this->address($this->decodeHeader($headers['from'] ?? ''));
        $expected = mb_strtolower((string) $ticket->email());
        if ($from === null || $expected === '' || ! hash_equals($expected, $from)) {
            return 'wrong_sender';
        }
        $text = $this->answer($this->plainText($headers, $body));
        if ($text === '') {
            return 'empty';
        }
        app(Tickets::class)->reply($ticket, $ticket->user, mb_substr($text, 0, self::MAX_ANSWER), false, 'mail');

        return 'added';
    }

    /**
     * Only the new words: everything from the quoted mail ("On … wrote:",
     * "> …", "-----Original Message-----", an Outlook "From:" block) is cut.
     */
    public function answer(string $text): string
    {
        $lines = preg_split('/\R/', str_replace("\u{00A0}", ' ', $text)) ?: [];
        $kept = [];
        foreach ($lines as $i => $line) {
            $t = trim($line);
            $next = trim($lines[$i + 1] ?? '');
            $wrote = '/(wrote|skrev|schrieb|a écrit|escribió|schreef|ha scritto)\s*:$/iu';
            // "On … wrote:" and "Den … skrev Name <address>:", also over two lines.
            $intro = preg_match('/^(On|Den|Am|Le|El|Op|Il)\s/u', $t) === 1
                && (preg_match($wrote, $next) === 1 || (preg_match('/\s(wrote|skrev|schrieb|a écrit|escribió|schreef|ha scritto)(\s|$)/iu', $t.' '.$next) === 1 && (str_ends_with($t, ':') || str_ends_with($next, ':'))));
            if (preg_match($wrote, $t) === 1 || $intro
                || preg_match('/^-{2,}\s*(Original Message|Oprindelig meddelelse|Ursprüngliche Nachricht|Forwarded message)/iu', $t) === 1
                || preg_match('/^_{10,}$/', $t) === 1
                || (preg_match('/^(From|Fra|Von|De):\s/u', $t) === 1 && preg_match('/^(Sent|Sendt|Gesendet|Envoyé|Date|Dato|To|Til):\s/u', $next) === 1)) {
                break;
            }
            if (str_starts_with($t, '>')) {
                continue;
            }
            $kept[] = rtrim($line);
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)) ?? '');
    }

    /**
     * Headers (lower-case names, unfolded; the first of each) and the body.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        [$head, $body] = array_pad(explode("\n\n", $raw, 2), 2, '');
        $headers = [];
        foreach (explode("\n", preg_replace("/\n[ \t]+/", ' ', $head) ?? '') as $line) {
            if (preg_match('/^([\w-]+):\s*(.*)$/', $line, $m) === 1) {
                $headers[strtolower($m[1])] ??= trim($m[2]);
            }
        }

        return [$headers, $body];
    }

    /** The text/plain part (or the HTML one without tags), decoded to UTF-8. @param array<string, string> $headers */
    private function plainText(array $headers, string $body, int $depth = 0): string
    {
        $type = strtolower($headers['content-type'] ?? 'text/plain');
        if (str_starts_with($type, 'multipart/') && $depth < 5 && preg_match('/boundary="?([^";]+)"?/i', $headers['content-type'] ?? '', $m) === 1) {
            $html = '';
            foreach (explode('--'.$m[1], $body) as $part) {
                if (trim($part) === '' || str_starts_with($part, '--')) {
                    continue;
                }
                [$partHeaders, $partBody] = $this->split(ltrim($part, "\r\n"));
                $partType = strtolower($partHeaders['content-type'] ?? 'text/plain');
                if (str_contains(strtolower($partHeaders['content-disposition'] ?? ''), 'attachment')) {
                    continue;
                }
                if (str_starts_with($partType, 'text/plain') || str_starts_with($partType, 'multipart/')) {
                    $text = $this->plainText($partHeaders, $partBody, $depth + 1);
                    if (trim($text) !== '') {
                        return $text;
                    }
                } elseif (str_starts_with($partType, 'text/html') && $html === '') {
                    $html = $this->plainText($partHeaders, $partBody, $depth + 1);
                }
            }

            return $html;
        }
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? ''));
        $text = match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $body) ?? '', false),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        $charset = preg_match('/charset="?([\w.-]+)"?/i', $type, $c) === 1 ? strtoupper($c[1]) : 'UTF-8';
        if ($charset !== 'UTF-8' && in_array($charset, array_map('strtoupper', mb_list_encodings()), true)) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', $charset);
        }
        $text = mb_scrub($text, 'UTF-8');
        if (str_starts_with($type, 'text/html')) {
            // Quoted mail in HTML (Gmail, Outlook) is cut before the tags go.
            $text = preg_replace('~<(blockquote|div class="gmail_quote)[\s\S]*$~i', '', $text) ?? $text;
            $text = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</p>|</div>~i', "\n", $text) ?? $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $text;
    }

    private function decodeHeader(string $value): string
    {
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded === false ? $value : $decoded;
    }

    private function address(string $from): ?string
    {
        if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $from, $m) === 1 || preg_match('/([^\s<>"]+@[^\s<>"]+)/', $from, $m) === 1) {
            return mb_strtolower(trim($m[1]));
        }

        return null;
    }
}
