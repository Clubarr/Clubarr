<?php

namespace App\Services;

use RuntimeException;

/**
 * A small IMAP client for the one thing Clubarr needs: read the unread mails
 * of one folder and mark them read. Always encrypted (TLS on connect, or
 * STARTTLS) with the certificate checked. The password never appears in an
 * error.
 */
class Imap
{
    private const MAX_MESSAGE = 1_048_576;

    /** @var resource|null */
    private $socket = null;

    private int $tag = 0;

    /** Signs in and counts the unread mails. */
    public function test(): int
    {
        try {
            $this->open();

            return count($this->unseen());
        } finally {
            $this->close();
        }
    }

    /**
     * The unread mails, as raw messages; each is marked read after it is
     * handed over.
     *
     * @param  callable(string): void  $each
     */
    public function eachUnread(callable $each, int $max = 50): int
    {
        try {
            $this->open();
            $count = 0;
            foreach (array_slice($this->unseen(), 0, $max) as $uid) {
                $raw = $this->fetch($uid);
                $this->command('UID STORE '.$uid.' +FLAGS.SILENT (\\Seen)');
                if ($raw !== null) {
                    $each($raw);
                    $count++;
                }
            }

            return $count;
        } finally {
            $this->close();
        }
    }

    private function open(): void
    {
        $s = app(SiteSettings::class);
        $host = trim((string) $s->get('imap_host'));
        $port = (int) $s->get('imap_port');
        $user = (string) $s->get('imap_username');
        $password = (string) $s->get('imap_password');
        $folder = (string) ($s->get('imap_folder') ?: 'INBOX');
        if ($host === '' || $port < 1 || $user === '' || $password === '') {
            throw new RuntimeException(__('Fill in the server, user name and password first.'));
        }
        if (preg_match('/[\r\n\x00]/', $user.$password.$folder) === 1 || preg_match('/^[\w .\/-]+$/', $folder) !== 1) {
            throw new RuntimeException(__('The user name, password or folder has characters that cannot be used.'));
        }
        $starttls = $s->get('imap_encryption') === 'tls';
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $socket = @stream_socket_client(($starttls ? 'tcp://' : 'ssl://').$host.':'.$port, $errno, $error, 15, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException(__('Could not connect to :host:port (:error).', ['host' => $host, 'port' => $port, 'error' => mb_substr((string) $error, 0, 120)]));
        }
        stream_set_timeout($socket, 30);
        $this->socket = $socket;
        $this->readLine(); // greeting
        if ($starttls) {
            $this->command('STARTTLS');
            if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) {
                throw new RuntimeException(__('The server\'s certificate could not be checked.'));
            }
        }
        $this->command('LOGIN '.$this->quote($user).' '.$this->quote($password), secret: true);
        $this->command('SELECT '.$this->quote($folder));
    }

    /** @return list<int> */
    private function unseen(): array
    {
        $uids = [];
        foreach ($this->command('UID SEARCH UNSEEN')['lines'] as $line) {
            if (str_starts_with($line, '* SEARCH')) {
                foreach (preg_split('/\s+/', trim(substr($line, 8))) ?: [] as $uid) {
                    if (ctype_digit($uid)) {
                        $uids[] = (int) $uid;
                    }
                }
            }
        }

        return $uids;
    }

    private function fetch(int $uid): ?string
    {
        $literals = $this->command('UID FETCH '.$uid.' (BODY.PEEK[]<0.'.self::MAX_MESSAGE.'>)')['literals'];

        return $literals[0] ?? null;
    }

    /**
     * Sends one command and reads until its tagged answer.
     *
     * @return array{lines: list<string>, literals: list<string>}
     */
    private function command(string $command, bool $secret = false): array
    {
        $tag = 'C'.str_pad((string) ++$this->tag, 4, '0', STR_PAD_LEFT);
        $this->write($tag.' '.$command."\r\n");
        $lines = $literals = [];
        while (true) {
            $line = $this->readLine();
            // A literal: {n} at the end of the line, then n bytes.
            while (preg_match('/\{(\d+)\}$/', $line, $m) === 1) {
                $literals[] = $this->readBytes((int) $m[1]);
                $line = $this->readLine();
            }
            if (str_starts_with($line, $tag.' ')) {
                $status = substr($line, strlen($tag) + 1);
                if (! str_starts_with($status, 'OK')) {
                    $what = $secret ? 'LOGIN' : strtok($command, ' ');
                    throw new RuntimeException(__('The mail server said no to :what: :answer', ['what' => $what, 'answer' => mb_substr($status, 0, 200)]));
                }

                return ['lines' => $lines, 'literals' => $literals];
            }
            $lines[] = $line;
        }
    }

    private function write(string $data): void
    {
        if ($this->socket === null || @fwrite($this->socket, $data) === false) {
            throw new RuntimeException(__('The connection to the mail server was lost.'));
        }
    }

    private function readLine(): string
    {
        $line = $this->socket !== null ? fgets($this->socket, 65536) : false;
        if ($line === false) {
            throw new RuntimeException(__('The connection to the mail server was lost.'));
        }

        return rtrim($line, "\r\n");
    }

    private function readBytes(int $length): string
    {
        if ($length > self::MAX_MESSAGE + 1024) {
            throw new RuntimeException(__('The mail server sent more than expected.'));
        }
        $data = '';
        while (strlen($data) < $length) {
            $chunk = $this->socket !== null ? fread($this->socket, min(65536, $length - strlen($data))) : false;
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException(__('The connection to the mail server was lost.'));
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }

    private function close(): void
    {
        if ($this->socket !== null) {
            try {
                $this->write('Z'.++$this->tag." LOGOUT\r\n");
            } catch (RuntimeException) {
            }
            @fclose($this->socket);
            $this->socket = null;
        }
    }
}
