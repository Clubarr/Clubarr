<?php

namespace Tests\Feature\Runtime;

use App\Logging\RedactSecrets;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Secrets never reach the log, whatever wrote the line. */
class LogRedactionTest extends TestCase
{
    public function test_tokens_keys_and_passwords_are_removed_from_log_text(): void
    {
        $cases = [
            'GET http://plex.local:32400/library?X-Plex-Token=AbCdEf123456 failed' => 'GET http://plex.local:32400/library?X-Plex-Token=[redacted] failed',
            'cURL error 7 for https://sonarr.lan/api/v3/series?apikey=0123456789abcdef&x=1' => 'cURL error 7 for https://sonarr.lan/api/v3/series?apikey=[redacted]&x=1',
            'callback https://club.example.com/sso/callback?code=SplxlOBeZQQYbYS6WxSbIA&state=xyz' => 'callback https://club.example.com/sso/callback?code=[redacted]&state=[redacted]',
            'Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig' => 'Authorization: Bearer [redacted]',
            'could not reach smtp://mailer:hunter2secret@mail.example.com:587' => 'could not reach smtp://[redacted]@mail.example.com:587',
            'key clb_abcdefghijklmnopqrstuvwxyz0123456789ABCD was used' => 'key clb_[redacted] was used',
            '{"error":"invalid","client_secret":"s3cr3t-value"}' => '{"error":"invalid","client_secret":"[redacted]"}',
            'password=hunter2 rejected' => 'password=[redacted] rejected',
        ];
        foreach ($cases as $raw => $expected) {
            $this->assertSame($expected, RedactSecrets::text($raw), $raw);
        }
    }

    public function test_ordinary_lines_are_left_alone(): void
    {
        foreach ([
            'Clubarr: Jellyfin answered 503 for GET /Users: no reason given',
            'stopped in 1s with exit code 0',
            'HTTP code: 404 from https://jf.local/System/Info',
            'Clubarr: restore: 2 secret(s) could not be read and were emptied.',
        ] as $line) {
            $this->assertSame($line, RedactSecrets::text($line));
        }
    }

    public function test_every_channel_clubarr_writes_to_redacts_message_and_context(): void
    {
        foreach (['single', 'daily', 'stderr', 'errorlog', 'syslog'] as $channel) {
            $this->assertContains(RedactSecrets::class, config("logging.channels.$channel.tap", []), $channel);
        }

        $file = sys_get_temp_dir().'/clubarr-log-'.bin2hex(random_bytes(4)).'.log';
        config(['logging.channels.redaction-check' => ['driver' => 'single', 'path' => $file, 'tap' => [RedactSecrets::class]]]);
        Log::channel('redaction-check')->warning('Sonarr failed: https://sonarr.lan/api?apikey=topsecretvalue1', [
            'api_key' => 'topsecretvalue2', 'headers' => ['Authorization' => 'Bearer topsecretvalue3'], 'server' => 'Sonarr',
        ]);
        $written = (string) file_get_contents($file);
        @unlink($file);

        $this->assertStringNotContainsString('topsecretvalue', $written);
        $this->assertStringContainsString('Sonarr failed', $written);
        $this->assertStringContainsString('"server":"Sonarr"', $written);
    }
}
